<?php
// NOWPayments IPN webhook: verifies the signature, records the payment, provisions once.
require __DIR__ . '/app/bootstrap.php';

$raw = (string) file_get_contents('php://input');
$sig = (string) ($_SERVER['HTTP_X_NOWPAYMENTS_SIG'] ?? '');
if (cfg('np_ipn_secret', '') === '') {
    record_ipn('rejected: no IPN secret is saved on the website (Admin → Settings)');
    http_response_code(401);
    exit('no secret');
}
$data = NowPayments::verifyIpn($raw, $sig);
if ($data === null) {
    record_ipn($sig === '' ? 'rejected: the request had no signature' : 'rejected: signature did not match — the IPN secret on the website differs from the one in NOWPayments');
    http_response_code(401);
    exit('bad signature');
}
try {
    $outcome = apply_payment($data);
    record_ipn('accepted: order #' . (int) ($data['order_id'] ?? 0) . ' is ' . $outcome);
} catch (Throwable $e) {
    record_ipn('accepted but not applied: ' . $e->getMessage());
    http_response_code(404);
    exit('unknown order');
}
echo 'ok';
