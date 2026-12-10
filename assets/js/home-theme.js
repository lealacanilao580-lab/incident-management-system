/* =========================================================
   LEMERY INCIDENT MONITORING SYSTEM — DAY / NIGHT TOGGLE
   - Remembers the choice (localStorage "hp-theme")
   - First visit follows the device setting (light / dark)
   - Follows live device changes until the visitor picks one
   - Animated circular reveal that grows from the toggle
     (View Transitions API) with a soft colour cross-fade
     fallback for browsers that don't support it
   The attribute is also set by a tiny inline script in the
   <head> so the page never flashes the wrong theme.
   ========================================================= */
(function () {
    'use strict';

    var KEY  = 'hp-theme';
    var root = document.documentElement;
    var btn  = document.getElementById('hpThemeToggle');
    if (!btn) return;

    var mq     = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function stored() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
    function save(v)  { try { localStorage.setItem(KEY, v); } catch (e) {} }
    function current() { return root.getAttribute('data-hp-theme') === 'dark' ? 'dark' : 'light'; }

    function paint(theme) {
        root.setAttribute('data-hp-theme', theme);
        var dark = theme === 'dark';
        btn.setAttribute('aria-checked', dark ? 'true' : 'false');
        btn.setAttribute('aria-label', dark ? 'Switch to day mode' : 'Switch to night mode');
        btn.title = dark ? 'Switch to day mode' : 'Switch to night mode';
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.setAttribute('content', dark ? '#0C140F' : '#FFFFFF');
    }

    function change(theme, x, y) {
        if (theme === current()) return;

        // no motion wanted, or no View Transitions -> gentle colour fade
        if (reduce || typeof document.startViewTransition !== 'function') {
            if (!reduce) {
                root.classList.add('hp-theming');
                setTimeout(function () { root.classList.remove('hp-theming'); }, 650);
            }
            paint(theme);
            return;
        }

        var radius = Math.hypot(Math.max(x, window.innerWidth - x), Math.max(y, window.innerHeight - y));
        var vt = document.startViewTransition(function () { paint(theme); });
        vt.ready.then(function () {
            root.animate(
                { clipPath: ['circle(0px at ' + x + 'px ' + y + 'px)', 'circle(' + radius + 'px at ' + x + 'px ' + y + 'px)'] },
                { duration: 700, easing: 'cubic-bezier(.22,.8,.24,1)', pseudoElement: '::view-transition-new(root)' }
            );
        }).catch(function () {});
    }

    // initial state (the <head> script already set the attribute; this syncs the button)
    paint(stored() || (mq && mq.matches ? 'dark' : 'light'));

    btn.addEventListener('click', function (e) {
        var r = btn.getBoundingClientRect();
        var x = e.clientX || (r.left + r.width / 2);
        var y = e.clientY || (r.top + r.height / 2);
        if (!e.detail) { x = r.left + r.width / 2; y = r.top + r.height / 2; }   // keyboard activation
        var next = current() === 'dark' ? 'light' : 'dark';
        save(next);
        change(next, x, y);
    });

    // follow the device setting until the visitor makes their own choice
    if (mq) {
        var onSys = function (e) { if (!stored()) change(e.matches ? 'dark' : 'light', window.innerWidth / 2, 0); };
        if (mq.addEventListener) mq.addEventListener('change', onSys);
        else if (mq.addListener) mq.addListener(onSys);
    }

    // keep several open tabs in sync
    window.addEventListener('storage', function (e) {
        if (e.key === KEY && e.newValue) paint(e.newValue === 'dark' ? 'dark' : 'light');
    });
})();
