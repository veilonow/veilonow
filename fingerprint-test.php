<?php
require __DIR__ . '/app/bootstrap.php';
page_head('Browser fingerprint test — how unique is your browser?', 'Free browser fingerprint test: canvas, WebGL, audio, fonts, hardware and automation flags, with checks for the mismatches that give antidetect setups away. Runs in your browser.');
?>
<div class="hero" style="padding-bottom:10px">
  <h1>Browser fingerprint test<br><span>What your browser gives away.</span></h1>
  <p class="lead">Sites recognise you without cookies by reading dozens of small details from your browser. Here is what yours shares, and whether it looks consistent.</p>
</div>

<section style="padding-top:10px">
  <div class="card tool-hero">
    <div class="muted">Your fingerprint ID</div>
    <div class="tool-ip" id="fpid">…</div>
    <p class="muted" style="margin:6px 0 0; font-size:14px">Built from the values below. Open this page in another profile: a different ID means sites see a different computer.</p>
  </div>
</section>

<section>
  <h2 style="text-align:left; margin-bottom:4px">Consistency checks</h2>
  <p class="muted" style="margin:0 0 16px">A fingerprint that contradicts itself is easier to flag than a common one.</p>
  <div class="leak-checks" id="checks"></div>
</section>

<section>
  <h2 style="text-align:left; margin-bottom:12px">What your browser shares</h2>
  <div class="card" style="overflow-x:auto"><table class="fp-table" id="fp"></table></div>
  <p class="muted" style="font-size:13px">Everything runs in your browser. Nothing on this page is sent to or stored by Veilo.</p>
</section>

<section>
  <div class="trial-box">
    <div><b>Need a different, consistent fingerprint for every account?</b> Veilo Browser gives each profile its own canvas, WebGL, audio, fonts and hardware, matched to its proxy.</div>
    <a class="btn small" href="/browser.php">See Veilo Browser</a>
  </div>
</section>

<script>
(async function () {
  var rows = [], checks = [];
  function add(group, name, value) { rows.push([group, name, value === undefined || value === null || value === '' ? '—' : String(value)]); }
  function chk(state, title, text) { checks.push([state, title, text]); }
  async function sha(s) {
    var b = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(s));
    return Array.from(new Uint8Array(b)).map(function (x) { return x.toString(16).padStart(2, '0'); }).join('');
  }
  var n = navigator, tz = Intl.DateTimeFormat().resolvedOptions().timeZone;

  add('Browser', 'User agent', n.userAgent);
  var uaData = n.userAgentData;
  if (uaData) {
    add('Browser', 'Brands', uaData.brands.map(function (b) { return b.brand + ' ' + b.version; }).join(', '));
    try {
      var hi = await uaData.getHighEntropyValues(['platformVersion', 'architecture', 'model', 'fullVersionList']);
      add('Browser', 'Platform version', uaData.platform + ' ' + hi.platformVersion);
      add('Browser', 'Architecture', hi.architecture);
    } catch (e) {}
  }
  add('Browser', 'Platform', n.platform);
  add('Browser', 'Languages', (n.languages || []).join(', '));
  add('Browser', 'Timezone', tz + ' (UTC' + (new Date().getTimezoneOffset() > 0 ? '-' : '+') + Math.abs(new Date().getTimezoneOffset() / 60) + ')');
  add('Browser', 'Do Not Track', n.doNotTrack);
  add('Browser', 'Cookies enabled', n.cookieEnabled ? 'Yes' : 'No');
  add('Hardware', 'CPU threads', n.hardwareConcurrency);
  add('Hardware', 'Memory (GB)', n.deviceMemory);
  add('Hardware', 'Touch points', n.maxTouchPoints);
  add('Hardware', 'Screen', screen.width + '×' + screen.height + ' · ' + screen.colorDepth + '-bit · ' + devicePixelRatio + '× scale');
  add('Hardware', 'Window', innerWidth + '×' + innerHeight);

  // Canvas
  var canvasHash = '';
  try {
    var c = document.createElement('canvas'); c.width = 240; c.height = 60; var x = c.getContext('2d');
    x.textBaseline = 'top'; x.font = '16px Arial'; x.fillStyle = '#f60'; x.fillRect(100, 1, 62, 20);
    x.fillStyle = '#069'; x.fillText('Veilo fp 🦊 1.0', 2, 15); x.fillStyle = 'rgba(102,204,0,0.7)'; x.fillText('Veilo fp 🦊 1.0', 4, 17);
    canvasHash = (await sha(c.toDataURL())).slice(0, 16);
  } catch (e) { canvasHash = 'blocked'; }
  add('Graphics', 'Canvas hash', canvasHash);

  // WebGL
  var glVendor = '', glRenderer = '', glHash = '';
  try {
    var gl = document.createElement('canvas').getContext('webgl');
    var dbg = gl.getExtension('WEBGL_debug_renderer_info');
    glVendor = dbg ? gl.getParameter(dbg.UNMASKED_VENDOR_WEBGL) : gl.getParameter(gl.VENDOR);
    glRenderer = dbg ? gl.getParameter(dbg.UNMASKED_RENDERER_WEBGL) : gl.getParameter(gl.RENDERER);
    glHash = (await sha([glVendor, glRenderer, gl.getSupportedExtensions().join(','), gl.getParameter(gl.MAX_TEXTURE_SIZE)].join('|'))).slice(0, 16);
  } catch (e) { glVendor = 'blocked'; }
  add('Graphics', 'WebGL vendor', glVendor);
  add('Graphics', 'WebGL renderer', glRenderer);
  add('Graphics', 'WebGL hash', glHash);
  add('Graphics', 'WebGPU', n.gpu ? 'Available' : 'Not available');

  // Audio
  var audioHash = '';
  try {
    var ac = new OfflineAudioContext(1, 44100, 44100), o = ac.createOscillator(), comp = ac.createDynamicsCompressor();
    o.type = 'triangle'; o.frequency.value = 10000; o.connect(comp); comp.connect(ac.destination); o.start(0);
    var buf = await ac.startRendering(), d = buf.getChannelData(0), sum = 0;
    for (var i = 4500; i < 5000; i++) sum += Math.abs(d[i]);
    audioHash = sum.toFixed(8);
  } catch (e) { audioHash = 'blocked'; }
  add('Audio', 'Audio fingerprint', audioHash);

  // Fonts: measure a few common families against fallbacks.
  var fonts = ['Arial', 'Calibri', 'Cambria', 'Consolas', 'Segoe UI', 'Helvetica Neue', 'Menlo', 'San Francisco', 'Ubuntu', 'DejaVu Sans', 'Roboto', 'Noto Sans', 'Tahoma', 'Verdana', 'Georgia', 'Courier New'];
  var span = document.createElement('span'); span.textContent = 'mmmmmmmmmmlli10'; span.style.cssText = 'position:absolute;left:-9999px;font-size:72px';
  document.body.appendChild(span);
  var base = {}; ['monospace', 'serif', 'sans-serif'].forEach(function (f) { span.style.fontFamily = f; base[f] = span.offsetWidth; });
  var found = fonts.filter(function (f) { return ['monospace', 'serif', 'sans-serif'].some(function (b) { span.style.fontFamily = "'" + f + "'," + b; return span.offsetWidth !== base[b]; }); });
  span.remove();
  add('Fonts', 'Detected (of ' + fonts.length + ' tested)', found.join(', '));

  add('Automation', 'navigator.webdriver', n.webdriver ? 'true' : 'false');

  // Checks
  var ua = n.userAgent, uaWin = /Windows/.test(ua), uaMac = /Macintosh/.test(ua), uaLinux = /Linux/.test(ua) && !/Android/.test(ua);
  var plat = n.platform || '';
  if ((uaWin && !/Win/.test(plat)) || (uaMac && !/Mac/.test(plat)) || (uaLinux && !/Linux/.test(plat))) chk('bad', 'Operating system', 'User agent and platform disagree (' + plat + ').');
  else chk('ok', 'Operating system', 'User agent and platform agree.');
  var r = (glRenderer || '').toLowerCase();
  if ((uaWin && /apple m\d|metal/.test(r)) || (uaMac && /direct3d|d3d11/.test(r))) chk('bad', 'Graphics card', 'Graphics card does not fit the operating system.');
  else if (/swiftshader|llvmpipe/.test(r)) chk('warn', 'Graphics card', 'Software graphics, typical of servers and bots.');
  else chk('ok', 'Graphics card', glRenderer ? 'Plausible for this system.' : 'Hidden.');
  if (n.webdriver) chk('bad', 'Automation', 'navigator.webdriver is true: sites can tell this browser is automated.');
  else chk('ok', 'Automation', 'No automation flag.');
  if (canvasHash === 'blocked' || glVendor === 'blocked' || audioHash === 'blocked') chk('warn', 'Blocked APIs', 'Some APIs are blocked. That is rare and stands out by itself.');
  else chk('ok', 'Blocked APIs', 'Canvas, WebGL and audio all respond normally.');
  if (n.hardwareConcurrency && n.deviceMemory && n.hardwareConcurrency >= 16 && n.deviceMemory <= 2) chk('warn', 'Hardware', 'Many CPU threads but very little memory, an unusual mix.');
  else chk('ok', 'Hardware', (n.hardwareConcurrency || '?') + ' threads, ' + (n.deviceMemory || '?') + ' GB.');
  var lang = ((n.languages || [])[0] || '').split('-')[0];
  if (/^(America|Pacific)\//.test(tz) && ['ru', 'zh', 'ar'].indexOf(lang) !== -1) chk('warn', 'Language and timezone', 'Language ' + lang + ' with an American timezone is unusual.');
  else chk('ok', 'Language and timezone', lang + ' · ' + tz);

  document.getElementById('fpid').textContent = (await sha(rows.map(function (r) { return r[2]; }).join('|'))).slice(0, 20);
  var tbl = document.getElementById('fp'), last = '';
  rows.forEach(function (r) {
    if (r[0] !== last) { tbl.insertAdjacentHTML('beforeend', '<tr class="grp"><th colspan="2"></th></tr>'); tbl.lastElementChild.querySelector('th').textContent = r[0]; last = r[0]; }
    var tr = document.createElement('tr'), a = document.createElement('td'), b = document.createElement('td');
    a.textContent = r[1]; b.textContent = r[2]; tr.append(a, b); tbl.appendChild(tr);
  });
  var box = document.getElementById("checks");
  checks.forEach(function (c) {
    var d = document.createElement('div'); d.className = 'card check ' + c[0];
    var b = document.createElement('b'); b.textContent = c[1];
    var s = document.createElement('span'); s.className = 'res'; s.textContent = c[0] === 'ok' ? 'Looks fine' : c[0] === 'warn' ? 'Unusual' : 'Mismatch';
    var p = document.createElement('p'); p.className = 'muted'; p.textContent = c[2];
    d.append(b, s, p); box.appendChild(d);
  });
})();
</script>
<?php page_foot();
