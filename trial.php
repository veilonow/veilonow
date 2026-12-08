<?php
require __DIR__ . '/app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/account.php');
}
require_csrf();
$user = require_user();

$error = start_proxy_trial($user);
if ($error === null) {
    flash('Your free trial is active. Scan the QR code below in your VPN app.');
} else {
    flash($error, 'err');
}
redirect('/account.php');
