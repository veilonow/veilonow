<?php
// Signs one Veilo Browser computer out of the customer's account.
require __DIR__ . '/app/bootstrap.php';
$user = require_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    db()->prepare('DELETE FROM browser_devices WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['id'] ?? 0), $user['id']]);
    flash('That computer is signed out of Veilo Browser.');
}
redirect('/account.php#browser');
