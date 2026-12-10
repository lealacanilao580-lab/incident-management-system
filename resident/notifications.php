<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/notification_functions.php';
require_once __DIR__ . '/../includes/telegram_functions.php';
require_once __DIR__ . '/../includes/resident_ui.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'resident') {
    http_response_code(403);
    exit('Access denied.');
}

$userId = (int) $_SESSION['user']['id'];
$pageTitle = "Notifications";
$errors = [];

// "All" or "Unread" tab (kept when marking items as read)
$filter = (($_GET['filter'] ?? '') === 'unread') ? 'unread' : 'all';
$filterQuery = $filter === 'unread' ? '?filter=unread' : '';

// OPEN A NOTIFICATION: mark it as read, then go to the report it is about.
if (isset($_GET['open'])) {
    $openId = (int) $_GET['open'];

    $openStmt = $pdo->prepare("
        SELECT id, incident_id
        FROM notifications
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");
    $openStmt->execute([$openId, $userId]);
    $opened = $openStmt->fetch(PDO::FETCH_ASSOC);

    if ($opened) {
        markNotificationAsRead($pdo, (int) $opened['id'], $userId);

        if (!empty($opened['incident_id'])) {
            header('Location: track_incident.php?id=' . (int) $opened['incident_id']);
            exit;
        }
    }

    header('Location: notifications.php' . $filterQuery);
    exit;
}

// MARK ALL NOTIFICATIONS AS READ
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'mark_all'
) {
    if (verify_csrf()) {
        markAllNotificationsAsRead($pdo, $userId);
        header('Location: notifications.php?updated=all');
        exit;
    } else {
        $errors[] = "Your session expired. Please refresh the page and try again.";
    }
}

// MARK ONE NOTIFICATION AS READ
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'mark_read'
) {
    if (verify_csrf()) {
        $notificationId = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);

        if ($notificationId) {
            markNotificationAsRead($pdo, (int) $notificationId, $userId);
        }

        header('Location: notifications.php' . $filterQuery);
        exit;
    } else {
        $errors[] = "Your session expired. Please refresh the page and try again.";
    }
}

// COUNTS FOR THE TABS
$countStmt = $pdo->prepare("
    SELECT COUNT(*) AS total, COALESCE(SUM(is_read = 0), 0) AS unread
    FROM notifications
    WHERE user_id = ?
");
$countStmt->execute([$userId]);
$counts = $countStmt->fetch(PDO::FETCH_ASSOC);
$totalCount = (int) $counts['total'];
$unreadCount = (int) $counts['unread'];

// THE NOTIFICATIONS (age and day are worked out by MySQL so they are always right)
$listLimit = 100;
$sql = "
    SELECT id, incident_id, notification_type, title, message, is_read, created_at,
           TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_seconds,
           DATEDIFF(CURDATE(), DATE(created_at)) AS day_diff
    FROM notifications
    WHERE user_id = ?
";
if ($filter === 'unread') {
    $sql .= " AND is_read = 0";
}
$sql .= " ORDER BY created_at DESC, id DESC LIMIT " . $listLimit;

$listStmt = $pdo->prepare($sql);
$listStmt->execute([$userId]);
$notifications = $listStmt->fetchAll(PDO::FETCH_ASSOC);

// Group by day
$groups = [];
foreach ($notifications as $note) {
    $days = (int) $note['day_diff'];
    if ($days <= 0) {
        $label = 'Today';
    } elseif ($days === 1) {
        $label = 'Yesterday';
    } elseif ($days < 7) {
        $label = 'Earlier this week';
    } else {
        $label = 'Earlier';
    }
    $groups[$label][] = $note;
}

// Suggest Telegram when it is available but not connected yet
$showTelegramHint = false;
try {
    if (telegram_is_configured()) {
        $showTelegramHint = !telegram_get_link_status($pdo, $userId)['linked'];
    }
} catch (Throwable $e) {
    $showTelegramHint = false;
}

require_once __DIR__ . '/../includes/header.php';
?>

<link rel="stylesheet" href="/incident_management/assets/css/resident-portal.css">

<div class="rp" data-live-region="notifications" data-live-scope="notifications">
    <div class="container">

        <header class="rp-head">
            <div class="rp-head-row">
                <div>
                    <h1>Notifications</h1>
                    <p>
                        <?php if ($unreadCount > 0): ?>
                            You have <?= $unreadCount ?> unread update<?= $unreadCount === 1 ? '' : 's' ?> about your reports.
                        <?php else: ?>
                            You're all caught up. Updates about your reports show up here.
                        <?php endif; ?>
                    </p>
                </div>

                <?php if ($unreadCount > 0): ?>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="mark_all">
                        <button type="submit" class="rp-btn rp-btn-primary">Mark all as read</button>
                    </form>
                <?php endif; ?>
            </div>
        </header>

        <?php if (isset($_GET['updated'])): ?>
            <div class="rp-alert rp-alert-success" role="status" style="margin-top:18px">
                <?= rp_icon('check') ?>
                <div>All notifications are marked as read.</div>
            </div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="rp-alert rp-alert-error" role="alert" style="margin-top:18px">
                <?= rp_icon('x') ?>
                <div>
                    <?php foreach ($errors as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($showTelegramHint): ?>
            <div class="rp-tg-banner">
                <span class="rp-tg-badge hp-keep-colors" style="width:38px;height:38px"><?= rp_icon('send', 18) ?></span>
                <p><strong>Get these updates on Telegram too.</strong> You'll be messaged when a report changes, even if this page is closed.</p>
                <a class="rp-btn rp-btn-ghost rp-btn-sm" href="profile.php#telegram">Connect Telegram</a>
            </div>
        <?php endif; ?>

        <div class="rp-nbar">
            <nav class="rp-tabs" aria-label="Filter notifications">
                <a class="rp-tab <?= $filter === 'all' ? 'is-active' : '' ?>"
                   href="notifications.php"
                   <?= $filter === 'all' ? 'aria-current="page"' : '' ?>>
                    All
                </a>
                <a class="rp-tab <?= $filter === 'unread' ? 'is-active' : '' ?>"
                   href="notifications.php?filter=unread"
                   <?= $filter === 'unread' ? 'aria-current="page"' : '' ?>>
                    Unread
                    <?php if ($unreadCount > 0): ?><b><?= $unreadCount ?></b><?php endif; ?>
                </a>
            </nav>
        </div>

        <?php if ($notifications): ?>

            <?php foreach ($groups as $groupLabel => $items): ?>
                <h2 class="rp-day"><?= e($groupLabel) ?></h2>

                <ul class="rp-panel rp-feed">
                    <?php foreach ($items as $note): ?>
                        <?php
                        [$typeLabel, $iconName, $tone] = rp_notification_meta((string) $note['notification_type']);
                        $isUnread = !$note['is_read'];
                        ?>
                        <li class="rp-note <?= $isUnread ? 'is-unread' : '' ?>">

                            <span class="rp-note-ic tone-<?= e($tone) ?>" title="<?= e($typeLabel) ?>">
                                <?= rp_icon($iconName, 20) ?>
                            </span>

                            <div class="rp-note-body">
                                <div class="rp-note-top">
                                    <div class="rp-note-title">
                                        <?= e($note['title']) ?>
                                        <?php if ($isUnread): ?><span class="visually-hidden"> (unread)</span><?php endif; ?>
                                    </div>
                                    <time class="rp-note-time" datetime="<?= e($note['created_at']) ?>"
                                          title="<?= e(date('F j, Y \a\t g:i A', strtotime($note['created_at']))) ?>">
                                        <?= e(rp_time_ago($note['age_seconds'], $note['created_at'])) ?>
                                    </time>
                                </div>

                                <p class="rp-note-text"><?= e($note['message']) ?></p>

                                <?php if (!empty($note['incident_id']) || $isUnread): ?>
                                    <div class="rp-note-actions">
                                        <?php if (!empty($note['incident_id'])): ?>
                                            <a class="rp-note-open"
                                               href="notifications.php?open=<?= (int) $note['id'] ?>"
                                               aria-label="View report: <?= e($note['title']) ?>">
                                                View report <?= rp_icon('arrow', 16) ?>
                                            </a>
                                        <?php endif; ?>

                                        <?php if ($isUnread): ?>
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="mark_read">
                                                <input type="hidden" name="notification_id" value="<?= (int) $note['id'] ?>">
                                                <button type="submit" class="rp-link is-quiet">Mark as read</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>

            <?php if (count($notifications) >= $listLimit): ?>
                <p class="rp-more">Showing your latest <?= $listLimit ?> notifications.</p>
            <?php endif; ?>

        <?php elseif ($filter === 'unread' && $totalCount > 0): ?>

            <div class="rp-panel rp-empty" style="margin-top:18px">
                <span class="rp-empty-ic"><?= rp_icon('check', 26) ?></span>
                <h2>You're all caught up</h2>
                <p>There are no unread notifications right now.</p>
                <a class="rp-btn rp-btn-ghost" href="notifications.php">Show all notifications</a>
            </div>

        <?php else: ?>

            <div class="rp-panel rp-empty" style="margin-top:18px">
                <span class="rp-empty-ic"><?= rp_icon('bell', 26) ?></span>
                <h2>No notifications yet</h2>
                <p>When something happens to one of your reports, you'll see it here.</p>
                <a class="rp-btn rp-btn-primary" href="dashboard.php">Go to my dashboard</a>
            </div>

        <?php endif; ?>

    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
