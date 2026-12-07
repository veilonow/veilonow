<?php
require __DIR__ . '/app/bootstrap.php';
$token = (string) ($_REQUEST['t'] ?? '');
$q = db()->prepare('SELECT id FROM users WHERE reset_token = ? AND reset_expires > ?');
$q->execute([hash('sha256', $token), time()]);
$uid = $token !== '' ? $q->fetchColumn() : false;
$error = '';
if ($uid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $pass = (string) ($_POST['password'] ?? '');
    if (strlen($pass) < 8) {
        $error = 'Use a password of at least 8 characters.';
    } else {
        db()->prepare('UPDATE users SET pass = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?')
            ->execute([password_hash($pass, PASSWORD_DEFAULT), $uid]);
        login_user((int) $uid);
        flash('Your password was changed.');
        redirect('/account.php');
    }
}
page_head('Choose a new password');
?>
<div class="narrow card">
  <h2>Choose a new password</h2>
  <?php if (!$uid): ?>
    <div class="flash err">This link is invalid or has expired. <a href="/forgot.php">Request a new one</a>.</div>
  <?php else: ?>
    <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
    <form class="form" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="t" value="<?= e($token) ?>">
      <label for="password">New password</label>
      <input id="password" type="password" name="password" minlength="8" required autocomplete="new-password">
      <button class="btn" type="submit">Save password</button>
    </form>
  <?php endif; ?>
</div>
<?php page_foot();
