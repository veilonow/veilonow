<?php
require __DIR__ . '/app/bootstrap.php';
page_head('Free tools — IP check and browser fingerprint test', 'Free tools from Veilo: see your IP and location, check for WebRTC and timezone leaks, and test your browser fingerprint.');
?>
<div class="hero" style="padding-bottom:10px">
  <h1>Free tools<br><span>Check your setup before sites do.</span></h1>
  <p class="lead">Free, no sign-up, and everything runs in your browser.</p>
</div>
<section style="padding-top:10px">
  <div class="grid">
    <a class="card tool-card" href="/my-ip.php"><span>🌍</span><h3>What is my IP?</h3><p>Your IP, country, city and network, plus WebRTC, timezone, language and IPv6 leak checks.</p></a>
    <a class="card tool-card" href="/fingerprint-test.php"><span>🧬</span><h3>Browser fingerprint test</h3><p>Canvas, WebGL, audio, fonts and hardware, with checks for mismatches that get accounts flagged.</p></a>
  </div>
</section>
<?php page_foot();
