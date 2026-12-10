# What changed (v2)

Database changes are applied automatically the first time any page loads (see `includes/schema.php`).
The same changes are in `database/migration_v2.sql` if you prefer to run them by hand.

## 1. Disable / enable resident accounts
- Admin > User Management: new Status column, Disable/Enable button (with confirmation) and a status filter.
- A disabled resident is signed out on their next page load and cannot log in or reset their password.
- Admin and response-team accounts cannot be disabled from this screen; you cannot disable yourself.

## 2. Pagination
- Admin > Incident Reports loads 15 reports per page (`admin_incidents_per_page` in `config/settings.php`).
- Search, filters and paging work together without a full page reload. "Print Reports" still prints every match.

## 3. Rejection and resolution messages
- Pending reports have a Reject Report box. A reason (5-500 characters) is required.
- Verified / Assigned / Ongoing reports have a Mark as Resolved box with an optional message. It also closes any open team assignment.
- Rejecting a delayed report now also shows the review remarks to the resident.
- Residents see the message on the Track Incident page and in their notifications (and Telegram, if linked).

## 4. Overdue reminder
- Reports in Pending for more than 24 hours (`overdue_pending_hours`) show a banner on the admin dashboard.
- A Telegram digest goes to the response group when an admin opens the dashboard, and again at most every 12 hours (`overdue_repeat_hours`).
- To nudge even when nobody opens the dashboard, schedule `php cron/check_overdue.php` hourly
  (Windows Task Scheduler with `C:\xampp\php\php.exe`, or Linux cron).
- Needs the Telegram bot token and group id in `config/telegram.php`.

## 5. Forgot password (residents)
- "Forgot password?" on the login page -> `forgot_password.php` -> single-use link (expires in 30 minutes) -> `reset_password.php`.
- The link is sent by Telegram (if the resident connected it) and by email (PHP `mail()`).
- XAMPP has no mail server by default. On localhost, if nothing could be delivered, the link is written to the PHP error log
  (`C:\xampp\apache\logs\error.log`) so you can test.
- On a live server set `site_url` in `config/telegram.php` so reset links use your real address, and set up mail.
- Max 3 requests per account per hour; the page never reveals whether an email is registered.
