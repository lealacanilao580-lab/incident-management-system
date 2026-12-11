<?php
/**
 * Serves an incident photo / video.   Usage: /media.php?f=<file name>
 *
 * Who may view a file:
 *   - admin:          any file
 *   - response_team:  files of incidents assigned to their team
 *   - resident:       files of their own reports
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/media_storage.php';

require_login();

$file = basename((string)($_GET['f'] ?? ''));

// Only the exact names the upload form generates.
if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|mp4|webm)$/', $file)) {
    http_response_code(404);
    exit('Not found.');
}

$role   = $_SESSION['user']['role'] ?? '';
$userId = (int)($_SESSION['user']['id'] ?? 0);
$path   = 'uploads/incidents/' . $file;
$allowed = false;

try {
    if ($role === 'admin') {
        $allowed = true;
    } elseif ($role === 'resident') {
        $q = $pdo->prepare('SELECT 1 FROM incidents WHERE media_path = ? AND user_id = ? LIMIT 1');
        $q->execute([$path, $userId]);
        $allowed = (bool)$q->fetchColumn();
    } elseif ($role === 'response_team') {
        $teamId = (int)($_SESSION['user']['response_team_id'] ?? 0);
        $q = $pdo->prepare(
            'SELECT 1 FROM incidents i
             INNER JOIN incident_assignments a ON a.incident_id = i.id
             WHERE i.media_path = ? AND a.team_id = ? LIMIT 1'
        );
        $q->execute([$path, $teamId]);
        $allowed = (bool)$q->fetchColumn();
    }

    if (!$allowed) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!media_serve($pdo, $file)) {
        http_response_code(404);
        exit('This file is no longer available.');
    }
} catch (Throwable $e) {
    error_log('media.php: ' . $e->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
    }
    exit('Unable to load the file.');
}
