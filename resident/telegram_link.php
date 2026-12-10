<?php
/**
 * AJAX endpoint behind the "Telegram Alerts" card on the resident profile.
 * POST only. Actions: start | status | test | unlink
 */
ob_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/telegram_functions.php';

function tg_json(array $payload, int $status = 200): void
{
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!is_logged_in() || ($_SESSION['user']['role'] ?? '') !== 'resident') {
    tg_json(['ok' => false, 'error' => 'Please log in again.'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tg_json(['ok' => false, 'error' => 'Invalid request.'], 405);
}

if (!verify_csrf()) {
    tg_json(['ok' => false, 'error' => 'Your session expired. Please refresh the page.'], 403);
}

$userId = (int)$_SESSION['user']['id'];
$action = $_POST['action'] ?? '';

// Don't hold the session lock while we wait on Telegram.
session_write_close();

if (!telegram_is_configured()) {
    tg_json(['ok' => false, 'error' => 'Telegram alerts are not set up yet. Please contact the administrator.']);
}

try {
    switch ($action) {

        case 'start':
            $username = telegram_bot_username();
            if ($username === '') {
                tg_json(['ok' => false, 'error' => 'Could not reach Telegram. Please try again in a moment.']);
            }
            $code = telegram_create_link_code($pdo, $userId);
            tg_json([
                'ok'       => true,
                'link'     => 'https://t.me/' . $username . '?start=' . $code,
                'code'     => $code,
                'bot'      => $username,
                'lifetime' => 900,
            ]);

        case 'status':
            telegram_process_updates($pdo);
            $status = telegram_get_link_status($pdo, $userId);
            tg_json(['ok' => true, 'linked' => $status['linked']]);

        case 'test':
            $status = telegram_get_link_status($pdo, $userId);
            if (!$status['linked']) {
                tg_json(['ok' => false, 'error' => 'Telegram is not connected.']);
            }
            $result = telegram_send(
                (string)$status['chat_id'],
                "🔔 <b>Test message</b>\nTelegram alerts are working. You will be notified here when your reports are updated."
            );
            tg_json(!empty($result['ok'])
                ? ['ok' => true]
                : ['ok' => false, 'error' => 'Telegram did not accept the message. Try disconnecting and connecting again.']);

        case 'unlink':
            telegram_unlink($pdo, $userId);
            tg_json(['ok' => true]);

        default:
            tg_json(['ok' => false, 'error' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    error_log('Telegram link endpoint failed: ' . $e->getMessage());
    tg_json(['ok' => false, 'error' => 'Telegram alerts are not ready yet. Please contact the administrator.'], 500);
}
