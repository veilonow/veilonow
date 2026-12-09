<?php
require __DIR__ . '/app/bootstrap.php';
$user = current_user();
$trial = browser_trial();
$download = (string) cfg('browser_download_url', 'https://github.com/veilonow/browser/releases/latest');
page_head('Veilo Browser — antidetect browser', 'Antidetect browser with a separate fingerprint, proxy and cookies for every profile. Built for Veilo proxies.');
?>
<div class="hero split">
  <div>
    <h1>Veilo Browser<br><span>A separate identity for every account.</span></h1>
    <p class="lead">Run many accounts side by side. Each profile has its own fingerprint, proxy, cookies and storage, so sites see separate, ordinary computers. Drive it by hand or from code.</p>
    <div class="cta">
      <a class="btn" href="#download">Download for Windows</a>
      <a class="btn ghost" href="#pricing">See plans</a>
    </div>
    <p class="trust">Free <?= (int) $trial['days'] ?>-day trial with <?= (int) $trial['profiles'] ?> profiles<?= trial_plan()['enabled'] ? ' and Veilo proxies (' . e(trial_plan()['note']) . ')' : '' ?> · starts when you first sign in to the app</p>
  </div>
  <?php code_window('start-profile.py', [
      'Python' => <<<'CODE'
import requests
from playwright.sync_api import sync_playwright

API, TOKEN = "http://127.0.0.1:40325", "YOUR_TOKEN"
cdp = requests.post(f"{API}/profiles/shop-us-3/start",
    headers={"Authorization": f"Bearer {TOKEN}"}).json()["cdp"]

with sync_playwright() as p:
    browser = p.chromium.connect_over_cdp(cdp["web_socket_debugger_url"])
    page = browser.contexts[0].new_page()
    page.goto("https://veilonow.io/my-ip.php")
CODE,
      'Node' => <<<'CODE'
import puppeteer from 'puppeteer-core';

const API = 'http://127.0.0.1:40325', TOKEN = 'YOUR_TOKEN';
const res = await fetch(`${API}/profiles/shop-us-3/start`, {
  method: 'POST', headers: { Authorization: `Bearer ${TOKEN}` },
});
const { cdp } = await res.json();
const browser = await puppeteer.connect({ browserWSEndpoint: cdp.web_socket_debugger_url });
const page = await browser.newPage();
await page.goto('https://veilonow.io/my-ip.php');
CODE,
      'cURL' => <<<'CODE'
curl -X POST http://127.0.0.1:40325/profiles/shop-us-3/start \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -d '{"headless": true}'
CODE,
  ], [
      '$ python start-profile.py',
      '✓ Profile "Shop US #3" started · pid 18244',
      '  cdp  ws://127.0.0.1:52811/devtools/browser/7c1e9a…',
      '  proxy  Veilo · USA Mobile',
      '  fingerprint  Windows 11 · RTX 3060',
      '→ https://veilonow.io/my-ip.php',
      '  IP 172.56.18.44 · US · T-Mobile USA',
      '  timezone America/Chicago ✓ matches IP',
      '  WebRTC no leak ✓',
      '✓ Done in one profile, ready for the next',
  ], 'Example run. Copy your API token from Settings → API in the app.'); ?>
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
  <h2>Every profile is its own computer</h2>
  <p class="sub">Open ten profiles side by side and each one looks like a different person on a different machine.</p>
  <div class="isolation">
    <div class="card"><span>🍪</span><b>Cookies &amp; storage</b><p>Logins, local storage and cache never cross between profiles.</p></div>
    <div class="card"><span>🧬</span><b>Fingerprint</b><p>Canvas, WebGL, audio, fonts, CPU and screen, fixed per profile.</p></div>
    <div class="card"><span>🌍</span><b>IP &amp; location</b><p>Its own proxy, with timezone and language to match.</p></div>
    <div class="card"><span>🏷️</span><b>Name &amp; notes</b><p>Window titles, folders and notes so you always know which account is which.</p></div>
  </div>
</section>

<section>
  <h2>Made for people who run many accounts</h2>
  <div class="usecases">
    <div class="card"><span>📣</span><h3>Agencies &amp; social media</h3><p>Run each client's Facebook, Instagram, TikTok and X accounts in their own profile.</p></div>
    <div class="card"><span>🛒</span><h3>E-commerce sellers</h3><p>Keep Amazon, eBay and Etsy storefronts separate, each with its own location.</p></div>
    <div class="card"><span>💸</span><h3>Affiliate &amp; ads</h3><p>Manage ad accounts and campaigns without one ban spreading to the rest.</p></div>
    <div class="card"><span>🧪</span><h3>QA &amp; research</h3><p>Test sites as new visitors from other countries, or open untrusted links safely.</p></div>
  </div>
  <p class="muted center" style="font-size:13px; margin-top:12px">Platform names are their owners' trademarks. Veilo is not affiliated with them; follow each site's rules.</p>
</section>

<section id="automation">
  <h2>Automate it</h2>
  <p class="sub">A local API starts any profile and hands you a Chrome DevTools address for Playwright, Puppeteer or Selenium. There's also an MCP server so AI agents can drive profiles. Copy your token from <b>Settings → API</b> in the app.</p>
  <p class="center"><a class="btn ghost" href="#">See the example at the top</a></p>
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
  <div class="trial-box">
    <div><b>Check your setup.</b> Open our free <a href="/fingerprint-test.php">fingerprint test</a> and <a href="/my-ip.php">IP &amp; leak check</a> inside a profile to see exactly what sites see.</div>
    <a class="btn small" href="/tools.php">Free tools</a>
  </div>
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
