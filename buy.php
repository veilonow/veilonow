<?php
require __DIR__ . '/app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/#pricing');
}
require_csrf();
$planId = (string) ($_POST['plan'] ?? '');
$p = plan_for_sale($planId);
if (!$p) {
    flash('Please pick a plan.', 'err');
    redirect('/#pricing');
}
$user = current_user();
if (!$user) {
    redirect('/signup.php?plan=' . urlencode($planId));
}
if ($p['type'] === 'data' && $user['plan_kind'] === 'time' && !empty($user['sub_id'])) {
    try {
        $c = Panel::fromConfig()->clientBySubId((string) $user['sub_id']);
        $exp = (int) ($c['client']['expiryTime'] ?? 0);
        if ($exp > microtime(true) * 1000) {
            flash('You already have unlimited data until ' . date('j M Y', intdiv($exp, 1000)) . '. Data packs would replace it, so extend with an unlimited plan instead.', 'err');
            redirect('/account.php#plans');
        }
    } catch (RuntimeException $e) {
        // Panel unreachable: allow the purchase; activation is retried from the admin page if needed.
    }
}
if (!rate_ok('buy', 20, 3600)) {
    flash('Too many checkout attempts. Please wait a little.', 'err');
    redirect('/account.php');
}

db()->prepare("INSERT INTO orders(user_id, plan, amount, currency, status, created_at) VALUES (?,?,?,?, 'pending', ?)")
    ->execute([$user['id'], $planId, $p['price'], plan_currency(), time()]);
$orderId = (int) db()->lastInsertId();

try {
    [$invoiceId, $url] = NowPayments::createInvoice($orderId, (float) $p['price'], plan_currency(),
        cfg('site_name', 'Veilo') . ' — ' . $p['name']);
    db()->prepare('UPDATE orders SET invoice_id = ? WHERE id = ?')->execute([$invoiceId, $orderId]);
    redirect($url);
} catch (RuntimeException $e) {
    error_log('Veilo shop: invoice for order ' . $orderId . ' failed: ' . $e->getMessage());
    db()->prepare("UPDATE orders SET status = 'failed', error = ? WHERE id = ?")->execute([substr($e->getMessage(), 0, 500), $orderId]);
    flash('We could not open the payment page right now. Please try again in a few minutes.', 'err');
    redirect('/account.php');
}
