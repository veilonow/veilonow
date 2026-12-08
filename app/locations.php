<?php
declare(strict_types=1);

// Per-location connections for Veilo Browser. Each allowed route gets its own panel client
// (<client_email>-r<route id>), routed to that route, so every browser profile can pick its
// own exit. The account's main client stays the data ledger: usage on location clients is
// moved onto it (its total shrinks by what they used), and each location client is capped
// at what the account has left. That keeps renewals, reminders and admin data edits exact.

function location_tables(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS location_clients (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id),
        route_id INTEGER NOT NULL,
        email TEXT NOT NULL UNIQUE,
        uuid TEXT NOT NULL,
        created_at INTEGER NOT NULL,
        UNIQUE(user_id, route_id)
    )');
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('loc_used', $cols, true)) {
        // Bytes moved from location clients onto the main client since the last renewal.
        $pdo->exec('ALTER TABLE users ADD COLUMN loc_used INTEGER NOT NULL DEFAULT 0');
    }
}

/** @return array<int, array> location client rows keyed by route id */
function location_clients_of(int $userId): array
{
    $q = db()->prepare('SELECT * FROM location_clients WHERE user_id = ? ORDER BY route_id');
    $q->execute([$userId]);
    $out = [];
    foreach ($q as $r) {
        $out[(int) $r['route_id']] = $r;
    }
    return $out;
}

/** Usage as the customer sees it: what location clients used is shown as used, not as less data. */
function with_location_usage(array $stats, array $user): array
{
    $moved = (int) ($user['loc_used'] ?? 0);
    if ($moved > 0 && (int) ($stats['total'] ?? 0) > 0) {
        $stats['total'] = (int) $stats['total'] + $moved;
        $stats['up'] = (int) ($stats['up'] ?? 0) + $moved;
    }
    return $stats;
}

/** Pure ledger step: new main total and per-location caps from the panel's numbers. */
function location_ledger(int $mainTotal, int $mainUsed, array $locationUsed): array
{
    $moved = array_sum($locationUsed);
    if ($mainTotal === 0) {
        return ['main_total' => 0, 'moved' => 0, 'left' => 0];
    }
    // Never 0 (unlimited on the panel) and never below what the main client already used.
    $newTotal = max($mainTotal - $moved, $mainUsed, 1);
    return ['main_total' => $newTotal, 'moved' => $moved, 'left' => max(0, $newTotal - $mainUsed)];
}

/** Creates a panel client for every allowed route the account does not have one for yet. */
function ensure_location_clients(array $user, Panel $panel): bool
{
    if (empty($user['client_email'])) {
        return false;
    }
    $have = location_clients_of((int) $user['id']);
    $created = false;
    foreach (allowed_route_ids($user) as $rid) {
        if (isset($have[$rid])) {
            continue;
        }
        $email = $user['client_email'] . '-r' . $rid;
        $uuid = uuid4();
        $client = [
            'email' => $email,
            'id' => $uuid,
            'subId' => bin2hex(random_bytes(8)),
            // Disabled until the first sync caps it at the account's remaining data.
            'enable' => false,
            'totalGB' => 1,
            'expiryTime' => 0,
            'limitIp' => (int) cfg('limit_ip', 0),
            'comment' => $user['email'] . ' · location ' . $rid,
        ];
        if (cfg('flow', '') !== '') {
            $client['flow'] = cfg('flow');
        }
        $panel->addClient($client, inbound_ids());
        db()->prepare('INSERT INTO location_clients(user_id, route_id, email, uuid, created_at) VALUES (?,?,?,?,?)')
            ->execute([$user['id'], $rid, $email, $uuid, time()]);
        $created = true;
    }
    if ($created) {
        try_sync_routing();
    }
    return $created;
}

/**
 * Moves location usage onto the main client and copies the account's state (data left,
 * expiry, on/off, allowed routes) to every location client. Safe to run any time.
 */
function sync_location_usage(array $user, Panel $panel, ?array $stats = null): void
{
    $locs = location_clients_of((int) $user['id']);
    if (!$locs || empty($user['client_email'])) {
        return;
    }
    $stats ??= panel_client_stats($panel);
    $main = $stats[(string) $user['client_email']] ?? null;
    if ($main === null) {
        return;
    }
    $mainTotal = (int) $main['total'];
    $mainUsed = (int) $main['up'] + (int) $main['down'];
    $used = [];
    foreach ($locs as $rid => $l) {
        $s = $stats[$l['email']] ?? null;
        $used[$rid] = $s ? (int) $s['up'] + (int) $s['down'] : 0;
    }
    $ledger = location_ledger($mainTotal, $mainUsed, $mainTotal === 0 ? [] : $used);

    if ($ledger['moved'] > 0) {
        // Reset first: a failure after this point loses usage in the customer's favour,
        // never charges it twice.
        foreach ($used as $rid => $bytes) {
            if ($bytes > 0) {
                $panel->resetTraffic($locs[$rid]['email']);
            }
        }
        $panel->updateClient((string) $user['client_email'], ['totalGB' => $ledger['main_total']]);
        db()->prepare('UPDATE users SET loc_used = loc_used + ? WHERE id = ?')->execute([$ledger['moved'], $user['id']]);
    }

    $nowMs = (int) (microtime(true) * 1000);
    $expiry = (int) $main['expiryTime'];
    $live = !empty($main['enable']) && ($expiry <= 0 || $expiry > $nowMs) && ($mainTotal === 0 || $ledger['left'] > 0);
    $allowed = allowed_route_ids($user);
    foreach ($locs as $rid => $l) {
        $want = [
            'totalGB' => $mainTotal === 0 ? 0 : max(1, $ledger['left']),
            'expiryTime' => $expiry,
            'enable' => $live && in_array($rid, $allowed, true),
        ];
        $s = $stats[$l['email']] ?? null;
        $usedNow = $ledger['moved'] > 0 ? 0 : (int) ($s['up'] ?? 0) + (int) ($s['down'] ?? 0);
        $same = $s && (int) $s['total'] === $want['totalGB'] && (int) $s['expiryTime'] === $want['expiryTime']
            && (bool) $s['enable'] === $want['enable'] && $usedNow === 0;
        if (!$same) {
            $panel->updateClient($l['email'], $want);
        }
    }
}

/** Sync every account that has location clients; returns how many were checked. */
function sync_all_locations(?Panel $panel = null): int
{
    $panel ??= Panel::fromConfig();
    $stats = panel_client_stats($panel);
    $users = db()->query('SELECT u.* FROM users u WHERE EXISTS (SELECT 1 FROM location_clients l WHERE l.user_id = u.id)')->fetchAll();
    foreach ($users as $u) {
        try {
            sync_location_usage($u, $panel, $stats);
        } catch (Throwable $e) {
            error_log('Veilo shop: location sync for user ' . $u['id'] . ' failed: ' . $e->getMessage());
        }
    }
    return count($users);
}

function uuid4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** "vless://<uuid>@..." with the uuid and #name swapped, keeping every other setting. */
function relabel_vless(string $link, string $uuid, string $name): string
{
    $link = preg_replace('#^vless://[^@]+@#', 'vless://' . $uuid . '@', $link);
    return preg_replace('/#.*$/', '', $link) . '#' . rawurlencode($name);
}
