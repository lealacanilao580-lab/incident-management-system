// =========================================
// LEMERY INCIDENT PORTAL
// REAL-TIME REPORT STATUS UPDATES (residents)
// =========================================
// Polls resident/live_updates.php and:
//   - updates the 🔔 badge and the tab title
//   - shows a toast for every new notification
//   - updates status pills / counters on the dashboard in place
//   - refreshes the tracking page and notifications list when relevant
//
// Config comes from window.LEMERY_LIVE (printed by includes/footer.php).

(function () {
    "use strict";

    var cfg = window.LEMERY_LIVE;
    if (!cfg || !cfg.endpoint || !window.fetch) return;

    var FAST = 8000;          // visible tab
    var SLOW = 30000;         // background tab
    var MAX_BACKOFF = 60000;  // after errors
    var MAX_TOASTS = 4;

    var lastId = cfg.lastNotificationId | 0;
    var sigs = null;          // incident id -> signature (null until 1st poll)
    var errorDelay = 0;
    var timer = null;
    var busy = false;
    var stopped = false;
    var baseTitle = document.title.replace(/^\(\d+\+?\)\s*/, "");

    var reduceMotion = window.matchMedia &&
        window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    // ---------- styles (injected so no CSS file is needed) ----------
    var style = document.createElement("style");
    style.textContent =
        "#liveToasts{position:fixed;right:16px;bottom:16px;z-index:2000;display:flex;flex-direction:column;gap:10px;width:min(360px,calc(100vw - 32px));pointer-events:none}" +
        ".live-toast{pointer-events:auto;display:flex;gap:10px;align-items:flex-start;background:#fff;color:#1f2933;border:1px solid #d8e2dc;border-left:5px solid #198754;border-radius:10px;padding:12px 14px;box-shadow:0 8px 24px rgba(0,0,0,.18);font-size:14px;line-height:1.4}" +
        "[data-theme='dark'] .live-toast{background:#1e2a24;color:#e8f0ea;border-color:#2f4137;border-left-color:#3ecf8e}" +
        ".live-toast a.live-toast-body{flex:1;color:inherit;text-decoration:none;min-width:0}" +
        ".live-toast strong{display:block;margin-bottom:2px}" +
        ".live-toast span.live-toast-text{display:block;overflow-wrap:anywhere}" +
        ".live-toast small{display:block;margin-top:4px;opacity:.7}" +
        ".live-toast button{background:none;border:0;color:inherit;opacity:.6;font-size:20px;line-height:1;cursor:pointer;padding:0 2px}" +
        ".live-toast button:hover,.live-toast button:focus{opacity:1}" +
        ".live-flash{animation:liveFlash 1.2s ease-out}" +
        "@keyframes liveFlash{0%{box-shadow:0 0 0 3px rgba(25,135,84,.55)}100%{box-shadow:0 0 0 3px rgba(25,135,84,0)}}" +
        "@media (prefers-reduced-motion:reduce){.live-flash{animation:none}}";
    document.head.appendChild(style);

    // ---------- toasts ----------
    var toastBox = document.createElement("div");
    toastBox.id = "liveToasts";
    toastBox.setAttribute("aria-live", "polite");
    toastBox.setAttribute("aria-atomic", "false");
    document.body.appendChild(toastBox);

    function showToast(title, message, href) {
        while (toastBox.children.length >= MAX_TOASTS) {
            toastBox.removeChild(toastBox.firstChild);
        }

        var toast = document.createElement("div");
        toast.className = "live-toast";
        toast.setAttribute("role", "status");

        var link = document.createElement("a");
        link.className = "live-toast-body";
        link.href = href;

        var strong = document.createElement("strong");
        strong.textContent = title;
        var text = document.createElement("span");
        text.className = "live-toast-text";
        text.textContent = message;
        var hint = document.createElement("small");
        hint.textContent = "Tap to view";

        link.appendChild(strong);
        link.appendChild(text);
        link.appendChild(hint);

        var close = document.createElement("button");
        close.type = "button";
        close.setAttribute("aria-label", "Dismiss notification");
        close.innerHTML = "&times;";

        toast.appendChild(link);
        toast.appendChild(close);
        toastBox.appendChild(toast);

        var dismissTimer;
        function dismiss() {
            clearTimeout(dismissTimer);
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        }
        function arm() { dismissTimer = setTimeout(dismiss, 10000); }

        close.addEventListener("click", dismiss);
        toast.addEventListener("mouseenter", function () { clearTimeout(dismissTimer); });
        toast.addEventListener("mouseleave", arm);
        arm();
    }

    function incidentUrl(id) {
        return cfg.trackUrl + "?id=" + encodeURIComponent(id);
    }

    // ---------- badge + title ----------
    function updateBadge(unread) {
        var badge = document.getElementById("notificationBadge");
        if (badge) {
            badge.textContent = unread > 99 ? "99+" : (unread > 0 ? String(unread) : "");
        }
        document.title = (unread > 0 ? "(" + (unread > 99 ? "99+" : unread) + ") " : "") + baseTitle;
    }

    // ---------- in-place updates (dashboard) ----------
    function applyInPlace(data) {
        var byId = {};
        data.incidents.forEach(function (i) { byId[i.id] = i; });

        document.querySelectorAll("[data-live-status-id]").forEach(function (el) {
            var inc = byId[el.getAttribute("data-live-status-id")];
            if (!inc || el.textContent.trim() === inc.status) return;

            el.textContent = inc.status;
            var prefix = el.getAttribute("data-live-class-prefix");
            if (prefix) el.className = prefix + inc.status.toLowerCase();
            if (!reduceMotion) {
                el.classList.add("live-flash");
                setTimeout(function () { el.classList.remove("live-flash"); }, 1300);
            }
        });

        document.querySelectorAll("[data-live-count]").forEach(function (el) {
            var key = el.getAttribute("data-live-count");
            if (data.counts && typeof data.counts[key] === "number") {
                el.textContent = String(data.counts[key]);
            }
        });
    }

    // ---------- region refresh (tracking page, notifications page) ----------
    function refreshRegion(el) {
        var name = el.getAttribute("data-live-region");
        return fetch(window.location.href, {
            credentials: "same-origin",
            cache: "no-store",
            headers: { "X-Requested-With": "live-refresh" }
        })
            .then(function (r) { return r.ok ? r.text() : Promise.reject(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, "text/html");
                var fresh = doc.querySelector('[data-live-region="' + name + '"]');
                if (!fresh) return;
                el.innerHTML = fresh.innerHTML;
                if (!reduceMotion) {
                    el.classList.add("live-flash");
                    setTimeout(function () { el.classList.remove("live-flash"); }, 1300);
                }
            })
            .catch(function () { /* keep the current view if refresh fails */ });
    }

    function refreshRegions(changedIds, hasNewNotifications) {
        document.querySelectorAll("[data-live-region]").forEach(function (el) {
            var scope = el.getAttribute("data-live-scope");

            if (scope === "incident") {
                var id = el.getAttribute("data-live-incident");
                if (changedIds.indexOf(id) !== -1) refreshRegion(el);
            } else if (scope === "notifications") {
                if (hasNewNotifications) refreshRegion(el);
            }
        });
    }

    // ---------- main handler ----------
    function handle(data) {
        if (!data || !data.ok) throw new Error("bad response");

        updateBadge(data.unread);

        // Toasts for new notifications (summarise if there is a burst)
        var list = data.notifications || [];
        if (list.length > 3) {
            showToast(
                list.length + " new updates",
                "There are new updates on your reports.",
                cfg.notificationsUrl
            );
        } else {
            list.forEach(function (n) {
                showToast(
                    n.title || "Report update",
                    n.message || "",
                    n.incident_id ? incidentUrl(n.incident_id) : cfg.notificationsUrl
                );
            });
        }
        lastId = Math.max(lastId, data.last_id | 0);

        // Detect incident changes
        var newSigs = {};
        var changed = [];
        data.incidents.forEach(function (i) {
            newSigs[i.id] = i.sig;
            if (sigs !== null && sigs[i.id] !== i.sig) changed.push(String(i.id));
        });
        sigs = newSigs;

        applyInPlace(data);
        refreshRegions(changed, list.length > 0);
    }

    // ---------- polling loop ----------
    function interval() {
        var base = document.hidden ? SLOW : FAST;
        return Math.max(base, errorDelay);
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
            poll(); // catch up immediately when the resident returns to the tab
        }
    });

    window.addEventListener("online", function () {
        if (!stopped) { errorDelay = 0; clearTimeout(timer); poll(); }
    });

    poll();
})();
