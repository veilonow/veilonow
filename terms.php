<?php
require __DIR__ . '/app/bootstrap.php';
$site = cfg('site_name', 'Veilo');
page_head('Terms of Service');
?>
<div class="prose">
  <h1>Terms of Service</h1>
  <p>Last updated: <?= e(date('j F Y', filemtime(__FILE__))) ?></p>
  <p>These terms apply when you create an account or buy a plan from <?= e($site) ?> (“we”, “us”). By using the service you agree to them.</p>

  <h2>The service</h2>
  <p>We sell two services, alone or together. Veilo Browser is a licence to use our antidetect browser on a set number of computers and profiles for a set number of days. Veilo Proxies give access to a private network connection through a personal subscription link. Proxy plans either give unlimited data for a set number of days, or a data allowance that is valid for a set number of days. We aim for high availability but can't guarantee uninterrupted service, specific speeds, or access from every country or network.</p>

  <h2>Your account</h2>
  <ul>
    <li>Keep your password and subscription link private. Your plan is for your own personal use; don't share or resell it.</li>
    <li>You must be at least 18, or have permission from a parent or guardian.</li>
    <li>One free trial per person. We may refuse trials that appear to be abused.</li>
  </ul>

  <h2>Acceptable use</h2>
  <p>You may not use the service for anything illegal where you or we are, including: sending spam, attacking or scanning other systems, distributing malware, infringing copyright, accessing material depicting the abuse of children, fraud, or harassment. We may suspend or end accounts that break these rules, without a refund.</p>

  <h2 id="refunds">Payments and refunds</h2>
  <ul>
    <li>Prices are shown in US dollars. Payments are made in cryptocurrency through our payment provider, NOWPayments, whose own terms also apply.</li>
    <li>Your plan activates automatically once the payment is confirmed.</li>
    <li>Because crypto payments can't be reversed, purchases are generally final. If the service doesn't work for you, contact us and we'll try to fix it.</li>
    <li><b>Our goodwill promise:</b> if your paid plan doesn't work as described and we can't fix it, we make it right with extra days or credit in your Veilo wallet, which you can spend on anything we sell. Where neither helps, we may refund at our discretion. This doesn't affect any rights you have under the law.</li>
    <li>Plans don't renew automatically. When a plan ends, the connection pauses until you buy another plan.</li>
  </ul>

  <h2>Changes and termination</h2>
  <p>We may change prices or these terms; changes don't affect a plan you've already paid for. You can stop using the service at any time. We may suspend the service for maintenance, security reasons, or if required by law.</p>

  <h2>Liability</h2>
  <p>The service is provided “as is”. To the extent the law allows, we are not liable for indirect losses, or for more than the amount you paid us in the last 3 months.</p>

  <h2>Contact</h2>
  <p><?= cfg('support_contact') ? 'Reach us at ' . e(cfg('support_contact')) . '.' : 'Use the support link at the bottom of the page.' ?></p>
  <p style="font-size:13px">Flag images: <a href="https://github.com/jdecked/twemoji">Twemoji</a>, © Twitter, Inc. and other contributors, <a href="https://creativecommons.org/licenses/by/4.0/">CC-BY 4.0</a>.</p>
</div>
<?php page_foot();
