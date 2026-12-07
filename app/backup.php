<?php
declare(strict_types=1);

// Full backups of the shop and the panel, kept in DATA_DIR/backups (outside the web root).
// A backup zip holds: shop/shop.sqlite (consistent snapshot), shop/config.php and keys,
// panel/veilo.db (the panel's own export), manifest.json and RESTORE.txt.

const BACKUP_KEEP = 14;

function file_size_text(int $bytes): string
{
    foreach (['GB' => 1073741824, 'MB' => 1048576, 'KB' => 1024] as $unit => $n) {
        if ($bytes >= $n) {
            return rtrim(rtrim(number_format($bytes / $n, 1), '0'), '.') . ' ' . $unit;
        }
    }
    return $bytes . ' B';
}

function backup_dir(): string
{
    $dir = DATA_DIR . '/backups';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

/** Backups on disk, newest first: [name, size, time]. */
function backup_list(): array
{
    $out = [];
    foreach (glob(backup_dir() . '/veilo-backup-*.zip') ?: [] as $f) {
        $out[] = ['name' => basename($f), 'size' => (int) filesize($f), 'time' => (int) filemtime($f)];
    }
    usort($out, static fn ($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}

function backup_path(string $name): ?string
{
    if (!preg_match('/^veilo-backup-\d{8}-\d{6}\.zip$/', $name)) {
        return null;
    }
    $f = backup_dir() . '/' . $name;
    return is_file($f) ? $f : null;
}

/** Creates a backup and returns [file name, notes]. Throws if the shop part can't be saved. */
function backup_create(): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('This server has no ZIP support (PHP zip extension).');
    }
    $name = 'veilo-backup-' . date('Ymd-His') . '.zip';
    $path = backup_dir() . '/' . $name;
    $snapshot = backup_dir() . '/.snapshot-' . bin2hex(random_bytes(4)) . '.sqlite';
    $notes = [];
    try {
        db()->exec('VACUUM INTO ' . db()->quote($snapshot));
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Could not create ' . $name);
        }
        $zip->addFile($snapshot, 'shop/shop.sqlite');
        foreach (['config.php', 'analytics.key'] as $f) {
            if (is_file(DATA_DIR . '/' . $f)) {
                $zip->addFile(DATA_DIR . '/' . $f, 'shop/' . $f);
            }
        }
        $panelFile = null;
        try {
            [$bytes, $panelFile] = Panel::fromConfig()->downloadDb();
            $zip->addFromString('panel/' . $panelFile, $bytes);
            $notes[] = 'Panel database included (' . file_size_text(strlen($bytes)) . ').';
        } catch (Throwable $e) {
            $notes[] = 'Panel database NOT included: ' . $e->getMessage();
        }
        $count = static fn (string $t) => (int) db()->query("SELECT COUNT(*) FROM $t")->fetchColumn();
        $zip->addFromString('manifest.json', (string) json_encode([
            'created' => date('c'), 'site' => site_url('/'), 'panel' => $panelFile,
            'accounts' => $count('users'), 'orders' => $count('orders'), 'packages' => $count('packages'), 'routes' => $count('routes'),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('RESTORE.txt', backup_restore_text());
        if (!$zip->close()) {
            throw new RuntimeException('Could not finish writing ' . $name);
        }
        @chmod($path, 0600);
    } catch (Throwable $e) {
        @unlink($path);
        throw $e;
    } finally {
        @unlink($snapshot);
    }
    backup_prune();
    @file_put_contents(DATA_DIR . '/backup-last.txt', date('j M Y H:i') . ' — ' . $name . ' · ' . implode(' ', $notes));
    return [$name, $notes];
}

function backup_prune(): void
{
    foreach (array_slice(backup_list(), BACKUP_KEEP) as $old) {
        @unlink(backup_dir() . '/' . $old['name']);
    }
}

/** Called by the hourly cron: one backup a day. */
function backup_daily(): void
{
    $latest = backup_list()[0]['time'] ?? 0;
    if (time() - $latest >= 86400 - 600) {
        backup_create();
    }
}

function last_backup_note(): string
{
    return is_file(DATA_DIR . '/backup-last.txt') ? (string) file_get_contents(DATA_DIR . '/backup-last.txt') : '';
}

/**
 * Restores the shop part of a backup zip (database, settings, keys) over the current data.
 * The current data is first saved as a backup so the restore can be undone.
 */
function backup_restore(string $zipFile): string
{
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException('That file is not a readable ZIP backup.');
    }
    $db = $zip->getFromName('shop/shop.sqlite');
    $config = $zip->getFromName('shop/config.php');
    $key = $zip->getFromName('shop/analytics.key');
    $zip->close();
    if ($db === false || !str_starts_with($db, "SQLite format 3\0") || $config === false) {
        throw new RuntimeException('This ZIP is not a Veilo shop backup (shop/shop.sqlite and shop/config.php are missing).');
    }
    if (!preg_match('/^<\?php\s+return\s+(array\s*\(|\[)/', $config)) {
        throw new RuntimeException('The settings file in this backup looks wrong, so nothing was changed.');
    }
    $undo = '';
    if (is_file(CONFIG_FILE)) {
        try {
            $undo = backup_create()[0];
        } catch (Throwable $e) {
            throw new RuntimeException('Could not save the current data before restoring, so nothing was changed: ' . $e->getMessage());
        }
    }
    $tmp = DATA_DIR . '/.restore-' . bin2hex(random_bytes(4));
    file_put_contents($tmp . '.sqlite', $db);
    $check = new PDO('sqlite:' . $tmp . '.sqlite');
    $ok = $check->query('PRAGMA integrity_check')->fetchColumn() === 'ok';
    $check = null;
    if (!$ok) {
        @unlink($tmp . '.sqlite');
        throw new RuntimeException('The database in this backup is damaged, so nothing was changed.');
    }
    db()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    foreach (['-wal', '-shm'] as $suffix) {
        @unlink(DATA_DIR . '/shop.sqlite' . $suffix);
    }
    rename($tmp . '.sqlite', DATA_DIR . '/shop.sqlite');
    file_put_contents(CONFIG_FILE, $config);
    @chmod(CONFIG_FILE, 0600);
    if ($key !== false) {
        file_put_contents(DATA_DIR . '/analytics.key', $key);
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate(CONFIG_FILE, true);
    }
    return $undo;
}

function backup_restore_text(): string
{
    $site = site_url('/');
    return <<<TXT
VEILO BACKUP: HOW TO RESTORE
============================

This file holds everything needed to bring the shop and the VPN panel back:

  shop/shop.sqlite   customers, orders, packages, routes, chats, analytics
  shop/config.php    website settings and keys (panel token, NOWPayments, email, AI)
  panel/veilo.db     the VPN panel: inbounds, every customer's VPN user, Reality keys, routing

Keep it private: it contains passwords and API keys.

1. Website (shop)
   - On a working site: Admin -> Backups -> "Restore a backup", upload this ZIP.
   - On a brand-new site: deploy the website code, open {$site}setup.php,
     enter the setup key and use "Restore from a backup" with this ZIP.

2. VPN panel
   - Install Veilo on the server, log in, then Settings -> Backup & Restore -> Import database,
     and pick panel/veilo.db from this ZIP. The panel restarts with all customers.
   - Or use the server restore script (bash <(curl -Ls https://veilonow.io/restore)) with a full server snapshot.
   - If the server's IP changed, point the DNS record of the panel's domain to the new IP.
     Customers' apps keep working: their links use the domain, not the IP.
TXT;
}
