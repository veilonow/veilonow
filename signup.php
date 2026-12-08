<?php
require __DIR__ . '/app/bootstrap.php';
if (current_user()) {
    redirect('/account.php');
}
$wantTrial = !empty($_REQUEST['trial']);
$plan = (string) ($_REQUEST['plan'] ?? '');
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    $pass = (string) ($_POST['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($pass) < 8) {
        $error = 'Use a password of at least 8 characters.';
    } elseif (empty($_POST['agree'])) {
        $error = 'Please accept the Terms to continue.';
    } elseif (!rate_ok('signup', 5, 3600)) {
        $error = 'Too many sign-ups from your network. Try again in an hour.';
    } else {
        try {
            db()->prepare('INSERT INTO users(email, pass, created_at) VALUES (?,?,?)')
                ->execute([$email, password_hash($pass, PASSWORD_DEFAULT), time()]);
            login_user((int) db()->lastInsertId());
            email_welcome($email);
            track_event('signup');
            if ($wantTrial) {
                redirect('/account.php?start_trial=1');
            }
            if ($plan !== '' && (plan_for_sale($plan) || browser_plan($plan))) {
                redirect('/account.php?buy=' . urlencode($plan));
            }
            flash('Welcome! Your account is ready.');
            redirect('/account.php');
        } catch (PDOException $e) {
            $error = 'An account with this email already exists. Try logging in.';
        }
    }
}
page_head('Create account');
?>
<div class="narrow card">
  <h2>Create your account</h2>
  <p class="sub"><?= $wantTrial ? 'Then your free trial starts right away.' : 'It takes 20 seconds.' ?></p>
  <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <form class="form" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="trial" value="<?= $wantTrial ? '1' : '' ?>">
    <input type="hidden" name="plan" value="<?= e($plan) ?>">
    <label for="email">Email</label>
    <input id="email" type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
    <label for="password">Password</label>
    <input id="password" type="password" name="password" minlength="8" required autocomplete="new-password">
    <label class="check"><input type="checkbox" name="agree" value="1" required> I accept the <a href="/terms.php" target="_blank">Terms</a> and <a href="/privacy.php" target="_blank">Privacy Policy</a>.</label>
    <button class="btn" type="submit"><?= $wantTrial ? 'Create account & start trial' : 'Create account' ?></button>
  </form>
  <p class="center muted" style="margin-top:16px">Already have an account? <a href="/login.php">Log in</a></p>
</div>
<?php page_foot();
