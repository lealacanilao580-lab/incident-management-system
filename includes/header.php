<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/notification_functions.php';

$pageTitle = $pageTitle ?? 'Incident Monitoring System';
$currentPage = basename($_SERVER['PHP_SELF']);

$isLoggedIn = is_logged_in();

$userRole = $_SESSION['user']['role'] ?? '';

$isAdmin = $isLoggedIn && $userRole === 'admin';

$isResident = $isLoggedIn && $userRole === 'resident';

$unreadNotifications = 0;
$liveLastNotificationId = 0;

if ($isResident && isset($pdo)) {
    $unreadNotifications = getUnreadNotificationCount(
        $pdo,
        (int)$_SESSION['user']['id']
    );

    // Latest notification id, used as the starting point for live updates.
    $lastIdStmt = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM notifications WHERE user_id = ?');
    $lastIdStmt->execute([(int)$_SESSION['user']['id']]);
    $liveLastNotificationId = (int)$lastIdStmt->fetchColumn();
}

// Admin: latest incident id (starting point for live new-report alerts)
// and the number of reports still waiting for verification.
$liveLastIncidentId = 0;
$liveAdminPending = 0;

if ($isAdmin && isset($pdo)) {
    try {
        $adminLive = $pdo->query(
            "SELECT COALESCE(MAX(id), 0) AS last_id,
                    COALESCE(SUM(status = 'Pending'), 0) AS pending
             FROM incidents"
        )->fetch(PDO::FETCH_ASSOC);
        $liveLastIncidentId = (int)($adminLive['last_id'] ?? 0);
        $liveAdminPending = (int)($adminLive['pending'] ?? 0);
    } catch (Throwable $e) {
        error_log('Admin live counters failed: ' . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="en" class="<?= $isAdmin ? '' : ($currentPage === 'index.php' ? 'hp-page-home' : 'hp-page-inner') ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | Lemery Incident Portal</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="/assets/css/style.css">

    <?php if (!$isAdmin): ?>
    <!-- Shared navbar: identical on Home, About and the resident portal -->
    <link rel="stylesheet" href="/assets/css/site-nav.css">
    <link rel="stylesheet" href="/assets/css/theme-toggle.css">
    <link rel="stylesheet" href="/assets/css/portal-dark.css">
    <?php endif; ?>

    <?php if (!$isAdmin): ?>
    <meta name="theme-color" content="#FFFFFF">
    <!-- Apply the saved day/night choice before first paint (prevents a flash of the wrong theme) -->
    <script>
        (function () {
            try {
                var t = localStorage.getItem('hp-theme');
                if (t !== 'dark' && t !== 'light') {
                    t = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                }
                document.documentElement.setAttribute('data-hp-theme', t);
            } catch (e) {}
            // inside a popup (iframe) the parent page already supplies the dark look
            try { if (window.self !== window.top) document.documentElement.classList.add('hp-embedded'); }
            catch (e) { document.documentElement.classList.add('hp-embedded'); }
        })();
    </script>
    <?php endif; ?>


<style>
/* ADMIN PAGE RESET */
body.admin-layout {
    margin: 0 !important;
    padding: 0 !important;
    min-height: 100vh;
    background: #F8FAF7 !important;
    color: #252B27;
    font-family: 'DM Sans', Arial, sans-serif;
}

/* TOP HEADER */
.admin-topbar {
    position: sticky;
    top: 0;
    z-index: 1050;
    width: 100%;
    min-height: 82px;
    padding: 10px 30px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    background: #fff;
    border-bottom: 1px solid #E2E9E1;
    box-shadow: 0 3px 15px rgba(36,92,53,.06);
}

.admin-brand {
    display: flex;
    align-items: center;
    gap: 13px;
    text-decoration: none;
}

.admin-brand-logo {
    display: block;
    width: 58px;
    height: 58px;
    object-fit: contain;
}

.admin-brand-text {
    display: flex;
    flex-direction: column;
}

.admin-brand-text strong {
    color: #245C35;
    font-size: 14px;
    font-weight: 800;
}

.admin-brand-text small {
    margin-top: 4px;
    color: #737D75;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 1px;
}

.admin-topbar-right {
    display: flex;
    align-items: center;
    gap: 20px;
}

.admin-account {
    display: flex;
    align-items: center;
    gap: 10px;
}

.admin-account-icon {
    width: 39px;
    height: 39px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #EAF2E8;
    color: #245C35;
    font-weight: 800;
}

.admin-account strong,
.admin-account small {
    display: block;
}

.admin-account strong {
    color: #252B27;
    font-size: 12px;
}

.admin-account small {
    color: #737D75;
    font-size: 10px;
}

.admin-logout {
    padding: 9px 16px;
    border: 1px solid #347A45;
    border-radius: 8px;
    color: #347A45;
    background: #fff;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
}

.admin-logout:hover {
    color: #fff;
    background: #347A45;
}

/* SIDEBAR LAYOUT */
.admin-shell {
    display: grid !important;
    grid-template-columns: 255px minmax(0, 1fr) !important;
    min-height: calc(100vh - 82px);
}

/* LEFT SIDEBAR */
.admin-sidebar {
    position: sticky;
    top: 82px;
    height: calc(100vh - 82px);
    display: flex;
    flex-direction: column;
    overflow-y: auto;
    background: #245C35;
    color: #fff;
    padding: 25px 15px 18px;
}

.sidebar-heading {
    padding: 0 13px;
    margin: 5px 0 12px;
    color: #BFD3C1;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.admin-sidebar-nav {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.admin-sidebar-link {
    min-height: 46px;
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 11px 13px;
    border-radius: 9px;
    color: #E8F0E9 !important;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none !important;
    transition: .2s ease;
}

.admin-sidebar-link:hover {
    color: #fff !important;
    background: rgba(255,255,255,.12);
}

.admin-sidebar-link.active {
    color: #263B2B !important;
    background: #E8C94A;
    font-weight: 800;
}

.sidebar-icon {
    width: 23px;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
}

.sidebar-divider {
    height: 1px;
    margin: 15px 8px;
    background: rgba(255,255,255,.18);
}

.sidebar-bottom {
    margin-top: auto;
    padding: 22px 10px 5px;
}

.sidebar-system-label {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 12px;
    border: 1px solid rgba(255,255,255,.17);
    border-radius: 9px;
    color: #D5E4D7;
    font-size: 10px;
}

.system-status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #E8C94A;
}

/* MAIN CONTENT */
.admin-main {
    display: block;
    min-width: 0;
    width: 100%;
    padding: 30px;
    background: #F8FAF7;
}

.admin-main > .container,
.admin-main > .container-fluid {
    max-width: 100%;
}

/* RESPONSIVE */
@media (max-width: 991px) {
    .admin-shell {
        grid-template-columns: 1fr !important;
    }

    .admin-sidebar {
        position: sticky;
        top: 82px;
        z-index: 1040;
        width: 100%;
        height: auto;
        padding: 12px 15px;
        overflow-x: auto;
        overflow-y: hidden;
    }

    .admin-sidebar .sidebar-heading,
    .admin-sidebar .sidebar-divider,
    .admin-sidebar .sidebar-bottom {
        display: none;
    }

    .admin-sidebar-nav {
        flex-direction: row;
        width: max-content;
    }

    .admin-sidebar-link {
        white-space: nowrap;
        min-height: 40px;
    }

    .admin-main {
        padding: 24px 18px;
    }
}

@media (max-width: 576px) {
    .admin-topbar {
        min-height: 72px;
        padding: 9px 13px;
    }

    .admin-brand-logo {
        width: 43px;
        height: 43px;
    }

    .admin-brand-text strong {
        font-size: 10px;
    }

    .admin-brand-text small {
        font-size: 7px;
    }

    .admin-topbar-right {
        gap: 8px;
    }

    .admin-account strong {
        max-width: 85px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: 10px;
    }

    .admin-logout {
        padding: 8px 10px;
        font-size: 10px;
    }

    .admin-sidebar {
        top: 72px;
    }

    .admin-main {
        padding: 18px 12px;
    }
}


</style>


    <style>
        .notification-nav-link {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .notification-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 19px;
            height: 19px;
            padding: 0 5px;
            border-radius: 50px;
            background: #dc3545;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
        }

        .notification-count:empty {
            display: none;
        }

        .admin-pending-badge {
            margin-left: auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 20px;
            height: 20px;
            padding: 0 6px;
            border-radius: 50px;
            background: #dc3545;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
        }

        .admin-pending-badge:empty {
            display: none;
        }

        /* Keep the public-site footer on Home, but hide it throughout the
           authenticated resident portal. */
        body.resident-portal-layout .site-footer {
            display: none !important;
        }
    </style>
</head>

<body class="<?= $isAdmin ? 'admin-layout' : (($isResident && $currentPage !== 'index.php') ? 'resident-portal-layout' : '') ?>">

<?php if ($isAdmin): ?>

    <!-- ADMIN TOP HEADER -->
    <header class="admin-topbar">

        <a href="/admin/dashboard.php" class="admin-brand">

            <img
                src="/assets/images/lemery-seal.png"
                alt="Municipal Seal"
                class="admin-brand-logo"
            >

            <span class="admin-brand-text">
                <strong>MUNICIPALITY OF LEMERY</strong>
                <small>INCIDENT MONITORING SYSTEM</small>
            </span>

        </a>

        <div class="admin-topbar-right">

            <div class="admin-account">
                <span class="admin-account-icon">A</span>

                <span>
                    <strong><?= e($_SESSION['user']['full_name'] ?? 'Administrator') ?></strong>
                    <small>Administrator</small>
                </span>
            </div>

            <a href="/logout.php" class="admin-logout">
                Log Out
            </a>

        </div>

    </header>

    <!-- ADMIN SIDEBAR AND CONTENT -->
    <div class="admin-shell">

        <aside class="admin-sidebar">

            <div class="sidebar-heading">
                <span>ADMINISTRATION</span>
            </div>

            
<nav class="admin-sidebar-nav">

    <!-- ADMINISTRATION -->

    <a
        href="/admin/dashboard.php"
        class="admin-sidebar-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>"
    >
        <span class="sidebar-icon">▦</span>
        <span>Dashboard</span>
    </a>

    <a
        href="/admin/incidents.php"
        class="admin-sidebar-link <?= in_array($currentPage, ['incidents.php', 'incident_details.php']) ? 'active' : '' ?>"
    >
        <span class="sidebar-icon">▤</span>
        <span>Incident Reports</span>
        <span class="admin-pending-badge" id="adminPendingBadge" title="Reports waiting for verification"><?= $liveAdminPending > 99 ? '99+' : ($liveAdminPending > 0 ? $liveAdminPending : '') ?></span>
    </a>

    <a
        href="/admin/incident_map.php"
        class="admin-sidebar-link <?= $currentPage === 'incident_map.php' ? 'active' : '' ?>"
    >
        <span class="sidebar-icon">⌖</span>
        <span>Incident Map</span>
    </a>

    <a
        href="/admin/incident_statistics.php"
        class="admin-sidebar-link <?= $currentPage === 'incident_statistics.php' ? 'active' : '' ?>"
    >
        <span class="sidebar-icon">▥</span>
        <span>Incident Statistics</span>
    </a>


    <!-- RESPONSE MANAGEMENT -->

    <div class="sidebar-divider"></div>

    <div class="sidebar-heading">
        <span>RESPONSE MANAGEMENT</span>
    </div>

    <a
        href="/admin/response_teams.php"
        class="admin-sidebar-link <?= $currentPage === 'response_teams.php' ? 'active' : '' ?>"
    >
        <span class="sidebar-icon">♧</span>
        <span>Response Teams</span>
    </a>

    <a
        href="/admin/team_accounts.php"
        class="admin-sidebar-link <?= $currentPage === 'team_accounts.php' ? 'active' : '' ?>"
    >
        <span class="sidebar-icon">♙</span>
        <span>Team Accounts</span>
    </a>

    <a
        href="/admin/response_history.php"
        class="admin-sidebar-link <?= $currentPage === 'response_history.php' ? 'active' : '' ?>"
    >
        <span class="sidebar-icon">◷</span>
        <span>Response History</span>
    </a>


    <!-- SYSTEM MONITORING -->

    <div class="sidebar-divider"></div>

    <div class="sidebar-heading">
        <span>SYSTEM MONITORING</span>
    </div>

    <a
        href="/admin/activity_logs.php"
        class="admin-sidebar-link <?= $currentPage === 'activity_logs.php' ? 'active' : '' ?>"
    >
        <span class="sidebar-icon">◷</span>
        <span>System Activity Logs</span>
    </a>


    <!-- ACCOUNT MANAGEMENT -->

    <div class="sidebar-divider"></div>

    <div class="sidebar-heading">
        <span>ACCOUNT MANAGEMENT</span>
    </div>

    <a
        href="/admin/users.php"
        class="admin-sidebar-link <?= $currentPage === 'users.php' ? 'active' : '' ?>"
    >
        <span class="sidebar-icon">♙</span>
        <span>User Management</span>
    </a>

</nav>

            <div class="sidebar-bottom">
                <div class="sidebar-system-label">
                    <span class="system-status-dot"></span>
                    System Administration
                </div>
            </div>

        </aside>

        <main class="admin-main">

<?php else: ?>

    <!-- RESIDENT AND PUBLIC NAVIGATION -->
    <nav class="navbar navbar-expand-lg site-nav sticky-top">

        <div class="container">

            <a class="navbar-brand brand-lockup"
               href="/index.php">

                <img
                    src="/assets/images/lemery-seal.png"
                    alt="Municipal Seal of Lemery, Batangas"
                    class="municipal-logo"
                >

                <span class="brand-text">
                    <strong>MUNICIPALITY OF LEMERY</strong>
                    <small>INCIDENT MONITORING SYSTEM</small>
                </span>

            </a>

            <?php if (!$isAdmin): ?>
            <!-- Day / night mode switch (every page) -->
            <button type="button" class="hp-theme-toggle" id="hpThemeToggle" role="switch"
                    aria-checked="false" aria-label="Switch to night mode" title="Switch to night mode">
                <span class="hp-tt-track" aria-hidden="true">
                    <span class="hp-tt-stars"><i></i><i></i><i></i></span>
                    <span class="hp-tt-cloud"></span>
                    <span class="hp-tt-knob"></span>
                </span>
            </button>
            <?php endif; ?>

            <button
                class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNav"
                aria-label="Toggle navigation"
            >
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNav">

                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">

                    <li class="nav-item">
                        <a
                            class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>"
                            href="/index.php"
                        >
                            Home
                        </a>
                    </li>

                  
<li class="nav-item">
    <a
        class="nav-link"
        href="/#about"
    >
        About
    </a>
</li>

                    <?php if ($isResident): ?>

                        <li class="nav-item">
                            <a
                                class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>"
                                href="/resident/dashboard.php"
                            >
                                My Dashboard
                            </a>
                        </li>

                        <li class="nav-item">
                            <a
                                class="nav-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>"
                                href="/resident/profile.php"
                            >
                                My Profile
                            </a>
                        </li>

                        <li class="nav-item">
                            <a
                                class="nav-link notification-nav-link <?= $currentPage === 'notifications.php' ? 'active' : '' ?>"
                                href="/resident/notifications.php"
                            >
                                <span aria-hidden="true"></span>
                                Notifications

                                <span class="notification-count" id="notificationBadge"><?= $unreadNotifications > 99 ? '99+' : ($unreadNotifications > 0 ? $unreadNotifications : '') ?></span>

                            </a>
                        </li>

                        <li class="nav-item">
                            <a
                                class="btn btn-green-outline ms-lg-2"
                                href="/logout.php"
                            >
                                Log Out
                            </a>
                        </li>

                    <?php elseif ($isLoggedIn && $userRole === 'response_team'): ?>

                        <li class="nav-item">
                            <a
                                class="nav-link"
                                href="/response_team/dashboard.php"
                            >
                                My Dashboard
                            </a>
                        </li>

                        <li class="nav-item">
                            <a
                                class="nav-link"
                                href="/response_team/change_password.php"
                            >
                                Change Password
                            </a>
                        </li>

                        <li class="nav-item">
                            <a
                                class="btn btn-green-outline ms-lg-2"
                                href="/logout.php"
                            >
                                Log Out
                            </a>
                        </li>

                    <?php elseif (!$isLoggedIn): ?>

                        <li class="nav-item">
                            <a
                                class="nav-link"
                                href="/login.php"
                            >
                                Log In
                            </a>
                        </li>

                        <li class="nav-item">
                            <a
                                class="btn btn-green ms-lg-2"
                                href="/register.php"
                            >
                                Create Account
                            </a>
                        </li>

                    <?php else: ?>

                        <li class="nav-item">
                            <a
                                class="btn btn-green-outline ms-lg-2"
                                href="/logout.php"
                            >
                                Log Out
                            </a>
                        </li>

                    <?php endif; ?>

                </ul>

            </div>

        </div>

    </nav>

    <main>

<?php endif; ?>
