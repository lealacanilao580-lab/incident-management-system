<?php
/**
 * Sends the overdue-reports Telegram nudge.
 *
 * Two ways to run it:
 *
 *  1) Command line (Linux cron / Windows Task Scheduler):
 *       php /path/to/cron/check_overdue.php
 *
 *  2) Over HTTPS, for hosts without cron (e.g. Render free plan).
 *     Set an environment variable CRON_SECRET on the server, then call:
 *       https://YOUR-SITE/cron/check_overdue.php?key=<CRON_SECRET>
 *     from a free scheduler such as cron-job.org (every 10 minutes is fine:
 *     each report is only nudged once per "overdue_repeat_hours").
 *     The secret can also be sent in an "X-Cron-Key" header.
 */
$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    $secret   = (string)getenv('CRON_SECRET');
    $provided = (string)($_GET['key'] ?? ($_SERVER['HTTP_X_CRON_KEY'] ?? ''));

    if ($secret === '' || !hash_equals($secret, $provided)) {
        http_response_code(403);
        exit('Forbidden.');
    }

    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/overdue_functions.php';

$sent = overdue_send_nudge($pdo, true);
echo $sent > 0
    ? "Nudge sent for {$sent} overdue report(s).\n"
    : "Nothing to send.\n";
