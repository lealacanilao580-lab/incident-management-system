/* =========================================================
   LEMERY INCIDENT MONITORING SYSTEM — HERO BACKGROUND
   "Response network": community report points around a
   central command hub.

     gold packets  = reports coming in from the community
     green packets = response teams being dispatched

   It tells the story of the system without any text.
   - Pauses when off-screen or the tab is hidden
   - Static frame when the visitor prefers reduced motion
   - Fewer points + lower opacity on small screens
   ========================================================= */
(function () {
    'use strict';

    var hero = document.querySelector('.hp-hero');
    var cv   = document.getElementById('hpNet');
    if (!hero || !cv || !cv.getContext) return;

    var ctx    = cv.getContext('2d');
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var GOLD  = '235,221,162';   // incoming reports
    var GREEN = '120,214,150';   // response dispatched
    var WHITE = '255,255,255';

    var W = 0, H = 0, dpr = 1, small = false, amp = 1;
    var hub = { x: 0, y: 0 };
    var reports = [], teams = [], packets = [], ripples = [];
    var mouse = { x: 0, y: 0, tx: 0, ty: 0 };
    var running = false, raf = 0, last = 0, spawnIn = 0, sweep = 0, pulseIn = 0;

    /* ---------- tiny seeded random so the layout is stable on resize ---------- */
    function rng(seed) {
        return function () {
            seed |= 0; seed = (seed + 0x6D2B79F5) | 0;
            var t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
            t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
            return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
        };
    }
    function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }

    /* ---------- layout ---------- */
    function layout() {
        var r = hero.getBoundingClientRect();
        W = Math.round(r.width); H = Math.round(r.height);
        small = W < 760; amp = small ? 0.5 : 1;
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        cv.width = W * dpr; cv.height = H * dpr;
        cv.style.width = W + 'px'; cv.style.height = H + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        // the hub sits behind the "report journey" card when there is one
        var card = document.querySelector('.hp-life');
        if (card) {
            var ox = 0, oy = 0, el = card;
            while (el && el !== hero) { ox += el.offsetLeft; oy += el.offsetTop; el = el.offsetParent; }
            hub.x = ox + card.offsetWidth / 2;
            hub.y = oy + card.offsetHeight / 2;
        } else {
            hub.x = W * 0.74; hub.y = H * 0.48;
        }

        var rand = rng(20260);
        var count = clamp(Math.round((W * H) / (small ? 26000 : 21000)), 14, 40);
        reports = [];
        for (var i = 0; i < count; i++) {
            reports.push({
                x: rand() * W, y: rand() * H * 0.92 + H * 0.02,
                z: 0.3 + rand() * 0.7,            // depth, used for parallax + size
                ph: rand() * 6.28,                // twinkle phase
                ping: 0                           // 0..1 expanding ring when a report is sent
            });
        }

        // response teams: a loose ring around the hub
        var teamCount = small ? 4 : 6;
        var R = Math.min(Math.max(Math.min(W, H) * 0.34, 150), 270);
        teams = [];
        for (var k = 0; k < teamCount; k++) {
            var a = (k / teamCount) * 6.283 + 0.5;
            teams.push({
                x: hub.x + Math.cos(a) * R * (0.9 + rand() * 0.25),
                y: hub.y + Math.sin(a) * R * 0.78 * (0.9 + rand() * 0.25),
                z: 0.6, glow: 0
            });
        }
        packets = []; ripples = [];
        if (reduce) draw(0);
    }

    /* ---------- helpers ---------- */
    function pos(n) {
        // parallax: nearer (higher z) points move a little more
        return { x: n.x + mouse.x * 16 * n.z, y: n.y + mouse.y * 12 * n.z };
    }
    function fade(x) {
        // keep the area behind the headline calmer so text stays crisp
        if (small) return 0.45;
        var d = Math.abs(x - hub.x) / (W * 0.62);
        return 0.28 + 0.72 * clamp(1 - d, 0, 1);
    }
    function bez(p, t) {
        var u = 1 - t;
        return {
            x: u * u * p.x0 + 2 * u * t * p.cx + t * t * p.x1,
            y: u * u * p.y0 + 2 * u * t * p.cy + t * t * p.y1
        };
    }
    function makePacket(from, to, kind, onDone) {
        var mx = (from.x + to.x) / 2, my = (from.y + to.y) / 2;
        var dx = to.x - from.x, dy = to.y - from.y;
        var len = Math.sqrt(dx * dx + dy * dy) || 1;
        var bend = (Math.random() - 0.5) * 0.35 * len;
        packets.push({
            x0: from.x, y0: from.y, x1: to.x, y1: to.y,
            cx: mx - dy / len * bend, cy: my + dx / len * bend,
            t: 0, speed: clamp(260 / len, 0.22, 0.9),    // longer path = slower, similar visual speed
            kind: kind, done: onDone
        });
    }

    function sendReport() {
        if (!reports.length) return;
        var n = reports[(Math.random() * reports.length) | 0];
        var p = pos(n);
        n.ping = 1;
        makePacket(p, hub, 'in', function () {
            ripples.push({ r: 14, a: 0.55, c: GOLD });
            var tm = teams[(Math.random() * teams.length) | 0];
            makePacket(hub, pos(tm), 'out', function () { tm.glow = 1; });
        });
    }

    /* ---------- drawing ---------- */
    function draw(dt) {
        ctx.clearRect(0, 0, W, H);

        mouse.x += (mouse.tx - mouse.x) * Math.min(dt * 3, 1);
        mouse.y += (mouse.ty - mouse.y) * Math.min(dt * 3, 1);

        var i, j, p, q, d;

        /* faint constellation between nearby report points */
        var pts = reports.map(pos);
        ctx.lineWidth = 1;
        for (i = 0; i < pts.length; i++) {
            for (j = i + 1; j < pts.length; j++) {
                d = Math.hypot(pts[i].x - pts[j].x, pts[i].y - pts[j].y);
                if (d < 150) {
                    var a = (1 - d / 150) * 0.22 * Math.min(fade(pts[i].x), fade(pts[j].x));
                    ctx.strokeStyle = 'rgba(' + WHITE + ',' + a.toFixed(3) + ')';
                    ctx.beginPath(); ctx.moveTo(pts[i].x, pts[i].y); ctx.lineTo(pts[j].x, pts[j].y); ctx.stroke();
                }
            }
        }

        /* spokes: hub -> response teams (dashed, slowly flowing) */
        ctx.save();
        ctx.setLineDash([3, 7]);
        ctx.lineDashOffset = -sweep * 18;
        for (i = 0; i < teams.length; i++) {
            q = pos(teams[i]);
            ctx.strokeStyle = 'rgba(' + GREEN + ',.32)';
            ctx.beginPath(); ctx.moveTo(hub.x, hub.y); ctx.lineTo(q.x, q.y); ctx.stroke();
        }
        ctx.restore();

        /* radar rings + sweep around the hub */
        var maxR = Math.min(Math.max(Math.min(W, H) * 0.5, 190), 330);
        for (i = 1; i <= 3; i++) {
            ctx.strokeStyle = 'rgba(' + WHITE + ',' + (0.13 - i * 0.025) + ')';
            ctx.beginPath(); ctx.arc(hub.x, hub.y, maxR * i / 3, 0, 6.283); ctx.stroke();
        }
        if (!reduce) {
            var steps = 26, wedge = 0.9;
            for (i = 0; i < steps; i++) {
                var a0 = sweep - (i / steps) * wedge, a1 = sweep - ((i + 1) / steps) * wedge;
                ctx.fillStyle = 'rgba(' + GREEN + ',' + (0.12 * (1 - i / steps)).toFixed(3) + ')';
                ctx.beginPath(); ctx.moveTo(hub.x, hub.y); ctx.arc(hub.x, hub.y, maxR, a1, a0); ctx.closePath(); ctx.fill();
            }
        }

        /* expanding ripples (hub pulse + report arrival) */
        for (i = ripples.length - 1; i >= 0; i--) {
            var rp = ripples[i];
            rp.r += dt * 120; rp.a -= dt * 0.22;
            if (rp.a <= 0) { ripples.splice(i, 1); continue; }
            ctx.strokeStyle = 'rgba(' + rp.c + ',' + rp.a.toFixed(3) + ')';
            ctx.lineWidth = 1.5;
            ctx.beginPath(); ctx.arc(hub.x, hub.y, rp.r, 0, 6.283); ctx.stroke();
        }
        ctx.lineWidth = 1;

        /* report points */
        for (i = 0; i < pts.length; i++) {
            p = pts[i]; var n = reports[i];
            var tw = 0.55 + 0.45 * Math.sin(n.ph + sweep * 1.6);
            var f = fade(p.x);
            var rad = 1.6 + n.z * 2;
            ctx.fillStyle = 'rgba(' + GOLD + ',' + (0.75 * tw * f + 0.14).toFixed(3) + ')';
            ctx.beginPath(); ctx.arc(p.x, p.y, rad, 0, 6.283); ctx.fill();
            if (n.ping > 0) {
                ctx.strokeStyle = 'rgba(' + GOLD + ',' + (n.ping * 0.7).toFixed(3) + ')';
                ctx.beginPath(); ctx.arc(p.x, p.y, rad + (1 - n.ping) * 22, 0, 6.283); ctx.stroke();
                n.ping = Math.max(0, n.ping - dt * 1.1);
            }
        }

        /* response teams */
        for (i = 0; i < teams.length; i++) {
            var t = teams[i]; q = pos(t);
            if (t.glow > 0) {
                ctx.fillStyle = 'rgba(' + GREEN + ',' + (t.glow * 0.28).toFixed(3) + ')';
                ctx.beginPath(); ctx.arc(q.x, q.y, 10 + (1 - t.glow) * 22, 0, 6.283); ctx.fill();
                t.glow = Math.max(0, t.glow - dt * 0.7);
            }
            ctx.strokeStyle = 'rgba(' + GREEN + ',' + (0.9 * amp + 0.1) + ')'; ctx.lineWidth = 1.8;
            ctx.beginPath(); ctx.arc(q.x, q.y, 8, 0, 6.283); ctx.stroke();
            ctx.fillStyle = 'rgba(' + GREEN + ',1)';
            ctx.beginPath(); ctx.arc(q.x, q.y, 3, 0, 6.283); ctx.fill();
        }
        ctx.lineWidth = 1;

        /* packets with a short glowing tail */
        for (i = packets.length - 1; i >= 0; i--) {
            var pk = packets[i];
            pk.t += dt * pk.speed;
            var col = pk.kind === 'in' ? GOLD : GREEN;
            for (j = 0; j < 9; j++) {
                var tt = pk.t - j * 0.018;
                if (tt < 0) break;
                var pt = bez(pk, Math.min(tt, 1));
                ctx.fillStyle = 'rgba(' + col + ',' + (0.95 * amp * (1 - j / 9)).toFixed(3) + ')';
                ctx.beginPath(); ctx.arc(pt.x, pt.y, 3.8 * (1 - j / 12), 0, 6.283); ctx.fill();
            }
            if (pk.t >= 1) { packets.splice(i, 1); if (pk.done) pk.done(); }
        }

        /* hub core */
        var pulse = 0.5 + 0.5 * Math.sin(sweep * 2.2);
        var g = ctx.createRadialGradient(hub.x, hub.y, 0, hub.x, hub.y, 70);
        g.addColorStop(0, 'rgba(' + GREEN + ',' + (0.30 + pulse * 0.12).toFixed(3) + ')');
        g.addColorStop(1, 'rgba(' + GREEN + ',0)');
        ctx.fillStyle = g;
        ctx.beginPath(); ctx.arc(hub.x, hub.y, 70, 0, 6.283); ctx.fill();
    }

    /* ---------- loop ---------- */
    function frame(now) {
        if (!running) return;
        var dt = Math.min((now - (last || now)) / 1000, 0.05);
        last = now;
        sweep += dt * 0.9;

        spawnIn -= dt;
        if (spawnIn <= 0) { sendReport(); spawnIn = 0.9 + Math.random() * 1.1; }
        pulseIn -= dt;
        if (pulseIn <= 0) { ripples.push({ r: 20, a: 0.35, c: GREEN }); pulseIn = 3.2; }

        draw(dt);
        raf = requestAnimationFrame(frame);
    }
    function start() { if (running || reduce) return; running = true; last = 0; raf = requestAnimationFrame(frame); }
    function stop()  { running = false; cancelAnimationFrame(raf); }

    /* ---------- wiring ---------- */
    layout();
    if (reduce) {
        // one calm still frame: show a couple of packets mid-flight
        sendReport(); sendReport();
        packets.forEach(function (p) { p.t = 0.45; });
        draw(0);
        window.addEventListener('resize', layout);
        return;
    }

    var resizeT;
    window.addEventListener('resize', function () { clearTimeout(resizeT); resizeT = setTimeout(layout, 120); });
    // the card may move once fonts/images settle
    window.addEventListener('load', function () { setTimeout(layout, 150); });
    if ('ResizeObserver' in window) { var ro = new ResizeObserver(function () { clearTimeout(resizeT); resizeT = setTimeout(layout, 120); }); ro.observe(hero); }

    hero.addEventListener('pointermove', function (e) {
        if (small) return;
        var r = hero.getBoundingClientRect();
        mouse.tx = (e.clientX - r.left) / r.width - 0.5;
        mouse.ty = (e.clientY - r.top) / r.height - 0.5;
    }, { passive: true });
    hero.addEventListener('pointerleave', function () { mouse.tx = 0; mouse.ty = 0; });

    var inView = true;
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (e) {
            inView = e[0].isIntersecting;
            inView && !document.hidden ? start() : stop();
        }, { threshold: 0.01 }).observe(hero);
    }
    document.addEventListener('visibilitychange', function () { (!document.hidden && inView) ? start() : stop(); });
    start();
})();
