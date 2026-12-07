<?php
require __DIR__ . '/app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/account.php');
}
require_csrf();
$user = require_user();

if (!trial_plan()['enabled'] || $user['trial_used'] || !empty($user['client_email'])) {
    flash('The free trial is only for new accounts. Pick a plan to continue.', 'err');
    redirect('/account.php');
}
if (!rate_ok('trial', 1, 86400 * 30)) {
    flash('A free trial was already used from your network. Pick a plan to continue.', 'err');
    redirect('/account.php');
}

// Mark first so a double click cannot create two trials.
$claim = db()->prepare('UPDATE users SET trial_used = 1 WHERE id = ? AND trial_used = 0');
$claim->execute([$user['id']]);
if ($claim->rowCount() !== 1) {
    redirect('/account.php');
}
try {
    $fields = apply_plan($user, trial_plan());
    email_plan_active(current_user(), trial_plan(), $fields);
    track_event('trial_started');
    flash('Your free trial is active. Scan the QR code below in your VPN app.');
} catch (Throwable $e) {
    db()->prepare('UPDATE users SET trial_used = 0 WHERE id = ?')->execute([$user['id']]);
    db()->prepare("DELETE FROM hits WHERE kind = 'trial' AND ip = ?")->execute([client_ip()]);
    error_log('Veilo shop: trial for user ' . $user['id'] . ' failed: ' . $e->getMessage());
    flash('We could not start your trial right now. Please try again shortly.', 'err');
}
redirect('/account.php');
