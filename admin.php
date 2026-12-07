<?php
require __DIR__ . '/app/bootstrap.php';
start_session();

if (!is_configured()) {
    redirect('/setup.php');
}

$error = '';
if (!is_admin()) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        if (!rate_ok('admin', 8, 900)) {
            $error = 'Too many attempts. Wait 15 minutes.';
        } elseif (hash_equals(strtolower((string) cfg('admin_email', '')), strtolower(trim((string) ($_POST['email'] ?? ''))))
            && password_verify((string) ($_POST['password'] ?? ''), (string) cfg('admin_pass_hash', ''))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            redirect('/admin.php');
        } else {
            $error = 'Wrong admin email or password.';
        }
    }
    page_head('Admin');
    ?>
    <div class="narrow card">
      <h2>Admin</h2>
      <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
      <form class="form" method="post">
        <?= csrf_field() ?>
        <label>Admin email</label><input type="email" name="email" required>
        <label>Password</label><input type="password" name="password" required>
        <button class="btn" type="submit">Log in</button>
      </form>
    </div>
    <?php
    page_foot();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (($_POST['action'] ?? '') === 'retry') {
        fulfil_order((int) ($_POST['order'] ?? 0));
        flash('Retried activation for order #' . (int) $_POST['order'] . '.');
    } elseif (($_POST['action'] ?? '') === 'logout') {
        unset($_SESSION['admin']);
        redirect('/');
    }
    redirect('/admin.php');
}

$stats = db()->query("SELECT
    (SELECT COUNT(*) FROM users) AS users,
    (SELECT COUNT(*) FROM users WHERE client_email IS NOT NULL) AS customers,
    (SELECT COUNT(*) FROM orders WHERE status = 'paid') AS paid,
    (SELECT COALESCE(SUM(amount),0) FROM orders WHERE status = 'paid') AS revenue,
    (SELECT COALESCE(SUM(amount),0) FROM orders WHERE status = 'paid' AND paid_at > " . (time() - 30 * 86400) . ") AS revenue30")->fetch();
$orders = db()->query('SELECT o.*, u.email FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 50')->fetchAll();
$users = db()->query('SELECT * FROM users ORDER BY id DESC LIMIT 50')->fetchAll();

page_head('Admin');
?>
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
  <h1 style="font-size:32px; margin:10px 0">Admin</h1>
  <div style="display:flex; gap:8px">
    <a class="btn small ghost" href="/setup.php">Settings</a>
    <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="btn small ghost" type="submit">Log out</button></form>
  </div>
</div>

<div class="stats" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr))">
  <div><b><?= (int) $stats['users'] ?></b><span>Accounts</span></div>
  <div><b><?= (int) $stats['customers'] ?></b><span>With a VPN user</span></div>
  <div><b><?= (int) $stats['paid'] ?></b><span>Paid orders</span></div>
  <div><b><?= e(money((float) $stats['revenue30'])) ?></b><span>Revenue, 30 days</span></div>
  <div><b><?= e(money((float) $stats['revenue'])) ?></b><span>Revenue, all time</span></div>
</div>

<h2 style="text-align:left; font-size:22px; margin-top:30px">Orders</h2>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>#</th><th>Date</th><th>Customer</th><th>Plan</th><th>Amount</th><th>Status</th><th></th></tr>
    <?php foreach ($orders as $o): ?>
      <tr>
        <td><?= (int) $o['id'] ?></td>
        <td><?= e(date('j M H:i', (int) $o['created_at'])) ?></td>
        <td><?= e($o['email']) ?></td>
        <td><?= e(plan($o['plan'])['name'] ?? $o['plan']) ?></td>
        <td><?= e(money((float) $o['amount'], $o['currency'])) ?><?= $o['pay_currency'] ? ' <span class="muted">(' . e(strtoupper($o['pay_currency'])) . ')</span>' : '' ?></td>
        <td><span class="pill <?= e($o['status']) ?>"><?= e($o['status']) ?></span><?php if ($o['error']): ?><div class="muted" style="font-size:12px; max-width:260px"><?= e($o['error']) ?></div><?php endif; ?></td>
        <td><?php if ($o['status'] === 'paid' && !$o['provisioned_at']): ?>
          <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="retry"><input type="hidden" name="order" value="<?= (int) $o['id'] ?>"><button class="btn small" type="submit">Retry activation</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$orders): ?><tr><td colspan="7" class="muted">No orders yet.</td></tr><?php endif; ?>
  </table>
</div>

<h2 style="text-align:left; font-size:22px; margin-top:30px">Accounts</h2>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>#</th><th>Email</th><th>Joined</th><th>Panel user</th><th>Plan type</th><th>Trial</th></tr>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><?= (int) $u['id'] ?></td>
        <td><?= e($u['email']) ?></td>
        <td><?= e(date('j M Y', (int) $u['created_at'])) ?></td>
        <td><?= e($u['client_email'] ?? '—') ?></td>
        <td><?= e($u['plan_kind'] ?? '—') ?></td>
        <td><?= $u['trial_used'] ? 'used' : '—' ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php page_foot();
