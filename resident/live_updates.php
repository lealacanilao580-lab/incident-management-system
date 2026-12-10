<?php
/**
 * Live updates endpoint (resident only, read-only JSON).
 *
 * Polled by assets/js/live-status.js. Returns:
 *  - unread notification count
 *  - notifications newer than ?after=<id>
 *  - a status "signature" for each of the resident's incidents, so the
 *    browser can tell when a status / assignment / history entry changed
 *
 * Output buffering swallows any stray whitespace emitted by included files
 * so the response is always clean JSON.
 */
ob_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

function live_json(array $payload, int $status = 200): void
{
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!is_logged_in() || ($_SESSION['user']['role'] ?? '') !== 'resident') {
    live_json(['ok' => false, 'error' => 'unauthenticated'], 401);
}

$userId = (int) $_SESSION['user']['id'];

// Release the session lock immediately so polling never blocks the
// resident's other requests (e.g. submitting a report in another tab).
session_write_close();

try {
    $hasBaseline = isset($_GET['after']);
    $after = max(0, (int) ($_GET['after'] ?? 0));

    // Highest notification id + unread count
    $stmt = $pdo->prepare(
        "SELECT COALESCE(MAX(id), 0) AS last_id,
                COALESCE(SUM(is_read = 0), 0) AS unread
         FROM notifications
         WHERE user_id = ?"
    );
    $stmt->execute([$userId]);
    $meta = $stmt->fetch(PDO::FETCH_ASSOC);

    $lastId = (int) $meta['last_id'];
    $unread = (int) $meta['unread'];

    // New notifications since the last one the browser has seen
    $notifications = [];
    if ($hasBaseline && $lastId > $after) {
        $stmt = $pdo->prepare(
            "SELECT id, incident_id, notification_type, title, message, created_at
             FROM notifications
             WHERE user_id = ? AND id > ?
             ORDER BY id ASC
             LIMIT 20"
        );
        $stmt->execute([$userId, $after]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($notifications) {
            $lastId = (int) end($notifications)['id'];
        }
    }

    // Per-incident signature: changes whenever the incident status, an
    // assignment, or an assignment status-history entry changes.
    $stmt = $pdo->prepare(
        "SELECT i.id,
                i.status,
                COALESCE(MAX(ia.id), 0)  AS max_assignment,
                COALESCE(MAX(ash.id), 0) AS max_history
         FROM incidents i
         LEFT JOIN incident_assignments ia ON ia.incident_id = i.id
         LEFT JOIN assignment_status_history ash ON ash.assignment_id = ia.id
         WHERE i.user_id = ?
         GROUP BY i.id, i.status
         ORDER BY i.id DESC
         LIMIT 200"
    );
    $stmt->execute([$userId]);

    $incidents = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $incidents[] = [
            'id'     => (int) $row['id'],
            'status' => $row['status'],
            'sig'    => $row['status'] . '|' . $row['max_assignment'] . '|' . $row['max_history'],
        ];
    }

    // Dashboard counters
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(status = 'Pending'), 0)  AS pending,
                COALESCE(SUM(status = 'Resolved'), 0) AS resolved
         FROM incidents
         WHERE user_id = ?"
    );
    $stmt->execute([$userId]);
    $counts = array_map('intval', $stmt->fetch(PDO::FETCH_ASSOC));

    live_json([
        'ok'            => true,
        'unread'        => $unread,
        'last_id'       => $lastId,
        'notifications' => $notifications,
        'incidents'     => $incidents,
        'counts'        => $counts,
    ]);
} catch (Throwable $e) {
    error_log('Live updates failed: ' . $e->getMessage());
    live_json(['ok' => false, 'error' => 'server'], 500);
}
