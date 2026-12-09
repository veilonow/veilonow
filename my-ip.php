<?php
require __DIR__ . '/app/bootstrap.php';
$ip = client_ip();
page_head('What is my IP? Free IP, location and WebRTC leak check', 'See the IP address, location, ISP and timezone websites see, and check your browser or proxy for WebRTC and timezone leaks. Free, no sign-up.');
?>
<div class="hero" style="padding-bottom:10px">
  <h1>What is my IP?<br><span>See what websites see.</span></h1>
  <p class="lead">Your public IP, where it appears to be, and whether your browser leaks anything your proxy or VPN should be hiding.</p>
</div>

<section style="padding-top:10px">
  <div class="card tool-hero">
    <div class="muted">Your IP address</div>
    <div class="tool-ip" id="ip"><?= e($ip) ?></div>
    <button class="btn small" type="button" data-copy-text="<?= e($ip) ?>">Copy</button>
  </div>

  <div class="tool-grid" style="margin-top:16px">
    <div class="card"><div class="muted">Country</div><b id="country">…</b></div>
    <div class="card"><div class="muted">City / region</div><b id="city">…</b></div>
    <div class="card"><div class="muted">Network (ISP)</div><b id="isp">…</b></div>
    <div class="card"><div class="muted">IP timezone</div><b id="iptz">…</b></div>
  </div>
</section>

<section>
  <h2 style="text-align:left; margin-bottom:4px">Leak checks</h2>
  <p class="muted" style="margin:0 0 16px">A proxy only hides you if your browser agrees with it. These run in your browser; nothing is stored.</p>
  <div class="leak-checks">
    <div class="card check" id="c-webrtc"><b>WebRTC</b><span class="res">Checking…</span><p class="muted">Video-call features can reveal your real IP around a proxy.</p></div>
    <div class="card check" id="c-tz"><b>Timezone</b><span class="res">Checking…</span><p class="muted">Your computer's clock zone should match the IP's location.</p></div>
    <div class="card check" id="c-lang"><b>Language</b><span class="res">Checking…</span><p class="muted">Browser language compared with the IP's country.</p></div>
    <div class="card check" id="c-ipv6"><b>IPv6</b><span class="res">Checking…</span><p class="muted">A second, IPv6 address can bypass a proxy that only covers IPv4.</p></div>
  </div>
</section>

<section>
  <div class="trial-box">
    <div><b>Want this to come back clean?</b> <a href="/browser.php">Veilo Browser</a> matches timezone and language to each profile's proxy and blocks WebRTC leaks. <a href="/fingerprint-test.php">Test your fingerprint too</a>.</div>
    <a class="btn small" href="/proxies.php">See Veilo Proxies</a>
  </div>
</section>

<script>
(function () {
  var ip = <?= json_encode($ip) ?>, geo = null;
  function set(id, txt) { var el = document.getElementById(id); if (el) el.textContent = txt; }
  function check(id, state, txt) {
    var el = document.getElementById(id); if (!el) return;
    el.classList.remove('ok', 'warn', 'bad'); el.classList.add(state);
    el.querySelector('.res').textContent = txt;
  }
  var browserTz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
  var langs = (navigator.languages || [navigator.language || '']).join(', ');

  fetch('https://ipapi.co/' + encodeURIComponent(ip) + '/json/').then(function (r) { return r.json(); }).then(function (g) {
    if (!g || g.error) throw new Error('lookup');
    geo = g;
    set('country', (g.country_name || '?') + (g.country_code ? ' (' + g.country_code + ')' : ''));
    set('city', [g.city, g.region].filter(Boolean).join(', ') || '—');
    set('isp', g.org || '—');
    set('iptz', g.timezone || '—');
    if (!g.timezone) check('c-tz', 'warn', 'Unknown');
    else if (g.timezone === browserTz) check('c-tz', 'ok', 'Match · ' + browserTz);
    else check('c-tz', 'bad', 'Mismatch · computer ' + browserTz + ', IP ' + g.timezone);
    var cc = (g.country_code || '').toLowerCase(), first = (navigator.languages || [navigator.language || ''])[0] || '';
    var region = (first.split('-')[1] || '').toLowerCase();
    var spoken = (g.languages || '').toLowerCase().split(',').map(function (x) { return x.split('-')[0]; });
    if (!cc) check('c-lang', 'warn', langs);
    else if (region === cc || spoken.indexOf(first.split('-')[0].toLowerCase()) !== -1) check('c-lang', 'ok', 'Fits · ' + langs);
    else check('c-lang', 'warn', 'Unusual for ' + g.country_code + ' · ' + langs);
  }).catch(function () {
    ['country', 'city', 'isp', 'iptz'].forEach(function (id) { set(id, 'Unavailable'); });
    check('c-tz', 'warn', 'Your timezone: ' + browserTz);
    check('c-lang', 'warn', langs);
  });

  // WebRTC: collect the public addresses STUN reports and compare with the HTTP IP.
  try {
    var seen = {}, pc = new RTCPeerConnection({ iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] });
    pc.createDataChannel('x');
    pc.onicecandidate = function (e) {
      if (!e.candidate) return;
      var m = /([0-9]{1,3}(\.[0-9]{1,3}){3}|[0-9a-f]{1,4}(:[0-9a-f]{0,4}){2,7})/i.exec(e.candidate.candidate);
      if (m && / typ srflx/.test(e.candidate.candidate)) seen[m[1]] = 1;
    };
    pc.createOffer().then(function (o) { return pc.setLocalDescription(o); });
    setTimeout(function () {
      pc.close();
      var other = Object.keys(seen).filter(function (a) { return a !== ip; });
      if (!Object.keys(seen).length) check('c-webrtc', 'ok', 'No IP exposed');
      else if (!other.length) check('c-webrtc', 'ok', 'Same IP as above');
      else check('c-webrtc', 'bad', 'Leak · also shows ' + other.join(', '));
    }, 2500);
  } catch (e) { check('c-webrtc', 'ok', 'WebRTC is off'); }

  fetch('https://api64.ipify.org?format=json').then(function (r) { return r.json(); }).then(function (d) {
    if (d.ip && d.ip !== ip) check('c-ipv6', 'warn', 'Sites can also see ' + d.ip);
    else check('c-ipv6', 'ok', 'No separate IPv6 address');
  }).catch(function () { check('c-ipv6', 'ok', 'No IPv6 connection'); });

  document.querySelectorAll('[data-copy-text]').forEach(function (b) {
    b.addEventListener('click', function () { navigator.clipboard.writeText(b.getAttribute('data-copy-text')).then(function () { b.textContent = 'Copied ✓'; }); });
  });
})();
</script>
<?php page_foot();
