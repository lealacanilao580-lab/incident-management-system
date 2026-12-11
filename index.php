<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/header.php';

$pageTitle = "Home";

/* ---------- Data-driven content ---------- */

// Emergency & municipal contacts (the tel: link is generated from the displayed number)
$contacts = [
    ['Lemery Police Station',   'POLICE ASSISTANCE',     '0927-707-1191', 'emergency'],
    ['MDRRMO / Rescue Team',    'RESCUE ASSISTANCE',     '0908-364-8329', 'emergency'],
    ['Lemery Fire Station',     'FIRE ASSISTANCE',       '0985-979-6127', 'emergency'],
    ['Coast Guard Sub-Station', 'COAST GUARD',           '0916-285-6910', 'emergency'],
    ['Health Office',           'HEALTH SERVICES',       '0917-165-6148', 'emergency'],
    ["Mayor's Office",          'MUNICIPAL OFFICE',      '(043) 740-0157', 'municipal'],
    ["Admin's Office",          'MUNICIPAL OFFICE',      '(043) 723-4924', 'municipal'],
    ['MSWDO',                   'SOCIAL WELFARE',        '0928-858-1874', 'municipal'],
    ['Lemery PIO',              'PUBLIC INFORMATION',    '0968-151-2342', 'municipal'],
    ['POSCO',                   'PUBLIC SAFETY CONTACT', '0917-134-2187', 'municipal'],
    ['BATELEC I',               'ELECTRICITY CONCERNS',  '0917-627-7447', 'utility'],
    ['Hiraya Water Corp.',      'WATER SERVICES',        '0947-993-3797', 'utility'],
];

// Where the main buttons point, depending on who is looking at the page
$reportUrl  = $isResident ? 'resident/report_incident.php' : 'register.php';
$reportText = $isResident ? 'Report an Incident' : 'Report an Incident';
?>

<link rel="stylesheet" href="/assets/css/home.css">
<link rel="stylesheet" href="/assets/css/home-theme.css">
<script>document.documentElement.classList.add('hp-js');</script>

<!-- Icon sprite (stroke icons, inherit text colour) -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <symbol id="i-plus" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v8M8 12h8"/></symbol>
    <symbol id="i-pin" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></symbol>
    <symbol id="i-activity" viewBox="0 0 24 24"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></symbol>
    <symbol id="i-bell" viewBox="0 0 24 24"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 01-3.46 0"/></symbol>
    <symbol id="i-users" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></symbol>
    <symbol id="i-file" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></symbol>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></symbol>
    <symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.8 19.8 0 01-8.63-3.07 19.5 19.5 0 01-6-6A19.8 19.8 0 012.12 4.18 2 2 0 014.11 2h3a2 2 0 012 1.72c.13.96.36 1.9.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0122 16.92z"/></symbol>
    <symbol id="i-mail" viewBox="0 0 24 24"><path d="M4 4h16a2 2 0 012 2v12a2 2 0 01-2 2H4a2 2 0 01-2-2V6a2 2 0 012-2z"/><path d="M22 6l-10 7L2 6"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></symbol>
    <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M12 5l7 7-7 7"/></symbol>
    <symbol id="i-user-plus" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/></symbol>
    <symbol id="i-send" viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4z"/></symbol>
    <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></symbol>
    <symbol id="i-eye" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="i-flame" viewBox="0 0 24 24"><path d="M8.5 14.5A2.5 2.5 0 0011 12c0-1.38-.5-2-1-3-1.07-2.14-.22-4.05 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 11-14 0c0-1.15.43-2.29 1-3a2.5 2.5 0 002.5 2.5z"/></symbol>
    <symbol id="i-car" viewBox="0 0 24 24"><path d="M3 17v-4l2-6h14l2 6v4H3zM3 13h18"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="16.5" cy="17.5" r="1.5"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></symbol>
    <symbol id="i-megaphone" viewBox="0 0 24 24"><path d="M3 11v2a1 1 0 001 1h2l5 4V6L6 10H4a1 1 0 00-1 1z"/><path d="M15.5 8.5a5 5 0 010 7M18.5 5.5a9 9 0 010 13"/></symbol>
    <symbol id="i-alert" viewBox="0 0 24 24"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><path d="M12 9v4M12 17h.01"/></symbol>
    <symbol id="i-copy" viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></symbol>
    <symbol id="i-left" viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></symbol>
    <symbol id="i-right" viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></symbol>
    <symbol id="i-up" viewBox="0 0 24 24"><path d="M12 19V5M5 12l7-7 7 7"/></symbol>
    <symbol id="i-building" viewBox="0 0 24 24"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/></symbol>
    <symbol id="i-target" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></symbol>
    <symbol id="i-compass" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M16.24 7.76l-2.12 6.36-6.36 2.12 2.12-6.36z"/></symbol>
    <symbol id="i-clipboard" viewBox="0 0 24 24"><path d="M16 4h2a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/></symbol>
    <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></symbol>
    <symbol id="i-login" viewBox="0 0 24 24"><path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/></symbol>
    <symbol id="i-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></symbol>
</svg>

<div class="hp-progress" aria-hidden="true"></div>

<div class="hp-home">

    <!-- =====================================================
         EMERGENCY ALERT BAR
    ===================================================== -->
    <div class="hp-alertbar" role="note">
        <div class="hp-container">
            <svg class="hp-ic"><use href="#i-alert"/></svg>
            <span>In immediate danger? Don&rsquo;t wait for an online report &mdash; call the
                <a href="tel:09277071191">Lemery Police: 0927-707-1191</a>
                or see <a href="#emergency-contacts">all emergency contacts</a>.</span>
        </div>
    </div>

    <!-- =====================================================
         HERO
    ===================================================== -->
    <section class="hp-hero">
        <span class="hp-blob b1"></span>
        <span class="hp-blob b2"></span>
        <canvas id="hpNet" class="hp-net" aria-hidden="true"></canvas>

        <div class="hp-container">
            <div class="hp-hero-grid">

                <div class="hp-hero-content">

                    <span class="hp-badge hp-fade" style="--d:.05s">
                        <i><svg class="hp-ic"><use href="#i-shield"/></svg></i>
                        Municipality of Lemery, Batangas
                    </span>

                    <h1>
                        <span class="hp-line"><span>A safer community starts</span></span>
                        <span class="hp-line"><span>with <em>being heard.</em></span></span>
                    </h1>

                    <p class="hp-hero-desc hp-fade" style="--d:.55s">
                        The Lemery Incident Monitoring and Response Management System gives
                        residents an organized way to report incidents and monitor submitted
                        reports &mdash; and helps authorized personnel review information and
                        coordinate the right response.
                    </p>

                    <div class="hp-hero-actions hp-fade" style="--d:.7s">
                        <a href="<?= e($reportUrl) ?>" class="hp-btn hp-btn-light">
                            <?= e($reportText) ?>
                            <svg class="hp-ic hp-arrow"><use href="#i-arrow"/></svg>
                        </a>
                        <a href="#about" class="hp-btn hp-btn-ghost">Discover Our Purpose</a>
                    </div>

                    <p class="hp-hero-note hp-fade" style="--d:.85s">
                        <svg class="hp-ic"><use href="#i-alert"/></svg>
                        <span>This platform supports incident reporting and monitoring. It does not
                        replace emergency hotlines or direct emergency services. For urgent
                        situations, contact the appropriate authorities immediately.</span>
                    </p>
                </div>

                <aside class="hp-life hp-reveal" data-anim="right" style="--d:.2s" aria-label="How a report moves through the system">
                    <div class="hp-life-head">
                        <span class="hp-life-live"><i></i> REPORT JOURNEY</span>
                        <span class="hp-life-sample">Illustrative example</span>
                    </div>

                    <div class="hp-life-report">
                        <span class="ico"><svg class="hp-ic"><use href="#i-car"/></svg></span>
                        <div><b>Road accident report</b><small>Filed by a resident of Lemery</small></div>
                        <em class="hp-life-status" data-life-status>Pending</em>
                    </div>

                    <ol class="hp-life-steps">
                        <li data-status="Pending">
                            <span class="dot"><svg class="hp-ic"><use href="#i-check"/></svg></span>
                            <div><b>Report submitted</b><small>Details, location and photos are sent.</small></div>
                        </li>
                        <li data-status="Verified">
                            <span class="dot"><svg class="hp-ic"><use href="#i-check"/></svg></span>
                            <div><b>Reviewed &amp; verified</b><small>Authorized personnel check the report.</small></div>
                        </li>
                        <li data-status="Assigned">
                            <span class="dot"><svg class="hp-ic"><use href="#i-check"/></svg></span>
                            <div><b>Response team assigned</b><small>The right team is sent to respond.</small></div>
                        </li>
                        <li data-status="Resolved">
                            <span class="dot"><svg class="hp-ic"><use href="#i-check"/></svg></span>
                            <div><b>Resolved &amp; notified</b><small>You receive an update on your report.</small></div>
                        </li>
                    </ol>

                    <div class="hp-life-bar" aria-hidden="true"><span></span></div>

                    <div class="hp-life-legend" aria-hidden="true">
                        <span><i class="gold"></i>Reports coming in</span>
                        <span><i class="green"></i>Teams dispatched</span>
                    </div>
                </aside>

            </div>
        </div>
    </section>

<!-- =====================================================
         QUICK INFO (overlaps hero)
    ===================================================== -->
    <section class="hp-quick">
        <div class="hp-container">
            <div class="hp-quick-grid" data-stagger="110">
                <div class="hp-quick-card hp-reveal">
                    <div class="hp-quick-ico"><svg class="hp-ic"><use href="#i-users"/></svg></div>
                    <div><strong>For Lemery Residents</strong><span>Accessible incident reporting</span></div>
                </div>
                <div class="hp-quick-card hp-reveal">
                    <div class="hp-quick-ico"><svg class="hp-ic"><use href="#i-building"/></svg></div>
                    <div><strong>For Authorized LGU Personnel</strong><span>Organized report management</span></div>
                </div>
                <div class="hp-quick-card hp-reveal">
                    <div class="hp-quick-ico"><svg class="hp-ic"><use href="#i-shield"/></svg></div>
                    <div><strong>Community Safety</strong><span>Better information coordination</span></div>
                </div>
            </div>
        </div>
    </section>

<!-- =====================================================
         HOW IT WORKS
    ===================================================== -->
    <section class="hp-section hp-how" id="how-it-works">
        <div class="hp-container">
            <div class="hp-heading hp-reveal">
                <span class="hp-kicker">How It Works</span>
                <h2>From report to resolution, in four steps</h2>
                <p>A simple path that keeps residents informed and responders organized.</p>
            </div>

            <div class="hp-steps" data-stagger="150">
                <div class="hp-step hp-reveal">
                    <div class="hp-step-num"><svg class="hp-ic"><use href="#i-user-plus"/></svg></div>
                    <small>STEP 01</small>
                    <h3>Create your account</h3>
                    <p>Register as a Lemery resident to start submitting and monitoring reports.</p>
                </div>
                <div class="hp-step hp-reveal">
                    <div class="hp-step-num"><svg class="hp-ic"><use href="#i-send"/></svg></div>
                    <small>STEP 02</small>
                    <h3>Submit a report</h3>
                    <p>Add the details, pin the location on the map, and attach available evidence.</p>
                </div>
                <div class="hp-step hp-reveal">
                    <div class="hp-step-num"><svg class="hp-ic"><use href="#i-users"/></svg></div>
                    <small>STEP 03</small>
                    <h3>Review &amp; assignment</h3>
                    <p>Authorized personnel review the report and assign a response team.</p>
                </div>
                <div class="hp-step hp-reveal">
                    <div class="hp-step-num"><svg class="hp-ic"><use href="#i-bell"/></svg></div>
                    <small>STEP 04</small>
                    <h3>Track &amp; get notified</h3>
                    <p>Follow progress and receive notifications whenever your report is updated.</p>
                </div>
            </div>
        </div>
    </section>

<!-- =====================================================
         REPORTING SCOPE
    ===================================================== -->
    <section class="hp-section hp-scope">
        <div class="hp-container">
            <div class="hp-scope-panel hp-reveal" data-anim="scale">
                <span class="hp-kicker">Reporting Scope</span>
                <h2>What you can report through this website.</h2>

                <p>Residents can use this website to report specific incidents involving human actions,
                   mistakes, or negligence in the Municipality of Lemery. This includes road accidents such
                   as vehicle collisions and reckless-driving incidents; fire incidents suspected to result
                   from unsafe actions or human error; theft and robbery; and community disturbances such as
                   fights, public disorder, harassment, or vandalism. Reports may include the incident date
                   and time, exact location, incident category, a description of what happened, and available
                   photos or other supporting evidence. Authorized personnel can review the submitted details
                   and update the report as it is processed.</p>

                <div class="hp-tags" data-stagger="90">
                    <div class="hp-tag hp-reveal"><svg class="hp-ic"><use href="#i-car"/></svg>Road Accidents</div>
                    <div class="hp-tag hp-reveal"><svg class="hp-ic"><use href="#i-flame"/></svg>Fire Incidents</div>
                    <div class="hp-tag hp-reveal"><svg class="hp-ic"><use href="#i-lock"/></svg>Theft</div>
                    <div class="hp-tag hp-reveal"><svg class="hp-ic"><use href="#i-megaphone"/></svg>Community Disturbances</div>
                    <div class="hp-tag hp-reveal"><svg class="hp-ic"><use href="#i-clipboard"/></svg>Other Human-Related Incidents</div>
                </div>

                <div class="hp-note">
                    <svg class="hp-ic"><use href="#i-alert"/></svg>
                    <div><strong>Scope reminder:</strong> Natural disasters and disaster-related reporting are
                    outside the intended scope of this project. Medical emergencies should be handled through
                    the appropriate emergency services; do not wait for a website response.</div>
                </div>
            </div>
        </div>
    </section>

<!-- =====================================================
         FEATURES
    ===================================================== -->
    <section class="hp-section hp-features" id="features">
        <div class="hp-container">
            <div class="hp-heading hp-reveal">
                <span class="hp-kicker">Features</span>
                <h2>What the platform offers</h2>
                <p>Designed to support residents in submitting reports and authorized personnel in managing incident information.</p>
            </div>

            <div class="hp-feature-grid" data-stagger="90">
                <article class="hp-fcard hp-reveal">
                    <div class="hp-fcard-top"><div class="hp-fcard-ico"><svg class="hp-ic"><use href="#i-plus"/></svg></div><span class="hp-fcard-no">01</span></div>
                    <h3>Incident Reporting</h3>
                    <p>Residents can submit incident details, including category, date, time, location, description, and available supporting evidence.</p>
                </article>
                <article class="hp-fcard hp-reveal">
                    <div class="hp-fcard-top"><div class="hp-fcard-ico"><svg class="hp-ic"><use href="#i-pin"/></svg></div><span class="hp-fcard-no">02</span></div>
                    <h3>Map-Based Location</h3>
                    <p>Identify the incident location using the map and location details provided in the reporting form.</p>
                </article>
                <article class="hp-fcard hp-reveal">
                    <div class="hp-fcard-top"><div class="hp-fcard-ico"><svg class="hp-ic"><use href="#i-activity"/></svg></div><span class="hp-fcard-no">03</span></div>
                    <h3>Incident Tracking</h3>
                    <p>Residents can check the available status and progress updates of reports they have submitted.</p>
                </article>
                <article class="hp-fcard hp-reveal">
                    <div class="hp-fcard-top"><div class="hp-fcard-ico"><svg class="hp-ic"><use href="#i-bell"/></svg></div><span class="hp-fcard-no">04</span></div>
                    <h3>Notifications</h3>
                    <p>Receive system notifications when there are updates related to submitted incident reports.</p>
                </article>
                <article class="hp-fcard hp-reveal">
                    <div class="hp-fcard-top"><div class="hp-fcard-ico"><svg class="hp-ic"><use href="#i-users"/></svg></div><span class="hp-fcard-no">05</span></div>
                    <h3>Response Team Coordination</h3>
                    <p>Authorized administrators can assign available response teams and monitor assignment progress.</p>
                </article>
                <article class="hp-fcard hp-reveal">
                    <div class="hp-fcard-top"><div class="hp-fcard-ico"><svg class="hp-ic"><use href="#i-file"/></svg></div><span class="hp-fcard-no">06</span></div>
                    <h3>Incident Records</h3>
                    <p>Submitted incident information is organized for authorized personnel to review and manage.</p>
                </article>
            </div>
        </div>
    </section>

<!-- =====================================================
         ABOUT
    ===================================================== -->
    <section class="hp-section hp-about" id="about">
        <div class="hp-container">
            <div class="hp-split">

                <div class="hp-photo hp-reveal" data-anim="left">
                    <span class="hp-photo-deco"></span>
                    <div class="hp-photo-main">
                        <img src="assets/images/lemery-municipal-hall.jpg" alt="Municipal Hall of Lemery, Batangas" loading="lazy">
                        <div class="hp-photo-cap">
                            <strong>Municipality of Lemery</strong>
                            <span>Serving the community of Lemery, Batangas</span>
                        </div>
                    </div>
                    <div class="hp-photo-chip"><svg class="hp-ic"><use href="#i-shield"/></svg> Built for Lemery</div>
                </div>

                <div class="hp-about-content hp-reveal" data-anim="right" style="--d:.1s">
                    <span class="hp-kicker">About</span>
                    <h2>A platform built for <span class="hp-hl">Lemery.</span></h2>

                    <p>The Lemery Incident Monitoring and Response Management System is a web-based
                       platform designed to support residents and authorized Local Government Unit
                       (LGU) personnel in handling incident information.</p>
                    <p>Through one centralized platform, residents can submit reports and monitor
                       their progress, while authorized personnel can review reports, manage incident
                       records, and coordinate response team assignments.</p>

                    <div class="hp-points">
                        <div class="hp-point">
                            <div class="hp-point-ico"><svg class="hp-ic"><use href="#i-check"/></svg></div>
                            <div>
                                <h3>Our Purpose</h3>
                                <p>To make incident information more organized, accessible to authorized
                                   personnel, and easier to monitor from submission to resolution.</p>
                            </div>
                        </div>
                        <div class="hp-point">
                            <div class="hp-point-ico"><svg class="hp-ic"><use href="#i-target"/></svg></div>
                            <div>
                                <h3>Who Is It For?</h3>
                                <p>Residents of Lemery, Batangas, and authorized LGU personnel involved in
                                   incident monitoring and response coordination.</p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </section>

<!-- =====================================================
         MISSION & VISION
    ===================================================== -->
    <section class="hp-mission">
        <div class="hp-container">
            <div class="hp-heading hp-reveal">
                <span class="hp-kicker">About Us</span>
                <h2>Our mission and vision</h2>
                <p>Guided by the goal of supporting a more informed, organized, and responsive community.</p>
            </div>

            <div class="hp-mission-grid" data-stagger="140">
                <article class="hp-mcard hp-reveal">
                    <div class="hp-mcard-ico"><svg class="hp-ic"><use href="#i-target"/></svg></div>
                    <h3>Our Mission</h3>
                    <p>To provide residents of Lemery with an accessible platform for reporting
                       incidents and monitoring submitted reports, while helping authorized LGU
                       personnel organize information, review concerns, and coordinate appropriate
                       responses.</p>
                </article>
                <article class="hp-mcard hp-reveal">
                    <div class="hp-mcard-ico"><svg class="hp-ic"><use href="#i-compass"/></svg></div>
                    <h3>Our Vision</h3>
                    <p>To contribute to a safer and more informed Municipality of Lemery through
                       improved access to incident information, organized reporting, and coordinated
                       community response.</p>
                </article>
            </div>
        </div>
    </section>

<!-- =====================================================
         WHY WE BUILT THIS
    ===================================================== -->
    <section class="hp-section hp-why">
        <div class="hp-container">
            <div class="hp-split why">

                <div class="hp-reveal" data-anim="left">
                    <div class="hp-carousel" aria-roledescription="carousel" aria-label="Photos of Lemery">
                        <div class="hp-slide on">
                            <img src="assets/images/lemery-municipal-hall.jpg" alt="Municipal Hall of Lemery, Batangas">
                        </div>
                        <div class="hp-slide">
                            <img src="https://commons.wikimedia.org/wiki/Special:FilePath/Lemery_Town_Proper,_Batangas,_May_2026_(1).jpg" alt="Lemery town proper" loading="lazy">
                        </div>
                        <div class="hp-slide">
                            <img src="https://commons.wikimedia.org/wiki/Special:FilePath/Lemery_Beach_%26_Balayan_Bay,_Batangas,_May_2026_(1).jpg" alt="Lemery Beach and Balayan Bay" loading="lazy">
                        </div>

                        <div class="hp-carousel-shade"></div>
                        <div class="hp-dots"></div>
                        <div class="hp-carousel-cap">For a more organized and responsive community.</div>
                        <div class="hp-carousel-ctrl">
                            <button type="button" class="hp-cbtn" data-carousel="prev" aria-label="Previous photo"><svg class="hp-ic"><use href="#i-left"/></svg></button>
                            <button type="button" class="hp-cbtn" data-carousel="next" aria-label="Next photo"><svg class="hp-ic"><use href="#i-right"/></svg></button>
                        </div>
                    </div>
                </div>

                <div class="hp-why-content hp-reveal" data-anim="right" style="--d:.1s">
                    <span class="hp-kicker">Why We Built This</span>
                    <h2>Turning past experiences into better community response.</h2>

                    <p>Community incidents can create confusion when important details are incomplete,
                       reports are difficult to monitor, or communication between concerned residents and
                       responsible personnel is not well organized.</p>
                    <p>Experiences and challenges in handling community concerns remind us of the
                       importance of having a more structured way to document incidents, organize
                       information, and monitor the actions taken.</p>
                    <p>This platform was developed with the goal of helping reduce those difficulties by
                       providing a centralized system for incident reporting and monitoring in Lemery.</p>

                    <div class="hp-checks" data-stagger="100">
                        <div class="hp-check hp-reveal"><span class="tick"><svg class="hp-ic"><use href="#i-check"/></svg></span>Keep incident information organized in one platform.</div>
                        <div class="hp-check hp-reveal"><span class="tick"><svg class="hp-ic"><use href="#i-check"/></svg></span>Make submitted reports easier for residents to monitor.</div>
                        <div class="hp-check hp-reveal"><span class="tick"><svg class="hp-ic"><use href="#i-check"/></svg></span>Help authorized personnel review reports and coordinate assignments.</div>
                        <div class="hp-check hp-reveal"><span class="tick"><svg class="hp-ic"><use href="#i-check"/></svg></span>Encourage accurate reporting and better communication.</div>
                    </div>
                </div>

            </div>
        </div>
    </section>

<!-- =====================================================
         EMERGENCY CONTACTS
    ===================================================== -->
    <section class="hp-section hp-contacts" id="emergency-contacts">
        <div class="hp-container">
            <div class="hp-heading hp-reveal">
                <span class="hp-kicker">Contact</span>
                <h2>Emergency contacts in Lemery</h2>
                <p>Contact the appropriate office directly when immediate assistance is needed.</p>
            </div>

            <div class="hp-tools hp-reveal">
                <div class="hp-chips" role="group" aria-label="Filter contacts">
                    <button type="button" class="hp-chip on" data-filter="all" aria-pressed="true">All</button>
                    <button type="button" class="hp-chip" data-filter="emergency" aria-pressed="false">Emergency</button>
                    <button type="button" class="hp-chip" data-filter="municipal" aria-pressed="false">Municipal Offices</button>
                    <button type="button" class="hp-chip" data-filter="utility" aria-pressed="false">Utilities</button>
                </div>
                <label class="hp-search">
                    <svg class="hp-ic"><use href="#i-search"/></svg>
                    <input type="search" id="hpContactSearch" placeholder="Search an office or number…" aria-label="Search contacts" autocomplete="off">
                </label>
            </div>

            <div class="hp-hotline-grid" data-stagger="60">
                <?php foreach ($contacts as [$name, $type, $number, $cat]): ?>
                    <div class="hp-hotline hp-reveal" data-cat="<?= e($cat) ?>">
                        <div class="hp-hotline-info">
                            <div class="hp-hotline-name"><?= e($name) ?></div>
                            <span class="hp-hotline-type"><?= e($type) ?></span>
                        </div>
                        <a class="hp-call" href="tel:<?= e(preg_replace('/\D+/', '', $number)) ?>">
                            <svg class="hp-ic"><use href="#i-phone"/></svg><?= e($number) ?>
                        </a>
                        <button type="button" class="hp-copy" data-copy="<?= e($number) ?>" aria-label="Copy <?= e($name) ?> number" title="Copy number">
                            <svg class="hp-ic"><use href="#i-copy"/></svg>
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="hp-empty">No contacts match your search. Try a different name or category.</p>

            <div class="hp-band hp-reveal">
                <div>
                    <span class="hp-band-eyebrow">NEED DIRECT ASSISTANCE?</span>
                    <h3>Reach the right people.</h3>
                    <p>For immediate police assistance, contact the Lemery Police Station directly. For
                       questions about this website, an official support email will be added once it has
                       been created.</p>
                </div>
                <div class="hp-band-cards">
                    <a class="hp-band-card" href="tel:09277071191">
                        <span class="hp-band-ico"><svg class="hp-ic"><use href="#i-phone"/></svg></span>
                        <span class="lbl">LEMERY POLICE STATION</span>
                        <strong>0927-707-1191</strong>
                        <small>Call for police assistance</small>
                    </a>
                    <div class="hp-band-card">
                        <span class="hp-band-ico"><svg class="hp-ic"><use href="#i-mail"/></svg></span>
                        <span class="lbl">WEBSITE INQUIRIES</span>
                        <strong>Email address coming soon</strong>
                        <small>Official platform support contact</small>
                    </div>
                </div>
            </div>
        </div>
    </section>

<!-- =====================================================
         FOLLOW-UP GUIDANCE
    ===================================================== -->
    <section class="hp-section hp-follow">
        <div class="hp-container">
            <div class="hp-heading hp-reveal">
                <span class="hp-kicker">Follow-Up</span>
                <h2>What to do if your report has not been updated</h2>
                <p>Online reports may take time to review. If you need an update, use these practical
                   steps to follow up through the appropriate channels.</p>
            </div>

            <div class="hp-follow-grid" data-stagger="110">
                <div class="hp-fu hp-reveal">
                    <span class="hp-fu-no">01</span>
                    <h3>Check Your Report Status</h3>
                    <p>Log in to your resident account and visit the tracking page to check whether the report has been reviewed or updated.</p>
                </div>
                <div class="hp-fu hp-reveal">
                    <span class="hp-fu-no">02</span>
                    <h3>Keep Your Report Details</h3>
                    <p>Keep your report code and submission details. These can help identify your report when following up with the appropriate office.</p>
                </div>
                <div class="hp-fu hp-reveal">
                    <span class="hp-fu-no">03</span>
                    <h3>Contact the Appropriate Office</h3>
                    <p>Use the listed municipal or emergency contact numbers when you need clarification or when the situation requires direct assistance.</p>
                </div>
                <div class="hp-fu hp-reveal">
                    <span class="hp-fu-no">04</span>
                    <h3>Visit the Municipal Office</h3>
                    <p>If online follow-up is unsuccessful, consider visiting the appropriate municipal office during its official operating hours.</p>
                </div>
            </div>

            <div class="hp-urgent hp-reveal">
                <svg class="hp-ic"><use href="#i-alert"/></svg>
                <div><strong>For urgent or life-threatening situations:</strong> Do not wait for an
                administrator to respond to your online report. Contact the appropriate emergency service
                immediately. If the incident is ongoing or there is immediate danger, seek assistance from
                the responsible authorities directly.</div>
            </div>
        </div>
    </section>

<!-- =====================================================
         FINAL CALL TO ACTION
    ===================================================== -->
    <section class="hp-cta">
        <span class="ring r1"></span>
        <span class="ring r2"></span>

        <div class="hp-container hp-reveal" data-anim="scale">
            <span class="hp-kicker">Get Involved</span>
            <h2>Be informed. Report responsibly. Help build a safer Lemery.</h2>

            <?php if ($isResident): ?>
                <p>Submit a new incident report or check the latest updates on the reports you have already submitted.</p>
                <div class="hp-cta-actions">
                    <a href="resident/report_incident.php" class="hp-btn hp-btn-light">Report an Incident <svg class="hp-ic hp-arrow"><use href="#i-arrow"/></svg></a>
                    <a href="resident/dashboard.php" class="hp-btn hp-btn-ghost">Go to My Dashboard</a>
                </div>
            <?php else: ?>
                <p>Become part of a more organized community reporting process. Create your resident
                   account to submit incident reports, monitor available updates, and stay informed about
                   the reports you have submitted.</p>
                <div class="hp-cta-actions">
                    <a href="register.php" class="hp-btn hp-btn-light">Create Your Resident Account <svg class="hp-ic hp-arrow"><use href="#i-arrow"/></svg></a>
                    <a href="login.php" class="hp-btn hp-btn-ghost"><svg class="hp-ic"><use href="#i-login"/></svg> Log In</a>
                </div>
            <?php endif; ?>
        </div>
    </section>



</div>

<button type="button" class="hp-top" aria-label="Back to top"><svg class="hp-ic"><use href="#i-up"/></svg></button>
<div class="hp-toast" role="status" aria-live="polite"></div>

<script src="/assets/js/home-network.js"></script>
<script src="/assets/js/home.js"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
