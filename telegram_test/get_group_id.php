
<?php
$config = require __DIR__ . '/config.php';

$token = $config['bot_token'];

if (empty($token) || $token === 'PASTE_YOUR_TELEGRAM_BOT_TOKEN_HERE') {
    die('Please configure your Telegram bot token first.');
}

if (!function_exists('curl_init')) {
    die('PHP cURL is not enabled in XAMPP.');
}

$url = "https://api.telegram.org/bot{$token}/getUpdates";

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_TIMEOUT => 30
]);

$response = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

$data = json_decode($response, true);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Telegram Group ID</title>
<style>
body {
    font-family: Arial, sans-serif;
    background: #f3f5f7;
    padding: 30px;
}
.container {
    max-width: 650px;
    margin: 40px auto;
    background: white;
    padding: 25px;
    border-radius: 12px;
}
.group {
    background: #eef5f0;
    padding: 15px;
    margin: 12px 0;
    border-radius: 8px;
}
code {
    overflow-wrap: anywhere;
}
</style>
</head>
<body>

<div class="container">
<h2>Telegram Group ID Finder</h2>

<?php if ($response === false): ?>

    <p>Connection error: <?= htmlspecialchars($curlError) ?></p>

<?php elseif (!is_array($data) || empty($data['ok'])): ?>

    <p>Telegram API returned an error.</p>
    <pre><?= htmlspecialchars($response) ?></pre>

<?php else: ?>

    <p>API connection successful.</p>
    <h3>Detected Groups</h3>

    <?php
    $found = false;

    foreach ($data['result'] as $update) {
        $message = $update['message']
            ?? $update['edited_message']
            ?? $update['channel_post']
            ?? null;

        if (!$message || empty($message['chat'])) {
            continue;
        }

        $chat = $message['chat'];

        if (!in_array($chat['type'], ['group', 'supergroup'])) {
            continue;
        }

        $found = true;
        ?>

        <div class="group">
            <p><strong>Group name:</strong>
                <?= htmlspecialchars($chat['title'] ?? 'Unnamed group') ?>
            </p>

            <p><strong>Group ID:</strong>
                <code><?= htmlspecialchars((string)$chat['id']) ?></code>
            </p>

            <p><strong>Message:</strong>
                <?= htmlspecialchars($message['text'] ?? '(No text)') ?>
            </p>
        </div>

        <?php
    }
    ?>

    <?php if (!$found): ?>
        <p>No group messages found yet.</p>
        <p>Send a new message in your Telegram group and refresh this page.</p>
    <?php endif; ?>

<?php endif; ?>

</div>
</body>
</html>
