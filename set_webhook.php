<?php
// Open this file once in your browser after editing config.php.
// Example: https://YOUR-DOMAIN.COM/set_webhook.php?key=YOUR_WEBHOOK_SECRET
$config = require __DIR__ . '/config.php';
$key = (string)($_GET['key'] ?? '');
$secret = (string)($config['webhook_secret'] ?? '');
if ($secret === '' || !hash_equals($secret, $key)) {
    http_response_code(403);
    exit('Forbidden: incorrect setup key.');
}
$token = trim((string)($config['bot_token'] ?? ''));
$base = rtrim((string)($config['base_url'] ?? ''), '/');
if ($token === '' || $base === '' || str_contains($base, 'YOUR-DOMAIN')) {
    exit('Please set bot_token and base_url in config.php first.');
}
$webhook = $base . '/index.php?secret=' . rawurlencode($secret);
$ch = curl_init('https://api.telegram.org/bot' . $token . '/setWebhook');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => ['url' => $webhook],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
]);
$result = curl_exec($ch);
curl_close($ch);
header('Content-Type: text/plain; charset=utf-8');
echo $result ?: 'Telegram API request failed.';
