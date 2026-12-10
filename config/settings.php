<?php
/**
 * General settings for the v2 features.
 */
return [
    // A report still in "Pending" after this many hours is flagged as overdue.
    'overdue_pending_hours' => 24,

    // While a report stays overdue, repeat the Telegram nudge at most this often (hours).
    'overdue_repeat_hours'  => 12,

    // Incident list page size in the admin area.
    'admin_incidents_per_page' => 15,

    // How long a password-reset link stays valid (minutes).
    'password_reset_minutes' => 30,
];
