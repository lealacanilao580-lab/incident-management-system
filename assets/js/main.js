
// =========================================
// LEMERY INCIDENT PORTAL
// DARK / LIGHT MODE FUNCTIONALITY
// =========================================

document.addEventListener("DOMContentLoaded", function () {

    const themeToggle = document.getElementById("themeToggle");
    const themeIcon = document.getElementById("themeIcon");

    if (!themeToggle || !themeIcon) return;

    function updateThemeButton(theme) {

        if (theme === "dark") {

            themeIcon.textContent = "☀";
            themeToggle.setAttribute(
                "aria-label",
                "Switch to light mode"
            );

        } else {

            themeIcon.textContent = "☾";
            themeToggle.setAttribute(
                "aria-label",
                "Switch to dark mode"
            );

        }
    }

    let currentTheme =
        document.documentElement.getAttribute("data-theme") || "light";

    updateThemeButton(currentTheme);

    themeToggle.addEventListener("click", function () {

        currentTheme =
            currentTheme === "light" ? "dark" : "light";

        document.documentElement.setAttribute(
            "data-theme",
            currentTheme
        );

        localStorage.setItem("lemery-theme", currentTheme);

        updateThemeButton(currentTheme);

    });

});


// =========================================
// INCIDENT REPORTING FUNCTIONS
// =========================================

document.addEventListener("DOMContentLoaded", function () {

    // GPS LOCATION DETECTION

    const locationButton = document.getElementById("getLocation");
    const gpsMessage = document.getElementById("gpsMessage");

    if (locationButton) {

        locationButton.addEventListener("click", function () {

            if (!navigator.geolocation) {
                gpsMessage.textContent =
                    "GPS is not supported by this browser.";
                return;
            }

            gpsMessage.textContent = "Detecting your location...";

            locationButton.disabled = true;

            navigator.geolocation.getCurrentPosition(

                function (position) {

                    document.getElementById("latitude").value =
                        position.coords.latitude;

                    document.getElementById("longitude").value =
                        position.coords.longitude;

                    gpsMessage.textContent =
                        "Location detected successfully. Coordinates saved.";

                    locationButton.disabled = false;

                },

                function (error) {

                    let message = "Unable to detect location.";

                    if (error.code === error.PERMISSION_DENIED) {
                        message = "Location permission was denied.";
                    } else if (error.code === error.POSITION_UNAVAILABLE) {
                        message = "Location information is unavailable.";
                    } else if (error.code === error.TIMEOUT) {
                        message = "Location request timed out.";
                    }

                    gpsMessage.textContent = message;
                    locationButton.disabled = false;

                },

                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 0
                }

            );

        });

    }


    // FILE UPLOAD PREVIEW

    const mediaInput = document.getElementById("incident_media");
    const fileName = document.getElementById("fileName");

    if (mediaInput) {

        mediaInput.addEventListener("change", function () {

            if (this.files.length > 0) {

                const file = this.files[0];

                fileName.textContent =
                    "Selected file: " + file.name;

                if (file.size > 10 * 1024 * 1024) {

                    fileName.textContent =
                        "File exceeds the 10 MB limit.";

                    this.value = "";

                }

            } else {

                fileName.textContent = "";

            }

        });

    }

});

// =========================================
// NAVBAR: soft shadow once the page scrolls
// (same behaviour on Home and the resident portal)
// =========================================
(function () {
    var nav = document.querySelector(".site-nav");
    if (!nav) return;

    var ticking = false;

    function update() {
        nav.classList.toggle("hp-nav-scrolled", (window.pageYOffset || document.documentElement.scrollTop) > 8);
        ticking = false;
    }

    window.addEventListener("scroll", function () {
        if (!ticking) {
            ticking = true;
            requestAnimationFrame(update);
        }
    }, { passive: true });

    update();
})();
