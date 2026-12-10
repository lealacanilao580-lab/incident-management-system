<?php
/**
 * Live updates endpoint for administrators (read-only JSON).
 *
 * Polled by assets/js/admin-live.js. Returns:
 *  - reports submitted since ?after=<incident id>
 *  - status counters (for the dashboard cards and the sidebar badge)
 */
ob_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

function admin_live_json(array $payload, int $status = 200): void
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

if (!is_logged_in() || ($_SESSION['user']['role'] ?? '') !== 'admin') {
    admin_live_json(['ok' => false, 'error' => 'unauthenticated'], 401);
}

// Release the session lock so polling never blocks other admin requests.
session_write_close();

try {
    $hasBaseline = isset($_GET['after']);
    $after = max(0, (int)($_GET['after'] ?? 0));

    $counts = $pdo->query(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(status = 'Pending'), 0)  AS pending,
                COALESCE(SUM(status = 'Verified'), 0) AS verified,
                COALESCE(SUM(status = 'Assigned'), 0) AS assigned,
                COALESCE(SUM(status = 'Ongoing'), 0)  AS ongoing,
                COALESCE(SUM(status = 'Resolved'), 0) AS resolved,
                COALESCE(SUM(status = 'Rejected'), 0) AS rejected,
                COALESCE(MAX(id), 0) AS last_id
         FROM incidents"
    )->fetch(PDO::FETCH_ASSOC);

    $counts = array_map('intval', $counts);
    $lastId = $counts['last_id'];
    unset($counts['last_id']);

    $newReports = [];
    if ($hasBaseline && $lastId > $after) {
        $stmt = $pdo->prepare(
            "SELECT id, report_code, incident_type, location, created_at
             FROM incidents
             WHERE id > ?
             ORDER BY id ASC
             LIMIT 10"
        );
        $stmt->execute([$after]);
        $newReports = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($newReports) {
            // If more than 10 arrived at once, the next poll picks up the rest.
            $lastId = (int)end($newReports)['id'];
        }
    }

    admin_live_json([
        'ok'          => true,
        'last_id'     => $lastId,
        'new_reports' => $newReports,
        'counts'      => $counts,
    ]);
} catch (Throwable $e) {
    error_log('Admin live updates failed: ' . $e->getMessage());
    admin_live_json(['ok' => false, 'error' => 'server'], 500);
}
