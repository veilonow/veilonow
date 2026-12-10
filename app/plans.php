<?php
declare(strict_types=1);

// Packages live in the database and are edited at /admin-packages.php.
// gb = 0 means unlimited data (days stack on renewal); gb > 0 is a data allowance for N days.
const GB = 1073741824;

function package_row_to_plan(array $r): array
{
    $gb = (float) $r['gb'];
    return [
        'id' => (int) $r['id'],
        'code' => $r['code'],
        'type' => $gb > 0 ? 'data' : 'time',
        // A data package with 0 days never expires: its GB last until used.
        'forever' => $gb > 0 && (int) $r['days'] === 0,
        'name' => $r['name'],
        'days' => (int) $r['days'],
        'gb' => $gb,
        'bytes' => (int) round($gb * GB),
        'price' => (float) $r['price'],
        'note' => (string) $r['note'],
        'popular' => (bool) $r['popular'],
        'enabled' => (bool) $r['enabled'],
        'routes' => csv_ids((string) $r['routes']),
    ];
}

/** Enabled packages for sale, keyed by code, in display order. */
function plans(): array
{
    $out = [];
    foreach (db()->query('SELECT * FROM packages WHERE enabled = 1 ORDER BY sort, id') as $r) {
        $out[$r['code']] = package_row_to_plan($r);
    }
    return $out;
}

/** Any package by code, including disabled ones (old orders refer to them). */
function plan(string $code): ?array
{
    if ($code === '') {
        return null;
    }
    $q = db()->prepare('SELECT * FROM packages WHERE code = ?');
    $q->execute([$code]);
    $r = $q->fetch();
    return $r ? package_row_to_plan($r) : null;
}

function plan_for_sale(string $code): ?array
{
    $p = plan($code);
    return $p && $p['enabled'] ? $p : null;
}

function trial_plan(): array
{
    $days = max(1, (int) cfg('trial_days', 1));
    $gb = max(0.1, (float) cfg('trial_gb', 1));
    return [
        'type' => 'trial', 'code' => 'trial', 'name' => 'Free trial', 'days' => $days, 'gb' => $gb,
        'bytes' => (int) round($gb * GB), 'price' => 0.0,
        'note' => $days . ' day' . ($days > 1 ? 's' : '') . ' · ' . rtrim(rtrim(number_format($gb, 1), '0'), '.') . ' GB',
        'routes' => csv_ids((string) cfg('trial_routes', '')),
        'enabled' => (bool) cfg('trial_enabled', true),
    ];
}

function plan_currency(): string
{
    return 'USD';
}

function csv_ids(string $csv): array
{
    return array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,]+/', $csv)))));
}

function seed_packages(PDO $pdo): void
{
    if ((int) $pdo->query('SELECT COUNT(*) FROM packages')->fetchColumn() > 0) {
        return;
    }
    $seed = package_lineup();
    $ins = $pdo->prepare('INSERT INTO packages(code, name, days, gb, price, note, popular, enabled, sort, routes) VALUES (?,?,?,?,?,?,?,1,?, \'\')');
    foreach ($seed as $i => $s) {
        $ins->execute([$s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $i * 10]);
    }
}

/** code, name, days, GB (0 = unlimited), price in plan_currency(), note, popular */
function package_lineup(): array
{
    return [
        ['g5', 'Starter · 5 GB', 30, 5, 9.99, 'All locations · valid 30 days', 0],
        ['g15', 'Standard · 15 GB', 30, 15, 24.99, 'All locations · valid 30 days', 0],
        ['g30', 'Popular · 30 GB', 30, 30, 39.99, 'All locations · valid 30 days', 1],
        ['g75', 'Pro · 75 GB', 60, 75, 79.99, 'All locations · valid 60 days', 0],
        ['g150', 'Business · 150 GB', 90, 150, 139.99, 'All locations · valid 90 days', 0],
    ];
}

/** One-time switch from the launch lineup to the GB lineup; old packages stay for old orders. */
function migrate_packages_v2(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
    $done = $pdo->prepare("SELECT 1 FROM meta WHERE k = 'packages_v2'");
    $done->execute();
    if ($done->fetchColumn()) {
        return;
    }
    $pdo->beginTransaction();
    $have = $pdo->query("SELECT COUNT(*) FROM packages WHERE code = 'g5'")->fetchColumn();
    if (!$have) {
        $pdo->exec('UPDATE packages SET enabled = 0, popular = 0');
        $ins = $pdo->prepare('INSERT INTO packages(code, name, days, gb, price, note, popular, enabled, sort, routes) VALUES (?,?,?,?,?,?,?,1,?,?)');
        foreach (package_lineup() as $i => $s) {
            $ins->execute([$s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], 100 + $i * 10, '']);
        }
    }
    $pdo->exec("INSERT INTO meta(k, v) VALUES ('packages_v2', '1')");
    $pdo->commit();
}

/** Never-expiring data packs at about 5 per GB (owner's decision, Dec 2026). */
function migrate_packages_forever(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
    if ($pdo->query("SELECT 1 FROM meta WHERE k = 'packages_forever'")->fetchColumn()) {
        return;
    }
    $ins = $pdo->prepare("INSERT INTO packages(code, name, days, gb, price, note, popular, enabled, sort, routes) VALUES (?,?,0,?,?,?,0,1,?,'')");
    foreach ([['f5', 'Forever · 5 GB', 5, 25.00], ['f10', 'Forever · 10 GB', 10, 50.00], ['f25', 'Forever · 25 GB', 25, 125.00]] as $i => $s) {
        $ins->execute([$s[0], $s[1], $s[2], $s[3], 'Never expires · all locations', 500 + $i * 10]);
    }
    $pdo->exec("INSERT INTO meta(k, v) VALUES ('packages_forever', '1')");
}

/** Proxy trial raised to match the 3-day browser trial (owner's decision, Dec 2026). */
function migrate_trial_v2(PDO $pdo): void
{
    if ($pdo->query("SELECT 1 FROM meta WHERE k = 'trial_v2'")->fetchColumn()) {
        return;
    }
    if (is_configured()) {
        $cfg = config();
        $cfg['trial_days'] = 3;
        $cfg['trial_gb'] = 0.5;
        save_config($cfg);
    }
    $pdo->exec("INSERT INTO meta(k, v) VALUES ('trial_v2', '1')");
}

/** Lite VPN (direct route only) is withdrawn; kept as a disabled row for its old orders. */
function migrate_packages_v3(PDO $pdo): void
{
    $done = $pdo->query("SELECT 1 FROM meta WHERE k = 'packages_v3'")->fetchColumn();
    if ($done) {
        return;
    }
    $pdo->exec("UPDATE packages SET enabled = 0, popular = 0 WHERE code = 'lite'");
    $pdo->exec("INSERT INTO meta(k, v) VALUES ('packages_v3', '1')");
}
