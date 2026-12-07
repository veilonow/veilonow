<?php
require __DIR__ . '/app/bootstrap.php';
$user = require_user();
$npId = (string) ($_GET['NP_id'] ?? '');
$returnOrder = (int) ($_GET['paid'] ?? 0);
if ($npId !== '' && $returnOrder) {
    $own = db()->prepare("SELECT id FROM orders WHERE id = ? AND user_id = ? AND status != 'paid'");
    $own->execute([$returnOrder, $user['id']]);
    if ($own->fetch()) {
        try {
            apply_payment(NowPayments::getPayment($npId), $returnOrder);
            $user = require_user();
        } catch (Throwable $e) {
            error_log('Veilo shop: return check for order ' . $returnOrder . ' failed: ' . $e->getMessage());
        }
    }
}


$info = null;
$panelError = false;
if (!empty($user['sub_id'])) {
    try {
        $info = Panel::fromConfig()->clientBySubId((string) $user['sub_id']);
    } catch (Throwable $e) {
        $panelError = true;
    }
}

$nowMs = (int) (microtime(true) * 1000);
$client = $info['client'] ?? null;
$expiry = (int) ($client['expiryTime'] ?? 0);
$total = (int) ($client['totalGB'] ?? 0);
$used = (int) ($info['usedTraffic'] ?? 0);
$expired = $client && (($expiry > 0 && $expiry < $nowMs) || ($total > 0 && $used >= $total) || empty($client['enable']));
$subUrl = subscription_url($user);

$orders = db()->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 10');
$orders->execute([$user['id']]);
$orders = $orders->fetchAll();

$buy = plan_for_sale((string) ($_GET['buy'] ?? '')) ? (string) $_GET['buy'] : '';
$paidId = (int) ($_GET['paid'] ?? 0);
$canTrial = trial_plan()['enabled'] && !$user['trial_used'] && empty($user['client_email']);

page_head('My account');
?>
<?php if ($paidId): ?>
  <div class="flash info">Thanks! We're waiting for your payment to be confirmed on the blockchain. This usually takes a few minutes; this page updates when you reload it.</div>
<?php endif; ?>
<?php if (isset($_GET['cancelled'])): ?>
  <div class="flash err">The payment was cancelled. You can try again any time.</div>
<?php endif; ?>

<?php if ($buy): $bp = plan($buy); ?>
  <div class="card" style="margin-bottom:16px; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap">
    <div><b>Continue with <?= e($bp['name']) ?></b> <span class="muted">— <?= e(money((float) $bp['price'], plan_currency())) ?>, <?= e($bp['note']) ?></span></div>
    <form method="post" action="/buy.php" style="margin:0"><?= csrf_field() ?><input type="hidden" name="plan" value="<?= e($buy) ?>"><button class="btn" type="submit">Pay with crypto</button></form>
  </div>
<?php endif; ?>

<?php if (!empty($_GET['start_trial']) && $canTrial): ?>
  <div class="card" style="margin-bottom:16px; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap">
    <div><b>Your free trial is one tap away.</b> <span class="muted"><?= e(trial_plan()['note']) ?></span></div>
    <form method="post" action="/trial.php" style="margin:0"><?= csrf_field() ?><button class="btn" type="submit">Activate free trial</button></form>
  </div>
<?php endif; ?>

<div class="dash">
  <div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px">
      <h2 style="margin:0; text-align:left">My VPN</h2>
      <?php if (!$user['client_email']): ?>
        <span class="status none">No active plan</span>
      <?php elseif ($panelError || !$client): ?>
        <span class="status none">Status unavailable</span>
      <?php elseif ($expired): ?>
        <span class="status expired">● Expired</span>
      <?php else: ?>
        <span class="status active">● Active</span>
      <?php endif; ?>
    </div>

    <?php if (!$user['client_email']): ?>
      <p class="muted">Pick a plan below<?= $canTrial ? ' or start your free trial' : '' ?> and your personal connection link appears here instantly.</p>
      <?php if ($canTrial): ?>
        <form method="post" action="/trial.php"><?= csrf_field() ?><button class="btn" type="submit">Start free trial (<?= e(trial_plan()['note']) ?>)</button></form>
      <?php endif; ?>
    <?php else: ?>
      <?php if ($client): ?>
        <div class="stats">
          <div><b><?= $expiry > 0 ? e(date('j M Y', intdiv($expiry, 1000))) : 'Never' ?></b><span>Expires</span></div>
          <div><b><?= e(human_bytes($used)) ?></b><span>Used</span></div>
          <div><b><?= $total > 0 ? e(human_bytes(max(0, $total - $used))) : '∞' ?></b><span>Left</span></div>
        </div>
        <?php if ($total > 0): ?><div class="bar"><i style="width:<?= min(100, (int) round($used / max(1, $total) * 100)) ?>%"></i></div><?php endif; ?>
      <?php elseif ($panelError): ?>
        <p class="muted">We couldn't load your usage right now. Your connection is not affected.</p>
      <?php endif; ?>

      <?php if ($subUrl): ?>
        <h3 style="margin:22px 0 4px">Your connection link</h3>
        <p class="muted" style="margin:0">Keep it private: anyone with this link can use your plan.</p>
        <div class="linkbox">
          <input id="sub" type="text" readonly value="<?= e($subUrl) ?>">
          <button class="btn small" type="button" id="copy">Copy</button>
        </div>
        <a class="btn ghost block" href="hiddify://import/<?= e($subUrl) ?>#<?= e(cfg('site_name', 'Veilo')) ?>">Open in Hiddify</a>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="card">
    <?php if ($subUrl): ?>
      <h3 class="center" style="margin-top:0">Scan to connect</h3>
      <div id="qr" data-text="<?= e($subUrl) ?>"></div>
      <p class="muted center" style="font-size:14px">In the app: <b>Add profile</b> → <b>Scan QR code</b></p>
    <?php else: ?>
      <h3 style="margin-top:0">Get the app</h3>
    <?php endif; ?>
    <div class="apps">
      <a href="https://github.com/hiddify/hiddify-app/releases" target="_blank" rel="noopener">Hiddify <span class="muted">iPhone · Android · Windows · Mac</span></a>
      <a href="https://github.com/2dust/v2rayNG/releases" target="_blank" rel="noopener">v2rayNG <span class="muted">Android</span></a>
      <a href="https://github.com/2dust/v2rayN/releases" target="_blank" rel="noopener">v2rayN <span class="muted">Windows</span></a>
    </div>
  </div>
</div>

<?php if ($user['client_email']):
    $allRoutes = route_rows();
    $allowed = allowed_route_ids($user);
    $current = user_route_id($user);
?>
<section id="route" style="padding-top:40px">
  <h2>Exit location</h2>
  <p class="sub">Choose where your traffic leaves the internet. You can switch any time; it applies instantly, with no need to change anything in your app.</p>
  <div class="routes">
    <?php foreach ($allRoutes as $rid => $r): $ok = in_array($rid, $allowed, true); $on = $rid === $current; ?>
      <form method="post" action="/route.php" class="route<?= $on ? ' on' : '' ?><?= $ok ? '' : ' locked' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="route" value="<?= (int) $rid ?>">
        <div class="route-head">
          <span class="route-badge"><?= e($r['badge'] ?: '🌐') ?></span>
          <b><?= e($r['name']) ?></b>
          <?php if (route_is_sticky($r)): ?><span class="pill">Sticky IP</span><?php elseif ($r['kind'] === 'socks'): ?><span class="pill">Rotating IP</span><?php endif; ?>
        </div>
        <p><?= e($r['description']) ?></p>
        <?php if ($on): ?>
          <span class="status active">● In use</span>
        <?php elseif ($ok): ?>
          <button class="btn small ghost" type="submit">Use this route</button>
        <?php else: ?>
          <span class="muted" style="font-size:13px">Not in your plan · <a href="#plans">upgrade</a></span>
        <?php endif; ?>
      </form>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section id="plans" style="padding-top:40px">
  <h2><?= $user['client_email'] ? 'Renew or upgrade' : 'Choose a plan' ?></h2>
  <p class="sub">Unlimited plans add their days to the time you have left. Data packs start a fresh 30-day allowance.</p>
  <?php $grp = array_filter(plans(), static fn ($p) => $p['type'] === 'time'); if ($grp): ?>
  <div class="group-title">Unlimited data</div>
  <div class="plans">
    <?php foreach ($grp as $id => $p) { plan_card($id, $p, true); } ?>
  </div>
  <?php endif; ?>
  <?php $grp = array_filter(plans(), static fn ($p) => $p['type'] === 'data'); if ($grp): ?>
  <div class="group-title">Data packs</div>
  <div class="plans">
    <?php foreach ($grp as $id => $p) { plan_card($id, $p, true); } ?>
  </div>
  <?php endif; ?>
</section>

<?php if ($orders): ?>
<section>
  <h2 style="margin-bottom:18px">Payments</h2>
  <div class="card" style="overflow-x:auto">
    <table>
      <tr><th>#</th><th>Date</th><th>Plan</th><th>Amount</th><th>Status</th></tr>
      <?php foreach ($orders as $o): $op = plan($o['plan']); ?>
        <tr>
          <td><?= (int) $o['id'] ?></td>
          <td><?= e(date('j M Y H:i', (int) $o['created_at'])) ?></td>
          <td><?= e($op['name'] ?? $o['plan']) ?></td>
          <td><?= e(money((float) $o['amount'], $o['currency'])) ?></td>
          <td><span class="pill <?= e($o['status']) ?>"><?= e($o['status'] === 'paid' && !$o['provisioned_at'] ? 'paid · activating' : $o['status']) ?></span></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</section>
<?php endif; ?>

<form class="center" method="post" action="/logout.php" style="margin-top:30px">
  <?= csrf_field() ?>
  <span class="muted"><?= e($user['email']) ?></span> ·
  <button type="submit" style="background:none;border:0;color:var(--accent);cursor:pointer;font:inherit;padding:0">Log out</button>
</form>

<script src="/assets/qrcode.js"></script>
<script>
(function () {
  var box = document.getElementById('qr');
  if (box && window.qrcode) {
    var q = qrcode(0, 'M'); q.addData(box.getAttribute('data-text')); q.make();
    box.innerHTML = q.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
  }
  var btn = document.getElementById('copy');
  if (btn) btn.addEventListener('click', function () {
    var input = document.getElementById('sub');
    input.select();
    (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject()).then(
      function () { btn.textContent = 'Copied'; },
      function () { document.execCommand('copy'); btn.textContent = 'Copied'; });
    setTimeout(function () { btn.textContent = 'Copy'; }, 1800);
  });
})();
</script>
<?php page_foot();
