<?php
require __DIR__ . '/app/bootstrap.php';
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    if (rate_ok('forgot', 5, 3600)) {
        $q = db()->prepare('SELECT id FROM users WHERE email = ?');
        $q->execute([$email]);
        if ($id = $q->fetchColumn()) {
            $token = bin2hex(random_bytes(20));
            db()->prepare('UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?')
                ->execute([hash('sha256', $token), time() + 3600, $id]);
            mail_template($email, 'Reset your ' . cfg('site_name', 'Veilo') . ' password', 'Reset your password',
                ['Someone asked to reset the password for this account. The link works for 1 hour.', "If this wasn't you, ignore this email; your password stays the same."],
                [], ['Choose a new password', site_url('/reset.php?t=' . $token)]);
        }
    }
    $sent = true;
}
page_head('Reset password');
?>
<div class="narrow card">
  <h2>Reset your password</h2>
  <?php if ($sent): ?>
    <div class="flash ok">If that email has an account, a reset link is on its way. Check your spam folder too.</div>
  <?php else: ?>
    <p class="sub">We'll email you a link to choose a new one.</p>
    <form class="form" method="post">
      <?= csrf_field() ?>
      <label for="email">Email</label>
      <input id="email" type="email" name="email" required autocomplete="email">
      <button class="btn" type="submit">Send reset link</button>
    </form>
  <?php endif; ?>
</div>
<?php page_foot();
