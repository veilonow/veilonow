<?php
require __DIR__ . '/app/bootstrap.php';
$user = current_user();
$trial = browser_trial();
$download = (string) cfg('browser_download_url', 'https://github.com/veilonow/browser/releases/latest');
page_head('Veilo Browser — antidetect browser', 'Antidetect browser with a separate fingerprint, proxy and cookies for every profile. Built for Veilo proxies.');
?>
<div class="hero">
  <img class="logo" src="/assets/logo.svg" alt="">
  <h1>Veilo Browser<br><span>A separate identity for every account.</span></h1>
  <p class="lead">Run many accounts side by side. Each profile has its own fingerprint, proxy, cookies and storage, so sites see separate, ordinary computers.</p>
  <div class="cta">
    <a class="btn" href="#download">Download for Windows</a>
    <a class="btn ghost" href="#pricing">See plans</a>
  </div>
  <p class="trust">Free <?= (int) $trial['days'] ?>-day trial with <?= (int) $trial['profiles'] ?> profiles<?= trial_plan()['enabled'] ? ' and Veilo proxies (' . e(trial_plan()['note']) . ')' : '' ?> · starts when you first sign in to the app</p>
</div>

<section>
  <h2>What you get</h2>
  <div class="grid">
    <div class="card"><h3>Real fingerprints</h3><p>Canvas, WebGL, audio, fonts, CPU and User-Agent are generated per profile and stay the same every time you open it.</p></div>
    <div class="card"><h3>A proxy per profile</h3><p>HTTP and SOCKS5 with username and password. Timezone and language follow the proxy's country automatically.</p></div>
    <div class="card"><h3>No WebRTC leaks</h3><p>All traffic stays inside the proxy. UDP that could reveal your real IP is blocked.</p></div>
    <div class="card"><h3>Automation ready</h3><p>Local API, Playwright and Puppeteer over CDP, and an MCP server for AI agents.</p></div>
  </div>
</section>

<section>
  <h2>Better with Veilo Proxies</h2>
  <p class="sub">One account for both. In the app, <b>Proxies → Veilo proxies</b> adds your Veilo connection, ready to attach to any profile.</p>
  <div class="grid">
    <div class="card"><h3>No proxy setup</h3><p>No hosts, ports or passwords to copy. The app fetches your connection from your account and keeps it up to date.</p></div>
    <div class="card"><h3>Encrypted end to end</h3><p>VLESS Reality runs inside the app, so even the path from your computer to the exit is private and looks like normal HTTPS.</p></div>
    <div class="card"><h3>Matching identity</h3><p>Timezone and language follow the exit location automatically, so each profile looks consistent.</p></div>
  </div>
  <p class="center" style="margin-top:18px"><a class="btn ghost" href="/proxies.php#pricing">See proxy packages</a></p>
</section>

<section>
  <h2>Premium fingerprints</h2>
  <p class="sub">Every plan includes a large free preset library. Want profiles that copy a specific real computer, such as a Dell XPS or an RTX gaming PC, with matching graphics card, CPU and Windows version? <a href="/fingerprints.php">Browse premium fingerprints</a> from <?= e(money_cents(min(array_column(premium_catalog(), 'price_cents') ?: [100]))) ?> each, paid from your wallet.</p>
</section>

<section id="pricing">
  <h2>Plans</h2>
  <p class="sub">Paid monthly in crypto. Buying again adds 30 days to your current end date.</p>
  <div class="plans">
    <?php foreach (browser_plans() as $code => $p) { browser_plan_card($code, $p, (bool) $user); } ?>
  </div>
  <?php $bundles = bundles(); if ($bundles): ?>
  <div class="group-title">Bundle with Veilo Proxies and save</div>
  <div class="plans">
    <?php foreach ($bundles as $code => $p) { bundle_plan_card($code, $p, (bool) $user); } ?>
  </div>
  <?php endif; ?>
</section>

<section id="download">
  <h2>Download</h2>
  <div class="card center">
    <p>Windows 10 and 11 (64-bit). The first start downloads the browser engine, about 190 MB.</p>
    <a class="btn" href="<?= e($download) ?>">Download Veilo Browser</a>
    <p class="muted" style="font-size:14px; margin-top:14px">Windows may warn that the installer is from an unknown publisher: choose <b>More info</b> → <b>Run anyway</b>.
      Then sign in with your <?= e(cfg('site_name', 'Veilo')) ?> account<?= $user ? '' : ' (<a href="/signup.php">create one free</a>)' ?>.</p>
  </div>
</section>

<section>
  <h2>Questions</h2>
  <div class="card">
    <h3>Do I need Veilo proxies?</h3>
    <p>No, any HTTP or SOCKS5 proxy works. Veilo proxies are made to pair with it.</p>
    <h3>How many computers can I use?</h3>
    <p>Solo covers 1 computer, Pro 2 and Team 5. Signing in on another computer signs out the one used longest ago; you can also sign computers out from your account page.</p>
    <h3>Does it work offline?</h3>
    <p>Yes, for up to 7 days between checks, as long as your subscription is still running.</p>
  </div>
</section>
<?php page_foot();
