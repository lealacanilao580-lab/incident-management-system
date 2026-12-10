<?php
/* Editable hotline list. Rows with an empty "number" are hidden automatically.
   Fill in the official Lemery numbers before going live. */
$footerHotlines = [
    ['label' => 'National Emergency Hotline', 'number' => '911'],
    ['label' => 'Lemery MDRRMO',              'number' => ''],
    ['label' => 'Lemery Police Station',      'number' => ''],
    ['label' => 'Lemery Fire Station',        'number' => ''],
];
?>
<?php if (empty($isAdmin)): ?>

    </main>

    <footer class="site-footer">
        <div class="container footer-container">

            <div class="footer-main">

                <!-- BRAND -->
                <div class="footer-brand">
                    <div class="footer-brand-name">
                        <img
                            src="/incident_management/assets/images/lemery-seal.png"
                            alt="Official seal of the Municipality of Lemery"
                            class="footer-logo"
                        >
                        <div class="footer-brand-title">
                            <h3>Municipality of Lemery</h3>
                            <span>INCIDENT MONITORING SYSTEM</span>
                        </div>
                    </div>

                    <p class="footer-description">
                        A community-based platform for reporting and monitoring
                        incidents in Lemery, Batangas. Residents can submit
                        incident information, while authorized personnel can
                        review reports and coordinate appropriate action.
                    </p>

                    <a class="footer-report-btn" href="/incident_management/login.php">
                        Log In to Report an Incident
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                </div>

                <!-- QUICK LINKS -->
                <nav class="footer-links" aria-label="Footer quick links">
                    <h4>Quick Links</h4>
                    <a href="/incident_management/index.php">Home</a>
                    <a href="/incident_management/index.php#about">About</a>
                    <a href="/incident_management/index.php#emergency-contacts">Contact</a>
                    <a href="/incident_management/login.php">Log In</a>
                    <a href="/incident_management/register.php">Create Account</a>
                </nav>

                <!-- EMERGENCY HOTLINES -->
                <div class="footer-reminder">
                    <h4>Emergency Hotlines</h4>

                    <ul class="footer-hotlines">
                        <?php foreach ($footerHotlines as $h): ?>
                            <?php if (trim($h['number']) === '') continue; ?>
                            <li>
                                <span><?= htmlspecialchars($h['label']) ?></span>
                                <a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/', '', $h['number'])) ?>">
                                    <?= htmlspecialchars($h['number']) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="footer-emergency-note">
                        <span class="footer-note-title">For urgent situations</span>
                        This website is not an emergency dispatch service and does
                        not guarantee an immediate response. For life-threatening
                        situations or immediate danger, contact emergency
                        authorities directly. Do not wait for an online report
                        to be reviewed.
                    </div>
                </div>

            </div>

            <div class="footer-bottom">
                <p>&copy; <?= date('Y') ?> Municipality of Lemery. All Rights Reserved.</p>
                <span>Lemery Incident Monitoring and Response Management System</span>
            </div>

        </div>
    </footer>

    <style>
        /* =========================================
           LEMERY FOOTER (natural height, no forced full-screen)
        ========================================= */

        .site-footer {
            position: relative;
            isolation: isolate;
            display: block;
            width: 100%;
            box-sizing: border-box;
            min-height: 0 !important;
            padding: 56px 0 22px !important;
            overflow: hidden;
            color: #FFFFFF;
            background: linear-gradient(120deg, #103B25 0%, #174B2D 55%, #21613B 100%);
        }

        .site-footer *,
        .site-footer *::before,
        .site-footer *::after { box-sizing: border-box; }

        .site-footer::before {
            content: "";
            position: absolute;
            z-index: -1;
            top: -145px;
            right: -90px;
            width: 310px;
            height: 310px;
            border: 1px solid rgba(255,255,255,.08);
            border-radius: 50%;
            pointer-events: none;
        }

        .site-footer .footer-container {
            width: min(1240px, calc(100% - 64px));
            margin: 0 auto;
            display: block;
        }

        .site-footer .footer-main {
            display: grid;
            grid-template-columns: minmax(0, 1.3fr) minmax(140px, .6fr) minmax(0, 1.2fr);
            align-items: start;
            column-gap: clamp(32px, 5vw, 72px);
            row-gap: 32px;
            padding: 0 0 36px;
        }

        .footer-brand,
        .footer-links,
        .footer-reminder { min-width: 0; }

        /* Brand */
        .footer-brand-name {
            display: flex;
            align-items: center;
            gap: 16px;
            margin: 0 0 18px;
        }

        .footer-logo {
            display: block;
            width: 72px;
            height: 72px;
            flex: 0 0 72px;
            object-fit: contain;
            border-radius: 50%;
            background: #FFFFFF;
            border: 1px solid rgba(255,255,255,.45);
        }

        .footer-brand-title h3 {
            margin: 0 0 6px;
            color: #FFFFFF;
            font-size: clamp(17px, 1.4vw, 20px);
            line-height: 1.25;
            font-weight: 800;
        }

        .footer-brand-title span {
            display: block;
            color: #D4E2D6;
            font-size: 10px;
            line-height: 1.5;
            font-weight: 700;
            letter-spacing: 1.25px;
        }

        .site-footer .footer-description {
            max-width: 440px;
            margin: 0 0 22px;
            color: #E2ECE4;
            font-size: 13px;
            line-height: 1.8;
        }

        .footer-report-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 20px;
            border-radius: 12px;
            background: #FBF8ED;
            color: #103B25;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            box-shadow: 0 8px 20px rgba(0,0,0,.18);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .footer-report-btn:hover {
            color: #103B25;
            transform: translateY(-2px);
            box-shadow: 0 12px 26px rgba(0,0,0,.24);
        }

        .footer-report-btn:focus-visible,
        .footer-links a:focus-visible,
        .footer-hotlines a:focus-visible {
            outline: 2px solid #F5DE83;
            outline-offset: 3px;
        }

        /* Headings */
        .footer-links h4,
        .footer-reminder h4 {
            margin: 4px 0 18px;
            padding-bottom: 10px;
            border-bottom: 1px solid rgba(255,255,255,.16);
            color: #F5DE83;
            font-size: 12px;
            line-height: 1.4;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        /* Quick links */
        .footer-links {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            gap: 4px;
        }

        .footer-links a {
            display: block;
            padding: 7px 0;
            color: rgba(255,255,255,.88);
            font-size: 13px;
            line-height: 1.4;
            text-decoration: none;
            transition: color .2s ease, transform .2s ease;
        }

        .footer-links a:hover {
            color: #F5DE83;
            transform: translateX(4px);
        }

        /* Hotlines */
        .footer-hotlines {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .footer-hotlines li {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 9px 0;
            border-bottom: 1px dashed rgba(255,255,255,.16);
            font-size: 13px;
            line-height: 1.4;
            color: rgba(255,255,255,.9);
        }

        .footer-hotlines a {
            flex: 0 0 auto;
            color: #F5DE83;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: .4px;
            text-decoration: none;
        }

        .footer-hotlines a:hover { text-decoration: underline; }

        .footer-emergency-note {
            margin-top: 16px;
            padding: 12px 14px;
            border-left: 3px solid #F5DE83;
            border-radius: 0 9px 9px 0;
            color: #FFF4D0;
            background: rgba(255,255,255,.09);
            font-size: 12px;
            line-height: 1.7;
        }

        .footer-note-title {
            display: block;
            margin-bottom: 4px;
            color: #F5DE83;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .8px;
            text-transform: uppercase;
        }

        /* Copyright row */
        .footer-bottom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px 24px;
            padding-top: 16px;
            border-top: 1px solid rgba(255,255,255,.19);
        }

        .footer-bottom p,
        .footer-bottom span {
            margin: 0;
            color: rgba(255,255,255,.78);
            font-size: 11px;
            line-height: 1.6;
        }

        .footer-bottom span { text-align: right; }

        /* Tablet */
        @media (max-width: 991px) {
            .site-footer .footer-main {
                grid-template-columns: 1fr 1fr;
            }
            .footer-brand { grid-column: 1 / -1; }
        }

        /* Mobile */
        @media (max-width: 767px) {
            .site-footer { padding: 40px 0 20px !important; }

            .site-footer .footer-container { width: min(100% - 32px, 620px); }

            .site-footer .footer-main {
                grid-template-columns: 1fr;
                gap: 28px;
                padding-bottom: 28px;
            }

            .footer-logo { width: 60px; height: 60px; flex-basis: 60px; }

            .footer-report-btn { width: 100%; justify-content: center; }

            .footer-bottom {
                flex-direction: column;
                align-items: flex-start;
            }

            .footer-bottom span { text-align: left; }
        }
    </style>

<?php else: ?>

    </main>
    </div>

<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($isResident) && isset($liveLastNotificationId)): ?>
<script>
window.LEMERY_LIVE = <?= json_encode([
    'endpoint'            => '/incident_management/resident/live_updates.php',
    'trackUrl'            => '/incident_management/resident/track_incident.php',
    'notificationsUrl'    => '/incident_management/resident/notifications.php',
    'lastNotificationId'  => (int)$liveLastNotificationId,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="/incident_management/assets/js/live-status.js" defer></script>
<?php endif; ?>
<?php if (!empty($isAdmin) && isset($liveLastIncidentId) && ($_GET['modal'] ?? '') !== '1'): ?>
<script>
window.LEMERY_ADMIN_LIVE = <?= json_encode([
    'endpoint'       => '/incident_management/admin/live_updates.php',
    'detailsUrl'     => '/incident_management/admin/incident_details.php',
    'lastIncidentId' => (int)$liveLastIncidentId,
    'pending'        => (int)$liveAdminPending,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="/incident_management/assets/js/admin-live.js" defer></script>
<?php endif; ?>
<?php if (empty($isAdmin)): ?>
<!-- Day / night switch (button is printed by includes/header.php) -->
<script src="/incident_management/assets/js/home-theme.js"></script>
<?php endif; ?>
<script src="/incident_management/assets/js/main.js"></script>

</body>
</html>
