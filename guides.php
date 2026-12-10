<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/guides.php';
page_head('Guides', 'Practical guides on antidetect browsers, browser fingerprints, proxy types and running multiple accounts safely.');
?>
<div class="prose">
  <h1>Guides</h1>
  <p class="lead" style="text-align:left; margin-left:0">Plain-language guides on fingerprints, proxies and running many accounts, from the team behind Veilo.</p>
  <div class="guide-list">
    <?php foreach (guides() as $slug => $g): ?>
      <a class="card" href="/guides/<?= e($slug) ?>"><h3><?= e($g['title']) ?></h3><p class="muted" style="margin:0"><?= e($g['summary']) ?></p></a>
    <?php endforeach; ?>
  </div>
  <p style="margin-top:28px">Want to check your own setup? Try the free <a href="/tools.php">tools</a>.</p>
</div>
<?php page_foot();
