<?php
declare(strict_types=1);

function inbound_ids(): array
{
    $ids = array_filter(array_map('intval', preg_split('/[\s,]+/', (string) cfg('inbound_ids', ''))));
    if (!$ids) {
        throw new RuntimeException('No inbound selected in settings.');
    }
    return array_values($ids);
}

function subscription_url(array $user): ?string
{
    if (empty($user['sub_id'])) {
        return null;
    }
    $base = rtrim((string) cfg('sub_base', ''), '/');
    return $base === '' ? null : $base . '/' . $user['sub_id'];
}

/**
 * Applies a plan to the user's panel client, creating the client on first use.
 * time: unlimited data, days added on top of any time left; data: fresh allowance for N days; trial: new client only.
 */
function apply_plan(array $user, array $plan, ?Panel $panel = null): void
{
    $panel ??= Panel::fromConfig();
    $nowMs = (int) (microtime(true) * 1000);
    $dayMs = 86400000;

    if (empty($user['client_email'])) {
        $clientEmail = 'vn' . $user['id'] . '-' . bin2hex(random_bytes(3));
        $subId = bin2hex(random_bytes(8));
        $client = [
            'email' => $clientEmail,
            'subId' => $subId,
            'totalGB' => (int) $plan['bytes'],
            'expiryTime' => $nowMs + $plan['days'] * $dayMs,
            'limitIp' => (int) cfg('limit_ip', 0),
            'enable' => true,
            'comment' => $user['email'],
        ];
        if (cfg('flow', '') !== '') {
            $client['flow'] = cfg('flow');
        }
        $panel->addClient($client, inbound_ids());
        db()->prepare('UPDATE users SET client_email = ?, sub_id = ?, plan_kind = ? WHERE id = ?')
            ->execute([$clientEmail, $subId, $plan['type'], $user['id']]);
        set_plan_routes((int) $user['id'], $plan);
        return;
    }

    if ($plan['type'] === 'trial') {
        throw new RuntimeException('The free trial is only for new accounts.');
    }

    $current = $panel->clientBySubId((string) $user['sub_id']);
    $currentExpiry = (int) ($current['client']['expiryTime'] ?? 0);

    if ($plan['type'] === 'time') {
        $base = ($user['plan_kind'] === 'time' && $currentExpiry > $nowMs) ? $currentExpiry : $nowMs;
        $fields = ['totalGB' => 0, 'expiryTime' => $base + $plan['days'] * $dayMs, 'enable' => true];
    } else {
        $fields = ['totalGB' => (int) $plan['bytes'], 'expiryTime' => $nowMs + $plan['days'] * $dayMs, 'enable' => true];
    }
    $panel->updateClient((string) $user['client_email'], $fields);
    $panel->resetTraffic((string) $user['client_email']);
    db()->prepare('UPDATE users SET plan_kind = ? WHERE id = ?')->execute([$plan['type'], $user['id']]);
    set_plan_routes((int) $user['id'], $plan);
}

/** Stores which routes the new package allows, keeps the customer's pick when still allowed, then syncs the panel. */
function set_plan_routes(int $userId, array $plan): void
{
    db()->prepare('UPDATE users SET allowed_routes = ? WHERE id = ?')
        ->execute([implode(',', $plan['routes'] ?? []), $userId]);
    $q = db()->prepare('SELECT * FROM users WHERE id = ?');
    $q->execute([$userId]);
    $user = $q->fetch();
    db()->prepare('UPDATE users SET route_id = ? WHERE id = ?')->execute([user_route_id($user), $userId]);
    try_sync_routing();
}

/** Provisions a paid order exactly once; safe to call repeatedly. */
function fulfil_order(int $orderId): void
{
    $pdo = db();
    $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND status = 'paid' AND provisioned_at IS NULL");
    $q->execute([$orderId]);
    $order = $q->fetch();
    if (!$order) {
        $pdo->commit();
        return;
    }
    // Claim the order first so a concurrent IPN retry cannot provision it twice.
    $pdo->prepare('UPDATE orders SET provisioned_at = ? WHERE id = ?')->execute([time(), $orderId]);
    $pdo->commit();

    try {
        $u = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $u->execute([$order['user_id']]);
        $user = $u->fetch();
        $plan = plan((string) $order['plan']);
        if (!$user || !$plan) {
            throw new RuntimeException('Order refers to a missing user or plan.');
        }
        apply_plan($user, $plan);
        $pdo->prepare('UPDATE orders SET error = NULL WHERE id = ?')->execute([$orderId]);
    } catch (Throwable $e) {
        $pdo->prepare('UPDATE orders SET provisioned_at = NULL, error = ? WHERE id = ?')
            ->execute([substr($e->getMessage(), 0, 500), $orderId]);
        error_log('Veilo shop: provisioning order ' . $orderId . ' failed: ' . $e->getMessage());
    }
}
