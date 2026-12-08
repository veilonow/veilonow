<?php
require __DIR__ . '/app/bootstrap.php';
$user = current_user();
$trial = trial_plan();

// Official sources only. Hiddify's direct links are the ones its own README publishes.
$platforms = [
    'ios' => ['📱', 'iPhone & iPad', [
        ['Hiddify', 'free, open source, one tap to import your link', [['App Store', 'https://apps.apple.com/app/hiddify-proxy-vpn/id6596777532']]],
        ['Streisand', 'Free and simple, supports VLESS Reality', [['App Store', 'https://apps.apple.com/app/streisand/id6450534064']]],
        ['V2Box', 'Free alternative with widgets', [['App Store', 'https://apps.apple.com/app/v2box-v2ray-client/id6446814690']]],
    ]],
    'android' => ['🤖', 'Android', [
        ['Hiddify', 'free, open source', [['Google Play', 'https://play.google.com/store/apps/details?id=app.hiddify.com'], ['APK download', 'https://github.com/hiddify/hiddify-app/releases/latest/download/Hiddify-Android-universal.apk']]],
        ['v2rayNG', 'Popular open-source client by 2dust (APK on GitHub)', [['Download', 'https://github.com/2dust/v2rayNG/releases/latest']]],
    ]],
    'windows' => ['🪟', 'Windows', [
        ['Hiddify', 'free installer for Windows 10 and 11', [['Download installer', 'https://github.com/hiddify/hiddify-app/releases/latest/download/Hiddify-Windows-Setup-x64.exe']]],
        ['v2rayN', 'Advanced open-source client by 2dust', [['Download', 'https://github.com/2dust/v2rayN/releases/latest']]],
    ]],
    'mac' => ['💻', 'macOS', [
        ['Hiddify', 'App Store on Apple-chip Macs (M1 and newer); direct download for Intel Macs', [['App Store', 'https://apps.apple.com/app/hiddify-proxy-vpn/id6596777532'], ['Intel Mac (DMG)', 'https://github.com/hiddify/hiddify-app/releases/latest/download/Hiddify-MacOS.dmg']]],
        ['V2Box', 'Free alternative from the App Store', [['App Store', 'https://apps.apple.com/app/v2box-v2ray-client/id6446814690']]],
        ['v2rayN', 'Advanced open-source client', [['Download', 'https://github.com/2dust/v2rayN/releases/latest']]],
    ]],
    'linux' => ['🐧', 'Linux', [
        ['Hiddify', 'AppImage, .deb or .rpm', [['AppImage', 'https://github.com/hiddify/hiddify-app/releases/latest/download/Hiddify-Linux-x64-AppImage.AppImage'], ['.deb', 'https://github.com/hiddify/hiddify-app/releases/latest/download/Hiddify-Debian-x64.deb'], ['.rpm', 'https://github.com/hiddify/hiddify-app/releases/latest/download/Hiddify-rpm-x64.rpm']]],
        ['v2rayN', 'Advanced open-source client', [['Download', 'https://github.com/2dust/v2rayN/releases/latest']]],
    ]],
];

page_head('Downloads', 'Veilo Browser for Windows, and free apps for iPhone, Android, Windows, macOS and Linux that connect to Veilo Proxies.');
$browserDownload = (string) cfg('browser_download_url', 'https://github.com/veilonow/browser/releases/latest');
?>
<section style="padding-top:30px">
  <h1 style="text-align:center; font-size:clamp(30px,5vw,44px); margin:10px 0">Downloads</h1>

  <div class="card" id="browser" style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:16px; margin:22px 0 40px">
    <div>
      <h3 style="font-size:20px">Veilo Browser <span class="pill paid">Windows 10 / 11</span></h3>
      <p>The antidetect browser. Sign in with your Veilo account; your Veilo proxies are one click away inside the app.</p>
    </div>
    <div class="app-links">
      <a class="btn" href="<?= e($browserDownload) ?>" data-track="Download Veilo Browser">Download Veilo Browser</a>
      <a class="btn ghost" href="/browser.php">Learn more</a>
    </div>
  </div>

  <h2>Apps for Veilo Proxies</h2>
  <p class="sub">Free apps for every device. Install one, then add your personal link from your account page.</p>

  <div class="os-tabs" role="tablist">
    <?php foreach ($platforms as $key => [$icon, $label]): ?>
      <button type="button" role="tab" data-os="<?= e($key) ?>"><span><?= $icon ?></span> <?= e($label) ?></button>
    <?php endforeach; ?>
  </div>

  <?php foreach ($platforms as $key => [$icon, $label, $apps]): ?>
    <div class="os-panel" data-os="<?= e($key) ?>">
      <h2 class="os-title"><?= $icon ?> <?= e($label) ?></h2>
      <div class="apps-grid">
        <?php foreach ($apps as $i => [$name, $note, $links]): ?>
          <div class="card app-card<?= $i === 0 ? ' best' : '' ?>">
            <h3><?= e($name) ?><?php if ($i === 0): ?> <span class="pill paid">Recommended</span><?php endif; ?></h3>
            <p><?= e($note) ?></p>
            <div class="app-links">
              <?php foreach ($links as $j => [$text, $url]): ?>
                <a class="btn small<?= $i === 0 && $j === 0 ? '' : ' ghost' ?>" href="<?= e($url) ?>" target="_blank" rel="noopener" data-track="Download <?= e($name . ' · ' . $label . ' · ' . $text) ?>"><?= e($text) ?></a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
</section>

<section>
  <h2>Connect in 3 steps</h2>
  <p class="sub">The same on every device.</p>
  <div class="grid">
    <div class="card"><h3>1. Install</h3><p>Download one of the apps above. Hiddify is the easiest and works everywhere.</p></div>
    <div class="card"><h3>2. Add your link</h3><p>On <a href="/account.php">your account page</a>, tap <b>Open in Hiddify</b>, or scan the QR code from the app (Add profile → Scan QR code), or copy the link and paste it.</p></div>
    <div class="card"><h3>3. Connect</h3><p>Tap connect. Choose your exit location on your account page any time; no changes needed in the app.</p></div>
  </div>
  <?php if (!$user): ?>
    <div class="trial-box">
      <div><b>No account yet?</b> <?= $trial['enabled'] ? 'Try it free: ' . e($trial['note']) . ', no card needed.' : 'Create one in 20 seconds.' ?></div>
      <a class="btn small" href="<?= $trial['enabled'] ? '/signup.php?trial=1' : '/signup.php' ?>"><?= $trial['enabled'] ? 'Start free trial' : 'Sign up' ?></a>
    </div>
  <?php endif; ?>
  <p class="muted center" style="font-size:13px; margin-top:22px">These are independent apps made by their own developers; we're not affiliated with them. Download them only from the official links above.</p>
</section>

<script>
(function () {
  var ua = navigator.userAgent, p = navigator.platform || '';
  var os = /iPhone|iPad|iPod/.test(ua) || (p === 'MacIntel' && navigator.maxTouchPoints > 1) ? 'ios'
    : /Android/.test(ua) ? 'android' : /Win/.test(p + ua) ? 'windows' : /Mac/.test(p + ua) ? 'mac' : /Linux|X11/.test(p + ua) ? 'linux' : 'ios';
  var tabs = document.querySelectorAll('.os-tabs button'), panels = document.querySelectorAll('.os-panel');
  function show(key) {
    tabs.forEach(function (t) { t.classList.toggle('on', t.dataset.os === key); t.setAttribute('aria-selected', t.dataset.os === key); });
    panels.forEach(function (pn) { pn.hidden = pn.dataset.os !== key; });
  }
  tabs.forEach(function (t) { t.onclick = function () { show(t.dataset.os); }; });
  document.documentElement.classList.add('os-js');
  function fromHash() { var h = location.hash.slice(1); return h in { ios: 1, android: 1, windows: 1, mac: 1, linux: 1 } ? h : null; }
  show(fromHash() || os);
  window.addEventListener('hashchange', function () { if (fromHash()) show(fromHash()); });
})();
</script>
<?php page_foot();
