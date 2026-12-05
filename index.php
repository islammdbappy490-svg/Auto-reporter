<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['timezone'] ?? 'Asia/Dhaka');

$token = trim((string)($config['bot_token'] ?? ''));
$ownerId = (string)($config['owner_id'] ?? '');
$secret = (string)($config['webhook_secret'] ?? '');

if ($token === '' || $token === 'PASTE_NEW_BOTFATHER_TOKEN_HERE') {
    http_response_code(500);
    exit('BOT_TOKEN is not configured in config.php');
}
if ($secret !== '' && !hash_equals($secret, (string)($_GET['secret'] ?? ''))) {
    http_response_code(403);
    exit('Forbidden');
}

$dataDir = __DIR__ . '/data';
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0755, true);
}
$usersFile = $dataDir . '/users.json';
$bansFile = $dataDir . '/bans.json';

function readJsonFile(string $path): array {
    if (!is_file($path)) return [];
    $raw = file_get_contents($path);
    $decoded = json_decode($raw ?: '[]', true);
    return is_array($decoded) ? $decoded : [];
}
function writeJsonFile(string $path, array $data): void {
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}
function tg(string $method, array $params = []): array {
    global $token;
    $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $params,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    $decoded = json_decode((string)$response, true);
    return is_array($decoded) ? $decoded : ['ok' => false, 'description' => 'Telegram API request failed'];
}
function sendText(string $chatId, string $text): void {
    tg('sendMessage', ['chat_id' => $chatId, 'text' => $text]);
}

$update = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($update)) {
    http_response_code(200);
    exit('OK');
}
$message = $update['message'] ?? $update['edited_message'] ?? null;
if (!$message || !isset($message['chat']['id'])) {
    http_response_code(200);
    exit('OK');
}

$chatId = (string)$message['chat']['id'];
$user = $message['from'] ?? [];
$userId = (string)($user['id'] ?? '');
$text = trim((string)($message['text'] ?? ''));
if ($userId === '') {
    http_response_code(200);
    exit('OK');
}

$users = readJsonFile($usersFile);
$users[$userId] = [
    'id' => $userId,
    'first_name' => (string)($user['first_name'] ?? ''),
    'username' => (string)($user['username'] ?? ''),
    'last_seen' => date('Y-m-d H:i:s'),
];
writeJsonFile($usersFile, $users);

$bans = readJsonFile($bansFile);
if (isset($bans[$userId]) && $userId !== $ownerId) {
    sendText($chatId, 'আপনার অ্যাকাউন্টটি বট থেকে সীমাবদ্ধ করা হয়েছে।');
    http_response_code(200);
    exit('OK');
}

$isAdmin = ($userId === $ownerId);
$first = strtok($text, " \n");
$argument = trim(substr($text, strlen((string)$first)));

if ($text === '/start' || str_starts_with($text, '/start ')) {
    sendText($chatId,
        "স্বাগতম! এটি " . ($config['bot_name'] ?? 'Telegram Bot') . "।\n\n" .
        "সাহায্যের জন্য /help পাঠান।\nরিপোর্ট পাঠাতে লিখুন:\n/report আপনার রিপোর্টের বিবরণ"
    );
} elseif ($text === '/help') {
    sendText($chatId, "কমান্ড:\n/start - বট চালু\n/report বিবরণ - অ্যাডমিনকে রিপোর্ট পাঠান\n/help - সাহায্য");
} elseif ($first === '/report') {
    if ($argument === '') {
        sendText($chatId, "রিপোর্ট পাঠানোর নিয়ম:\n/report আপনার রিপোর্টের বিবরণ");
    } else {
        $name = trim((string)($user['first_name'] ?? 'Unknown'));
        $username = !empty($user['username']) ? '@' . $user['username'] : 'নেই';
        sendText($ownerId, "নতুন রিপোর্ট\nUser: {$name}\nUsername: {$username}\nUser ID: {$userId}\nবিবরণ: {$argument}");
        sendText($chatId, "আপনার রিপোর্ট অ্যাডমিনের কাছে পাঠানো হয়েছে। ধন্যবাদ।");
    }
} elseif ($text === '/admin' && $isAdmin) {
    sendText($chatId, "অ্যাডমিন প্যানেল\n\n/stats - পরিসংখ্যান\n/users - মোট ইউজার\n/broadcast বার্তা - ইউজারদের বার্তা পাঠান\n/ban USER_ID - বট থেকে ব্লক\n/unban USER_ID - আনব্লক");
} elseif ($text === '/stats' && $isAdmin) {
    sendText($chatId, "মোট রেজিস্টার্ড ইউজার: " . count($users) . "\nব্লক করা ইউজার: " . count($bans));
} elseif ($text === '/users' && $isAdmin) {
    sendText($chatId, "মোট ইউজার: " . count($users));
} elseif ($first === '/ban' && $isAdmin) {
    if ($argument === '' || !ctype_digit($argument)) {
        sendText($chatId, "ব্যবহার: /ban USER_ID");
    } else {
        $bans[$argument] = ['at' => date('Y-m-d H:i:s')];
        writeJsonFile($bansFile, $bans);
        sendText($chatId, "ইউজার {$argument} ব্লক করা হয়েছে।");
    }
} elseif ($first === '/unban' && $isAdmin) {
    unset($bans[$argument]);
    writeJsonFile($bansFile, $bans);
    sendText($chatId, "আনব্লক কমান্ড সম্পন্ন হয়েছে।");
} elseif ($first === '/broadcast' && $isAdmin) {
    if ($argument === '') {
        sendText($chatId, "ব্যবহার: /broadcast আপনার বার্তা");
    } else {
        $sent = 0;
        foreach (array_keys($users) as $targetId) {
            if (tg('sendMessage', ['chat_id' => $targetId, 'text' => $argument])['ok'] ?? false) {
                $sent++;
            }
        }
        sendText($chatId, "ব্রডকাস্ট সম্পন্ন। পাঠানো হয়েছে: {$sent}");
    }
} else {
    if ($isAdmin && !$isAdmin) {
        // reserved
    } elseif (!$isAdmin && in_array($first, ['/admin', '/stats', '/users', '/ban', '/unban', '/broadcast'], true)) {
        sendText($chatId, "এই কমান্ডটি শুধু অ্যাডমিন ব্যবহার করতে পারবেন।");
    } else {
        sendText($chatId, "আপনার বার্তা পেয়েছি। সাহায্যের জন্য /help পাঠান।");
    }
}

http_response_code(200);
echo 'OK';
