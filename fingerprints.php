<?php
// Premium fingerprint shop: real-model device profiles, paid from the wallet.
require __DIR__ . '/app/bootstrap.php';
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $user = require_user();
    $codes = isset($_POST['category'])
        ? array_keys(array_filter(premium_catalog(), static fn ($r) => $r['category'] === (string) $_POST['category']))
        : [(string) ($_POST['code'] ?? '')];
    try {
        [$bought, $cost] = premium_buy($user, $codes);
        flash($bought ? count($bought) . ' added to your account for ' . money_cents($cost) . '. In Veilo Browser, open Fingerprints and click "Get my premium fingerprints".' : 'You already own these.',
            'ok', $bought ? '✓ Bought' : '');
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
    }
    redirect('/fingerprints.php');
}

$catalog = premium_catalog();
$owned = $user ? premium_owned((int) $user['id']) : [];
$groups = [];
foreach ($catalog as $code => $r) {
    $groups[$r['category']][$code] = $r;
}
page_head('Premium fingerprints — Veilo Browser', 'Device profiles modelled on real computers, with matching graphics card, CPU and Windows version, for Veilo Browser.');
?>
<div class="hero" style="padding-bottom:10px">
  <h1>Premium fingerprints<br><span>Real computers, matching hardware.</span></h1>
  <p class="lead">Free presets give every profile a random but plausible device. Premium fingerprints copy a specific, popular model: its graphics card, CPU thread count and Windows version always match, so the profile tells one consistent story.</p>
  <?php if ($user): ?>
    <p class="trust">Your balance: <b><?= e(money_cents((int) $user['wallet_cents'])) ?></b> · <a href="/account.php#wallet">Top up</a></p>
  <?php else: ?>
    <p class="trust"><a href="/login.php?next=/fingerprints.php">Log in</a> to buy. Paid from your Veilo wallet.</p>
  <?php endif; ?>
</div>

<?php foreach ($groups as $cat => $items):
    $missing = array_diff(array_keys($items), $owned);
    $packCost = array_sum(array_map(static fn ($c) => (int) $items[$c]['price_cents'], $missing)); ?>
<section style="padding-top:30px">
  <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap">
    <div class="group-title" style="margin:0"><?= e($cat) ?> · <?= count($items) ?> devices</div>
    <?php if ($user && $missing): ?>
      <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="category" value="<?= e($cat) ?>">
        <button class="btn small" type="submit">Buy all <?= count($missing) ?> · <?= e(money_cents($packCost)) ?></button></form>
    <?php endif; ?>
  </div>
  <div class="grid" style="margin-top:14px">
    <?php foreach ($items as $code => $r): $have = in_array($code, $owned, true); ?>
      <div class="card">
        <h3><?= e($r['name']) ?></h3>
        <p><?= e(preg_replace('/^ANGLE \([^,]+, (.*?) \(0x.*$/', '$1', $r['gpu_renderer'])) ?> · <?= (int) $r['cores'] ?> threads · <?= $r['platform_version'] === '10.0.0' ? 'Windows 10' : 'Windows 11' ?> · <?= e($r['brand']) ?></p>
        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:12px">
          <b><?= e(money_cents((int) $r['price_cents'])) ?></b>
          <?php if ($have): ?><span class="status active">● Owned</span>
          <?php elseif ($user): ?>
            <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="code" value="<?= e($code) ?>"><button class="btn small ghost" type="submit">Buy</button></form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<?php page_foot();
