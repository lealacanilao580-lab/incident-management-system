// =========================================
// Resident profile: connect / disconnect Telegram alerts
// =========================================
(function () {
    "use strict";

    var card = document.getElementById("telegramCard");
    if (!card) return;

    var endpoint = card.getAttribute("data-endpoint");
    var csrf = card.getAttribute("data-csrf");

    var connectBtn = document.getElementById("tgConnectBtn");
    var pending = document.getElementById("tgPending");
    var openLink = document.getElementById("tgOpenLink");
    var codeText = document.getElementById("tgCodeText");
    var testBtn = document.getElementById("tgTestBtn");
    var unlinkBtn = document.getElementById("tgUnlinkBtn");
    var message = document.getElementById("tgMessage");

    var pollTimer = null;
    var stopAt = 0;

    function say(text, kind) {
        if (!message) return;
        message.textContent = text || "";
        message.className = "tg-message" + (kind ? " tg-" + kind : "");
    }

    function post(action) {
        var fd = new FormData();
        fd.append("csrf_token", csrf);
        fd.append("action", action);
        return fetch(endpoint, {
            method: "POST",
            body: fd,
            credentials: "same-origin",
            cache: "no-store"
        }).then(function (r) {
            return r.json().catch(function () {
                return { ok: false, error: "Unexpected response from the server." };
            });
        }).catch(function () {
            return { ok: false, error: "Network problem. Please try again." };
        });
    }

    function stopPolling() {
        clearInterval(pollTimer);
        pollTimer = null;
    }

    function startPolling() {
        stopPolling();
        stopAt = Date.now() + 15 * 60 * 1000;

        pollTimer = setInterval(function () {
            if (Date.now() > stopAt) {
                stopPolling();
                if (pending) pending.hidden = true;
                if (connectBtn) connectBtn.disabled = false;
                say("The connection link expired. Please try again.", "error");
                return;
            }
            post("status").then(function (res) {
                if (res.ok && res.linked) {
                    stopPolling();
                    window.location.reload();
                }
            });
        }, 3000);
    }

    if (connectBtn) {
        connectBtn.addEventListener("click", function () {
            connectBtn.disabled = true;
            say("Preparing your connection link...");

            post("start").then(function (res) {
                if (!res.ok) {
                    connectBtn.disabled = false;
                    say(res.error || "Something went wrong.", "error");
                    return;
                }

                openLink.href = res.link;
                codeText.textContent = "/start " + res.code;
                pending.hidden = false;
                say("Waiting for you to press Start in Telegram...");
                startPolling();

                // Open Telegram right away (may be blocked; the button is the fallback).
                window.open(res.link, "_blank", "noopener");
            });
        });
    }

    if (testBtn) {
        testBtn.addEventListener("click", function () {
            testBtn.disabled = true;
            say("Sending a test message...");
            post("test").then(function (res) {
                testBtn.disabled = false;
                if (res.ok) say("Test message sent. Check your Telegram.", "success");
                else say(res.error || "Could not send the test message.", "error");
            });
        });
    }

    if (unlinkBtn) {
        unlinkBtn.addEventListener("click", function () {
            if (!window.confirm("Stop receiving report updates on Telegram?")) return;
            unlinkBtn.disabled = true;
            post("unlink").then(function (res) {
                if (res.ok) window.location.reload();
                else {
                    unlinkBtn.disabled = false;
                    say(res.error || "Could not disconnect.", "error");
                }
            });
        });
    }
})();
