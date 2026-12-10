<?php
require __DIR__ . '/app/bootstrap.php';
$user = current_user();
$trial = trial_plan();
$bTrial = browser_trial();
$bPlans = browser_plans();
$pPlans = plans();
$minPrice = static fn (array $ps): float => $ps ? min(array_column($ps, 'price')) : 0.0;
page_head(cfg('site_name', 'Veilo') . ' — antidetect browser and private proxies',
    'Veilo Browser gives every account its own fingerprint and proxy. Veilo Proxies are encrypted VLESS connections for any app. Use them together or on their own.');
?>
<div class="hero">
  <img class="logo" src="/assets/logo.svg" alt="">
  <div><?php browser_trial_badge(); ?></div>
  <h1>Run every account as its own person.<br><span>Browser and proxies, built to work together.</span></h1>
  <p class="lead">Veilo Browser gives each profile a separate fingerprint, cookies and proxy. Veilo Proxies give you private, hard-to-block connections. Use both from one account, or just the part you need.</p>
  <div class="cta">
    <a class="btn" href="/browser.php">Get Veilo Browser</a>
    <a class="btn ghost" href="/proxies.php">Get proxies only</a>
  </div>
  <p class="trust">Free trials for both · Pay with crypto · Only an email to sign up</p>
</div>

<section id="products">
  <h2>Choose your setup</h2>
  <p class="sub">The browser works with any proxy, and the proxies work in any app. Together they take one click.</p>
  <div class="products">
    <div class="product featured">
      <span class="kicker">Antidetect browser</span>
      <h3>Veilo Browser</h3>
      <?php browser_trial_badge(); ?>
      <p>For running many accounts side by side without them being linked.</p>
      <ul>
        <li>A separate, stable fingerprint for every profile</li>
        <li>Its own proxy, cookies and storage per profile</li>
        <li>Veilo proxies built in, one click to add</li>
        <li>Blocks WebRTC and UDP leaks of your real IP</li>
        <li>Local API, Playwright/Puppeteer and MCP for automation</li>
      </ul>
      <?php if ($bPlans): ?><div class="from">From <b><?= e(money($minPrice($bPlans), plan_currency())) ?></b> / month · <?= (int) $bTrial['days'] ?>-day free trial</div><?php endif; ?>
      <div class="actions">
        <a class="btn" href="/browser.php#download">Start free trial</a>
        <a class="btn ghost" href="/browser.php">Explore the browser</a>
      </div>
    </div>
    <div class="product">
      <span class="kicker">Proxies &amp; VPN</span>
      <h3>Veilo Proxies</h3>
      <p>For people who use their own tools: phones, computers, other browsers and apps.</p>
      <ul>
        <li>Encrypted VLESS Reality that looks like normal HTTPS</li>
        <li>Works where ordinary VPNs and SOCKS proxies get blocked</li>
        <li>Choice of exit locations, switch any time</li>
        <li>Free apps for iPhone, Android, Windows, macOS and Linux</li>
        <li>Unused data carries over when you buy again</li>
      </ul>
      <?php if ($pPlans): ?><div class="from">From <b><?= e(money($minPrice($pPlans), plan_currency())) ?></b> · <?= $trial['enabled'] ? 'free trial: ' . e($trial['note']) : 'instant activation' ?></div><?php endif; ?>
      <div class="actions">
        <a class="btn" href="/proxies.php">Explore proxies</a>
        <?php if ($trial['enabled'] && !$user): ?><a class="btn ghost" href="/signup.php?trial=1">Start free trial</a><?php endif; ?>
      </div>
    </div>
  </div>
</section>

<?php
$demoHost = socks_available() ? socks_host() : 'vpn.veilonow.io';
$demoPort = socks_available() ? (int) cfg('socks_port') : 10808;
?>
<section id="demo">
  <h2>See it in action</h2>
  <p class="sub">A few lines of code is all it takes. Press <b>Run</b> on either one.</p>
  <div class="demo-grid">
    <div>
      <div class="demo-label"><span class="kicker">Veilo Proxies</span><a href="/proxies.php">Explore proxies →</a></div>
      <?php code_window('proxy-request.sh', [
          'cURL' => "curl -x socks5h://USER:PASS@$demoHost:$demoPort \\
  https://ipinfo.io/json",
          'Python' => "import requests

proxy = \"socks5h://USER:PASS@$demoHost:$demoPort\"
print(requests.get(\"https://ipinfo.io/json\",
      proxies={\"https\": proxy}).json())",
      ], [
          '$ run proxy-request',
          'HTTP/2 200',
          '{ "ip": "172.56.18.44", "country": "US",',
          '  "org": "AS21928 T-Mobile USA, Inc." }',
          '✓ Exit: USA Mobile · new IP every 5 minutes',
      ], 'Example response'); ?>
    </div>
    <div>
      <div class="demo-label"><span class="kicker">Veilo Browser</span><a href="/browser.php">Explore the browser →</a></div>
      <?php code_window('start-profile.py', [
          'Python' => "cdp = requests.post(f\"{API}/profiles/shop-us-3/start\",
    headers={\"Authorization\": f\"Bearer {TOKEN}\"}).json()[\"cdp\"]

browser = p.chromium.connect_over_cdp(cdp[\"web_socket_debugger_url\"])
browser.contexts[0].new_page().goto(\"https://veilonow.io/my-ip.php\")",
          'cURL' => "curl -X POST http://127.0.0.1:40325/profiles/shop-us-3/start \\
  -H \"Authorization: Bearer YOUR_TOKEN\"",
      ], [
          '$ python start-profile.py',
          '✓ Profile "Shop US #3" started',
          '  fingerprint  Windows 11 · RTX 3060',
          '  proxy  Veilo · USA Mobile',
          '✓ IP 172.56.18.44 · timezone matches · no WebRTC leak',
      ], 'Example run'); ?>
    </div>
  </div>
</section>

<section id="together">
  <h2>Better together</h2>
  <p class="sub">One Veilo account runs both. No hosts, ports or passwords to copy.</p>
  <div class="steps">
    <div class="card"><h3>Pick a proxy package</h3><p>Choose your data and exit location on veilonow.io.</p></div>
    <div class="card"><h3>Sign in to Veilo Browser</h3><p>Use the same account. Your browser trial starts on the first sign-in.</p></div>
    <div class="card"><h3>Click “Veilo proxies”</h3><p>Your connection appears in the app. Attach it to any profile and launch.</p></div>
  </div>
</section>

<section id="pricing">
  <h2>Pricing</h2>
  <p class="sub">Pay in crypto. Buying again extends what you already have.</p>
  <?php $bundles = bundles(); if ($bundles): ?>
  <div class="group-title">Bundles · browser + proxies, save <?= e(rtrim(rtrim(number_format(max(array_column($bundles, 'discount')), 1), '0'), '.')) ?>%</div>
  <div class="plans">
    <?php foreach ($bundles as $code => $p) { bundle_plan_card($code, $p, (bool) $user); } ?>
  </div>
  <?php endif; ?>
  <?php if ($bPlans): ?>
  <div class="group-title">Veilo Browser · monthly</div>
  <div class="plans">
    <?php foreach ($bPlans as $code => $p) { browser_plan_card($code, $p, (bool) $user); } ?>
  </div>
  <?php endif; ?>
  <?php foreach (['time' => 'Veilo Proxies · unlimited data', 'data' => 'Veilo Proxies · data packages'] as $type => $label):
      $grp = array_filter($pPlans, static fn ($p) => $p['type'] === $type);
      if (!$grp) { continue; } ?>
  <div class="group-title"><?= e($label) ?></div>
  <div class="plans">
    <?php foreach ($grp as $id => $p) { plan_card($id, $p, (bool) $user); } ?>
  </div>
  <?php endforeach; ?>
  <div class="trial-box">
    <div><b>Try before you pay.</b> Browser: <?= (int) $bTrial['days'] ?> days with <?= (int) $bTrial['profiles'] ?> profiles<?= $trial['enabled'] ? ', plus Veilo proxies for ' . e($trial['note']) . ' so you can try them together' : '' ?>. Starts on your first sign-in to the app<?= $trial['enabled'] ? '; proxies alone can also be tried from your account page' : '' ?>.</div>
    <?php if (!$user): ?><a class="btn small" href="/signup.php">Create free account</a><?php else: ?><a class="btn small" href="/account.php">My account</a><?php endif; ?>
  </div>
</section>

<section id="faq">
  <h2 style="margin-bottom:6px">Questions</h2>
  <div class="faq-group">Veilo Browser</div>
  <details><summary>What is an antidetect browser?</summary><p>A browser that makes each profile look like a different computer. Websites see a separate fingerprint (graphics card, canvas, audio, fonts, timezone, language and more), separate cookies and a separate IP for every profile, so your accounts aren't linked to each other.</p></details>
  <details><summary>Do I need Veilo proxies to use the browser?</summary><p>No. Any HTTP or SOCKS5 proxy works, including ones with a username and password. Veilo proxies just take one click instead of copying settings.</p></details>
  <details><summary>Which computers does it run on?</summary><p>Windows 10 and 11 (64-bit). Each plan covers a number of computers: Solo 1, Pro 2, Team 5.</p></details>
  <div class="faq-group">Veilo Proxies</div>
  <details><summary>Why VLESS instead of a SOCKS proxy?</summary><p>A SOCKS5 proxy only forwards your traffic: it doesn't encrypt anything, and the username and password travel in plain text. VLESS with Reality encrypts the whole connection with TLS 1.3, only accepts your personal key, and looks like an ordinary visit to a popular website, so it's private and hard to block.</p></details>
  <details><summary>Why is this better than a regular VPN?</summary><p>OpenVPN, WireGuard and IPsec have a recognisable fingerprint, so firewalls on school, office and hotel networks, and in some countries, block them quickly. VLESS Reality looks like everyday HTTPS browsing and keeps working there, while still encrypting your connection and showing websites the exit location you choose.</p></details>
  <details><summary>How do I connect on my phone or computer?</summary><p>After you pay or start the trial, your account page shows a personal link and QR code. Install Hiddify (or another V2Ray/Xray app), scan the QR code and connect. See <a href="/download.php">Downloads</a>.</p></details>
  <div class="faq-group">Payments</div>
  <details><summary>Which payment methods do you accept?</summary><p>Cryptocurrencies through our payment partner, including BTC, USDT, ETH, LTC and many others. Everything activates automatically once the payment is confirmed, usually within minutes.</p></details>
  <details><summary>What happens when a plan ends?</summary><p>That product pauses until you buy again. Proxy data you haven't used is added to the new package, and browser days are added on top of any time left.</p></details>
  <details><summary>Do you offer refunds?</summary><p>Try the free trials first. Crypto payments can't be reversed, so purchases are generally final. But if your paid plan doesn't work as described and we can't fix it, we make it right with extra days or wallet credit you can spend on anything we sell. See our <a href="/terms.php#refunds">goodwill promise</a>.</p></details>
  <?php if (telegram_url() !== ''): ?>
  <div class="trial-box tg-box">
    <div><b>Join us on Telegram.</b> News, new locations and offers, first.</div>
    <a class="btn small" href="<?= e(telegram_url()) ?>" target="_blank" rel="noopener" data-track="Join Telegram">Join channel</a>
  </div>
  <?php endif; ?>
</section>
<?php page_foot();
