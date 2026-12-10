<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/guides.php';
$slug = (string) ($_GET['s'] ?? '');
$g = guides()[$slug] ?? null;
if ($g === null) {
    http_response_code(404);
    page_head('Guide not found');
    echo '<div class="prose"><h1>Guide not found</h1><p><a href="/guides.php">See all guides</a></p></div>';
    page_foot();
    exit;
}
page_head($g['title'], $g['summary']);
?>
<article class="prose">
  <p class="muted" style="margin-bottom:4px"><a href="/guides.php">Guides</a> · <?= e(date('j F Y', strtotime($g['date']))) ?></p>
  <h1><?= e($g['title']) ?></h1>
  <?= $g['body'] ?>
  <div class="card" style="margin-top:30px">
    <h3 style="margin-top:0">Try Veilo free</h3>
    <p class="muted">Veilo Browser and Veilo Proxies both have a free trial, no card needed.</p>
    <a class="btn" href="/browser.php">Veilo Browser</a> <a class="btn ghost" href="/proxies.php">Veilo Proxies</a>
  </div>
  <?php $more = array_diff_key(guides(), [$slug => 1]); ?>
  <h2>More guides</h2>
  <ul><?php foreach (array_slice($more, 0, 3, true) as $k => $o): ?><li><a href="/guides/<?= e($k) ?>"><?= e($o['title']) ?></a></li><?php endforeach; ?></ul>
</article>
<?php page_foot();
