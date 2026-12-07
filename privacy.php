<?php
require __DIR__ . '/app/bootstrap.php';
$site = cfg('site_name', 'Veilo');
page_head('Privacy Policy');
?>
<div class="prose">
  <h1>Privacy Policy</h1>
  <p>Last updated: <?= e(date('j F Y', filemtime(__FILE__))) ?></p>
  <p>This policy explains what <?= e($site) ?> collects and why. We collect as little as we need to run the service.</p>

  <h2>What we store</h2>
  <ul>
    <li><b>Account:</b> your email address and a hashed (unreadable) password.</li>
    <li><b>Orders:</b> the plan, price, date, payment status and the cryptocurrency used. Payments are handled by NOWPayments; we don't receive your wallet's private keys.</li>
    <li><b>Usage:</b> the amount of data your subscription has used and its expiry date, so we can enforce your plan.</li>
    <li><b>Security:</b> your IP address, briefly, to limit sign-up, login and free-trial abuse. These records are deleted after about 30 days.</li>
  </ul>

  <h2>What we don't do</h2>
  <ul>
    <li>We don't sell your data or use it for advertising.</li>
    <li>We don't use tracking or analytics cookies. The site sets one cookie to keep you logged in.</li>
  </ul>

  <h2>Why we use it</h2>
  <p>To create and run your account, deliver the plan you bought, prevent abuse, and answer support requests. The legal basis is the contract with you and our legitimate interest in keeping the service secure.</p>

  <h2>Who we share it with</h2>
  <p>Only service providers needed to run the service: our hosting provider and NOWPayments for payments. We disclose information to authorities only when the law requires it.</p>

  <h2>How long we keep it</h2>
  <p>Account and order data are kept while your account exists and for as long as accounting law requires afterwards. You can ask us to delete your account at any time.</p>

  <h2>Your rights</h2>
  <p>You can ask to see, correct, export or delete your data, and you can complain to your data-protection authority. <?= cfg('support_contact') ? 'Contact us at ' . e(cfg('support_contact')) . '.' : '' ?></p>
</div>
<?php page_foot();
