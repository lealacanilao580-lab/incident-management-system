// =========================================
// LEMERY INCIDENT PORTAL
// REAL-TIME NEW REPORT ALERTS (administrators)
// =========================================
// Polls admin/live_updates.php and:
//   - shows a toast (and plays a chime) for every new report
//   - updates the red badge on "Incident Reports" and the dashboard cards
//   - shows the number of pending reports in the browser tab title
//
// Config comes from window.LEMERY_ADMIN_LIVE (printed by includes/footer.php).

(function () {
    "use strict";

    var cfg = window.LEMERY_ADMIN_LIVE;
    if (!cfg || !cfg.endpoint || !window.fetch) return;

    var FAST = 8000;
    var SLOW = 15000;
    var MAX_BACKOFF = 60000;
    var MAX_TOASTS = 4;

    var lastId = cfg.lastIncidentId | 0;
    var errorDelay = 0;
    var timer = null;
    var busy = false;
    var stopped = false;
    var pending = cfg.pending | 0;
    var baseTitle = document.title.replace(/^\(\d+\+?\)\s*/, "");

    var path = window.location.pathname;
    var canRefreshList = /\/(dashboard|incidents)\.php$/.test(path);

    // ---------- sound (can be muted; remembered in this browser) ----------
    var soundOn = true;
    try { soundOn = localStorage.getItem("lemery-admin-sound") !== "off"; } catch (e) { /* ignore */ }

    var audioCtx = null;
    function unlockAudio() {
        try {
            if (!audioCtx) {
                var AC = window.AudioContext || window.webkitAudioContext;
                if (AC) audioCtx = new AC();
            }
            if (audioCtx && audioCtx.state === "suspended") audioCtx.resume();
        } catch (e) { /* ignore */ }
    }
    ["click", "keydown", "touchstart"].forEach(function (name) {
        document.addEventListener(name, unlockAudio, { passive: true });
    });

    function chime() {
        // Browsers only allow sound after the admin has interacted with the page once.
        if (!soundOn || !audioCtx || audioCtx.state !== "running") return;
        var now = audioCtx.currentTime;
        [[880, 0], [1175, 0.2], [880, 0.4]].forEach(function (note) {
            var osc = audioCtx.createOscillator();
            var gain = audioCtx.createGain();
            var start = now + note[1];
            osc.type = "sine";
            osc.frequency.value = note[0];
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(0.25, start + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.35);
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start(start);
            osc.stop(start + 0.4);
        });
    }

    // ---------- styles ----------
    var style = document.createElement("style");
    style.textContent =
        "#liveToasts{position:fixed;right:16px;bottom:70px;z-index:2000;display:flex;flex-direction:column;gap:10px;width:min(380px,calc(100vw - 32px));pointer-events:none}" +
        ".live-toast{pointer-events:auto;display:flex;gap:10px;align-items:flex-start;background:#fff;color:#1f2933;border:1px solid #f1c6cb;border-left:5px solid #dc3545;border-radius:10px;padding:12px 14px;box-shadow:0 8px 24px rgba(0,0,0,.2);font-size:14px;line-height:1.4}" +
        "[data-theme='dark'] .live-toast{background:#2a1f21;color:#f3e8ea;border-color:#4a2c31;border-left-color:#ff6b78}" +
        ".live-toast a.live-toast-body{flex:1;color:inherit;text-decoration:none;min-width:0}" +
        ".live-toast strong{display:block;margin-bottom:2px}" +
        ".live-toast .live-toast-text{display:block;overflow-wrap:anywhere}" +
        ".live-toast small{display:block;margin-top:4px;opacity:.7}" +
        ".live-toast .live-toast-actions{display:flex;flex-direction:column;align-items:flex-end;gap:6px}" +
        ".live-toast button.live-close{background:none;border:0;color:inherit;opacity:.6;font-size:20px;line-height:1;cursor:pointer;padding:0 2px}" +
        ".live-toast button.live-close:hover,.live-toast button.live-close:focus{opacity:1}" +
        ".live-toast button.live-refresh{background:#dc3545;color:#fff;border:0;border-radius:6px;font-size:12px;font-weight:600;padding:4px 9px;cursor:pointer}" +
        "#adminSoundToggle{position:fixed;right:16px;bottom:16px;z-index:2000;width:42px;height:42px;border-radius:50%;border:1px solid rgba(0,0,0,.15);background:#fff;color:#1f2933;font-size:18px;cursor:pointer;box-shadow:0 4px 12px rgba(0,0,0,.15)}" +
        "[data-theme='dark'] #adminSoundToggle{background:#2b2f2d;color:#f0f4f1;border-color:rgba(255,255,255,.2)}";
    document.head.appendChild(style);

    // ---------- sound toggle button ----------
    var soundBtn = document.createElement("button");
    soundBtn.id = "adminSoundToggle";
    soundBtn.type = "button";
    function paintSoundBtn() {
        soundBtn.textContent = soundOn ? "🔔" : "🔕";
        soundBtn.setAttribute("aria-label", soundOn ? "New report sound is on. Click to mute." : "New report sound is muted. Click to turn on.");
        soundBtn.title = soundOn ? "New report sound: on" : "New report sound: muted";
    }
    paintSoundBtn();
    soundBtn.addEventListener("click", function () {
        soundOn = !soundOn;
        try { localStorage.setItem("lemery-admin-sound", soundOn ? "on" : "off"); } catch (e) { /* ignore */ }
        paintSoundBtn();
        if (soundOn) chime();
    });
    document.body.appendChild(soundBtn);

    // ---------- toasts ----------
    var toastBox = document.createElement("div");
    toastBox.id = "liveToasts";
    toastBox.setAttribute("aria-live", "assertive");
    document.body.appendChild(toastBox);

    function showToast(title, message, href) {
        while (toastBox.children.length >= MAX_TOASTS) {
            toastBox.removeChild(toastBox.firstChild);
        }

        var toast = document.createElement("div");
        toast.className = "live-toast";
        toast.setAttribute("role", "alert");

        var link = document.createElement("a");
        link.className = "live-toast-body";
        link.href = href;
        var strong = document.createElement("strong");
        strong.textContent = title;
        var text = document.createElement("span");
        text.className = "live-toast-text";
        text.textContent = message;
        var hint = document.createElement("small");
        hint.textContent = "Click to open";
        link.appendChild(strong);
        link.appendChild(text);
        link.appendChild(hint);

        var actions = document.createElement("div");
        actions.className = "live-toast-actions";
        var close = document.createElement("button");
        close.type = "button";
        close.className = "live-close";
        close.setAttribute("aria-label", "Dismiss");
        close.innerHTML = "&times;";
        actions.appendChild(close);

        if (canRefreshList) {
            var refresh = document.createElement("button");
            refresh.type = "button";
            refresh.className = "live-refresh";
            refresh.textContent = "Refresh list";
            refresh.addEventListener("click", function () { window.location.reload(); });
            actions.appendChild(refresh);
        }

        toast.appendChild(link);
        toast.appendChild(actions);
        toastBox.appendChild(toast);

        var dismissTimer;
        function dismiss() {
            clearTimeout(dismissTimer);
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        }
        function arm() { dismissTimer = setTimeout(dismiss, 20000); }
        close.addEventListener("click", dismiss);
        toast.addEventListener("mouseenter", function () { clearTimeout(dismissTimer); });
        toast.addEventListener("mouseleave", arm);
        arm();
    }

    // ---------- badge, title, counters ----------
    function updatePending(count) {
        pending = count;
        var badge = document.getElementById("adminPendingBadge");
        if (badge) {
            badge.textContent = count > 99 ? "99+" : (count > 0 ? String(count) : "");
        }
        document.title = (count > 0 ? "(" + (count > 99 ? "99+" : count) + ") " : "") + baseTitle;
    }

    function updateCounters(counts) {
        if (!counts) return;
        document.querySelectorAll("[data-live-count]").forEach(function (el) {
            var key = el.getAttribute("data-live-count");
            if (typeof counts[key] === "number") {
                el.textContent = counts[key].toLocaleString();
            }
        });
    }

    // ---------- main handler ----------
    function handle(data) {
        if (!data || !data.ok) throw new Error("bad response");

        var reports = data.new_reports || [];

        if (reports.length > 3) {
            showToast(
                reports.length + " new incident reports",
                "Several reports just came in and are waiting for verification.",
                cfg.detailsUrl.replace(/incident_details\.php$/, "incidents.php")
            );
        } else {
            reports.forEach(function (r) {
                showToast(
                    "New report: " + (r.incident_type || "Incident"),
                    (r.report_code || "") + (r.location ? " · " + r.location : ""),
                    cfg.detailsUrl + "?id=" + encodeURIComponent(r.id)
                );
            });
        }

        if (reports.length > 0) chime();
        lastId = Math.max(lastId, data.last_id | 0);

        if (data.counts) {
            updatePending(data.counts.pending | 0);
            updateCounters(data.counts);
        }
    }

    // ---------- polling loop ----------
    function interval() {
        return Math.max(document.hidden ? SLOW : FAST, errorDelay);
    }

    function schedule() {
        clearTimeout(timer);
        if (!stopped) timer = setTimeout(poll, interval());
    }

    function poll() {
        if (busy || stopped) return;
        busy = true;

        fetch(cfg.endpoint + "?after=" + lastId, {
            credentials: "same-origin",
            cache: "no-store",
            headers: { Accept: "application/json" }
        })
            .then(function (r) {
                if (r.status === 401) { stopped = true; throw new Error("auth"); }
                if (!r.ok) throw new Error("http " + r.status);
                return r.json();
            })
            .then(function (data) {
                handle(data);
                errorDelay = 0;
            })
            .catch(function () {
                if (!stopped) errorDelay = Math.min((errorDelay || FAST) * 2, MAX_BACKOFF);
            })
            .then(function () {
                busy = false;
                schedule();
            });
    }

    document.addEventListener("visibilitychange", function () {
        if (!document.hidden && !stopped) {
            errorDelay = 0;
            clearTimeout(timer);
            poll();
        }
    });

    window.addEventListener("online", function () {
        if (!stopped) { errorDelay = 0; clearTimeout(timer); poll(); }
    });

    updatePending(pending);
    poll();
})();
