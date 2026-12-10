<?php
require __DIR__ . '/app/bootstrap.php';
$user = current_user();
$trial = trial_plan();
page_head('Veilo Proxies — private VLESS connections', 'Encrypted VLESS Reality proxies that work on any device and on networks that block ordinary VPNs. Pay with crypto.');
?>
<?php
$sh = socks_available() ? socks_host() : 'vpn.veilonow.io';
$sp = socks_available() ? (int) cfg('socks_port') : 10808;
$px = "socks5h://USER:PASS@$sh:$sp";
?>
<div class="hero split">
  <div>
    <h1>Veilo Proxies<br><span>Private, fast, hard to block.</span></h1>
    <p class="lead">Encrypted VLESS Reality, WireGuard or plain SOCKS5, with US mobile, rotating and sticky IPs. Use them in any app or tool, or one click away inside Veilo Browser.</p>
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
  <?php code_window('proxy-request.sh', [
      'cURL' => "curl -x $px \\
  https://ipinfo.io/json",
      'Python' => "import requests  # pip install requests[socks]

proxy = \"$px\"
r = requests.get(\"https://ipinfo.io/json\",
                 proxies={\"http\": proxy, \"https\": proxy})
print(r.json())",
      'Node' => "// npm i socks-proxy-agent
import https from 'node:https';
import { SocksProxyAgent } from 'socks-proxy-agent';

const agent = new SocksProxyAgent('$px');
https.get('https://ipinfo.io/json', { agent },
  (res) => res.pipe(process.stdout));",
      'Go' => "// golang.org/x/net/proxy
d, _ := proxy.SOCKS5(\"tcp\", \"$sh:$sp\",
    &proxy.Auth{User: \"USER\", Password: \"PASS\"}, proxy.Direct)
c := &http.Client{Transport: &http.Transport{Dial: d.Dial}}
res, _ := c.Get(\"https://ipinfo.io/json\")",
  ], [
      '$ run proxy-request',
      'HTTP/2 200',
      '{',
      '  "ip": "172.56.18.44",',
      '  "city": "Dallas",',
      '  "region": "Texas",',
      '  "country": "US",',
      '  "org": "AS21928 T-Mobile USA, Inc.",',
      '  "timezone": "America/Chicago"',
      '}',
      '✓ Exit: USA Mobile · new IP every 5 minutes',
  ], 'Example response. Your own login is on your account page.'); ?>
</div>

<section>
  <h2>Why Veilo Proxies</h2>
  <p class="sub">Built on modern protocols that blend in with normal web traffic.</p>
  <div class="grid three">
    <div class="card"><h3>Works where others fail</h3><p>VLESS with Reality looks like ordinary HTTPS, so it keeps working on networks that block typical VPNs.</p></div>
    <div class="card"><h3>All your devices</h3><p>iPhone, Android, Windows, macOS and Linux, with free apps like Hiddify, v2rayNG and Streisand.</p></div>
    <div class="card"><h3>Instant setup</h3><p>Your personal link and QR code appear the moment you pay. Scan it in the app and connect.</p></div>
    <div class="card"><h3>Built into Veilo Browser</h3><p>Already use <a href="/browser.php">Veilo Browser</a>? Click <b>Veilo proxies</b> in the app and your connection is added to every profile you choose.</p></div>
    <div class="card"><h3>Rotating, sticky or mobile</h3><p>A new IP on every request, the same IP for 10 minutes, or US mobile IPs. Pick the type each job needs.</p></div>
    <div class="card"><h3>Pay with crypto</h3><p>Bitcoin, USDT, Ethereum, Litecoin and many more. Only an email is needed to sign up.</p></div>
  </div>
</section>

<section id="use-cases">
  <h2>Built for real work</h2>
  <p class="sub">What our customers use Veilo Proxies for.</p>
  <div class="usecases">
    <div class="card"><span>👥</span><h3>Multi-account management</h3><p>Keep social, ad and seller accounts apart, each on its own IP and location.</p></div>
    <div class="card"><span>🛒</span><h3>E-commerce &amp; marketplaces</h3><p>Check listings, prices and stock as shoppers in another country see them.</p></div>
    <div class="card"><span>📈</span><h3>Price &amp; market research</h3><p>Collect public prices and offers without your own IP being rate-limited.</p></div>
    <div class="card"><span>🔎</span><h3>SEO &amp; search results</h3><p>See real local search results and rankings from the country you target.</p></div>
    <div class="card"><span>📣</span><h3>Ad verification</h3><p>Check that your ads show correctly, and to the right audience, in each location.</p></div>
    <div class="card"><span>🧪</span><h3>Local testing</h3><p>Test geo-redirects, prices, cookie banners and content per country before launch.</p></div>
    <div class="card"><span>📱</span><h3>Mobile-only apps &amp; sites</h3><p>US mobile IPs for sites that trust phone networks more than data centres.</p></div>
    <div class="card"><span>🔒</span><h3>Private browsing anywhere</h3><p>Encrypted access on hotel, office and school Wi-Fi that blocks ordinary VPNs.</p></div>
  </div>
</section>

<section id="connect">
  <h2>Connect your way</h2>
  <p class="sub">One account, one data balance, three ways in. Use whichever your app or tool understands.</p>
  <div class="grid">
    <div class="card"><h3>Veilo link <span class="pill">Recommended</span></h3><p>Encrypted VLESS Reality. Scan the QR code in Hiddify on any phone or computer, or one click inside <a href="/browser.php">Veilo Browser</a>.</p></div>
    <?php if (wireguard_available()): ?><div class="card"><h3>WireGuard</h3><p>A .conf file and QR code for the official WireGuard app. Turn it on from your account.</p></div><?php endif; ?>
    <?php if (socks_available()): ?><div class="card"><h3>SOCKS5</h3><p>A <b>host:port:user:pass</b> login for GoLogin, AdsPower, Multilogin, scrapers and bots. Turn it on from your account.</p></div><?php endif; ?>
  </div>
</section>

<section>
  <h2>Up and running in two minutes</h2>
  <div class="steps">
    <div class="card"><h3>Create an account</h3><p>Only an email. <?= $trial['enabled'] ? 'Start the free trial, or buy' : 'Buy' ?> a data pack with crypto.</p></div>
    <div class="card"><h3>Pick an exit location</h3><p>Choose a country and IP type from your account. Switch any time, no app changes.</p></div>
    <div class="card"><h3>Connect</h3><p>Scan the QR code, import the WireGuard file, or paste the SOCKS5 login into your tool.</p></div>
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
        <?php if (route_suspended($r)): ?><span class="pill expired">Out of order</span><?php else: ?><?= route_pills($r) ?><?php endif; ?>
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
  <?php $grp = array_filter(plans(), static fn ($p) => $p['type'] === 'data' && empty($p['forever'])); if ($grp): ?>
  <div class="group-title">Data packs</div>
  <div class="plans">
    <?php foreach ($grp as $id => $p) { plan_card($id, $p, (bool) $user); } ?>
  </div>
  <?php endif; ?>
  <?php $grp = array_filter(plans(), static fn ($p) => !empty($p['forever'])); if ($grp): ?>
  <div class="group-title">Never expires</div>
  <p class="muted" style="margin:-4px 0 12px">Pay a little more per GB and keep your data until you use it. No end date, no rush.</p>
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
  <details><summary>Should I use the Veilo link or SOCKS5?</summary><p>Use the Veilo link (VLESS Reality) whenever your app supports it: it encrypts everything with TLS 1.3, only accepts your personal key, and looks like an ordinary visit to a popular HTTPS website, so it's private and hard to block. SOCKS5 is there for tools that only accept host:port:user:pass, such as other antidetect browsers and scrapers. It doesn't encrypt your traffic and is easy to block, so don't use it for private browsing on public Wi-Fi.</p></details>
  <?php $srcs = array_values(array_unique(array_filter(array_map('route_ip_source', route_rows())))); ?>
  <details><summary>Where do your IPs come from?</summary><p><?= $srcs ? 'Each location shows its IP type: ' . e(implode(', ', $srcs)) . '. ' : '' ?><b>Mobile carrier</b> IPs come from phone networks and are the most trusted. <b>Residential</b> IPs come from home internet connections. <b>ISP</b> IPs are static and registered to an internet provider. <b>Data centre</b> IPs are fast server addresses. We source them from established providers and run the connection to them on our own servers, so your app only ever talks to Veilo.</p></details>
  <details><summary>What do rotating, sticky and mobile mean?</summary><p><b>Rotating</b> gives you a new IP on every request, good for collecting public data. <b>Sticky</b> keeps the same IP for about 10 minutes, good for logging in and filling forms. <b>Mobile</b> uses US phone-network IPs that change every few minutes, which many sites trust more. Each location on this page shows its type.</p></details>
  <details><summary>Can I use Veilo Proxies with GoLogin, AdsPower or Multilogin?</summary><p>Yes. Turn on SOCKS5 in your account and paste the host, port, username and password into the profile's proxy settings. In Veilo Browser you don't need to: click <b>Veilo proxies</b> in the app and it sets everything up.</p></details>
  <details><summary>What isn't allowed?</summary><p>Anything illegal, spam, fraud, attacks on other systems, or getting around a site's paywall or payment. We suspend accounts that do this, without refund.</p></details>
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
