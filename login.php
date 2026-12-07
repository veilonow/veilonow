<?php
require __DIR__ . '/app/bootstrap.php';
$next = (string) ($_REQUEST['next'] ?? '/account.php');
if (!str_starts_with($next, '/') || str_starts_with($next, '//')) {
    $next = '/account.php';
}
if (current_user()) {
    redirect($next);
}
$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    $pass = (string) ($_POST['password'] ?? '');
    if (!rate_ok('login', 10, 900)) {
        $error = 'Too many attempts. Wait 15 minutes and try again.';
    } else {
        $q = db()->prepare('SELECT * FROM users WHERE email = ?');
        $q->execute([$email]);
        $u = $q->fetch();
        if ($u && password_verify($pass, $u['pass'])) {
            login_user((int) $u['id']);
            redirect($next);
        }
        $error = 'Wrong email or password.';
    }
}
page_head('Log in');
?>
<div class="narrow card">
  <h2>Welcome back</h2>
  <p class="sub">Log in to see your subscription.</p>
  <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <form class="form" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label for="email">Email</label>
    <input id="email" type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
    <label for="password">Password</label>
    <input id="password" type="password" name="password" required autocomplete="current-password">
    <button class="btn" type="submit">Log in</button>
  </form>
  <p class="center muted" style="margin-top:16px"><a href="/forgot.php">Forgot password?</a> · <a href="/signup.php">Create account</a></p>
</div>
<?php page_foot();
