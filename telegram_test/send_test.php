
<?php

$config = require __DIR__ . '/config.php';

$token = $config['bot_token'];
$chatId = '-5175110886';

$message = "🚨 LEMERY INCIDENT SYSTEM\n\n"
         . "TEST NOTIFICATION\n"
         . "Your Telegram notification system is working!\n\n"
         . "This is only a test message.";

$url = "https://api.telegram.org/bot{$token}/sendMessage";

$payload = [
    'chat_id' => $chatId,
    'text' => $message
];

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json'
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_TIMEOUT => 30
]);

$response = curl_exec($ch);
$error = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

if ($response === false) {
    die("Connection error: " . htmlspecialchars($error));
}

$data = json_decode($response, true);

echo "<h2>Telegram Test Result</h2>";
echo "<p>HTTP Status: " . (int)$httpCode . "</p>";

if (!empty($data['ok'])) {
    echo "<h3 style='color:green'>SUCCESS! Message sent.</h3>";
} else {
    echo "<h3 style='color:red'>FAILED</h3>";
}

echo "<pre>" . htmlspecialchars($response) . "</pre>";
