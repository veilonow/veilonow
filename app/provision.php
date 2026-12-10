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
function apply_plan(array $user, array $plan, ?Panel $panel = null): array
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
            'expiryTime' => !empty($plan['forever']) ? 0 : $nowMs + $plan['days'] * $dayMs,
            'limitIp' => (int) cfg('limit_ip', 0),
            'enable' => !account_suspended($user),
            'comment' => $user['email'],
        ];
        if (cfg('flow', '') !== '') {
            $client['flow'] = cfg('flow');
        }
        $panel->addClient($client, inbound_ids());
        db()->prepare('UPDATE users SET client_email = ?, sub_id = ?, plan_kind = ? WHERE id = ?')
            ->execute([$clientEmail, $subId, $plan['type'], $user['id']]);
        set_plan_routes((int) $user['id'], $plan);
        return $client;
    }

    if ($plan['type'] === 'trial') {
        throw new RuntimeException('The free trial is only for new accounts.');
    }

    // Fold browser-location usage into the main client first, so "data left" is the account's.
    sync_location_usage($user, $panel);
    $current = $panel->clientBySubId((string) $user['sub_id']);
    $fields = renewal_fields($user, $plan, $current ?? [], $nowMs);
    if (account_suspended($user)) {
        $fields['enable'] = false;
    }
    $panel->updateClient((string) $user['client_email'], $fields);
    $panel->resetTraffic((string) $user['client_email']);
    db()->prepare('UPDATE users SET plan_kind = ?, loc_used = 0 WHERE id = ?')->execute([$plan['type'], $user['id']]);
    set_plan_routes((int) $user['id'], $plan);
    $q = db()->prepare('SELECT * FROM users WHERE id = ?');
    $q->execute([$user['id']]);
    sync_location_usage($q->fetch(), $panel);
    return $fields;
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

/**
 * How a purchase changes an existing client. Nothing the customer already paid for is lost:
 * time plans add days, GB packages add their data to what is left, and expiry never moves earlier.
 */
function renewal_fields(array $user, array $plan, array $current, int $nowMs): array
{
    $dayMs = 86400000;
    $c = $current['client'] ?? [];
    $expiry = (int) ($c['expiryTime'] ?? 0);
    $total = (int) ($c['totalGB'] ?? 0);
    $used = (int) ($current['usedTraffic'] ?? 0);
    $timeLeft = $expiry === 0 || $expiry > $nowMs;
    $dataLeft = $total === 0 || $used < $total;
    // A suspended client is switched off but still has what it paid for.
    $active = $c && (!empty($c['enable']) || account_suspended($user)) && $timeLeft && $dataLeft;
    $newEnd = $nowMs + $plan['days'] * $dayMs;

    if ($plan['type'] === 'time') {
        $base = ($active && $user['plan_kind'] === 'time') ? $expiry : $nowMs;
        $end = $base + $plan['days'] * $dayMs;
        return ['totalGB' => 0, 'expiryTime' => $active ? max($end, $expiry) : $end, 'enable' => true];
    }
    $bytes = (int) $plan['bytes'];
    if ($active && $user['plan_kind'] === 'data' && $total > 0) {
        $bytes += $total - $used;
    }
    // 0 = never expires: a forever pack, or an account that already has no end date.
    if (!empty($plan['forever']) || ($active && $expiry === 0)) {
        return ['totalGB' => $bytes, 'expiryTime' => 0, 'enable' => true];
    }
    return ['totalGB' => $bytes, 'expiryTime' => $active ? max($newEnd, $expiry) : $newEnd, 'enable' => true];
}

/**
 * Starts the one-time proxy trial for an account without a VPN client.
 * Returns null on success, or the reason it was not started.
 */
function start_proxy_trial(array $user): ?string
{
    if (account_suspended($user)) {
        return suspended_message($user);
    }
    if (!trial_plan()['enabled'] || $user['trial_used'] || !empty($user['client_email'])) {
        return 'The free trial is only for new accounts. Pick a plan to continue.';
    }
    if (!rate_ok('trial', 1, 86400 * 30)) {
        return 'A free trial was already used from your network. Pick a plan to continue.';
    }
    // Mark first so a double click cannot create two trials.
    $claim = db()->prepare('UPDATE users SET trial_used = 1 WHERE id = ? AND trial_used = 0');
    $claim->execute([$user['id']]);
    if ($claim->rowCount() !== 1) {
        return 'The free trial is already active.';
    }
    try {
        $fields = apply_plan($user, trial_plan());
        $q = db()->prepare('SELECT * FROM users WHERE id = ?');
        $q->execute([$user['id']]);
        email_plan_active($q->fetch(), trial_plan(), $fields);
        track_event('trial_started');
        return null;
    } catch (Throwable $e) {
        db()->prepare('UPDATE users SET trial_used = 0 WHERE id = ?')->execute([$user['id']]);
        db()->prepare("DELETE FROM hits WHERE kind = 'trial' AND ip = ?")->execute([client_ip()]);
        error_log('Veilo shop: trial for user ' . $user['id'] . ' failed: ' . $e->getMessage());
        return 'We could not start your trial right now. Please try again shortly.';
    }
}

/** Provisions a paid order exactly once; safe to call repeatedly. */
/** Unpaid orders can be hidden from the admin list once they are this old (seconds). */
const UNPAID_REMOVE_AFTER = 3 * 3600;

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
        $plan = any_plan((string) $order['plan']);
        if (!$user || !$plan) {
            throw new RuntimeException('Order refers to a missing user or plan.');
        }
        $fields = match ($plan['product'] ?? '') {
            'wallet' => ['balance' => wallet_topup_credit((int) $user['id'], cents((float) $order['amount']), $plan['name'], $orderId)],
            'bundle' => apply_bundle($user, $plan),
            'browser' => apply_browser_plan($user, $plan),
            default => apply_plan($user, $plan),
        };
        $pdo->prepare('UPDATE orders SET error = NULL WHERE id = ?')->execute([$orderId]);
    } catch (Throwable $e) {
        $pdo->prepare('UPDATE orders SET provisioned_at = NULL, error = ? WHERE id = ?')
            ->execute([substr($e->getMessage(), 0, 500), $orderId]);
        error_log('Veilo shop: provisioning order ' . $orderId . ' failed: ' . $e->getMessage());
        email_admin('Activation failed for order #' . $orderId, 'A paid order could not be activated',
            ['Order' => '#' . $orderId, 'Customer' => (string) ($user['email'] ?? '?'), 'Reason' => $e->getMessage(),
             'Fix' => 'Open admin and click Retry activation']);
        return;
    }
    $u->execute([$order['user_id']]);
    $user = $u->fetch();
    $q = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $q->execute([$orderId]);
    $order = $q->fetch();
    $product = $plan['product'] ?? '';
    if ($product === 'wallet') {
        mail_template((string) $user['email'], 'Your Veilo balance was topped up', 'Balance topped up',
            ['We received your payment. Use your balance for any package, browser plan, bundle or premium fingerprint, with no new payment needed.'],
            ['Added' => money((float) $order['amount'], $order['currency']), 'New balance' => money_cents($fields['balance'])],
            ['Open my account', site_url('/account.php#wallet')]);
        $rows = ['Balance now' => money_cents($fields['balance'])];
    } elseif ($product === 'bundle') {
        email_plan_active($user, $plan['package'], $fields['proxy'], $order);
        email_browser_active($user, $fields['browser'], $order);
        $rows = plan_rows($plan['package'], $fields['proxy']);
        foreach (browser_rows($fields['browser']) as $k => $v) {
            $rows['Browser ' . lcfirst($k)] = $v;
        }
    } elseif ($product === 'browser') {
        email_browser_active($user, $fields, $order);
        $rows = browser_rows($fields);
    } else {
        email_plan_active($user, $plan, $fields, $order);
        $rows = plan_rows($plan, $fields);
    }
    email_admin('New sale: ' . $plan['name'] . ' — ' . money((float) $order['amount'], $order['currency']),
        'You made a sale', ['Order' => '#' . $orderId, 'Customer' => $user['email']] + $rows
        + ['Paid' => money((float) $order['amount'], $order['currency']) . ($order['pay_currency'] ? ' in ' . strtoupper((string) $order['pay_currency']) : '')]);
}

/**
 * Applies a NOWPayments payment record (from a signed IPN or our own API lookup) to its order.
 * Returns a short human-readable outcome.
 */
function apply_payment(array $data, ?int $expectOrderId = null): string
{
    $orderId = (int) ($data['order_id'] ?? 0);
    if ($expectOrderId !== null && $orderId !== $expectOrderId) {
        throw new RuntimeException('That payment belongs to order #' . $orderId . ', not #' . $expectOrderId . '.');
    }
    $q = db()->prepare('SELECT * FROM orders WHERE id = ?');
    $q->execute([$orderId]);
    $order = $q->fetch();
    if (!$order) {
        throw new RuntimeException('No order #' . $orderId . ' on this website.');
    }

    $status = (string) ($data['payment_status'] ?? '');
    $paymentId = (string) ($data['payment_id'] ?? '');
    $payCurrency = (string) ($data['pay_currency'] ?? '');
    $priceOk = abs((float) ($data['price_amount'] ?? 0) - (float) $order['amount']) < 0.01
        && strtolower((string) ($data['price_currency'] ?? '')) === strtolower($order['currency']);
    $map = [
        'waiting' => 'pending', 'confirming' => 'pending', 'sending' => 'pending',
        'confirmed' => 'pending', 'partially_paid' => 'partial',
        'failed' => 'failed', 'refunded' => 'refunded', 'expired' => 'expired',
    ];

    if ($status === 'finished' && $priceOk) {
        db()->prepare("UPDATE orders SET status = 'paid', paid_at = COALESCE(paid_at, ?), payment_id = ?, pay_currency = ? WHERE id = ? AND status != 'paid'")
            ->execute([time(), $paymentId, $payCurrency, $orderId]);
        fulfil_order($orderId);
        return 'finished';
    }
    if ($status === 'finished') {
        db()->prepare("UPDATE orders SET status = 'review', payment_id = ?, pay_currency = ?, error = 'Amount or currency does not match the order' WHERE id = ? AND status != 'paid'")
            ->execute([$paymentId, $payCurrency, $orderId]);
        return 'review';
    }
    if ($order['status'] !== 'paid' && isset($map[$status])) {
        db()->prepare('UPDATE orders SET status = ?, payment_id = ?, pay_currency = ? WHERE id = ?')
            ->execute([$map[$status], $paymentId, $payCurrency, $orderId]);
    }
    return $status;
}

/** Remembers the last IPN request so the admin can see whether NOWPayments reaches the site. */
function record_ipn(string $outcome): void
{
    @file_put_contents(DATA_DIR . '/ipn-last.txt', date('j M Y H:i') . ' — ' . $outcome);
}

function last_ipn(): string
{
    return is_file(DATA_DIR . '/ipn-last.txt') ? (string) file_get_contents(DATA_DIR . '/ipn-last.txt') : '';
}
