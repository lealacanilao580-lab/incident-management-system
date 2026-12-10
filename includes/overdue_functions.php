<?php
/**
 * Overdue reminder: reports that sit in "Pending" for too long.
 *
 *  - overdue_get_reports()  -> list shown on the admin dashboard
 *  - overdue_send_nudge()   -> one digest message to the Telegram response group
 *
 * The nudge is sent when an admin opens the dashboard and/or by running
 * cron/check_overdue.php on a schedule (Windows Task Scheduler or cron).
 * A report is nudged again only after "overdue_repeat_hours", so the group is not spammed.
 */

require_once __DIR__ . '/telegram_functions.php';

function overdue_settings(): array
{
    $file = __DIR__ . '/../config/settings.php';
    $loaded = is_file($file) ? require $file : [];
    $loaded = is_array($loaded) ? $loaded : [];

    return [
        'hours'        => max(1, (int)($loaded['overdue_pending_hours'] ?? 24)),
        'repeat_hours' => max(1, (int)($loaded['overdue_repeat_hours'] ?? 12)),
    ];
}

/**
 * Pending reports older than the threshold, oldest first.
 *
 * @return array<int, array<string, mixed>> keys: id, report_code, incident_type, location, hours_waiting
 */
function overdue_get_reports(PDO $pdo, int $limit = 10): array
{
    $hours = overdue_settings()['hours'];
    $limit = max(1, min($limit, 100));

    $stmt = $pdo->prepare("
        SELECT id, report_code, incident_type, location, created_at,
               TIMESTAMPDIFF(HOUR, created_at, NOW()) AS hours_waiting
        FROM incidents
        WHERE status = 'Pending'
          AND created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)
        ORDER BY created_at ASC
        LIMIT {$limit}
    ");
    $stmt->execute([$hours]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function overdue_count(PDO $pdo): int
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM incidents
        WHERE status = 'Pending'
          AND created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)
    ");
    $stmt->execute([overdue_settings()['hours']]);

    return (int)$stmt->fetchColumn();
}

function overdue_format_waiting(int $hours): string
{
    if ($hours < 48) {
        return $hours . 'h';
    }

    return floor($hours / 24) . 'd ' . ($hours % 24) . 'h';
}

/**
 * Send one Telegram digest for overdue reports that have not been nudged recently.
 *
 * @param bool $immediate true = send right now (command line); false = after the page has loaded
 * @return int number of reports included in the message (0 = nothing sent)
 */
function overdue_send_nudge(PDO $pdo, bool $immediate = false): int
{
    $cfg = telegram_config();
    if (!telegram_is_configured() || $cfg['chat_id'] === '') {
        return 0; // Nothing is marked as sent, so it will be nudged once Telegram is configured.
    }

    $settings = overdue_settings();

    // Only one request at a time may decide who gets nudged (avoids duplicate messages).
    $lock = $pdo->query("SELECT GET_LOCK('lemery_overdue_nudge', 0)")->fetchColumn();
    if ((int)$lock !== 1) {
        return 0;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT id, report_code, incident_type, location,
                   TIMESTAMPDIFF(HOUR, created_at, NOW()) AS hours_waiting
            FROM incidents
            WHERE status = 'Pending'
              AND created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)
              AND (overdue_alerted_at IS NULL
                   OR overdue_alerted_at < DATE_SUB(NOW(), INTERVAL ? HOUR))
            ORDER BY created_at ASC
        ");
        $stmt->execute([$settings['hours'], $settings['repeat_hours']]);
        $due = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$due) {
            return 0;
        }

        $lines = [];
        foreach (array_slice($due, 0, 10) as $row) {
            $lines[] = '• <b>' . telegram_h((string)$row['report_code']) . '</b> - '
                . telegram_h((string)$row['incident_type'])
                . ' (' . telegram_h(overdue_format_waiting((int)$row['hours_waiting'])) . ')';
        }
        if (count($due) > 10) {
            $lines[] = '...and ' . (count($due) - 10) . ' more';
        }

        $text = "⏰ <b>OVERDUE REPORTS</b>\n"
            . count($due) . ' report(s) have been waiting in Pending for over '
            . $settings['hours'] . " hours and still need verification:\n\n"
            . implode("\n", $lines);

        if ($cfg['site_url'] !== '') {
            $text .= "\n\n<a href=\"" . telegram_h($cfg['site_url'] . '/admin/incidents.php?status=Pending')
                . '">Open pending reports</a>';
        }

        // Mark as nudged first, so a slow Telegram call can never cause a repeat.
        $ids = array_map(static fn($row) => (int)$row['id'], $due);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE incidents SET overdue_alerted_at = NOW() WHERE id IN ({$placeholders})")
            ->execute($ids);

        if ($immediate) {
            telegram_send($cfg['chat_id'], $text);
        } else {
            telegram_enqueue($pdo, ['kind' => 'group', 'chat_id' => $cfg['chat_id'], 'html' => $text]);
        }

        return count($due);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('lemery_overdue_nudge')")->fetchColumn();
    }
}
