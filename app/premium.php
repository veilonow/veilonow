<?php
declare(strict_types=1);

// Premium fingerprints: device profiles modelled on real, popular computers, where the
// graphics card, CPU thread count and Windows version all match that model. Free presets
// pick a random card per profile; premium ones always report this model's own hardware.
// Bought with the wallet, delivered to the app through browser-api.php.

function premium_tables(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS premium_fps (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        category TEXT NOT NULL,
        platform TEXT NOT NULL DEFAULT \'Windows\',
        brand TEXT NOT NULL DEFAULT \'Chrome\',
        platform_version TEXT NOT NULL DEFAULT \'15.0.0\',
        cores INTEGER NOT NULL,
        memory INTEGER NOT NULL,
        gpu_vendor TEXT NOT NULL,
        gpu_renderer TEXT NOT NULL,
        price_cents INTEGER NOT NULL DEFAULT 100,
        enabled INTEGER NOT NULL DEFAULT 1,
        sort INTEGER NOT NULL DEFAULT 0
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS user_fps (
        user_id INTEGER NOT NULL REFERENCES users(id),
        fp_code TEXT NOT NULL,
        created_at INTEGER NOT NULL,
        PRIMARY KEY (user_id, fp_code)
    )');
    if ((int) $pdo->query('SELECT COUNT(*) FROM premium_fps')->fetchColumn() > 0) {
        premium_price_v2($pdo);
        return;
    }
    $ins = $pdo->prepare('INSERT INTO premium_fps(code, name, category, brand, platform_version, cores, memory, gpu_vendor, gpu_renderer, sort) VALUES (?,?,?,?,?,?,?,?,?,?)');
    foreach (premium_seed() as $i => $d) {
        [$code, $name, $cat, $brand, $pv, $cores, $mem, $vendor, $model] = $d;
        $renderer = 'ANGLE (' . $vendor . ', ' . $model . ' Direct3D11 vs_5_0 ps_5_0, D3D11)';
        $ins->execute([$code, $name, $cat, $brand, $pv, $cores, $mem, 'Google Inc. (' . $vendor . ')', $renderer, $i * 10]);
    }
    premium_price_v2($pdo);
}

/** Every premium fingerprint at $0.80 (owner's decision, Dec 2026); later admin edits stay. */
function premium_price_v2(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
    if ($pdo->query("SELECT 1 FROM meta WHERE k = 'premium_price_v2'")->fetchColumn()) {
        return;
    }
    $pdo->exec('UPDATE premium_fps SET price_cents = 80');
    $pdo->exec("INSERT INTO meta(k, v) VALUES ('premium_price_v2', '1')");
}

/** code, name, category, browser, Windows UA-CH version, threads, RAM GB, GPU vendor, GPU model (with PCI id). */
function premium_seed(): array
{
    $b = 'Business laptops';
    $g = 'Gaming laptops';
    $e = 'Everyday laptops';
    $d = 'Desktops';
    return [
        ['dell-xps13-9320', 'Dell XPS 13 9320', $b, 'Chrome', '15.0.0', 16, 16, 'Intel', 'Intel(R) Iris(R) Xe Graphics (0x000046A6)'],
        ['dell-xps15-9530', 'Dell XPS 15 9530', $b, 'Chrome', '16.0.0', 20, 16, 'NVIDIA', 'NVIDIA GeForce RTX 4050 Laptop GPU (0x000028A1)'],
        ['hp-spectre-x360-14', 'HP Spectre x360 14', $b, 'Chrome', '15.0.0', 12, 16, 'Intel', 'Intel(R) Iris(R) Xe Graphics (0x0000A7A1)'],
        ['lenovo-t14-g3', 'Lenovo ThinkPad T14 Gen 3', $b, 'Edge', '14.0.0', 12, 16, 'Intel', 'Intel(R) Iris(R) Xe Graphics (0x000046A8)'],
        ['lenovo-x1-carbon-g11', 'Lenovo ThinkPad X1 Carbon Gen 11', $b, 'Chrome', '16.0.0', 12, 16, 'Intel', 'Intel(R) Iris(R) Xe Graphics (0x0000A7A1)'],
        ['surface-laptop-5', 'Microsoft Surface Laptop 5', $b, 'Edge', '15.0.0', 12, 8, 'Intel', 'Intel(R) Iris(R) Xe Graphics (0x000046A8)'],
        ['surface-pro-9', 'Microsoft Surface Pro 9', $b, 'Edge', '16.0.0', 12, 16, 'Intel', 'Intel(R) Iris(R) Xe Graphics (0x000046A8)'],
        ['asus-zenbook14-oled', 'ASUS Zenbook 14 OLED', $b, 'Chrome', '16.0.0', 16, 16, 'Intel', 'Intel(R) Iris(R) Xe Graphics (0x0000A7A0)'],
        ['asus-rog-strix-g16', 'ASUS ROG Strix G16', $g, 'Chrome', '16.0.0', 20, 16, 'NVIDIA', 'NVIDIA GeForce RTX 4060 Laptop GPU (0x000028E0)'],
        ['asus-tuf-a15', 'ASUS TUF Gaming A15', $g, 'Chrome', '15.0.0', 16, 16, 'NVIDIA', 'NVIDIA GeForce RTX 4050 Laptop GPU (0x000028A1)'],
        ['lenovo-legion5-pro', 'Lenovo Legion 5 Pro', $g, 'Chrome', '14.0.0', 16, 16, 'NVIDIA', 'NVIDIA GeForce RTX 3070 Laptop GPU (0x000024DD)'],
        ['hp-victus-15', 'HP Victus 15', $g, 'Chrome', '15.0.0', 12, 16, 'NVIDIA', 'NVIDIA GeForce RTX 3050 Laptop GPU (0x000025A2)'],
        ['acer-nitro-5', 'Acer Nitro 5', $g, 'Chrome', '14.0.0', 16, 16, 'NVIDIA', 'NVIDIA GeForce RTX 3050 Ti Laptop GPU (0x000025A0)'],
        ['msi-katana-15', 'MSI Katana 15', $g, 'Chrome', '16.0.0', 16, 16, 'NVIDIA', 'NVIDIA GeForce RTX 4060 Laptop GPU (0x000028E0)'],
        ['dell-inspiron-3520', 'Dell Inspiron 15 3520', $e, 'Chrome', '15.0.0', 12, 8, 'Intel', 'Intel(R) Iris(R) Xe Graphics (0x000046A8)'],
        ['hp-pavilion-15', 'HP Pavilion 15', $e, 'Chrome', '14.0.0', 12, 8, 'AMD', 'AMD Radeon(TM) Graphics (0x00001638)'],
        ['lenovo-ideapad5', 'Lenovo IdeaPad 5', $e, 'Chrome', '15.0.0', 16, 16, 'AMD', 'AMD Radeon(TM) Graphics (0x00001638)'],
        ['acer-aspire-5', 'Acer Aspire 5', $e, 'Chrome', '15.0.0', 12, 8, 'Intel', 'Intel(R) Iris(R) Xe Graphics (0x000046A8)'],
        ['acer-aspire-3-w10', 'Acer Aspire 3 (Windows 10)', $e, 'Chrome', '10.0.0', 8, 8, 'Intel', 'Intel(R) UHD Graphics (0x00009A78)'],
        ['pc-rtx4070', 'Gaming PC · RTX 4070', $d, 'Chrome', '16.0.0', 24, 32, 'NVIDIA', 'NVIDIA GeForce RTX 4070 (0x00002786)'],
        ['pc-rtx3060', 'Gaming PC · RTX 3060', $d, 'Chrome', '15.0.0', 12, 16, 'NVIDIA', 'NVIDIA GeForce RTX 3060 (0x00002504)'],
        ['pc-rx6700xt', 'Gaming PC · RX 6700 XT', $d, 'Chrome', '15.0.0', 16, 32, 'AMD', 'AMD Radeon RX 6700 XT (0x000073DF)'],
        ['pc-rtx4090', 'Workstation · RTX 4090', $d, 'Chrome', '16.0.0', 32, 64, 'NVIDIA', 'NVIDIA GeForce RTX 4090 (0x00002684)'],
        ['dell-optiplex-7090', 'Dell OptiPlex 7090', $d, 'Edge', '10.0.0', 16, 16, 'Intel', 'Intel(R) UHD Graphics 630 (0x00009BC5)'],
        ['hp-elitedesk-800-g6', 'HP EliteDesk 800 G6', $d, 'Edge', '14.0.0', 12, 8, 'Intel', 'Intel(R) UHD Graphics 630 (0x00009BC8)'],
    ];
}

function premium_catalog(bool $enabledOnly = true): array
{
    $sql = 'SELECT * FROM premium_fps' . ($enabledOnly ? ' WHERE enabled = 1' : '') . ' ORDER BY sort, id';
    $out = [];
    foreach (db()->query($sql) as $r) {
        $out[$r['code']] = $r;
    }
    return $out;
}

/** @return string[] codes the account owns */
function premium_owned(int $userId): array
{
    $q = db()->prepare('SELECT fp_code FROM user_fps WHERE user_id = ?');
    $q->execute([$userId]);
    return $q->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Buys the given fingerprints the account does not own yet, from the wallet, in one
 * charge. Returns [bought codes, cents charged]; throws when the balance is too low.
 */
function premium_buy(array $user, array $codes): array
{
    $catalog = premium_catalog();
    $owned = premium_owned((int) $user['id']);
    $todo = array_values(array_filter(array_unique($codes), static fn ($c) => isset($catalog[$c]) && !in_array($c, $owned, true)));
    if (!$todo) {
        return [[], 0];
    }
    $cost = array_sum(array_map(static fn ($c) => (int) $catalog[$c]['price_cents'], $todo));
    $label = count($todo) === 1 ? 'Premium fingerprint: ' . $catalog[$todo[0]]['name'] : count($todo) . ' premium fingerprints';
    if (!wallet_spend((int) $user['id'], $cost, $label)) {
        throw new RuntimeException('Your balance is too low (' . money_cents($cost) . ' needed). Top up your wallet first.');
    }
    $ins = db()->prepare('INSERT OR IGNORE INTO user_fps(user_id, fp_code, created_at) VALUES (?,?,?)');
    foreach ($todo as $c) {
        $ins->execute([$user['id'], $c, time()]);
    }
    track_event('premium_fp', (string) count($todo));
    return [$todo, $cost];
}

/** Library entry the app imports, in the shape of its fingerprints.rs LibraryEntry. */
function premium_entry(array $r): array
{
    return [
        'id' => 'premium-' . $r['code'],
        'label' => $r['name'] . ' · ' . $r['brand'],
        'platform' => $r['platform'],
        'chrome' => $r['brand'],
        'gpu' => preg_replace('/^ANGLE \([^,]+, (.*?) \(0x.*$/', '$1', (string) $r['gpu_renderer']),
        'tag_color' => '#f5b942',
        'builtin' => false,
        'payload' => [
            'name' => $r['name'],
            'premium' => true,
            'navigator' => ['platform' => $r['platform'], 'platform_version' => $r['platform_version'],
                'hardware_concurrency' => (int) $r['cores'], 'device_memory' => min(8, (int) $r['memory'])],
            'client_hints' => ['brand' => $r['brand'], 'platform_version' => $r['platform_version']],
            'pin' => ['platform_version' => $r['platform_version'], 'hardware_concurrency' => (int) $r['cores'],
                'device_memory' => min(8, (int) $r['memory'])],
            'gpu' => ['vendor' => $r['gpu_vendor'], 'renderer' => $r['gpu_renderer']],
        ],
    ];
}
