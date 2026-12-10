
<?php
require_once __DIR__ . '/telegram_functions.php';

/**
 * Create a notification for a resident.
 *
 * @param PDO $pdo
 * @param int $userId
 * @param int|null $incidentId
 * @param string $type
 * @param string $title
 * @param string $message
 * @return bool
 */
function createNotification(
    PDO $pdo,
    int $userId,
    ?int $incidentId,
    string $type,
    string $title,
    string $message
): bool {

    try {

        $stmt = $pdo->prepare("
            INSERT INTO notifications (
                user_id,
                incident_id,
                notification_type,
                title,
                message
            )
            VALUES (?, ?, ?, ?, ?)
        ");

        $saved = $stmt->execute([
            $userId,
            $incidentId,
            $type,
            $title,
            $message
        ]);

        if ($saved) {
            // Also send a copy to the resident's Telegram (if linked).
            try {
                telegram_queue_notification($pdo, $userId, (int) $pdo->lastInsertId(), $title, $message, $incidentId);
            } catch (Throwable $e) {
                error_log('Telegram queue failed: ' . $e->getMessage());
            }
        }

        return $saved;

    } catch (PDOException $e) {

        error_log('Notification creation failed: ' . $e->getMessage());

        return false;
    }
}


/**
 * Get the number of unread notifications.
 *
 * @param PDO $pdo
 * @param int $userId
 * @return int
 */
function getUnreadNotificationCount(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ? AND is_read = 0
    ");

    $stmt->execute([$userId]);

    return (int) $stmt->fetchColumn();
}


/**
 * Get the latest notifications for a resident.
 *
 * @param PDO $pdo
 * @param int $userId
 * @param int $limit
 * @return array
 */
function getRecentNotifications(
    PDO $pdo,
    int $userId,
    int $limit = 5
): array {

    $limit = max(1, min($limit, 50));

    $stmt = $pdo->prepare("
        SELECT
            id,
            incident_id,
            notification_type,
            title,
            message,
            is_read,
            created_at
        FROM notifications
        WHERE user_id = ?
        ORDER BY created_at DESC, id DESC
        LIMIT $limit
    ");

    $stmt->execute([$userId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/**
 * Mark one notification as read.
 * Ownership is checked to prevent residents from
 * modifying another resident's notification.
 *
 * @param PDO $pdo
 * @param int $notificationId
 * @param int $userId
 * @return bool
 */
function markNotificationAsRead(
    PDO $pdo,
    int $notificationId,
    int $userId
): bool {

    $stmt = $pdo->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE id = ? AND user_id = ?
    ");

    return $stmt->execute([
        $notificationId,
        $userId
    ]);
}


/**
 * Mark all notifications as read for one resident.
 *
 * @param PDO $pdo
 * @param int $userId
 * @return bool
 */
function markAllNotificationsAsRead(PDO $pdo, int $userId): bool
{
    $stmt = $pdo->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE user_id = ? AND is_read = 0
    ");

    return $stmt->execute([$userId]);
}
