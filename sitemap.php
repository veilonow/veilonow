<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/guides.php';
header('Content-Type: application/xml; charset=utf-8');
$pages = ['/', '/browser.php', '/proxies.php', '/fingerprints.php', '/tools.php', '/my-ip.php', '/fingerprint-test.php', '/guides.php', '/about.php', '/terms.php', '/privacy.php'];
foreach (array_keys(guides()) as $slug) {
    $pages[] = '/guides/' . $slug;
}
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach ($pages as $p) {
    echo '  <url><loc>', htmlspecialchars(site_url($p), ENT_XML1), "</loc></url>\n";
}
echo "</urlset>\n";
