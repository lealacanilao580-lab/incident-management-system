/* =========================================================
   LEMERY INCIDENT MONITORING SYSTEM — HOME PAGE SCRIPT
   Progressive enhancement: the page is fully readable
   without this file; it only adds motion and interactivity.
   ========================================================= */
(function () {
    'use strict';

    var $  = function (s, c) { return (c || document).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- Scroll reveal (with automatic stagger) ---------- */
    function initReveal() {
        // children of [data-stagger] get an incremental delay
        $$('[data-stagger]').forEach(function (group) {
            var step = parseFloat(group.getAttribute('data-stagger')) || 90;
            $$('.hp-reveal', group).forEach(function (el, i) {
                el.style.setProperty('--d', (i * step) + 'ms');
            });
        });

        var targets = $$('.hp-reveal, .hp-steps');
        if (!('IntersectionObserver' in window) || reduce) {
            targets.forEach(function (el) { el.classList.add('hp-in'); });
            return;
        }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('hp-in');
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
        targets.forEach(function (el) { io.observe(el); });
    }

    /* ---------- Scroll progress, nav shadow, back-to-top ---------- */
    function initScrollUI() {
        var bar = $('.hp-progress');
        var nav = $('.site-nav');
        var top = $('.hp-top');
        var ticking = false;

        function update() {
            var h = document.documentElement;
            var max = h.scrollHeight - h.clientHeight;
            var y = window.pageYOffset || h.scrollTop;
            if (bar) bar.style.transform = 'scaleX(' + (max > 0 ? Math.min(y / max, 1) : 0) + ')';
            if (nav) nav.classList.toggle('hp-nav-scrolled', y > 8);
            if (top) top.classList.toggle('show', y > 700);
            ticking = false;
        }
        window.addEventListener('scroll', function () {
            if (!ticking) { ticking = true; requestAnimationFrame(update); }
        }, { passive: true });
        update();

        if (top) {
            top.addEventListener('click', function () {
                window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
            });
        }
    }

    /* ---------- Smooth anchor scrolling (offset for sticky nav) ---------- */
    function initAnchors() {
        $$('a[href^="#"]').forEach(function (a) {
            a.addEventListener('click', function (e) {
                var id = a.getAttribute('href');
                if (id.length < 2) return;
                var target = $(id);
                if (!target) return;
                e.preventDefault();
                var nav = $('.site-nav');
                var offset = nav ? nav.offsetHeight : 0;
                var y = target.getBoundingClientRect().top + window.pageYOffset - offset - 8;
                window.scrollTo({ top: y, behavior: reduce ? 'auto' : 'smooth' });
            });
        });
    }

    /* ---------- Cursor spotlight on feature cards ---------- */
    function initSpotlight() {
        if (reduce) return;
        $$('.hp-fcard').forEach(function (card) {
            card.addEventListener('pointermove', function (e) {
                var r = card.getBoundingClientRect();
                card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
                card.style.setProperty('--my', (e.clientY - r.top) + 'px');
            });
        });
    }

    /* ---------- Photo carousel ---------- */
    function initCarousel() {
        var root = $('.hp-carousel');
        if (!root) return;

        var slides = $$('.hp-slide', root);

        // drop any slide whose (remote) image fails to load
        slides.slice().forEach(function (slide) {
            var img = $('img', slide);
            if (img) img.addEventListener('error', function () { removeSlide(slide); });
        });

        var dotsWrap = $('.hp-dots', root);
        var DURATION = 5000;
        var index = 0, timer = null;

        function build() {
            dotsWrap.innerHTML = '';
            slides.forEach(function (_, i) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'hp-dot';
                b.setAttribute('aria-label', 'Show photo ' + (i + 1));
                b.style.setProperty('--dur', DURATION + 'ms');
                b.addEventListener('click', function () { go(i, true); });
                dotsWrap.appendChild(b);
            });
        }

        function show(i) {
            var dots = $$('.hp-dot', dotsWrap);
            slides.forEach(function (s, n) { s.classList.toggle('on', n === i); });
            dots.forEach(function (d, n) {
                d.classList.remove('on', 'done');
                if (n < i) d.classList.add('done');
            });
            // restart the progress animation on the active dot
            void dotsWrap.offsetWidth;
            if (dots[i]) dots[i].classList.add('on');
            index = i;
        }

        function schedule() {
            clearTimeout(timer);
            if (reduce || slides.length < 2) return;
            timer = setTimeout(function () { go(index + 1); }, DURATION);
        }
        function go(i, manual) {
            index = (i + slides.length) % slides.length;
            show(index);
            schedule();
        }
        function removeSlide(slide) {
            var n = slides.indexOf(slide);
            if (n < 0 || slides.length < 2) return;
            slides.splice(n, 1);
            slide.remove();
            build();
            go(Math.min(index, slides.length - 1));
        }

        var prev = $('[data-carousel="prev"]', root);
        var next = $('[data-carousel="next"]', root);
        if (prev) prev.addEventListener('click', function () { go(index - 1, true); });
        if (next) next.addEventListener('click', function () { go(index + 1, true); });

        // pause while hovered / focused / tab hidden
        function pause()  { root.classList.add('paused'); clearTimeout(timer); }
        function resume() { root.classList.remove('paused'); schedule(); }
        root.addEventListener('mouseenter', pause);
        root.addEventListener('mouseleave', resume);
        root.addEventListener('focusin', pause);
        root.addEventListener('focusout', resume);
        document.addEventListener('visibilitychange', function () { document.hidden ? pause() : resume(); });

        // touch swipe
        var startX = null;
        root.addEventListener('touchstart', function (e) { startX = e.touches[0].clientX; }, { passive: true });
        root.addEventListener('touchend', function (e) {
            if (startX === null) return;
            var dx = e.changedTouches[0].clientX - startX;
            if (Math.abs(dx) > 40) go(index + (dx < 0 ? 1 : -1), true);
            startX = null;
        });

        build();
        show(0);
        schedule();
    }

    /* ---------- Emergency contacts: filter, search, copy ---------- */
    function initContacts() {
        var cards = $$('.hp-hotline');
        if (!cards.length) return;

        var chips = $$('.hp-chip');
        var input = $('#hpContactSearch');
        var empty = $('.hp-empty');
        var cat = 'all';

        function apply() {
            var q = (input ? input.value : '').trim().toLowerCase();
            var visible = 0;
            cards.forEach(function (c) {
                var okCat = cat === 'all' || c.getAttribute('data-cat') === cat;
                var okQ = !q || c.textContent.toLowerCase().indexOf(q) > -1;
                var show = okCat && okQ;
                var wasHidden = c.classList.contains('hide');
                c.classList.toggle('hide', !show);
                if (show) {
                    visible++;
                    if (wasHidden && !reduce) {
                        c.classList.remove('pop'); void c.offsetWidth; c.classList.add('pop');
                    }
                }
            });
            if (empty) empty.classList.toggle('show', visible === 0);
        }

        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                chips.forEach(function (c) { c.classList.remove('on'); c.setAttribute('aria-pressed', 'false'); });
                chip.classList.add('on');
                chip.setAttribute('aria-pressed', 'true');
                cat = chip.getAttribute('data-filter');
                apply();
            });
        });
        if (input) input.addEventListener('input', apply);

        // copy number
        var toast = $('.hp-toast');
        var toastTimer;
        function notify(msg) {
            if (!toast) return;
            toast.textContent = msg;
            toast.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(function () { toast.classList.remove('show'); }, 2000);
        }
        $$('.hp-copy').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var num = btn.getAttribute('data-copy');
                function done() {
                    btn.classList.add('ok');
                    notify('Copied ' + num);
                    setTimeout(function () { btn.classList.remove('ok'); }, 1500);
                }
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(num).then(done, fallback);
                } else { fallback(); }
                function fallback() {
                    var t = document.createElement('textarea');
                    t.value = num; t.style.position = 'fixed'; t.style.opacity = '0';
                    document.body.appendChild(t); t.select();
                    try { document.execCommand('copy'); done(); } catch (e) { notify('Copy not supported'); }
                    document.body.removeChild(t);
                }
            });
        });
    }

    /* ---------- Hero "report journey" card ---------- */
    function initLife() {
        var root = $('.hp-life');
        if (!root) return;
        var steps  = $$('.hp-life-steps li', root);
        var bar    = $('.hp-life-bar span', root);
        var status = $('[data-life-status]', root);
        var STEP_MS = 2400, HOLD_MS = 3200;
        var idx = -1, timer = null, paused = false;

        function render(i) {
            steps.forEach(function (li, n) {
                li.classList.toggle('done', n < i || (i === steps.length - 1 && n === i));
                li.classList.toggle('on', n === i && i < steps.length - 1);
            });
            if (bar) bar.style.width = (((i + 1) / steps.length) * 100) + '%';
            var label = steps[i] ? steps[i].getAttribute('data-status') : steps[0].getAttribute('data-status');
            if (status && status.textContent !== label) {
                status.textContent = label;
                status.className = 'hp-life-status s-' + label;
                status.classList.add('bump');
                setTimeout(function () { status.classList.remove('bump'); }, 260);
            }
        }
        function next() {
            if (paused) return schedule(500);
            idx++;
            if (idx >= steps.length) { idx = -1; render(0); idx = 0; return schedule(STEP_MS); }
            render(idx);
            schedule(idx === steps.length - 1 ? HOLD_MS : STEP_MS);
        }
        function schedule(ms) { clearTimeout(timer); timer = setTimeout(next, ms); }

        if (reduce) { render(steps.length - 1); return; }

        render(0); idx = 0;
        schedule(STEP_MS);
        root.addEventListener('mouseenter', function () { paused = true; });
        root.addEventListener('mouseleave', function () { paused = false; });
        document.addEventListener('visibilitychange', function () { paused = document.hidden; });
    }

    /* ---------- Boot ---------- */
    function boot() {
        initReveal();
        initScrollUI();
        initAnchors();
        initSpotlight();
        initCarousel();
        initContacts();
        initLife();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
