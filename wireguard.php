<?php
// Customer turns WireGuard on or off, or downloads their .conf file.
require __DIR__ . '/app/bootstrap.php';
$user = require_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isset($_GET['download']) && !empty($user['wg_on']) && (string) $user['wg_conf'] !== '') {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="veilo.conf"');
        header('Cache-Control: no-store');
        echo $user['wg_conf'];
        exit;
    }
    redirect('/account.php#wireguard');
}
require_csrf();
if (!rate_ok('wireguard', 10, 3600)) {
    flash('Too many changes. Please wait a few minutes.', 'err');
    redirect('/account.php#wireguard');
}
try {
    if (($_POST['action'] ?? '') === 'off') {
        wireguard_turn_off($user);
        flash('Devices using it will stop connecting within a minute.', 'ok', '✓ WireGuard turned off');
    } else {
        wireguard_turn_on($user);
        flash('Download the file or scan the QR code in the WireGuard app. It works within a minute.', 'ok', '✓ WireGuard ready');
    }
} catch (Throwable $e) {
    flash($e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again shortly.', 'err');
}
redirect('/account.php#wireguard');
