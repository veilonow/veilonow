<?php
// NOWPayments IPN webhook: verifies the signature, records the payment, provisions once.
require __DIR__ . '/app/bootstrap.php';

$raw = (string) file_get_contents('php://input');
$data = NowPayments::verifyIpn($raw, (string) ($_SERVER['HTTP_X_NOWPAYMENTS_SIG'] ?? ''));
if ($data === null) {
    http_response_code(401);
    exit('bad signature');
}

$orderId = (int) ($data['order_id'] ?? 0);
$q = db()->prepare('SELECT * FROM orders WHERE id = ?');
$q->execute([$orderId]);
$order = $q->fetch();
if (!$order) {
    http_response_code(404);
    exit('unknown order');
}

$status = (string) ($data['payment_status'] ?? '');
$priceOk = abs((float) ($data['price_amount'] ?? 0) - (float) $order['amount']) < 0.01
    && strtolower((string) ($data['price_currency'] ?? '')) === strtolower($order['currency']);

$map = [
    'waiting' => 'pending', 'confirming' => 'pending', 'sending' => 'pending',
    'confirmed' => 'pending', 'partially_paid' => 'partial',
    'failed' => 'failed', 'refunded' => 'refunded', 'expired' => 'expired',
];

if ($status === 'finished' && $priceOk) {
    db()->prepare("UPDATE orders SET status = 'paid', paid_at = COALESCE(paid_at, ?), payment_id = ?, pay_currency = ? WHERE id = ? AND status != 'paid'")
        ->execute([time(), (string) ($data['payment_id'] ?? ''), (string) ($data['pay_currency'] ?? ''), $orderId]);
    fulfil_order($orderId);
} elseif ($order['status'] !== 'paid' && isset($map[$status])) {
    db()->prepare('UPDATE orders SET status = ?, payment_id = ?, pay_currency = ? WHERE id = ?')
        ->execute([$map[$status], (string) ($data['payment_id'] ?? ''), (string) ($data['pay_currency'] ?? ''), $orderId]);
} elseif ($status === 'finished' && !$priceOk) {
    db()->prepare("UPDATE orders SET status = 'review', error = 'Amount or currency mismatch in IPN' WHERE id = ?")->execute([$orderId]);
}
echo 'ok';
