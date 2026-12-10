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
    } elseif (($_POST['action'] ?? '') === 'set_route') {
        $uid = (int) ($_POST['user'] ?? 0);
        $routeId = (int) ($_POST['route'] ?? 0);
        $q = db()->prepare('SELECT * FROM users WHERE id = ?');
        $q->execute([$uid]);
        $target = $q->fetch();
        $routes = route_rows();
        if (!$target || empty($target['client_email']) || !isset($routes[$routeId])) {
            flash('Pick an active route for a customer who has a VPN user.', 'err');
        } else {
            // An admin push may go outside the package: the route joins the customer's allowed list.
            $allowed = csv_ids((string) $target['allowed_routes']);
            $newAllowed = $allowed && !in_array($routeId, $allowed, true) ? implode(',', array_merge($allowed, [$routeId])) : (string) $target['allowed_routes'];
            $set = db()->prepare('UPDATE users SET route_id = ?, allowed_routes = ? WHERE id = ?');
            $set->execute([$routeId, $newAllowed, $uid]);
            try {
                sync_routing();
                flash('Their next connections use it; if they are connected now, they need to reconnect once.', 'ok', '✓ ' . $target['email'] . ' moved to ' . trim($routes[$routeId]['badge'] . ' ' . $routes[$routeId]['name']));
            } catch (Throwable $e) {
                $set->execute([$target['route_id'], $target['allowed_routes'], $uid]);
                record_routing_error($e);
                flash('The panel could not be updated, so nothing changed: ' . $e->getMessage(), 'err');
            }
        }
    } elseif (in_array($_POST['action'] ?? '', ['adjust_browser', 'adjust_wallet'], true)) {
        $uid = (int) ($_POST['user'] ?? 0);
        $q = db()->prepare('SELECT * FROM users WHERE id = ?');
        $q->execute([$uid]);
        $target = $q->fetch();
        $sign = ($_POST['op'] ?? '') === 'remove' ? -1 : 1;
        $amount = (float) str_replace(',', '.', (string) ($_POST['amount'] ?? ''));
        if (!$target || $amount <= 0) {
            flash('Enter an amount above 0.', 'err');
        } elseif ($_POST['action'] === 'adjust_browser') {
            $days = (int) round($amount);
            $base = max(time(), (int) $target['browser_until']);
            $until = $sign > 0 ? $base + $days * 86400 : max(time(), (int) $target['browser_until'] - $days * 86400);
            // Days given to an account that never had a plan come with Solo-sized limits.
            db()->prepare("UPDATE users SET browser_until = ?, browser_profiles = ?, browser_devices = ?, browser_plan = CASE WHEN browser_plan = '' THEN 'Gift' ELSE browser_plan END WHERE id = ?")
                ->execute([$until, (int) $target['browser_profiles'] ?: 10, (int) $target['browser_devices'] ?: 1, $uid]);
            flash('Veilo Browser now runs until ' . date('j M Y', $until) . '.', 'ok', '✓ ' . ($sign > 0 ? 'Added' : 'Removed') . " $days days for " . $target['email']);
        } else {
            $balance = wallet_credit($uid, $sign * cents($amount), 'admin', trim((string) ($_POST['note'] ?? '')) ?: ($sign > 0 ? 'Credit from Veilo' : 'Correction by Veilo'));
            flash('Their balance is now ' . money_cents($balance) . '.', 'ok', '✓ ' . ($sign > 0 ? 'Added ' : 'Removed ') . money($amount) . ' for ' . $target['email']);
        }
    } elseif (in_array($_POST['action'] ?? '', ['suspend', 'resume', 'block_socks', 'allow_socks', 'revoke_browser', 'iphone_on', 'iphone_off', 'traffic_on', 'traffic_off', 'delete_account'], true)) {
        $action = (string) $_POST['action'];
        try {
            $target = reload_user((int) ($_POST['user'] ?? 0));
            if ($action === 'suspend') {
                suspend_account($target, (string) ($_POST['note'] ?? ''));
                flash('Their proxies stop within a minute and Veilo Browser is signed out. Their data is kept; their plan days keep counting.', 'ok', '✓ Suspended ' . $target['email']);
            } elseif ($action === 'resume') {
                resume_account($target);
                flash('Their proxies work again within a minute; they sign in to Veilo Browser again.', 'ok', '✓ Resumed ' . $target['email']);
            } elseif ($action === 'block_socks' || $action === 'allow_socks') {
                set_socks_blocked($target, $action === 'block_socks');
                flash($action === 'block_socks' ? 'Their SOCKS5 login stops within a minute and they cannot turn it back on.' : 'They can turn SOCKS5 on again from their account page.',
                    'ok', '✓ SOCKS5 ' . ($action === 'block_socks' ? 'blocked' : 'allowed') . ' for ' . $target['email']);
            } elseif ($action === 'delete_account') {
                if (trim((string) ($_POST['confirm'] ?? '')) !== $target['email']) {
                    throw new RuntimeException('Type the customer\'s email to confirm the delete.');
                }
                admin_delete_account($target);
                flash('Their VPN users, devices, wallet and history are gone. Paid orders stay in the revenue figures.', 'ok', '✓ Deleted ' . $target['email']);
            } elseif ($action === 'iphone_on' || $action === 'iphone_off') {
                set_beta_feature($target, 'iphone', $action === 'iphone_on');
                flash($action === 'iphone_on' ? 'The iPhone (beta) page appears in their Veilo Browser at its next refresh (or after signing in again).' : 'The iPhone (beta) page is hidden for them again.',
                    'ok', '✓ iPhone beta ' . ($action === 'iphone_on' ? 'on' : 'off') . ' for ' . $target['email']);
            } elseif ($action === 'traffic_on' || $action === 'traffic_off') {
                set_beta_feature($target, 'traffic', $action === 'traffic_on');
                flash($action === 'traffic_on' ? 'The Traffic (beta) inspector appears in their Veilo Browser at its next refresh (or after signing in again).' : 'The Traffic (beta) inspector is hidden for them again.',
                    'ok', '✓ Traffic beta ' . ($action === 'traffic_on' ? 'on' : 'off') . ' for ' . $target['email']);
            } else {
                revoke_browser_licence($target);
                flash('Their browser plan has ended and every computer is signed out. Their proxies are not affected.', 'ok', '✓ Browser licence revoked for ' . $target['email']);
            }
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'err');
        } catch (Throwable $e) {
            flash('The change was saved here, but the panel could not be updated: ' . $e->getMessage(), 'err');
        }
    } elseif (($_POST['action'] ?? '') === 'create_account') {
        try {
            [$new, $pw] = admin_create_account((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''), (string) ($_POST['plan'] ?? ''));
            flash('Password: ' . $pw . ' (shown once; send it to them, they can change it later with "Forgot password").', 'ok', '✓ Created ' . $new['email']);
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'err');
        } catch (Throwable $e) {
            flash('The account was created, but its package could not be set up on the panel: ' . $e->getMessage(), 'err');
        }
    } elseif (($_POST['action'] ?? '') === 'adjust_data') {
        $uid = (int) ($_POST['user'] ?? 0);
        $gb = (float) str_replace(',', '.', (string) ($_POST['gb'] ?? ''));
        $op = (string) ($_POST['op'] ?? '');
        $remove = $op === 'remove';
        $q = db()->prepare('SELECT * FROM users WHERE id = ?');
        $q->execute([$uid]);
        $target = $q->fetch();
        try {
            if (!$target || empty($target['client_email'])) {
                throw new RuntimeException('This customer has no VPN user yet.');
            }
            if ($op !== 'unlimited' && ($gb < 0 || ($gb == 0 && $op !== 'limit') || $gb > 100000)) {
                throw new RuntimeException('Enter how many GB, e.g. 5 or 0.5.');
            }
            $panel = Panel::fromConfig();
            sync_location_usage($target, $panel);
            $st = panel_client_stats($panel)[$target['client_email']] ?? null;
            if (!$st) {
                throw new RuntimeException('This customer was not found on the panel.');
            }
            $total = (int) $st['total'];
            $used = (int) $st['up'] + (int) $st['down'];
            $bytes = (int) round($gb * GB);
            if ($op === 'unlimited') {
                $newTotal = 0;
            } elseif ($op === 'limit') {
                $newTotal = max($used + $bytes, 1);
            } elseif ($total === 0) {
                throw new RuntimeException('This customer has unlimited data. Use "Limit" to give them a fixed amount left.');
            } else {
                // Never 0: on the panel a total of 0 means unlimited.
                $newTotal = $remove ? max($total - $bytes, $used, 1) : $total + $bytes;
            }
            $fields = ['totalGB' => $newTotal];
            $expiry = (int) $st['expiryTime'];
            if (!$remove && !account_suspended($target) && ($newTotal === 0 || $newTotal > $used) && ($expiry <= 0 || $expiry > microtime(true) * 1000)) {
                $fields['enable'] = true; // the panel switches a customer off when the data runs out
            }
            $panel->updateClient((string) $target['client_email'], $fields);
            sync_location_usage($target, $panel);
            if ($newTotal === 0) {
                flash('They have unlimited data again.', 'ok', '✓ ' . $target['email'] . ' is unlimited');
            } elseif ($op === 'limit') {
                flash($bytes > 0 ? 'They can use ' . human_bytes($bytes) . ' more, then their connection stops until you add data.' : 'Their data is used up, so their connection stops shortly.', 'ok', '✓ Limited ' . $target['email']);
            } else {
                flash('They now have ' . human_bytes(max(0, $newTotal - $used)) . ' left (' . human_bytes($used) . ' used of ' . human_bytes($newTotal) . ').',
                    'ok', '✓ ' . ($remove ? 'Removed ' . human_bytes($total - $newTotal) . ' from ' : 'Added ' . human_bytes($bytes) . ' to ') . $target['email']);
            }
        } catch (Throwable $e) {
            flash($e->getMessage(), 'err');
        }
    } elseif (($_POST['action'] ?? '') === 'remove_unpaid') {
        // Hidden, not deleted: a payment that still arrives later finds its order and activates it.
        $one = (int) ($_POST['order'] ?? 0);
        $q = db()->prepare("UPDATE orders SET status = 'removed' WHERE status IN ('pending', 'expired', 'failed') AND created_at < ?" . ($one ? ' AND id = ?' : ''));
        $q->execute($one ? [time() - UNPAID_REMOVE_AFTER, $one] : [time() - UNPAID_REMOVE_AFTER]);
        flash($q->rowCount() ? 'If one of them is paid after all, it still activates by itself and shows up again.' : 'Nothing to remove yet.', 'ok',
            '✓ Removed ' . $q->rowCount() . ' unpaid order' . ($q->rowCount() === 1 ? '' : 's'));
    } elseif (($_POST['action'] ?? '') === 'check') {
        $orderId = (int) ($_POST['order'] ?? 0);
        try {
            $payment = NowPayments::getPayment(trim((string) ($_POST['payment_id'] ?? '')));
            $outcome = apply_payment($payment, $orderId);
            $o = db()->prepare('SELECT status, provisioned_at, error FROM orders WHERE id = ?');
            $o->execute([$orderId]);
            $o = $o->fetch();
            if ($o['status'] === 'paid' && $o['provisioned_at']) {
                flash('Order #' . $orderId . ' is paid and the customer\'s plan is active.');
            } elseif ($o['status'] === 'paid') {
                flash('Order #' . $orderId . ' is paid, but the panel did not respond: ' . $o['error'], 'err');
            } else {
                flash('NOWPayments says this payment is "' . $outcome . '", so nothing was activated yet.', 'err');
            }
        } catch (Throwable $e) {
            flash($e->getMessage(), 'err');
        }
    } elseif (($_POST['action'] ?? '') === 'logout') {
        unset($_SESSION['admin']);
        redirect('/');
    }
    $back = (string) ($_POST['back'] ?? '');
    redirect(str_starts_with($back, '/admin-browser.php') ? $back : '/admin.php');
}

$stats = db()->query("SELECT
    (SELECT COUNT(*) FROM users) AS users,
    (SELECT COUNT(*) FROM users WHERE client_email IS NOT NULL) AS customers,
    (SELECT COUNT(*) FROM orders WHERE status = 'paid') AS paid,
    (SELECT COALESCE(SUM(amount),0) FROM orders WHERE status = 'paid') AS revenue,
    (SELECT COALESCE(SUM(amount),0) FROM orders WHERE status = 'paid' AND paid_at > " . (time() - 30 * 86400) . ") AS revenue30")->fetch();
$showRemoved = isset($_GET['removed']);
$orders = db()->query("SELECT o.*, COALESCE(u.email, '(deleted account)') AS email FROM orders o LEFT JOIN users u ON u.id = o.user_id" . ($showRemoved ? '' : " WHERE o.status != 'removed'") . ' ORDER BY o.id DESC LIMIT 50')->fetchAll();
$removedCount = (int) db()->query("SELECT COUNT(*) FROM orders WHERE status = 'removed'")->fetchColumn();
$staleUnpaid = (int) db()->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending', 'expired', 'failed') AND created_at < " . (time() - UNPAID_REMOVE_AFTER))->fetchColumn();
$users = db()->query('SELECT * FROM users ORDER BY id DESC LIMIT 50')->fetchAll();

page_head('Admin');
?>
<h1 style="font-size:32px; margin:10px 0">Admin</h1>
<?php admin_nav('/admin.php'); ?>

<div class="stats" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr))">
  <div><b><?= (int) $stats['users'] ?></b><span>Accounts</span></div>
  <div><b><?= (int) $stats['customers'] ?></b><span>With a VPN user</span></div>
  <div><b><?= (int) $stats['paid'] ?></b><span>Paid orders</span></div>
  <div><b><?= e(money((float) $stats['revenue30'])) ?></b><span>Revenue, 30 days</span></div>
  <div><b><?= e(money((float) $stats['revenue'])) ?></b><span>Revenue, all time</span></div>
</div>

<h2 style="text-align:left; font-size:22px; margin-top:30px">Orders</h2>
<?php $rem = last_reminder_run(); ?>
<div class="muted" style="font-size:13px; margin:-4px 0 10px">Expiry reminders last ran: <?= $rem !== '' ? e($rem) : 'not yet — the hourly job is not running' ?></div>
<?php $ipn = last_ipn(); $ipnOk = str_contains($ipn, 'accepted:'); ?>
<div class="flash <?= $ipnOk ? 'ok' : 'err' ?>" style="text-align:left">
  Last payment notification from NOWPayments: <b><?= $ipn !== '' ? e($ipn) : 'none received yet' ?></b>
  <?php if (!$ipnOk): ?><div style="font-size:13px; margin-top:6px">If a pending order is finished in NOWPayments, paste its Payment ID below and click Check — the website asks NOWPayments directly and activates the plan.</div><?php endif; ?>
</div>
<div style="display:flex; gap:10px; align-items:center; justify-content:flex-end; margin:10px 0">
  <?php if ($staleUnpaid): ?><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="remove_unpaid"><button class="btn small ghost" type="submit">Remove <?= $staleUnpaid ?> unpaid older than <?= UNPAID_REMOVE_AFTER / 3600 ?> h</button></form><?php endif; ?>
  <?php if ($removedCount): ?><a class="muted" href="<?= $showRemoved ? '/admin.php' : '/admin.php?removed=1' ?>"><?= $showRemoved ? 'Hide removed' : 'Show removed (' . $removedCount . ')' ?></a><?php endif; ?>
</div>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>#</th><th>Date</th><th>Customer</th><th>Plan</th><th>Amount</th><th>Status</th><th></th></tr>
    <?php foreach ($orders as $o): ?>
      <tr>
        <td><?= (int) $o['id'] ?></td>
        <td><?= e(date('j M H:i', (int) $o['created_at'])) ?></td>
        <td><?= e($o['email']) ?></td>
        <td><?= e(any_plan($o['plan'])['name'] ?? $o['plan']) ?></td>
        <td><?= e(money((float) $o['amount'], $o['currency'])) ?><?= $o['pay_currency'] ? ' <span class="muted">(' . e(strtoupper($o['pay_currency'])) . ')</span>' : '' ?></td>
        <td><span class="pill <?= e($o['status']) ?>"><?= e($o['status']) ?></span><?php if ($o['error']): ?><div class="muted" style="font-size:12px; max-width:260px"><?= e($o['error']) ?></div><?php endif; ?></td>
        <td><?php if ($o['status'] === 'paid' && !$o['provisioned_at']): ?>
          <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="retry"><input type="hidden" name="order" value="<?= (int) $o['id'] ?>"><button class="btn small" type="submit">Retry activation</button></form>
        <?php elseif ($o['status'] !== 'paid'): ?>
          <div style="display:flex; gap:6px">
          <form method="post" style="margin:0; display:flex; gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="check"><input type="hidden" name="order" value="<?= (int) $o['id'] ?>"><input name="payment_id" placeholder="Payment ID" value="<?= e((string) $o['payment_id']) ?>" style="width:130px; margin:0" required><button class="btn small" type="submit">Check</button></form>
          <?php if (in_array($o['status'], ['pending', 'expired', 'failed'], true) && (int) $o['created_at'] < time() - UNPAID_REMOVE_AFTER): ?>
            <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="remove_unpaid"><input type="hidden" name="order" value="<?= (int) $o['id'] ?>"><button class="btn small ghost" type="submit" title="Hide this unpaid order">Remove</button></form>
          <?php endif; ?>
          </div>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$orders): ?><tr><td colspan="7" class="muted">No orders yet.</td></tr><?php endif; ?>
  </table>
</div>

<h2 style="text-align:left; font-size:22px; margin-top:30px">Accounts</h2>
<details class="card" style="margin-bottom:14px"<?= isset($_GET['new_account']) ? ' open' : '' ?>>
  <summary style="cursor:pointer; font-weight:600">+ Create an account</summary>
  <form method="post" class="admin-create" style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; margin-top:12px">
    <?= csrf_field() ?><input type="hidden" name="action" value="create_account">
    <label style="margin:0">Email<input type="email" name="email" required style="margin:4px 0 0; width:240px"></label>
    <label style="margin:0">Password<input name="password" placeholder="Leave empty for a random one" style="margin:4px 0 0; width:220px" autocomplete="new-password"></label>
    <label style="margin:0">Give a package (free)
      <select name="plan" style="margin:4px 0 0; width:240px">
        <option value="">Nothing yet</option>
        <option value="trial">Free trial</option>
        <?php foreach (plans() as $code => $pl): ?><option value="<?= e($code) ?>"><?= e($pl['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <button class="btn" type="submit">Create account</button>
  </form>
  <p class="muted" style="font-size:13px; margin:10px 0 0">They sign in with this email and password, on the website and in Veilo Browser. A package given here costs them nothing and isn't counted as revenue.</p>
</details>

<?php
$usage = null;
try {
    $usage = panel_client_stats(Panel::fromConfig());
} catch (Throwable $e) {
    $usageError = $e->getMessage();
}
$lastPlan = db()->query("SELECT user_id, plan FROM orders WHERE provisioned_at IS NOT NULL ORDER BY provisioned_at")->fetchAll(PDO::FETCH_KEY_PAIR);
$activeRoutes = route_rows();
$deviceCounts = db()->query('SELECT user_id, COUNT(*) FROM browser_devices GROUP BY user_id')->fetchAll(PDO::FETCH_KEY_PAIR);
$events = account_events_by_user(array_column($users, 'id'));
$nowMs = (int) (microtime(true) * 1000);
?>
<?php if ($usage === null): ?><div class="flash err">Could not read usage from the panel: <?= e($usageError) ?></div><?php endif; ?>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>#</th><th>Customer</th><th>Package</th><th style="min-width:170px">Used</th><th>Valid until</th><th>Status</th><th>Route</th><th style="min-width:170px">Browser</th><th style="min-width:150px">Wallet</th><th style="min-width:230px">Controls</th></tr>
    <?php foreach ($users as $u):
        $s = $u['client_email'] ? ($usage[$u['client_email']] ?? null) : null;
        $s = $s ? with_location_usage($s, $u) : null;
        $used = $s ? (int) $s['up'] + (int) $s['down'] : 0;
        $total = $s ? (int) $s['total'] : 0;
        $expiry = $s ? (int) $s['expiryTime'] : 0;
        if (account_suspended($u)) {
            [$status, $cls] = ['Suspended', 'failed'];
        } elseif (!$u['client_email']) {
            [$status, $cls] = ['No plan yet', ''];
        } elseif (!$s) {
            [$status, $cls] = [$usage === null ? '—' : 'Not on panel', 'failed'];
        } elseif ($expiry > 0 && $expiry < $nowMs) {
            [$status, $cls] = ['Expired', 'expired'];
        } elseif ($total > 0 && $used >= $total) {
            [$status, $cls] = ['Data used up', 'expired'];
        } elseif (empty($s['enable'])) {
            [$status, $cls] = ['Disabled', 'failed'];
        } else {
            [$status, $cls] = ['Active', 'paid'];
        }
        $package = $u['plan_kind'] === 'trial' ? 'Free trial' : (isset($lastPlan[$u['id']]) ? (plan($lastPlan[$u['id']])['name'] ?? $lastPlan[$u['id']]) : '—');
        $rid = $u['client_email'] ? user_route_id($u) : null;
    ?>
      <tr>
        <td><?= (int) $u['id'] ?></td>
        <td><?= e($u['email']) ?><div class="muted" style="font-size:12px">joined <?= e(date('j M Y', (int) $u['created_at'])) ?><?= $u['client_email'] ? ' · ' . e($u['client_email']) : '' ?></div></td>
        <td><?= e($package) ?></td>
        <td><?php if ($s): ?>
          <?= e(human_bytes($used)) ?> <span class="muted">of <?= $total > 0 ? e(human_bytes($total)) : 'unlimited' ?></span>
          <?php if ($total > 0): ?><div class="bar" style="margin-top:5px"><i style="width:<?= min(100, (int) round($used * 100 / $total)) ?>%"></i></div><?php endif; ?>
          <?php if ($total === 0): ?>
            <form method="post" class="adjust"><?= csrf_field() ?><input type="hidden" name="action" value="adjust_data"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
              <input name="gb" inputmode="decimal" placeholder="GB left" required><button class="btn small ghost" name="op" value="limit" type="submit" title="Stop unlimited: they can use this many more GB (0 stops them now)">Limit</button>
            </form>
          <?php else: ?>
            <form method="post" class="adjust"><?= csrf_field() ?><input type="hidden" name="action" value="adjust_data"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
              <input name="gb" inputmode="decimal" placeholder="GB" required><button class="btn small" name="op" value="add" type="submit" title="Add data">+</button><button class="btn small ghost" name="op" value="remove" type="submit" title="Remove data">−</button>
            </form>
            <form method="post" style="margin:4px 0 0"><?= csrf_field() ?><input type="hidden" name="action" value="adjust_data"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>"><button class="link-btn" name="op" value="unlimited" type="submit" style="font-size:12px">Make unlimited</button></form>
          <?php endif; ?>
        <?php else: ?>—<?php endif; ?></td>
        <td><?= $expiry > 0 ? e(date('j M Y', intdiv($expiry, 1000))) . '<div class="muted" style="font-size:12px">' . e($expiry > $nowMs ? ceil(($expiry - $nowMs) / 86400000) . ' days left' : 'ended') . '</div>' : '—' ?></td>
        <td><span class="pill <?= e($cls) ?>"><?= e($status) ?></span></td>
        <td><?php if ($u['client_email']): ?>
          <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="set_route"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
            <select name="route" onchange="this.form.submit()" style="margin:0; min-width:150px">
              <?php foreach ($activeRoutes as $id => $r): ?><option value="<?= (int) $id ?>"<?= $id === $rid ? ' selected' : '' ?>><?= e(trim($r['badge'] . ' ' . $r['name'])) ?></option><?php endforeach; ?>
            </select><noscript><button class="btn small" type="submit">Move</button></noscript></form>
        <?php else: ?>—<?php endif; ?></td>
        <td><?php $bOn = (int) $u['browser_until'] > time(); ?>
          <?php if ((int) $u['browser_until'] > 0): ?>
            <b><?= e($u['browser_plan'] ?: '—') ?></b> <span class="pill <?= $bOn ? 'paid' : 'expired' ?>"><?= $bOn ? 'until ' . e(date('j M', (int) $u['browser_until'])) : 'ended' ?></span>
            <div class="muted" style="font-size:12px"><?= (int) $u['browser_profiles'] ?> profiles · <?= (int) ($deviceCounts[$u['id']] ?? 0) ?>/<?= (int) $u['browser_devices'] ?> computers</div>
          <?php else: ?><span class="muted">Not used</span><?php endif; ?>
          <form method="post" class="adjust"><?= csrf_field() ?><input type="hidden" name="action" value="adjust_browser"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
            <input name="amount" inputmode="numeric" placeholder="days" required><button class="btn small" name="op" value="add" type="submit" title="Add days">+</button><button class="btn small ghost" name="op" value="remove" type="submit" title="Remove days">−</button></form>
        </td>
        <td><b><?= e(money_cents((int) $u['wallet_cents'])) ?></b>
          <form method="post" class="adjust"><?= csrf_field() ?><input type="hidden" name="action" value="adjust_wallet"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
            <input name="amount" inputmode="decimal" placeholder="$" required><button class="btn small" name="op" value="add" type="submit" title="Add credit">+</button><button class="btn small ghost" name="op" value="remove" type="submit" title="Remove credit">−</button></form>
        </td>
        <td class="controls"><?php $hid = csrf_field() . '<input type="hidden" name="user" value="' . (int) $u['id'] . '">'; ?>
          <?php if (account_suspended($u)): ?>
            <div class="muted" style="font-size:12px">Since <?= e(date('j M', (int) $u['suspended_at'])) ?><?= $u['suspend_note'] !== '' ? ': ' . e($u['suspend_note']) : '' ?></div>
            <form method="post"><?= $hid ?><input type="hidden" name="action" value="resume"><button class="btn small" type="submit">Resume account</button></form>
            <form method="post" class="adjust" onsubmit="return confirm('Delete <?= e($u['email']) ?> for good? This cannot be undone.')"><?= $hid ?><input type="hidden" name="action" value="delete_account"><input name="confirm" placeholder="Type their email to delete" required><button class="btn small danger" type="submit">Delete</button></form>
          <?php else: ?>
            <form method="post" class="adjust" onsubmit="return confirm('Suspend <?= e($u['email']) ?>? Their proxies and browser stop now.')"><?= $hid ?><input type="hidden" name="action" value="suspend"><input name="note" placeholder="Reason (customer sees it)" maxlength="200"><button class="btn small danger" type="submit">Suspend</button></form>
          <?php endif; ?>
          <div style="display:flex; gap:6px; margin-top:6px; flex-wrap:wrap">
            <form method="post"><?= $hid ?><?php if (!empty($u['socks_blocked'])): ?><input type="hidden" name="action" value="allow_socks"><button class="btn small ghost" type="submit">Allow SOCKS5</button><?php else: ?><input type="hidden" name="action" value="block_socks"><button class="btn small ghost" type="submit" title="Turns their SOCKS5 login off and stops them turning it back on">Block SOCKS5</button><?php endif; ?></form>
            <form method="post"><?= $hid ?><?php if (!empty($u['beta_iphone'])): ?><input type="hidden" name="action" value="iphone_off"><button class="btn small" type="submit" title="Hide the experimental iPhone page in their app">iPhone beta ✓</button><?php else: ?><input type="hidden" name="action" value="iphone_on"><button class="btn small ghost" type="submit" title="Show the experimental iPhone page in their Veilo Browser">iPhone beta</button><?php endif; ?></form>
            <form method="post"><?= $hid ?><?php if (!empty($u['beta_traffic'])): ?><input type="hidden" name="action" value="traffic_off"><button class="btn small" type="submit" title="Hide the traffic inspector in their app">Traffic beta ✓</button><?php else: ?><input type="hidden" name="action" value="traffic_on"><button class="btn small ghost" type="submit" title="Show the experimental traffic inspector (view, intercept, HAR) in their Veilo Browser">Traffic beta</button><?php endif; ?></form>
            <?php if ((int) $u['browser_until'] > time()): ?><form method="post" onsubmit="return confirm('End <?= e($u['email']) ?>\'s browser plan now and sign out all their computers?')"><?= $hid ?><input type="hidden" name="action" value="revoke_browser"><button class="btn small ghost" type="submit">Revoke browser</button></form><?php endif; ?>
          </div>
          <?php foreach ($events[$u['id']] ?? [] as $ev): ?><div class="muted" style="font-size:11px; margin-top:3px"><?= e(date('j M H:i', (int) $ev['at']) . ' · ' . $ev['action'] . ($ev['note'] !== '' ? ': ' . $ev['note'] : '')) ?></div><?php endforeach; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php page_foot();
