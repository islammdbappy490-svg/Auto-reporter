<?php
declare(strict_types=1);

/*
 * DEVELOPER X CT REPORTER BOT
 * Vercel Container + FrankenPHP entry point.
 *
 * Required Vercel Environment Variables:
 * BOT_TOKEN, OWNER_ID, APP_URL, WEBHOOK_SECRET, SETUP_KEY
 */

header('Content-Type: application/json; charset=utf-8');

function envv(string $key, string $default = ''): string {
    $value = getenv($key);
    return $value === false ? $default : trim($value);
}

function respond(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function telegram(string $method, array $params = []): array {
    $token = envv('BOT_TOKEN');
    if ($token === '') {
        return ['ok' => false, 'description' => 'BOT_TOKEN is missing'];
    }

    $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $params,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
    ]);
    $raw = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'description' => $error ?: 'Telegram request failed'];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : ['ok' => false, 'description' => 'Invalid Telegram response'];
}

function sendMessage(string $chatId, string $text): void {
    telegram('sendMessage', [
        'chat_id' => $chatId,
        'text' => $text,
        'disable_web_page_preview' => true,
    ]);
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($path === '/health' && $method === 'GET') {
    respond(200, ['status' => 'ok', 'app' => 'DEVELOPER X CT REPORTER BOT']);
}

/*
 * One-time webhook setup:
 * Open https://YOUR-APP.vercel.app/setup?key=YOUR_SETUP_KEY
 * after all environment variables are configured.
 */
if ($path === '/setup' && $method === 'GET') {
    $setupKey = envv('SETUP_KEY');
    $provided = (string)($_GET['key'] ?? '');
    if ($setupKey === '' || !hash_equals($setupKey, $provided)) {
        respond(403, ['ok' => false, 'error' => 'Invalid setup key']);
    }

    $appUrl = rtrim(envv('APP_URL'), '/');
    $secret = envv('WEBHOOK_SECRET');
    if ($appUrl === '' || $secret === '') {
        respond(500, ['ok' => false, 'error' => 'APP_URL or WEBHOOK_SECRET is missing']);
    }
    if (!preg_match('/^[A-Za-z0-9_-]{1,256}$/', $secret)) {
        respond(500, ['ok' => false, 'error' => 'WEBHOOK_SECRET must use only A-Z, a-z, 0-9, _ or -']);
    }

    $result = telegram('setWebhook', [
        'url' => $appUrl . '/',
        'secret_token' => $secret,
        'allowed_updates' => json_encode(['message']),
        'drop_pending_updates' => 'false',
    ]);
    respond(($result['ok'] ?? false) ? 200 : 502, $result);
}

if ($path !== '/' || $method !== 'POST') {
    respond(200, [
        'message' => 'DEVELOPER X CT REPORTER BOT is running.',
        'health' => '/health',
    ]);
}

// Validate Telegram webhook secret.
$expectedSecret = envv('WEBHOOK_SECRET');
$receivedSecret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if ($expectedSecret === '' || !hash_equals($expectedSecret, (string)$receivedSecret)) {
    respond(403, ['ok' => false, 'error' => 'Forbidden']);
}

$botToken = envv('BOT_TOKEN');
$ownerId = envv('OWNER_ID');
if ($botToken === '' || $ownerId === '') {
    respond(500, ['ok' => false, 'error' => 'BOT_TOKEN or OWNER_ID is missing']);
}

$update = json_decode(file_get_contents('php://input') ?: '{}', true);
$message = $update['message'] ?? null;
if (!is_array($message) || !isset($message['chat']['id'])) {
    respond(200, ['ok' => true]);
}

$chatId = (string)$message['chat']['id'];
$user = $message['from'] ?? [];
$userId = (string)($user['id'] ?? '');
$text = trim((string)($message['text'] ?? ''));
$firstName = trim((string)($user['first_name'] ?? 'Telegram user'));
$username = !empty($user['username']) ? '@' . $user['username'] : '(username নেই)';

if ($text === '/start' || str_starts_with($text, '/start ')) {
    sendMessage($chatId,
        "স্বাগতম! এটি DEVELOPER X CT REPORTER BOT।\n\n" .
        "কোনো চ্যানেল/গ্রুপ সম্পর্কে নিয়মভঙ্গের অভিযোগ জানাতে:\n" .
        "/report আপনার অভিযোগ ও প্রমাণের লিংক\n\n" .
        "/help — সাহায্য"
    );
} elseif ($text === '/help') {
    sendMessage($chatId,
        "রিপোর্ট পাঠানোর নিয়ম:\n" .
        "/report অভিযোগের বিবরণ এবং প্রাসঙ্গিক পাবলিক লিংক\n\n" .
        "রিপোর্ট অ্যাডমিনের কাছে পর্যালোচনার জন্য পাঠানো হবে।"
    );
} elseif (str_starts_with($text, '/report')) {
    $details = trim(substr($text, 7));
    if ($details === '') {
        sendMessage($chatId, "ব্যবহার:\n/report আপনার অভিযোগের বিবরণ ও প্রাসঙ্গিক লিংক");
    } else {
        $report =
            "নতুন রিপোর্ট — পর্যালোচনার জন্য\n\n" .
            "নাম: {$firstName}\n" .
            "Username: {$username}\n" .
            "User ID: {$userId}\n" .
            "Chat ID: {$chatId}\n\n" .
            "বিবরণ:\n{$details}\n\n" .
            "নোট: রিপোর্টটি ম্যানুয়ালি যাচাই করুন।";
        $sent = telegram('sendMessage', [
            'chat_id' => $ownerId,
            'text' => $report,
            'disable_web_page_preview' => true,
        ]);
        if ($sent['ok'] ?? false) {
            sendMessage($chatId, "আপনার রিপোর্ট অ্যাডমিনের কাছে পাঠানো হয়েছে। ধন্যবাদ।");
        } else {
            sendMessage($chatId, "দুঃখিত, রিপোর্ট পাঠানো যায়নি। পরে আবার চেষ্টা করুন।");
        }
    }
} elseif ($text === '/admin' && $userId === $ownerId) {
    sendMessage($chatId,
        "অ্যাডমিন তথ্য\n\n" .
        "এই Vercel সংস্করণে রিপোর্টগুলো সরাসরি আপনার কাছে আসে।\n" .
        "রিপোর্ট যাচাই করে প্রয়োজনীয় ব্যবস্থা ম্যানুয়ালি নিন।"
    );
} elseif ($text !== '' && $userId === $ownerId) {
    sendMessage($chatId, "বট সচল আছে। কমান্ড: /start, /admin");
} elseif ($text !== '') {
    sendMessage($chatId, "আপনার বার্তা পেয়েছি। রিপোর্ট পাঠাতে /report ব্যবহার করুন।");
}

respond(200, ['ok' => true]);
