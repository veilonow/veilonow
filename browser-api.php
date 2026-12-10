<?php
// JSON API for the Veilo Browser app: sign in, refresh the license, sign out.
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

function api_out(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

function api_session_reply(array $user, string $deviceId, array $extra = []): never
{
    api_out($extra + [
        'license' => browser_license($user, $deviceId),
        'account' => browser_account($user),
    ]);
}

$action = (string) ($_GET['action'] ?? '');
if ($action === 'health') {
    api_out(['php' => PHP_VERSION, 'openssl_ec' => defined('OPENSSL_KEYTYPE_EC'),
        'config_writable' => is_writable(DATA_DIR) && (!is_file(CONFIG_FILE) || is_writable(CONFIG_FILE)),
        'has_key' => cfg('browser_sign_key', '') !== '']);
}
if ($action === 'pubkey') {
    api_out(['p256_spki' => base64_encode(browser_keys()[1])]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_out(['error' => 'Use POST.'], 405);
}
$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) {
    $in = [];
}

if ($action === 'login') {
    if (!rate_ok('browser_login', 10, 900)) {
        api_out(['error' => 'Too many sign-in attempts. Try again in 15 minutes.'], 429);
    }
    $email = trim((string) ($in['email'] ?? ''));
    $deviceId = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['device_id'] ?? '')), 0, 64);
    if ($deviceId === '') {
        api_out(['error' => 'Missing device id.'], 400);
    }
    $q = db()->prepare('SELECT * FROM users WHERE email = ?');
    $q->execute([$email]);
    $user = $q->fetch();
    if (!$user || !password_verify((string) ($in['password'] ?? ''), $user['pass'])) {
        api_out(['error' => 'Wrong email or password.'], 401);
    }
    if (account_suspended($user)) {
        api_out(['error' => suspended_message($user)], 403);
    }
    $user = browser_maybe_start_trial($user);
    $token = browser_open_session($user, $deviceId, (string) ($in['device_name'] ?? ''));
    api_session_reply($user, $deviceId, ['token' => $token]);
}

$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
$token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : (string) ($in['token'] ?? '');
$user = browser_user_by_token($token);
if (!$user) {
    api_out(['error' => 'Signed out. Please sign in again.', 'signed_out' => true], 401);
}
if (account_suspended($user)) {
    db()->prepare('DELETE FROM browser_devices WHERE user_id = ?')->execute([$user['id']]);
    api_out(['error' => suspended_message($user), 'signed_out' => true], 403);
}

if ($action === 'status') {
    db()->prepare('UPDATE browser_devices SET last_seen = ?, ip = ? WHERE id = ?')
        ->execute([time(), client_ip(), $user['session_id']]);
    api_session_reply($user, (string) $user['device_id']);
}
if ($action === 'proxies') {
    api_out(browser_veilo_links($user));
}
if ($action === 'fingerprints') {
    $owned = premium_owned((int) $user['id']);
    $catalog = premium_catalog(false);
    api_out([
        'owned' => array_values(array_map(static fn ($c) => premium_entry($catalog[$c]), array_filter($owned, static fn ($c) => isset($catalog[$c])))),
        'available' => count(premium_catalog()) - count($owned),
        'wallet_cents' => (int) $user['wallet_cents'],
        'shop_url' => site_url('/fingerprints.php'),
    ]);
}
if ($action === 'overview') {
    api_out(browser_overview($user));
}
if ($action === 'buy_fingerprints') {
    try {
        [$bought, $cost] = premium_buy($user, array_map('strval', (array) ($in['codes'] ?? [])));
    } catch (RuntimeException $e) {
        api_out(['error' => $e->getMessage()], 402);
    }
    api_out(['bought' => $bought, 'charged_cents' => $cost, 'wallet_cents' => wallet_balance((int) $user['id'])]);
}
if ($action === 'logout') {
    db()->prepare('DELETE FROM browser_devices WHERE id = ?')->execute([$user['session_id']]);
    api_out(['ok' => true]);
}
api_out(['error' => 'Unknown action.'], 404);
