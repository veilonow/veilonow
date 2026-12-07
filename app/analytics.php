<?php
declare(strict_types=1);

// Private, cookieless analytics. A visitor is a daily-rotating hash of IP + browser (the raw IP is
// never stored), a session is that visitor's activity without a 30-minute gap. Countries come from
// the offline DB-IP Lite database in app/geo, so no visitor data leaves the server.

const ANALYTICS_SESSION_GAP = 1800;
const ANALYTICS_KEEP_DAYS = 395;

function analytics_tables(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS pageviews (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ts INTEGER NOT NULL, visitor TEXT NOT NULL, session TEXT NOT NULL,
        path TEXT NOT NULL, source TEXT NOT NULL DEFAULT \'\', country TEXT NOT NULL DEFAULT \'--\',
        device TEXT NOT NULL DEFAULT \'\', browser TEXT NOT NULL DEFAULT \'\', os TEXT NOT NULL DEFAULT \'\',
        duration INTEGER NOT NULL DEFAULT 0, scroll INTEGER NOT NULL DEFAULT 0, logged_in INTEGER NOT NULL DEFAULT 0
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS pv_ts ON pageviews(ts)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS pv_visitor ON pageviews(visitor, ts)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS pv_session ON pageviews(session)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ts INTEGER NOT NULL, visitor TEXT NOT NULL, session TEXT NOT NULL,
        name TEXT NOT NULL, detail TEXT NOT NULL DEFAULT \'\'
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS ev_ts ON events(ts, name)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS ev_session ON events(session)');
}

/** Two-letter country code for an IP, or "--" when unknown or private. */
function geo_country(string $ip): string
{
    $packed = @inet_pton($ip);
    if ($packed === false) {
        return '--';
    }
    [$file, $width, $key] = strlen($packed) === 4
        ? [APP_DIR . '/geo/ipv4.bin', 4, $packed]
        : [APP_DIR . '/geo/ipv6.bin', 8, substr($packed, 0, 8)];
    $fh = @fopen($file, 'rb');
    if (!$fh) {
        return '--';
    }
    $rec = $width + 2;
    $lo = 0;
    $hi = intdiv((int) filesize($file), $rec) - 1;
    $found = '--';
    while ($lo <= $hi) {
        $mid = intdiv($lo + $hi, 2);
        fseek($fh, $mid * $rec);
        $row = (string) fread($fh, $rec);
        if (strcmp(substr($row, 0, $width), $key) <= 0) {
            $found = substr($row, $width, 2);
            $lo = $mid + 1;
        } else {
            $hi = $mid - 1;
        }
    }
    fclose($fh);
    return preg_match('/^[A-Z]{2}$/', $found) ? $found : '--';
}

function ua_is_bot(string $ua): bool
{
    return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|preview|monitor|headless|lighthouse|curl|wget|python|httpclient|facebookexternalhit|embedly|whatsapp|telegram/i', $ua);
}

/** [device, browser, os] from a user-agent string. */
function ua_parse(string $ua): array
{
    $device = preg_match('/iPad|Tablet|(Android(?!.*Mobile))/i', $ua) ? 'Tablet' : (preg_match('/Mobi|iPhone|Android/i', $ua) ? 'Mobile' : 'Desktop');
    $browser = match (true) {
        (bool) preg_match('/Edg\//', $ua) => 'Edge',
        (bool) preg_match('/OPR\/|Opera/', $ua) => 'Opera',
        (bool) preg_match('/SamsungBrowser/', $ua) => 'Samsung Internet',
        (bool) preg_match('/Firefox|FxiOS/', $ua) => 'Firefox',
        (bool) preg_match('/Chrome|CriOS/', $ua) => 'Chrome',
        (bool) preg_match('/Safari/', $ua) => 'Safari',
        default => 'Other',
    };
    $os = match (true) {
        (bool) preg_match('/iPhone|iPad|iOS/', $ua) => 'iOS',
        (bool) preg_match('/Android/', $ua) => 'Android',
        (bool) preg_match('/Windows/', $ua) => 'Windows',
        (bool) preg_match('/Mac OS X|Macintosh/', $ua) => 'macOS',
        (bool) preg_match('/Linux|CrOS/', $ua) => 'Linux',
        default => 'Other',
    };
    return [$device, $browser, $os];
}

function analytics_secret(): string
{
    $file = DATA_DIR . '/analytics.key';
    if (!is_file($file)) {
        @file_put_contents($file, bin2hex(random_bytes(32)));
    }
    return (string) @file_get_contents($file);
}

/** Today's anonymous id for this browser; it changes every day, so visitors can't be followed over time. */
function analytics_visitor(): string
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return substr(hash_hmac('sha256', date('Y-m-d') . '|' . client_ip() . '|' . $ua, analytics_secret()), 0, 20);
}

/** Current session id for a visitor: continues if they were active in the last 30 minutes. */
function analytics_session(string $visitor, bool $create = true): ?string
{
    $q = db()->prepare('SELECT session, ts + duration AS last FROM pageviews WHERE visitor = ? ORDER BY id DESC LIMIT 1');
    $q->execute([$visitor]);
    $row = $q->fetch();
    if ($row && time() - (int) $row['last'] < ANALYTICS_SESSION_GAP) {
        return (string) $row['session'];
    }
    return $create ? bin2hex(random_bytes(8)) : null;
}

function analytics_skip(): bool
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return ua_is_bot($ua) || is_admin() || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1';
}

/** Records a server-side step of the funnel (signup, trial, purchase…) for the current visitor. */
function track_event(string $name, string $detail = ''): void
{
    try {
        if (analytics_skip()) {
            return;
        }
        $visitor = analytics_visitor();
        $session = analytics_session($visitor, false) ?? '';
        db()->prepare('INSERT INTO events(ts, visitor, session, name, detail) VALUES (?,?,?,?,?)')
            ->execute([time(), $visitor, $session, $name, mb_substr($detail, 0, 120)]);
    } catch (Throwable $e) {
        error_log('Veilo shop: analytics event failed: ' . $e->getMessage());
    }
}

/** Where a visit came from: utm_source, else the referring site, else "Direct". */
function analytics_source(string $referrer, string $query): string
{
    parse_str($query, $q);
    if (!empty($q['utm_source']) && is_string($q['utm_source'])) {
        return mb_substr(strtolower(trim($q['utm_source'])), 0, 60);
    }
    $host = strtolower((string) parse_url($referrer, PHP_URL_HOST));
    $own = strtolower((string) parse_url(site_url('/'), PHP_URL_HOST));
    if ($host === '' || $host === $own || $host === 'www.' . $own) {
        return 'Direct';
    }
    return preg_replace('/^(www|m|l|lm)\./', '', $host);
}

/** Handles the tracker's requests (pageview, end of page, click). Returns the response array. */
function analytics_collect(array $in): array
{
    if (analytics_skip()) {
        return ['ok' => true];
    }
    $visitor = analytics_visitor();
    $type = (string) ($in['e'] ?? '');

    if ($type === 'pv') {
        $url = (string) ($in['u'] ?? '/');
        $path = mb_substr((string) (parse_url($url, PHP_URL_PATH) ?: '/'), 0, 200);
        $session = analytics_session($visitor);
        $q = db()->prepare('SELECT COUNT(*) FROM pageviews WHERE session = ?');
        $q->execute([$session]);
        $first = (int) $q->fetchColumn() === 0;
        $source = $first ? analytics_source((string) ($in['r'] ?? ''), (string) parse_url($url, PHP_URL_QUERY)) : '';
        [$device, $browser, $os] = ua_parse((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        db()->prepare('INSERT INTO pageviews(ts, visitor, session, path, source, country, device, browser, os, logged_in) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([time(), $visitor, $session, $path, $source, geo_country(client_ip()), $device, $browser, $os, current_user() ? 1 : 0]);
        return ['ok' => true, 'id' => (int) db()->lastInsertId()];
    }
    $id = (int) ($in['id'] ?? 0);
    $q = db()->prepare('SELECT * FROM pageviews WHERE id = ? AND visitor = ?');
    $q->execute([$id, $visitor]);
    $pv = $q->fetch();
    if (!$pv) {
        return ['ok' => false];
    }
    if ($type === 'end') {
        $dur = max(0, min(3600, (int) ($in['d'] ?? 0)));
        $scroll = max(0, min(100, (int) ($in['s'] ?? 0)));
        db()->prepare('UPDATE pageviews SET duration = MAX(duration, ?), scroll = MAX(scroll, ?) WHERE id = ?')->execute([$dur, $scroll, $id]);
    } elseif ($type === 'click') {
        $label = trim(preg_replace('/\s+/', ' ', (string) ($in['l'] ?? '')));
        if ($label !== '') {
            db()->prepare('INSERT INTO events(ts, visitor, session, name, detail) VALUES (?,?,?,?,?)')
                ->execute([time(), $visitor, $pv['session'], 'click', mb_substr($label, 0, 80) . ' · ' . $pv['path']]);
        }
    }
    return ['ok' => true];
}

function analytics_purge(): void
{
    $cut = time() - ANALYTICS_KEEP_DAYS * 86400;
    db()->prepare('DELETE FROM pageviews WHERE ts < ?')->execute([$cut]);
    db()->prepare('DELETE FROM events WHERE ts < ?')->execute([$cut]);
}

function country_name(string $cc): string
{
    if ($cc === '--' || $cc === '') {
        return 'Unknown';
    }
    if (class_exists('Locale')) {
        $n = Locale::getDisplayRegion('-' . $cc, 'en');
        if ($n !== '' && $n !== $cc) {
            return $n;
        }
    }
    return $cc;
}
