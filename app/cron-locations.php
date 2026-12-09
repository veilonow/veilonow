<?php
// Every 5 minutes (Hostinger cron): php /path/to/public_html/app/cron-locations.php
// Moves browser per-location usage onto each customer's data balance, so several
// locations used at once can't run far past the data they paid for.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/bootstrap.php';
try {
    echo 'Browser locations synced: ' . sync_all_locations() . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
