<?php
// Customer turns their SOCKS5 login on or off.
require __DIR__ . '/app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/account.php#socks');
}
require_csrf();
$user = require_user();
if (!rate_ok('socks', 10, 3600)) {
    flash('Too many changes. Please wait a few minutes.', 'err');
    redirect('/account.php#socks');
}
try {
    if (($_POST['action'] ?? '') === 'off') {
        socks_turn_off($user);
        flash('Tools using it will stop connecting within a minute.', 'ok', '✓ SOCKS5 login turned off');
    } else {
        socks_turn_on($user);
        flash('It starts working within a minute. Copy it into your tool below.', 'ok', '✓ SOCKS5 login ready');
    }
} catch (Throwable $e) {
    flash($e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again shortly.', 'err');
}
redirect('/account.php#socks');
