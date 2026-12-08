<?php
// Hourly job (Hostinger cron): php /path/to/public_html/app/cron.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/bootstrap.php';
try {
    try {
        backup_daily();
    } catch (Throwable $e) {
        @file_put_contents(DATA_DIR . '/backup-last.txt', date('j M Y H:i') . ' — FAILED: ' . $e->getMessage());
    }
    analytics_purge();
    chat_purge();
    echo 'Browser locations synced: ' . sync_all_locations() . PHP_EOL;
    echo 'Reminders sent: ' . run_reminders() . PHP_EOL;
} catch (Throwable $e) {
    @file_put_contents(DATA_DIR . '/reminders-last.txt', date('j M Y H:i') . ' — failed: ' . $e->getMessage());
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
