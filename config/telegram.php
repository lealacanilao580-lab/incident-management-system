<?php
/**
 * Telegram settings.
 *
 * Leave a value as the PASTE_ placeholder to fall back to
 * telegram_test/config.php (so nothing breaks while you migrate).
 *
 * IMPORTANT: use a NEW bot token (revoke the old one in @BotFather),
 * and never share or upload this file.
 */
return [
    // Token from @BotFather
    'bot_token'    => 'PASTE_YOUR_TELEGRAM_BOT_TOKEN_HERE',

    // Response-team group chat id (admin assignment alerts), e.g. -1001234567890
    'chat_id'      => 'PASTE_YOUR_GROUP_ID_HERE',

    // Bot username WITHOUT the @. Leave empty to detect it automatically.
    'bot_username' => '',

    // Public address of the site, no trailing slash. Adds a "Track this report"
    // link to messages. Leave empty on localhost.
    // Example: 'https://lemery-incidents.gov.ph/incident_management'
    'site_url'     => '',
];
