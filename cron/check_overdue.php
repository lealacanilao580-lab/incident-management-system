<?php
/**
 * Sends the overdue-reports Telegram nudge. Run it on a schedule, e.g.:
 *
 *   Linux cron (hourly):   0 * * * * php /path/to/incident_management/cron/check_overdue.php
 *   Windows (XAMPP):       Task Scheduler -> program: C:\xampp\php\php.exe
 *                          arguments: C:\xampp\htdocs\incident_management\cron\check_overdue.php
 *
 * Command line only.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/overdue_functions.php';

$sent = overdue_send_nudge($pdo, true);
echo $sent > 0
    ? "Nudge sent for {$sent} overdue report(s).\n"
    : "Nothing to send.\n";
