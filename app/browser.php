<?php
declare(strict_types=1);

// Veilo Browser subscriptions: plans, per-device app sessions and signed licenses.
// The app verifies licenses (ECDSA P-256, SHA-256, DER signature) with the key from browser_keys().

const BROWSER_PLAN_PREFIX = 'br-';
const BROWSER_LICENSE_TTL = 7 * 86400;

function browser_tables(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS browser_plans (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        days INTEGER NOT NULL,
        profiles INTEGER NOT NULL,
        devices INTEGER NOT NULL,
        price REAL NOT NULL,
        note TEXT NOT NULL DEFAULT \'\',
        popular INTEGER NOT NULL DEFAULT 0,
        enabled INTEGER NOT NULL DEFAULT 1,
        sort INTEGER NOT NULL DEFAULT 0
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS browser_devices (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id),
        device_id TEXT NOT NULL,
        name TEXT NOT NULL DEFAULT \'\',
        token_hash TEXT NOT NULL UNIQUE,
        created_at INTEGER NOT NULL,
        last_seen INTEGER NOT NULL,
        ip TEXT NOT NULL DEFAULT \'\'
    )');
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    foreach ([
        'browser_until' => 'INTEGER NOT NULL DEFAULT 0',
        'browser_profiles' => 'INTEGER NOT NULL DEFAULT 0',
        'browser_devices' => 'INTEGER NOT NULL DEFAULT 0',
        'browser_plan' => "TEXT NOT NULL DEFAULT ''",
        'browser_trial_used' => 'INTEGER NOT NULL DEFAULT 0',
    ] as $col => $type) {
        if (!in_array($col, $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN $col $type");
        }
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM browser_plans')->fetchColumn() === 0) {
        $ins = $pdo->prepare('INSERT INTO browser_plans(code, name, days, profiles, devices, price, note, popular, sort) VALUES (?,?,?,?,?,?,?,?,?)');
        foreach ([
            ['br-solo', 'Solo', 30, 10, 1, 9.99, '10 profiles · 1 computer', 0],
            ['br-pro', 'Pro', 30, 50, 2, 24.99, '50 profiles · 2 computers', 1],
            ['br-team', 'Team', 30, 200, 5, 59.99, '200 profiles · 5 computers', 0],
        ] as $i => $p) {
            $ins->execute([...$p, $i * 10]);
        }
    }
}

function browser_row_to_plan(array $r): array
{
    return [
        'product' => 'browser',
        'code' => $r['code'],
        'name' => 'Veilo Browser ' . $r['name'],
        'short' => $r['name'],
        'days' => (int) $r['days'],
        'profiles' => (int) $r['profiles'],
        'devices' => (int) $r['devices'],
        'price' => (float) $r['price'],
        'note' => (string) $r['note'],
        'popular' => (bool) $r['popular'],
        'enabled' => (bool) $r['enabled'],
    ];
}

function browser_plans(): array
{
    $out = [];
    foreach (db()->query('SELECT * FROM browser_plans WHERE enabled = 1 ORDER BY sort, id') as $r) {
        $out[$r['code']] = browser_row_to_plan($r);
    }
    return $out;
}

/** Any browser plan by code, disabled ones included (old orders refer to them). */
function browser_plan(string $code): ?array
{
    if (!str_starts_with($code, BROWSER_PLAN_PREFIX)) {
        return null;
    }
    $q = db()->prepare('SELECT * FROM browser_plans WHERE code = ?');
    $q->execute([$code]);
    $r = $q->fetch();
    return $r ? browser_row_to_plan($r) : null;
}

/** Bundle, browser plan or proxy package by code, for orders and checkout links. */
function any_plan(string $code): ?array
{
    return wallet_topup($code) ?? bundle($code) ?? browser_plan($code) ?? plan($code);
}

/** Any product that can be bought right now. */
function sellable_plan(string $code): ?array
{
    $p = any_plan($code);
    return $p && $p['enabled'] ? $p : null;
}

function browser_trial(): array
{
    return [
        'product' => 'browser', 'code' => 'br-trial', 'name' => 'Veilo Browser free trial', 'short' => 'Trial',
        'days' => max(1, (int) cfg('browser_trial_days', 3)),
        'profiles' => max(1, (int) cfg('browser_trial_profiles', 5)),
        'devices' => 1, 'price' => 0.0,
    ];
}

function browser_active(array $user, ?int $now = null): bool
{
    return (int) ($user['browser_until'] ?? 0) > ($now ?? time());
}

/**
 * Days stack on top of an active subscription; profile and device limits take the larger
 * of the running plan and the new one, so a renewal never shrinks what is already paid for.
 */
function browser_renewal(array $user, array $plan, int $now): array
{
    $active = browser_active($user, $now);
    $start = $active ? (int) $user['browser_until'] : $now;
    return [
        'browser_until' => $start + $plan['days'] * 86400,
        'browser_profiles' => $active ? max((int) $user['browser_profiles'], $plan['profiles']) : $plan['profiles'],
        'browser_devices' => $active ? max((int) $user['browser_devices'], $plan['devices']) : $plan['devices'],
        'browser_plan' => $plan['short'],
    ];
}

function apply_browser_plan(array $user, array $plan): array
{
    $f = browser_renewal($user, $plan, time());
    db()->prepare('UPDATE users SET browser_until = ?, browser_profiles = ?, browser_devices = ?, browser_plan = ? WHERE id = ?')
        ->execute([$f['browser_until'], $f['browser_profiles'], $f['browser_devices'], $f['browser_plan'], $user['id']]);
    return $f;
}

function browser_rows(array $fields): array
{
    return [
        'Plan' => 'Veilo Browser ' . $fields['browser_plan'],
        'Profiles' => (string) $fields['browser_profiles'],
        'Computers' => (string) $fields['browser_devices'],
        'Valid until' => date('j M Y, H:i', (int) $fields['browser_until']),
    ];
}

function email_browser_active(array $user, array $fields, ?array $order): void
{
    $rows = browser_rows($fields);
    if ($order) {
        $rows = ['Order' => '#' . $order['id'], 'Paid' => money((float) $order['amount'], $order['currency'])] + $rows;
    }
    $paras = [
        $order ? 'We received your payment and your Veilo Browser subscription is active.'
               : 'Your Veilo Browser free trial is active.' . (!empty($user['client_email']) ? ' In the app, open Proxies and click "Veilo proxies" to add your Veilo connection.' : ''),
        'Open Veilo Browser and sign in with this email and your account password. If the app is already open, it picks up the change within a few minutes, or right away from Settings > Account > Refresh.',
    ];
    mail_template((string) $user['email'],
        $order ? 'Payment received — Veilo Browser is active' : 'Your Veilo Browser trial is active',
        $order ? 'You are all set' : 'Your free trial has started',
        $paras, $rows, ['Download Veilo Browser', site_url('/browser.php#download')]);
}

// ---------- signed licenses ----------

/**
 * [private PEM, public SPKI DER] P-256 key, created once and kept in the private config file.
 * ECDSA through OpenSSL because shared hosting often lacks the sodium extension.
 */
function browser_keys(): array
{
    $pem = (string) cfg('browser_sign_key', '');
    if ($pem === '') {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (!$key || !openssl_pkey_export($key, $pem)) {
            throw new RuntimeException('Could not create the license signing key: ' . openssl_error_string());
        }
        $cfg = config();
        $cfg['browser_sign_key'] = $pem;
        save_config($cfg);
    }
    $details = openssl_pkey_get_details(openssl_pkey_get_private($pem));
    $der = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $details['key']));
    return [$pem, $der];
}

function b64url(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

/** "payload.signature", both base64url; the payload is the JSON the app reads. */
function browser_license(array $user, string $deviceId, ?int $now = null): string
{
    $now ??= time();
    $until = (int) $user['browser_until'];
    $payload = json_encode([
        'v' => 1,
        'sub' => (int) $user['id'],
        'email' => (string) $user['email'],
        'plan' => (string) $user['browser_plan'],
        'profiles' => (int) $user['browser_profiles'],
        'until' => $until,
        'device' => $deviceId,
        'iat' => $now,
        // The app works offline until exp, so exp never outlives the subscription.
        'exp' => min($until, $now + BROWSER_LICENSE_TTL),
    ], JSON_UNESCAPED_SLASHES);
    [$pem] = browser_keys();
    if (!openssl_sign($payload, $sig, $pem, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Could not sign the license.');
    }
    return b64url($payload) . '.' . b64url($sig);
}

function browser_account(array $user): array
{
    return [
        'email' => (string) $user['email'],
        'active' => browser_active($user),
        'plan' => (string) $user['browser_plan'],
        'profiles' => (int) $user['browser_profiles'],
        'devices' => (int) $user['browser_devices'],
        'until' => (int) $user['browser_until'],
        'trial_used' => (bool) $user['browser_trial_used'],
        'wallet_cents' => (int) ($user['wallet_cents'] ?? 0),
        'features' => account_features($user),
        'premium_url' => site_url('/fingerprints.php'),
        'buy_url' => site_url('/browser.php#pricing'),
    ];
}

/** Everything the app's account card shows: browser plan, wallet, proxy data, premium fingerprints. */
function browser_overview(array $user): array
{
    $proxy = null;
    if (!empty($user['client_email'])) {
        try {
            $panel = Panel::fromConfig();
            sync_location_usage($user, $panel);
            $s = panel_client_stats($panel)[(string) $user['client_email']] ?? null;
            if ($s) {
                $s = with_location_usage($s, $user);
                $used = (int) $s['up'] + (int) $s['down'];
                $total = (int) $s['total'];
                $expiry = (int) $s['expiryTime'];
                $proxy = [
                    'used_bytes' => $used,
                    'total_bytes' => $total,
                    'expiry_ms' => $expiry,
                    'active' => !empty($s['enable']) && ($expiry <= 0 || $expiry > microtime(true) * 1000) && ($total === 0 || $used < $total),
                    'trial' => $user['plan_kind'] === 'trial',
                ];
            }
        } catch (Throwable $e) {
            error_log('Veilo shop: overview usage for user ' . $user['id'] . ' failed: ' . $e->getMessage());
            $proxy = ['error' => 'Could not read your proxy data right now.'];
        }
    }
    $owned = premium_owned((int) $user['id']);
    $catalog = premium_catalog();
    $devices = browser_devices_of((int) $user['id']);
    return [
        'browser' => browser_account($user) + ['devices_used' => count($devices)],
        'wallet_cents' => wallet_balance((int) $user['id']),
        'proxy' => $proxy,
        'premium' => [
            'owned' => count($owned),
            'catalog' => array_values(array_map(static fn ($r) => [
                'code' => $r['code'], 'name' => $r['name'], 'category' => $r['category'], 'browser' => $r['brand'],
                'gpu' => preg_replace('/^ANGLE \([^,]+, (.*?) \(0x.*$/', '$1', (string) $r['gpu_renderer']),
                'price_cents' => (int) $r['price_cents'], 'owned' => in_array($r['code'], $owned, true),
            ], $catalog)),
        ],
        'urls' => [
            'topup' => site_url('/account.php#wallet'),
            'proxies' => site_url('/proxies.php#pricing'),
            'browser' => site_url('/browser.php#pricing'),
            'account' => site_url('/account.php'),
        ],
    ];
}

// ---------- app sessions ----------

function browser_user_by_token(string $token): ?array
{
    if (strlen($token) < 32) {
        return null;
    }
    $q = db()->prepare('SELECT d.id AS session_id, d.device_id, u.* FROM browser_devices d JOIN users u ON u.id = d.user_id WHERE d.token_hash = ?');
    $q->execute([hash('sha256', $token)]);
    return $q->fetch() ?: null;
}

/** New session for a device; the oldest sessions go when the plan's computer limit is reached. */
function browser_open_session(array $user, string $deviceId, string $name): string
{
    $pdo = db();
    $pdo->prepare('DELETE FROM browser_devices WHERE user_id = ? AND device_id = ?')->execute([$user['id'], $deviceId]);
    $limit = max(1, (int) $user['browser_devices']);
    $q = $pdo->prepare('SELECT id FROM browser_devices WHERE user_id = ? ORDER BY last_seen DESC');
    $q->execute([$user['id']]);
    $keep = array_slice($q->fetchAll(PDO::FETCH_COLUMN), 0, $limit - 1);
    $pdo->prepare('DELETE FROM browser_devices WHERE user_id = ?' . ($keep ? ' AND id NOT IN (' . implode(',', array_map('intval', $keep)) . ')' : ''))
        ->execute([$user['id']]);
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO browser_devices(user_id, device_id, name, token_hash, created_at, last_seen, ip) VALUES (?,?,?,?,?,?,?)')
        ->execute([$user['id'], $deviceId, mb_substr($name, 0, 80), hash('sha256', $token), time(), time(), client_ip()]);
    return $token;
}

/**
 * First sign-in to the app starts the browser trial, and the proxy trial too when the
 * account never had a VPN client, so "Veilo proxies" works in the app straight away.
 */
function browser_maybe_start_trial(array $user): array
{
    if ((int) $user['browser_trial_used'] || browser_active($user)) {
        return $user;
    }
    if (empty($user['client_email']) && !$user['trial_used']) {
        start_proxy_trial($user);
        $q = db()->prepare('SELECT * FROM users WHERE id = ?');
        $q->execute([$user['id']]);
        $user = $q->fetch();
    }
    $fields = apply_browser_plan($user, browser_trial());
    db()->prepare('UPDATE users SET browser_trial_used = 1 WHERE id = ?')->execute([$user['id']]);
    $user = array_merge($user, $fields, ['browser_trial_used' => 1]);
    email_browser_active($user, $fields, null);
    track_event('browser_trial', '');
    return $user;
}

function browser_devices_of(int $userId): array
{
    $q = db()->prepare('SELECT id, name, created_at, last_seen FROM browser_devices WHERE user_id = ? ORDER BY last_seen DESC');
    $q->execute([$userId]);
    return $q->fetchAll();
}

/**
 * One vless:// link per exit location the account's package allows, each on its own panel
 * client so browser profiles can use different locations at once. The links are built from
 * the account's subscription (read on the server, so blocked subscription ports don't matter)
 * with the location client's id swapped in.
 */
function browser_veilo_links(array $user): array
{
    $out = ['links' => [], 'active' => false, 'buy_url' => site_url('/#pricing'), 'manage_url' => site_url('/account.php')];
    $url = subscription_url($user);
    if (!$url) {
        return $out;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true], 'ssl' => ['verify_peer' => true]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        $out['error'] = 'Could not load your Veilo connection right now.';
        return $out;
    }
    $text = base64_decode(trim($raw), true);
    $templates = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $text !== false ? $text : $raw)),
        static fn ($l) => str_starts_with($l, 'vless://')));
    if (!$templates) {
        return $out;
    }
    try {
        $panel = Panel::fromConfig();
        ensure_location_clients($user, $panel);
        $stats = panel_client_stats($panel);
        sync_location_usage($user, $panel, $stats);
        $c = $stats[(string) $user['client_email']] ?? [];
        $exp = (int) ($c['expiryTime'] ?? 0);
        $total = (int) ($c['total'] ?? 0);
        $out['active'] = !empty($c['enable']) && ($exp === 0 || $exp > (int) (microtime(true) * 1000))
            && ($total === 0 || (int) ($c['up'] ?? 0) + (int) ($c['down'] ?? 0) < $total);
    } catch (Throwable $e) {
        error_log('Veilo shop: browser locations for user ' . $user['id'] . ' failed: ' . $e->getMessage());
        $out['error'] = 'Could not prepare your Veilo locations right now. Please try again in a minute.';
        return $out;
    }
    $routes = route_rows();
    $many = count($templates) > 1;
    foreach (location_clients_of((int) $user['id']) as $rid => $l) {
        if (!isset($routes[$rid]) || !in_array($rid, allowed_route_ids($user), true)) {
            continue;
        }
        $r = $routes[$rid];
        foreach ($templates as $i => $t) {
            $name = $r['name'] . ($many ? ' #' . ($i + 1) : '');
            $out['links'][] = [
                'name' => $name,
                'country' => badge_country((string) $r['badge']),
                'link' => relabel_vless($t, $l['uuid'], 'Veilo ' . $name),
            ];
        }
    }
    return $out;
}
