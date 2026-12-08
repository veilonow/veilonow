<?php
require __DIR__ . '/app/bootstrap.php';
$user = current_user();
$trial = trial_plan();
page_head('Veilo Proxies — private VLESS connections', 'Encrypted VLESS Reality proxies that work on any device and on networks that block ordinary VPNs. Pay with crypto.');
?>
<div class="hero">
  <img class="logo" src="/assets/logo.svg" alt="">
  <h1>Veilo Proxies<br><span>Private, fast, hard to block.</span></h1>
  <p class="lead">Encrypted VLESS Reality connections with a choice of exit locations. Use them in your own apps on any device, or one click away inside Veilo Browser.</p>
  <div class="cta">
    <?php if ($user): ?>
      <a class="btn" href="/account.php">Go to my account</a>
    <?php else: ?>
      <a class="btn" href="<?= $trial['enabled'] ? '/signup.php?trial=1' : '/signup.php' ?>"><?= $trial['enabled'] ? 'Start free trial' : 'Get started' ?></a>
    <?php endif; ?>
    <a class="btn ghost" href="#pricing">See plans</a>
  </div>
  <p class="trust"><?= $trial['enabled'] ? 'Free trial: ' . e($trial['note']) . ' · ' : '' ?>No card needed · Instant activation</p>
</div>

<section>
  <h2>Why Veilo Proxies</h2>
  <p class="sub">Built on modern protocols that blend in with normal web traffic.</p>
  <div class="grid">
    <div class="card"><h3>Works where others fail</h3><p>VLESS with Reality looks like ordinary HTTPS, so it keeps working on networks that block typical VPNs.</p></div>
    <div class="card"><h3>All your devices</h3><p>iPhone, Android, Windows, macOS and Linux, with free apps like Hiddify, v2rayNG and Streisand.</p></div>
    <div class="card"><h3>Instant setup</h3><p>Your personal link and QR code appear the moment you pay. Scan it in the app and connect.</p></div>
    <div class="card"><h3>Built into Veilo Browser</h3><p>Already use <a href="/browser.php">Veilo Browser</a>? Click <b>Veilo proxies</b> in the app and your connection is added to every profile you choose.</p></div>
    <?php if (socks_available()): ?><div class="card"><h3>SOCKS5 for your tools</h3><p>Need a plain <b>host:port:user:pass</b> proxy for another antidetect browser or a bot? Turn on a SOCKS5 login in your account. Same data, same locations.</p></div><?php endif; ?>
    <div class="card"><h3>Pay with crypto</h3><p>Bitcoin, USDT, Ethereum, Litecoin and many more. Only an email is needed to sign up.</p></div>
  </div>
</section>

<?php $locs = route_rows(); if (count($locs) > 1): ?>
<section id="locations">
  <h2>Choose your exit location</h2>
  <p class="sub">Switch between locations from your account at any time. No app changes needed.</p>
  <div class="routes">
    <?php foreach ($locs as $r): ?>
      <div class="route">
        <div class="route-head"><span class="route-badge"><?= badge_html((string) $r['badge']) ?></span><b><?= e($r['name']) ?></b></div>
        <?php if (route_suspended($r)): ?><span class="pill expired">Out of order</span><?php elseif (route_ip_label($r) !== ''): ?><span class="pill"><?= e(route_ip_label($r)) ?></span><?php endif; ?>
        <p><?= e(route_suspended($r) ? route_out_of_order_text($r) : $r['description']) ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section id="pricing">
  <h2>Simple pricing</h2>
  <p class="sub">Pay only for the data you need. Buy again any time and the new data is added to what you have left.</p>
  <?php $grp = array_filter(plans(), static fn ($p) => $p['type'] === 'time'); if ($grp): ?>
  <div class="group-title">Unlimited data</div>
  <div class="plans">
    <?php foreach ($grp as $id => $p) { plan_card($id, $p, (bool) $user); } ?>
  </div>
  <?php endif; ?>
  <?php $grp = array_filter(plans(), static fn ($p) => $p['type'] === 'data'); if ($grp): ?>
  <div class="group-title">Data packs</div>
  <div class="plans">
    <?php foreach ($grp as $id => $p) { plan_card($id, $p, (bool) $user); } ?>
  </div>
  <?php endif; ?>
  <?php if ($trial['enabled']): ?>
  <div class="trial-box">
    <div><b>Try it free.</b> <?= e($trial['note']) ?>, once per new account.</div>
    <?php if ($user): ?>
      <form method="post" action="/trial.php" style="margin:0"><?= csrf_field() ?><button class="btn small" type="submit">Activate trial</button></form>
    <?php else: ?>
      <a class="btn small" href="/signup.php?trial=1">Start free trial</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<section id="apps">
  <h2>Apps for every device</h2>
  <p class="sub">Free apps that support VLESS Reality. Install one, add your link, connect.</p>
  <div class="platforms">
    <a href="/download.php#ios"><span>📱</span>iPhone & iPad</a>
    <a href="/download.php#android"><span>🤖</span>Android</a>
    <a href="/download.php#windows"><span>🪟</span>Windows</a>
    <a href="/download.php#mac"><span>💻</span>macOS</a>
    <a href="/download.php#linux"><span>🐧</span>Linux</a>
  </div>
</section>

<section id="faq">
  <h2 style="margin-bottom:22px">Questions</h2>
  <details><summary>Why VLESS instead of a SOCKS proxy?</summary><p>A SOCKS5 proxy only forwards your traffic: it doesn't encrypt anything, and the username and password travel in plain text. Anyone on the same Wi-Fi or network can see which sites you visit, and SOCKS traffic is easy to recognise and block. VLESS with Reality encrypts the whole connection with modern TLS 1.3, only accepts your personal key, and looks like an ordinary visit to a popular HTTPS website, so it's private and hard to block.</p></details>
  <details><summary>Why is this better than a regular VPN?</summary><p>Classic VPN protocols such as OpenVPN, WireGuard and IPsec are secure, but they have a recognisable “fingerprint”. Firewalls on school, office and hotel Wi-Fi, and in some countries, can spot them and block them within seconds. VLESS with Reality hides inside a normal-looking HTTPS connection to a real, well-known website, so to the network it looks like everyday browsing. It's also light and fast, and it keeps working on networks where regular VPNs fail. You still get the same result as a VPN: your connection is encrypted and websites see the exit location you choose, not your own IP.</p></details>
  <details><summary>How do I connect?</summary><p>After you pay (or start your trial), your account page shows a personal subscription link and QR code. Install Hiddify (or another V2Ray/Xray app), tap “Add profile”, scan the QR code and press connect.</p></details>
  <details><summary>Which payment methods do you accept?</summary><p>Cryptocurrencies through our payment partner, including BTC, USDT, ETH, LTC and many others. Your plan activates automatically once the payment is confirmed on the blockchain, usually within minutes.</p></details>
  <details><summary>What happens when my plan ends?</summary><p>Your connection pauses. Buy any package and it reactivates on the same link, with no need to set anything up again. Data you have not used yet is added to the new package.</p></details>
  <details><summary>How many devices can I use?</summary><p>Your link works on your own devices. Please don't share it with other people.</p></details>
  <details><summary>Do you offer refunds?</summary><p>Try the free trial first. Because crypto payments can't be reversed, purchases are generally final; contact support if something isn't working and we'll help.</p></details>
  <?php if (telegram_url() !== ''): ?>
  <div class="trial-box tg-box">
    <div><b>Join us on Telegram.</b> News, new locations and offers, first.</div>
    <a class="btn small" href="<?= e(telegram_url()) ?>" target="_blank" rel="noopener" data-track="Join Telegram">Join channel</a>
  </div>
  <?php endif; ?>
</section>
<?php page_foot();
