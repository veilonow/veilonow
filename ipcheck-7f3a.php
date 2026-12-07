<?php
// Temporary: what the server sees for this request (removed after checking the CDN setup).
require __DIR__ . '/app/bootstrap.php';
header('Content-Type: text/plain');
echo 'REMOTE_ADDR=' . ($_SERVER['REMOTE_ADDR'] ?? '') . ' country=' . geo_country($_SERVER['REMOTE_ADDR'] ?? '') . "\n";
foreach ($_SERVER as $k => $v) {
    if (preg_match('/^HTTP_(X_FORWARDED_FOR|X_REAL_IP|CF_CONNECTING_IP|TRUE_CLIENT_IP|X_CLIENT_IP|CLIENT_IP|X_HCDN.*|CDN.*|X_COUNTRY.*|CF_IPCOUNTRY|FORWARDED)$/', $k)) {
        echo $k . '=' . $v . "\n";
    }
}
echo 'HEADERS=' . implode(',', array_map(static fn ($k) => substr($k, 5), array_filter(array_keys($_SERVER), static fn ($k) => str_starts_with($k, 'HTTP_')))) . "\n";
