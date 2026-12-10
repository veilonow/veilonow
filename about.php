<?php
require __DIR__ . '/app/bootstrap.php';
$site = cfg('site_name', 'Veilo');
$support = (string) cfg('support_contact', '');
page_head('About ' . $site, 'Who builds Veilo Browser and Veilo Proxies, how the service works, and how to reach us.');
?>
<div class="prose">
  <h1>About <?= e($site) ?></h1>
  <p class="lead" style="text-align:left; margin-left:0">We build tools for people who work with many accounts and many locations: an antidetect browser and private proxies, designed to work together from one account.</p>

  <h2>Who we are</h2>
  <p><?= e($site) ?> is built and run by a small, independent team. We started it because the tools we used every day were either expensive, slow to set up, or got blocked: a browser in one place, proxies in another, and hosts, ports and passwords to copy between them. <?= e($site) ?> puts both in one account, so a new profile with its own fingerprint and its own exit location takes one click.</p>

  <h2>What we run</h2>
  <ul>
    <li><b>Our own servers.</b> Veilo Proxies run on servers we operate, with modern protocols (VLESS Reality, WireGuard and SOCKS5).</li>
    <li><b>Exit locations from trusted networks.</b> Each location on the <a href="/proxies.php#locations">Proxies page</a> says what kind of IP it uses, such as mobile carrier or residential, and how often it changes.</li>
    <li><b>Veilo Browser</b> is built on an open-source Chromium engine with fingerprint controls, with our own launcher, profile manager and automation API on top.</li>
  </ul>

  <h2>How we work</h2>
  <ul>
    <li><b>Try before you pay.</b> Both products have a free trial with no card, so you can check them with your own sites first.</li>
    <li><b>Crypto only, email only.</b> No name, address or ID needed. Payments are handled by NOWPayments.</li>
    <li><b>Fair when things go wrong.</b> Crypto can't be refunded automatically, but if your paid plan doesn't work as it should and we can't fix it, we make it right with extra days or wallet credit. See our <a href="/terms.php#refunds">terms</a>.</li>
    <li><b>Clear rules.</b> No spam, fraud, attacks or anything illegal. Accounts that break the <a href="/terms.php">terms</a> are closed.</li>
    <li><b>Little data.</b> We keep only what we need to run your account. See our <a href="/privacy.php">privacy policy</a>.</li>
  </ul>

  <h2 id="contact">Contact us</h2>
  <ul>
    <li><b>Chat:</b> the assistant in the corner of every page answers most questions straight away, day or night.</li>
    <?php if (telegram_url() !== ''): ?><li><b>Telegram:</b> <a href="<?= e(telegram_url()) ?>" target="_blank" rel="noopener"><?= e(preg_replace('#^https?://#', '', telegram_url())) ?></a> for news, new locations and offers.</li><?php endif; ?>
    <?php if ($support !== ''): ?><li><b>Support:</b> <a href="<?= e(str_contains($support, '@') && !str_starts_with($support, 'http') ? 'mailto:' . $support : $support) ?>"><?= e($support) ?></a> for anything about your account, payments or a problem we need to look at.</li><?php endif; ?>
  </ul>
  <p>Not sure where to start? Try the free <a href="/tools.php">IP and fingerprint tools</a>, or read our <a href="/guides.php">guides</a>.</p>
</div>
<?php page_foot();
