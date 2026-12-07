<?php
// Collector for the site's own private analytics (assets/a.js). Same-site requests only.
require __DIR__ . '/app/bootstrap.php';
header('Content-Type: application/json');
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$own = parse_url(site_url('/'), PHP_URL_HOST);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== $own)) {
    http_response_code(403);
    exit('{}');
}
if (!rate_ok('analytics', 3000, 3600)) {
    exit('{}');
}
$in = json_decode((string) file_get_contents('php://input'), true);
try {
    echo json_encode(is_array($in) ? analytics_collect($in) : ['ok' => false]);
} catch (Throwable $e) {
    error_log('Veilo shop: analytics failed: ' . $e->getMessage());
    echo '{}';
}
