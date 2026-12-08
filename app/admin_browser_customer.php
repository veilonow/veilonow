<?php
// Admin → Browser → one customer: computers, premium fingerprints, wallet, adjustments.
declare(strict_types=1);

$u = $detail;
$uid = (int) $u['id'];
$on = (int) $u['browser_until'] > $now;
$back = '/admin-browser.php?user=' . $uid;
$devices = db()->prepare('SELECT * FROM browser_devices WHERE user_id = ? ORDER BY last_seen DESC');
$devices->execute([$uid]);
$devices = $devices->fetchAll();
$owned = db()->prepare('SELECT f.created_at, p.name, p.category FROM user_fps f LEFT JOIN premium_fps p ON p.code = f.fp_code WHERE f.user_id = ? ORDER BY f.created_at DESC');
$owned->execute([$uid]);
$owned = $owned->fetchAll();
$orders = db()->prepare("SELECT * FROM orders WHERE user_id = ? AND status != 'removed' ORDER BY id DESC LIMIT 15");
$orders->execute([$uid]);
$orders = $orders->fetchAll();
?>
<p><a href="/admin-browser.php">← All browser customers</a></p>
<div class="card">
  <h2 style="text-align:left; margin:0 0 6px"><?= e($u['email']) ?></h2>
  <div class="muted">Customer since <?= e(date('j M Y', (int) $u['created_at'])) ?></div>
  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:18px; margin-top:16px">
    <div>
      <div class="muted">Veilo Browser</div>
      <b style="font-size:18px"><?= e($u['browser_plan'] ?: 'Not used') ?></b>
      <?php if ((int) $u['browser_until'] > 0): ?><span class="pill <?= $on ? 'paid' : 'expired' ?>"><?= $on ? 'until ' : 'ended ' ?><?= e(date('j M Y', (int) $u['browser_until'])) ?></span><?php endif; ?>
      <div class="muted" style="font-size:13px"><?= (int) $u['browser_profiles'] ?> profiles · up to <?= max(1, (int) $u['browser_devices']) ?> computer<?= (int) $u['browser_devices'] > 1 ? 's' : '' ?></div>
      <form method="post" action="/admin.php" class="adjust" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="adjust_browser"><input type="hidden" name="user" value="<?= $uid ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
        <input name="amount" inputmode="numeric" placeholder="days" required><button class="btn small" name="op" value="add" type="submit" title="Add days">+</button><button class="btn small ghost" name="op" value="remove" type="submit" title="Remove days">−</button></form>
    </div>
    <div>
      <div class="muted">Wallet</div>
      <b style="font-size:18px"><?= e(money_cents((int) $u['wallet_cents'])) ?></b>
      <form method="post" action="/admin.php" class="adjust" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="adjust_wallet"><input type="hidden" name="user" value="<?= $uid ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
        <input name="amount" inputmode="decimal" placeholder="€" required><button class="btn small" name="op" value="add" type="submit" title="Add credit">+</button><button class="btn small ghost" name="op" value="remove" type="submit" title="Remove credit">−</button></form>
    </div>
  </div>
</div>

<h2 style="text-align:left; font-size:20px; margin-top:24px">Signed-in computers (<?= count($devices) ?> of <?= max(1, (int) $u['browser_devices']) ?>)</h2>
<p class="muted" style="margin-top:0">Signing in on one more computer than the plan allows signs out the one used longest ago. Sign one out here if it was lost, sold or shared.</p>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>Computer</th><th>First sign-in</th><th>Last seen</th><th>IP</th><th></th></tr>
    <?php foreach ($devices as $d): ?>
      <tr>
        <td><?= e($d['name'] ?: 'Unnamed computer') ?></td>
        <td><?= e(date('j M Y', (int) $d['created_at'])) ?></td>
        <td><?= e(date('j M H:i', (int) $d['last_seen'])) ?></td>
        <td class="muted"><?= e($d['ip']) ?></td>
        <td><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="signout"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><input type="hidden" name="user" value="<?= $uid ?>"><button class="btn small ghost" type="submit">Sign out</button></form></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$devices): ?><tr><td colspan="5" class="muted">Not signed in on any computer.</td></tr><?php endif; ?>
  </table>
</div>

<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:18px; margin-top:24px">
  <div>
    <h2 style="text-align:left; font-size:20px; margin-top:0">Premium fingerprints (<?= count($owned) ?>)</h2>
    <div class="card" style="overflow-x:auto">
      <table>
        <?php foreach ($owned as $f): ?><tr><td><?= e($f['name'] ?? '(removed device)') ?></td><td class="muted"><?= e((string) ($f['category'] ?? '')) ?></td><td class="muted"><?= e(date('j M', (int) $f['created_at'])) ?></td></tr><?php endforeach; ?>
        <?php if (!$owned): ?><tr><td class="muted">None bought yet.</td></tr><?php endif; ?>
      </table>
    </div>
  </div>
  <div>
    <h2 style="text-align:left; font-size:20px; margin-top:0">Wallet history</h2>
    <div class="card" style="overflow-x:auto">
      <table>
        <?php foreach (wallet_history($uid, 20) as $t): ?>
          <tr><td><?= e(date('j M H:i', (int) $t['created_at'])) ?></td><td><?= e($t['note'] ?: $t['kind']) ?></td>
            <td style="text-align:right; color:var(<?= $t['amount_cents'] > 0 ? '--ok' : '--text' ?>)"><?= $t['amount_cents'] > 0 ? '+' : '−' ?><?= e(money_cents(abs((int) $t['amount_cents']))) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!wallet_history($uid, 1)): ?><tr><td class="muted">No wallet activity.</td></tr><?php endif; ?>
      </table>
    </div>
  </div>
</div>

<h2 style="text-align:left; font-size:20px; margin-top:24px">Orders</h2>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>#</th><th>Date</th><th>Plan</th><th>Amount</th><th>Status</th></tr>
    <?php foreach ($orders as $o): ?>
      <tr><td><?= (int) $o['id'] ?></td><td><?= e(date('j M H:i', (int) $o['created_at'])) ?></td><td><?= e(any_plan($o['plan'])['name'] ?? $o['plan']) ?></td>
        <td><?= e(money((float) $o['amount'], $o['currency'])) ?><?= $o['pay_currency'] ? ' <span class="muted">(' . e(strtoupper($o['pay_currency'])) . ')</span>' : '' ?></td>
        <td><span class="pill <?= e($o['status']) ?>"><?= e($o['status']) ?></span></td></tr>
    <?php endforeach; ?>
    <?php if (!$orders): ?><tr><td colspan="5" class="muted">No orders.</td></tr><?php endif; ?>
  </table>
</div>
