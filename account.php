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
$shown = with_location_usage(['total' => (int) ($client['totalGB'] ?? 0), 'up' => (int) ($info['usedTraffic'] ?? 0)], $user);
$total = $shown['total'];
$used = $shown['up'];
$expired = $client && (($expiry > 0 && $expiry < $nowMs) || ($total > 0 && $used >= $total) || empty($client['enable']));
$subUrl = subscription_url($user);

$orders = db()->prepare("SELECT * FROM orders WHERE user_id = ? AND status != 'removed' ORDER BY id DESC LIMIT 10");
$orders->execute([$user['id']]);
$orders = $orders->fetchAll();

$buyCode = (string) ($_GET['buy'] ?? '');
$buy = sellable_plan($buyCode) ? $buyCode : '';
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

<?php if ($buy): $bp = any_plan($buy); ?>
  <div class="card" style="margin-bottom:16px; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap">
    <div><b>Continue with <?= e($bp['name']) ?></b> <span class="muted">— <?= e(money((float) $bp['price'], plan_currency())) ?>, <?= e($bp['note']) ?></span></div>
    <form method="post" action="/buy.php" style="margin:0; display:flex; gap:8px; flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="plan" value="<?= e($buy) ?>"><button class="btn" type="submit">Pay with crypto</button>
      <?php if (($bp['product'] ?? '') !== 'wallet' && (int) $user['wallet_cents'] >= cents((float) $bp['price'])): ?><button class="btn ghost" type="submit" name="method" value="wallet">Pay from balance</button><?php endif; ?></form>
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
      <h2 style="margin:0; text-align:left">My proxies</h2>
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

      <?php if (socks_available()): $socks = socks_login($user); ?>
        <h3 id="socks" style="margin:26px 0 4px">SOCKS5 for your own tools</h3>
        <?php if ($socks): ?>
          <p class="muted" style="margin:0">For antidetect browsers, bots and apps that ask for a proxy. It uses the same data and the same exit location as your link above.</p>
          <div class="linkbox"><input type="text" readonly value="<?= e($socks['line']) ?>" aria-label="host:port:user:pass"><button class="btn small" type="button" data-copy>Copy</button></div>
          <div class="linkbox"><input type="text" readonly value="<?= e($socks['url']) ?>" aria-label="socks5 link"><button class="btn small" type="button" data-copy>Copy</button></div>
          <p class="muted" style="font-size:13px; margin:6px 0 0">Host <b><?= e($socks['host']) ?></b> · Port <b><?= (int) $socks['port'] ?></b> · Username <b><?= e($socks['user']) ?></b> · Password in the lines above.</p>
          <p class="muted" style="font-size:13px; margin:6px 0 0">⚠ SOCKS5 is not encrypted and is easy to block. For private browsing or on restricted Wi-Fi, use your link above instead.</p>
          <form method="post" action="/socks.php" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="off"><button class="btn small ghost" type="submit">Turn off SOCKS5</button></form>
        <?php else: ?>
          <p class="muted" style="margin:0">Get a <b>host:port:username:password</b> login for tools that only take a SOCKS5 proxy (GoLogin, AdsPower, bots, scrapers). It shares your data and exit location. Not encrypted, so keep using your link above for private browsing.</p>
          <form method="post" action="/socks.php" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="on"><button class="btn small" type="submit">Turn on SOCKS5</button></form>
        <?php endif; ?>
      <?php endif; ?>

      <?php if (wireguard_available()): ?>
        <h3 id="wireguard" style="margin:26px 0 4px">WireGuard</h3>
        <?php if (!empty($user['wg_on']) && (string) $user['wg_conf'] !== ''): ?>
          <p class="muted" style="margin:0">For the official WireGuard app. It uses the same data and the same exit location as your link above.</p>
          <div data-qr="<?= e($user['wg_conf']) ?>" style="max-width:220px; margin:12px 0"></div>
          <p class="muted" style="font-size:13px; margin:0">In the WireGuard app: <b>+</b> → <b>Scan from QR code</b>, or download the file and import it.</p>
          <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:8px">
            <a class="btn small" href="/wireguard.php?download=1">Download veilo.conf</a>
            <form method="post" action="/wireguard.php" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="off"><button class="btn small ghost" type="submit">Turn off WireGuard</button></form>
          </div>
          <p class="muted" style="font-size:13px; margin:6px 0 0">⚠ Some networks (hotels, offices, some countries) block WireGuard. If it won't connect there, use your link above.</p>
        <?php else: ?>
          <p class="muted" style="margin:0">Prefer the official <b>WireGuard</b> app? Turn it on to get a config file and QR code. It shares your data and exit location. Easier to block than your link above on restricted networks.</p>
          <form method="post" action="/wireguard.php" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="on"><button class="btn small" type="submit">Turn on WireGuard</button></form>
        <?php endif; ?>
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
      <a href="/download.php#ios">📱 iPhone & iPad <span class="muted">Hiddify · App Store</span></a>
      <a href="/download.php#android">🤖 Android <span class="muted">Hiddify · Google Play</span></a>
      <a href="/download.php#windows">🪟 Windows · 💻 Mac · 🐧 Linux <span class="muted">Hiddify</span></a>
      <a href="/download.php" style="justify-content:center; color:var(--accent)">All apps &amp; downloads →</a>
    </div>
    <?php if (wireguard_available() && !empty($user['wg_on'])): ?>
      <h3 class="center" style="margin:22px 0 8px">WireGuard app</h3>
      <div class="apps">
        <a href="https://apps.apple.com/app/wireguard/id1441195209" target="_blank" rel="noopener">📱 iPhone &amp; iPad <span class="muted">WireGuard · App Store</span></a>
        <a href="https://play.google.com/store/apps/details?id=com.wireguard.android" target="_blank" rel="noopener">🤖 Android <span class="muted">WireGuard · Google Play</span></a>
        <a href="https://download.wireguard.com/windows-client/wireguard-installer.exe">🪟 Windows <span class="muted">WireGuard · installer</span></a>
        <a href="https://apps.apple.com/app/wireguard/id1451685025" target="_blank" rel="noopener">💻 Mac <span class="muted">WireGuard · Mac App Store</span></a>
        <a href="https://www.wireguard.com/install/" target="_blank" rel="noopener">🐧 Linux &amp; others <span class="muted">wireguard.com</span></a>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php $wallet = (int) $user['wallet_cents']; $walletTx = wallet_history((int) $user['id'], 8); ?>
<section id="wallet" style="padding-top:40px">
  <div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap">
      <h2 style="margin:0; text-align:left">Wallet</h2>
      <span style="font-size:26px; font-weight:800"><?= e(money_cents($wallet)) ?></span>
    </div>
    <p class="muted">Top up once with crypto, then buy packages, browser plans, bundles and premium fingerprints in one click, with no new payment each time.</p>
    <div style="display:flex; gap:10px; flex-wrap:wrap">
      <?php foreach (WALLET_TOPUPS as $eur): ?>
        <form method="post" action="/buy.php" style="margin:0"><?= csrf_field() ?><input type="hidden" name="plan" value="<?= e(WALLET_PREFIX . $eur) ?>"><button class="btn small<?= $eur === 25 ? '' : ' ghost' ?>" type="submit">+ <?= e(money($eur, plan_currency())) ?></button></form>
      <?php endforeach; ?>
    </div>
    <?php if ($walletTx): ?>
      <table style="margin-top:16px">
        <?php foreach ($walletTx as $t): ?>
          <tr><td class="muted" style="font-size:13px"><?= e(date('j M, H:i', (int) $t['created_at'])) ?></td><td><?= e($t['note']) ?></td>
            <td style="text-align:right; font-weight:600; color:<?= (int) $t['amount_cents'] >= 0 ? 'var(--ok)' : 'var(--text)' ?>"><?= (int) $t['amount_cents'] >= 0 ? '+' : '−' ?><?= e(money_cents(abs((int) $t['amount_cents']))) ?></td></tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
  </div>
</section>

<?php $devices = browser_devices_of((int) $user['id']); $bActive = browser_active($user); ?>
<section id="browser" style="padding-top:40px">
  <div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px">
      <h2 style="margin:0; text-align:left">Veilo Browser</h2>
      <?php if ($bActive): ?><span class="status active">● <?= e($user['browser_plan']) ?></span>
      <?php elseif ((int) $user['browser_until'] > 0): ?><span class="status expired">● Expired</span>
      <?php else: ?><span class="status none">Not started</span><?php endif; ?>
    </div>
    <?php if ($bActive): ?>
      <div class="stats">
        <div><b><?= e(date('j M Y', (int) $user['browser_until'])) ?></b><span>Valid until</span></div>
        <div><b><?= (int) $user['browser_profiles'] ?></b><span>Profiles</span></div>
        <div><b><?= count($devices) ?> / <?= (int) $user['browser_devices'] ?></b><span>Computers</span></div>
      </div>
    <?php else: ?>
      <p class="muted">Antidetect browser with a separate fingerprint per profile, made for Veilo proxies.
        <?= $user['browser_trial_used'] ? '' : 'Sign in to the app with this account to start a free ' . (int) browser_trial()['days'] . '-day trial.' ?></p>
    <?php endif; ?>
    <?php if ($devices): ?>
      <h3 style="margin:18px 0 6px">Signed-in computers</h3>
      <?php foreach ($devices as $d): ?>
        <form method="post" action="/browser-device.php" style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin:0 0 6px">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
          <span><?= e($d['name'] !== '' ? $d['name'] : 'Computer') ?> <span class="muted" style="font-size:13px">· last seen <?= e(date('j M, H:i', (int) $d['last_seen'])) ?></span></span>
          <button class="btn small ghost" type="submit">Sign out</button>
        </form>
      <?php endforeach; ?>
    <?php endif; ?>
    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:14px">
      <a class="btn" href="/browser.php#pricing"><?= $bActive ? 'Renew or upgrade' : 'See plans' ?></a>
      <a class="btn ghost" href="/browser.php#download">Download</a>
    </div>
  </div>
</section>

<?php if ($user['client_email']):
    $allRoutes = route_rows();
    $allowed = allowed_route_ids($user);
    $current = user_route_id($user);
?>
<section id="route" style="padding-top:40px">
  <h2>Exit location</h2>
  <p class="sub">Choose where your traffic leaves the internet. You can switch any time; it applies instantly, with no need to change anything in your app.</p>
  <?php if ($current !== null && isset($allRoutes[$current]) && route_suspended($allRoutes[$current])): ?>
    <div class="flash err"><b class="flash-title">Your location, <?= e($allRoutes[$current]['name']) ?>, is out of order</b><?= e(route_out_of_order_text($allRoutes[$current])) ?> Pick another location below to keep browsing; you can switch back once it's working again.</div>
  <?php endif; ?>
  <div class="routes">
    <?php foreach ($allRoutes as $rid => $r): $ok = in_array($rid, $allowed, true); $on = $rid === $current; $down = route_suspended($r); ?>
      <form method="post" action="/route.php" class="route<?= $on ? ' on' : '' ?><?= $ok && !$down ? '' : ' locked' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="route" value="<?= (int) $rid ?>">
        <div class="route-head">
          <span class="route-badge"><?= badge_html((string) $r['badge']) ?></span>
          <b><?= e($r['name']) ?></b>
        </div>
        <?php if ($down): ?><span class="pill expired">Out of order</span><?php elseif (route_ip_label($r) !== ''): ?><span class="pill"><?= e(route_ip_label($r)) ?></span><?php endif; ?>
        <p><?= e($down ? route_out_of_order_text($r) : $r['description']) ?></p>
        <?php if ($down): ?>
          <span class="muted" style="font-size:13px"><?= $on ? '● Selected, not working right now' : 'Unavailable for now' ?></span>
        <?php elseif ($on): ?>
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
  <p class="sub">A new package adds its data to what you have left, and never shortens your current end date.</p>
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
      <?php foreach ($orders as $o): $op = any_plan($o['plan']); ?>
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
  document.querySelectorAll('[data-qr]').forEach(function (el) {
    if (!window.qrcode) return;
    var q = qrcode(0, 'L'); q.addData(el.getAttribute('data-qr')); q.make();
    el.innerHTML = q.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
    el.style.background = '#fff'; el.style.borderRadius = '8px';
  });
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var input = b.parentNode.querySelector('input');
      navigator.clipboard.writeText(input.value).then(function () { b.textContent = 'Copied ✓'; setTimeout(function () { b.textContent = 'Copy'; }, 1500); });
    });
  });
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
