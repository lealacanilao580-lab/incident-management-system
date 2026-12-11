<?php
/**
 * Telegram helpers: sending alerts to residents and linking their accounts.
 *
 * Nothing in here may ever break a normal page request. Every public
 * function swallows errors and logs them instead.
 */

/**
 * Load settings from config/telegram.php, falling back (per value) to
 * telegram_test/config.php for anything still set to a PASTE_ placeholder.
 */
function telegram_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $cfg = ['bot_token' => '', 'chat_id' => '', 'bot_username' => '', 'site_url' => ''];

    $files = [
        __DIR__ . '/../config/telegram.php',
        __DIR__ . '/../telegram_test/config.php',
    ];

    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $loaded = require $file;
        if (!is_array($loaded)) {
            continue;
        }
        foreach ($cfg as $key => $current) {
            $value = trim((string)($loaded[$key] ?? ''));
            if ($current === '' && $value !== '' && stripos($value, 'PASTE_') !== 0) {
                $cfg[$key] = $value;
            }
        }
    }

    $cfg['site_url'] = rtrim($cfg['site_url'], '/');
    return $cfg;
}

function telegram_is_configured(): bool
{
    return telegram_config()['bot_token'] !== '' && function_exists('curl_init');
}

/**
 * Call a Telegram Bot API method. Returns the decoded response or null
 * when the request could not be made at all.
 */
function telegram_api(string $method, array $params = [], int $timeout = 5): ?array
{
    $token = telegram_config()['bot_token'];
    if ($token === '' || !function_exists('curl_init')) {
        return null;
    }

    $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $params,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => $timeout,
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        error_log("Telegram {$method} failed: {$error}");
        return null;
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return null;
    }
    if (empty($decoded['ok'])) {
        error_log("Telegram {$method} rejected: " . substr($response, 0, 300));
    }

    return $decoded;
}

function telegram_h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Send an HTML-formatted message. Returns the API response (or null).
 */
function telegram_send(string $chatId, string $htmlText): ?array
{
    return telegram_api('sendMessage', [
        'chat_id'                  => $chatId,
        'text'                     => $htmlText,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => 'true',
    ]);
}

function telegram_bot_username(): string
{
    $configured = telegram_config()['bot_username'];
    if ($configured !== '') {
        return ltrim($configured, '@');
    }

    $me = telegram_api('getMe', [], 5);
    return (string)($me['result']['username'] ?? '');
}

function telegram_format_notification(string $title, string $message, ?int $incidentId): string
{
    $text = "🔔 <b>" . telegram_h($title) . "</b>\n" . telegram_h($message);

    $site = telegram_config()['site_url'];
    if ($site !== '' && $incidentId) {
        $url = $site . '/resident/track_incident.php?id=' . (int)$incidentId;
        $text .= "\n\n<a href=\"" . telegram_h($url) . "\">Track this report</a>";
    }

    return $text;
}

// ---------------------------------------------------------------------
// Sending messages (queued, sent after the page has loaded)
// ---------------------------------------------------------------------

/**
 * Messages are queued and sent when the request ends, after the browser
 * already has its response, so Telegram can never slow down or break a page.
 */
function telegram_enqueue(PDO $pdo, array $item): void
{
    if (!isset($GLOBALS['__telegram_queue'])) {
        $GLOBALS['__telegram_queue'] = [];

        register_shutdown_function(function () use ($pdo) {
            telegram_flush_queue($pdo);
        });
    }

    $GLOBALS['__telegram_queue'][] = $item;
}

/**
 * Queue a Telegram copy of a resident notification. It is sent ONLY if the
 * notification row still exists, so a rolled-back transaction never sends.
 */
function telegram_queue_notification(
    PDO $pdo,
    int $userId,
    int $notificationId,
    string $title,
    string $message,
    ?int $incidentId
): void {
    if (!telegram_is_configured() || $notificationId <= 0) {
        return;
    }

    telegram_enqueue($pdo, [
        'kind'            => 'resident',
        'user_id'         => $userId,
        'notification_id' => $notificationId,
        'title'           => $title,
        'message'         => $message,
        'incident_id'     => $incidentId,
    ]);
}

/**
 * Alert the admin / response-team Telegram group about a new report.
 *
 * @param array $incident keys: id, report_code, incident_type, location,
 *                        incident_date, incident_time, description
 */
function telegram_queue_new_report_alert(PDO $pdo, array $incident): void
{
    $cfg = telegram_config();
    if (!telegram_is_configured() || $cfg['chat_id'] === '') {
        return;
    }

    $when = trim(($incident['incident_date'] ?? '') . ' ' . ($incident['incident_time'] ?? ''));
    $whenText = $when !== '' && strtotime($when) ? date('M j, Y g:i A', strtotime($when)) : 'N/A';

    $description = trim((string)($incident['description'] ?? ''));
    if (function_exists('mb_strimwidth')) {
        $description = mb_strimwidth($description, 0, 220, '…', 'UTF-8');
    } elseif (strlen($description) > 220) {
        $description = substr($description, 0, 217) . '...';
    }

    $text = "🚨 <b>NEW INCIDENT REPORT</b>\n"
        . "Reference: <b>" . telegram_h((string)($incident['report_code'] ?? 'N/A')) . "</b>\n"
        . "Type: " . telegram_h((string)($incident['incident_type'] ?? 'N/A')) . "\n"
        . "Location: " . telegram_h((string)($incident['location'] ?? 'N/A')) . "\n"
        . "When: " . telegram_h($whenText) . "\n";

    if ($description !== '') {
        $text .= "Details: " . telegram_h($description) . "\n";
    }

    $text .= "\nStatus: Pending, awaiting verification.";

    if ($cfg['site_url'] !== '' && !empty($incident['id'])) {
        $url = $cfg['site_url'] . '/admin/incident_details.php?id=' . (int)$incident['id'];
        $text .= "\n<a href=\"" . telegram_h($url) . "\">Open report</a>";
    }

    telegram_enqueue($pdo, [
        'kind'    => 'group',
        'chat_id' => $cfg['chat_id'],
        'html'    => $text,
    ]);
}

/**
 * Alert the response-team Telegram group when a team changes the status of
 * an assignment. Call this AFTER the database transaction has been committed
 * (group messages are sent regardless of later rollbacks).
 *
 * @param array $info keys: incident_id, report_code, incident_type, location,
 *                    team_name, previous_status, new_status, remarks
 */
function telegram_queue_status_update_alert(PDO $pdo, array $info): void
{
    $cfg = telegram_config();
    if (!telegram_is_configured() || $cfg['chat_id'] === '') {
        error_log('Telegram status alert skipped: bot token or group chat_id is not configured.');
        return;
    }

    $icons = [
        'Acknowledged' => '👍',
        'On the Way'   => '🚗',
        'Responding'   => '🚨',
        'Completed'    => '✅',
    ];
    $newStatus = (string)($info['new_status'] ?? '');
    $icon = $icons[$newStatus] ?? '🔔';

    $text = $icon . " <b>RESPONSE TEAM UPDATE</b>\n"
        . "Reference: <b>" . telegram_h((string)($info['report_code'] ?? 'N/A')) . "</b>\n"
        . "Type: " . telegram_h((string)($info['incident_type'] ?? 'N/A')) . "\n"
        . "Location: " . telegram_h((string)($info['location'] ?? 'N/A')) . "\n"
        . "Team: " . telegram_h((string)($info['team_name'] ?? 'N/A')) . "\n"
        . "Status: " . telegram_h((string)($info['previous_status'] ?? '')) . " → <b>" . telegram_h($newStatus) . "</b>";

    $remarks = trim((string)($info['remarks'] ?? ''));
    if ($remarks !== '') {
        if (function_exists('mb_strimwidth')) {
            $remarks = mb_strimwidth($remarks, 0, 300, '…', 'UTF-8');
        } elseif (strlen($remarks) > 300) {
            $remarks = substr($remarks, 0, 297) . '...';
        }
        $text .= "\nRemarks: " . telegram_h($remarks);
    }

    if ($cfg['site_url'] !== '' && !empty($info['incident_id'])) {
        $url = $cfg['site_url'] . '/admin/incident_details.php?id=' . (int)$info['incident_id'];
        $text .= "\n<a href=\"" . telegram_h($url) . "\">Open report</a>";
    }

    telegram_enqueue($pdo, [
        'kind'    => 'group',
        'chat_id' => $cfg['chat_id'],
        'html'    => $text,
    ]);
}

function telegram_flush_queue(PDO $pdo): void
{
    $queue = $GLOBALS['__telegram_queue'] ?? [];
    $GLOBALS['__telegram_queue'] = [];
    if (!$queue) {
        return;
    }

    // Let the browser finish loading before we talk to Telegram.
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        @flush();
    }

    foreach ($queue as $item) {
        try {
            if (($item['kind'] ?? '') === 'group') {
                telegram_send((string)$item['chat_id'], (string)$item['html']);
                continue;
            }

            // Resident message. Joins notifications too: no row (rolled back) = nothing to send.
            $stmt = $pdo->prepare(
                "SELECT u.telegram_chat_id
                 FROM users u
                 INNER JOIN notifications n ON n.user_id = u.id
                 WHERE n.id = ? AND u.id = ? AND u.telegram_chat_id IS NOT NULL
                 LIMIT 1"
            );
            $stmt->execute([$item['notification_id'], $item['user_id']]);
            $chatId = $stmt->fetchColumn();

            if (!$chatId) {
                error_log('Telegram resident alert skipped: user ' . (int)$item['user_id'] . ' has not linked Telegram.');
                continue;
            }

            $result = telegram_send(
                (string)$chatId,
                telegram_format_notification($item['title'], $item['message'], $item['incident_id'])
            );

            // 403 = the resident blocked the bot or deleted the chat: unlink.
            if (is_array($result) && (int)($result['error_code'] ?? 0) === 403) {
                $pdo->prepare(
                    "UPDATE users SET telegram_chat_id = NULL, telegram_linked_at = NULL WHERE id = ?"
                )->execute([$item['user_id']]);
            }
        } catch (Throwable $e) {
            error_log('Telegram alert failed: ' . $e->getMessage());
        }
    }
}

// ---------------------------------------------------------------------
// Linking a resident's account to their Telegram chat
// ---------------------------------------------------------------------

/**
 * Create a single-use code (valid 15 minutes). Only a hash is stored.
 */
function telegram_create_link_code(PDO $pdo, int $userId): string
{
    $code = bin2hex(random_bytes(8)); // 16 chars, valid in a t.me deep link

    $pdo->prepare(
        "UPDATE users
         SET telegram_link_code = ?,
             telegram_link_expires = DATE_ADD(NOW(), INTERVAL 15 MINUTE)
         WHERE id = ? AND role = 'resident'"
    )->execute([hash('sha256', $code), $userId]);

    return $code;
}

function telegram_get_link_status(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare("SELECT telegram_chat_id, telegram_linked_at FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'linked'    => !empty($row['telegram_chat_id']),
        'linked_at' => $row['telegram_linked_at'] ?? null,
        'chat_id'   => $row['telegram_chat_id'] ?? null,
    ];
}

function telegram_unlink(PDO $pdo, int $userId): void
{
    $pdo->prepare(
        "UPDATE users
         SET telegram_chat_id = NULL, telegram_linked_at = NULL,
             telegram_link_code = NULL, telegram_link_expires = NULL
         WHERE id = ?"
    )->execute([$userId]);
}

/**
 * Read new messages sent to the bot and act on them:
 *   /start <code>  -> link that resident to this chat
 *   /stop          -> unlink this chat
 * Works without a public website (no webhook needed).
 *
 * @return int number of accounts linked during this call
 */
function telegram_process_updates(PDO $pdo): int
{
    if (!telegram_is_configured()) {
        return 0;
    }

    $pdo->exec("INSERT IGNORE INTO telegram_state (id, update_offset) VALUES (1, 0)");
    $offset = (int)$pdo->query("SELECT update_offset FROM telegram_state WHERE id = 1")->fetchColumn();

    $response = telegram_api('getUpdates', [
        'offset'          => $offset,
        'limit'           => 50,
        'timeout'         => 0,
        'allowed_updates' => json_encode(['message']),
    ]);

    if (!$response || empty($response['ok']) || empty($response['result'])) {
        return 0;
    }

    $linked = 0;
    $maxUpdateId = $offset;

    foreach ($response['result'] as $update) {
        $maxUpdateId = max($maxUpdateId, (int)($update['update_id'] ?? 0) + 1);

        $message = $update['message'] ?? null;
        if (!$message || ($message['chat']['type'] ?? '') !== 'private') {
            continue; // ignore group chats and anything that is not a direct message
        }

        $chatId = (string)(int)$message['chat']['id'];
        $text = trim((string)($message['text'] ?? ''));

        if (preg_match('/^\/start(?:@\w+)?\s+([A-Za-z0-9]{8,64})$/', $text, $m)) {
            if (telegram_complete_link($pdo, $m[1], $chatId)) {
                $linked++;
            }
        } elseif (preg_match('/^\/start(?:@\w+)?$/', $text)) {
            telegram_send(
                $chatId,
                "👋 <b>Lemery Incident Monitoring System</b>\n"
                . "To receive updates about your reports here, log in to the website, "
                . "open <b>My Profile → Telegram Alerts</b> and tap <b>Connect Telegram</b>."
            );
        } elseif (preg_match('/^\/stop(?:@\w+)?$/', $text)) {
            $pdo->prepare(
                "UPDATE users SET telegram_chat_id = NULL, telegram_linked_at = NULL
                 WHERE telegram_chat_id = ?"
            )->execute([$chatId]);
            telegram_send($chatId, "You have been disconnected. You will no longer receive report updates here.");
        }
    }

    // Acknowledge, so these messages are never processed twice.
    $pdo->prepare("UPDATE telegram_state SET update_offset = GREATEST(update_offset, ?) WHERE id = 1")
        ->execute([$maxUpdateId]);

    return $linked;
}

function telegram_complete_link(PDO $pdo, string $code, string $chatId): bool
{
    $stmt = $pdo->prepare(
        "SELECT id FROM users
         WHERE telegram_link_code = ?
           AND telegram_link_expires > NOW()
           AND role = 'resident'
         LIMIT 1"
    );
    $stmt->execute([hash('sha256', $code)]);
    $userId = (int)$stmt->fetchColumn();

    if ($userId <= 0) {
        telegram_send(
            $chatId,
            "⚠️ That connection link is invalid or has expired. "
            . "Please go back to <b>My Profile</b> on the website and tap <b>Connect Telegram</b> again."
        );
        return false;
    }

    // One Telegram chat belongs to one account.
    $pdo->prepare("UPDATE users SET telegram_chat_id = NULL, telegram_linked_at = NULL WHERE telegram_chat_id = ? AND id <> ?")
        ->execute([$chatId, $userId]);

    $pdo->prepare(
        "UPDATE users
         SET telegram_chat_id = ?, telegram_linked_at = NOW(),
             telegram_link_code = NULL, telegram_link_expires = NULL
         WHERE id = ?"
    )->execute([$chatId, $userId]);

    telegram_send(
        $chatId,
        "✅ <b>Connected!</b>\n"
        . "You will now receive updates about your incident reports from the "
        . "Lemery Incident Monitoring System right here.\n\n"
        . "Send /stop at any time to disconnect."
    );

    return true;
}
