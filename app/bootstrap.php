<?php
declare(strict_types=1);

// Data (config + SQLite) lives outside the web root, next to public_html.
date_default_timezone_set(getenv('VEILO_SHOP_TZ') ?: 'Europe/Madrid');
define('APP_DIR', __DIR__);
define('PUBLIC_DIR', dirname(__DIR__));
define('DATA_DIR', getenv('VEILO_SHOP_DATA') ?: dirname(PUBLIC_DIR) . '/veilo-data');
define('CONFIG_FILE', DATA_DIR . '/config.php');

require APP_DIR . '/plans.php';
require APP_DIR . '/routes.php';
require APP_DIR . '/panel.php';
require APP_DIR . '/nowpayments.php';
require APP_DIR . '/provision.php';
require APP_DIR . '/layout.php';
require APP_DIR . '/mailer.php';
require APP_DIR . '/reminders.php';
require APP_DIR . '/analytics.php';
require APP_DIR . '/chatbot.php';
require APP_DIR . '/backup.php';
require APP_DIR . '/browser.php';
require APP_DIR . '/bundle.php';
require APP_DIR . '/locations.php';
require APP_DIR . '/wallet.php';
require APP_DIR . '/premium.php';
require APP_DIR . '/socks.php';
require APP_DIR . '/wireguard.php';
require APP_DIR . '/moderation.php';

/** Cached settings; save_config() passes the new array so later reads in the request see it. */
function config(?array $saved = null): array
{
    static $cfg = null;
    if ($saved !== null) {
        $cfg = $saved;
    } elseif ($cfg === null) {
        $cfg = is_file(CONFIG_FILE) ? (require CONFIG_FILE) : [];
    }
    return $cfg;
}

function cfg(string $key, $default = null)
{
    $c = config();
    return array_key_exists($key, $c) && $c[$key] !== '' ? $c[$key] : $default;
}

function is_configured(): bool
{
    return is_file(CONFIG_FILE);
}

function save_config(array $cfg): void
{
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0700, true)) {
        throw new RuntimeException('Cannot create data folder ' . DATA_DIR);
    }
    $tmp = CONFIG_FILE . '.tmp';
    file_put_contents($tmp, "<?php\nreturn " . var_export($cfg, true) . ";\n", LOCK_EX);
    chmod($tmp, 0600);
    rename($tmp, CONFIG_FILE);
    if (function_exists('opcache_invalidate')) {
        opcache_invalidate(CONFIG_FILE, true);
    }
    config($cfg);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0700, true);
    }
    $pdo = new PDO('sqlite:' . DATA_DIR . '/shop.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
    $pdo->exec('CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL UNIQUE COLLATE NOCASE,
        pass TEXT NOT NULL,
        created_at INTEGER NOT NULL,
        trial_used INTEGER NOT NULL DEFAULT 0,
        client_email TEXT,
        sub_id TEXT,
        plan_kind TEXT,
        reset_token TEXT,
        reset_expires INTEGER
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id),
        plan TEXT NOT NULL,
        amount REAL NOT NULL,
        currency TEXT NOT NULL,
        status TEXT NOT NULL,
        invoice_id TEXT,
        payment_id TEXT,
        pay_currency TEXT,
        created_at INTEGER NOT NULL,
        paid_at INTEGER,
        provisioned_at INTEGER,
        error TEXT
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS packages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        days INTEGER NOT NULL,
        gb REAL NOT NULL DEFAULT 0,
        price REAL NOT NULL,
        note TEXT NOT NULL DEFAULT \'\',
        popular INTEGER NOT NULL DEFAULT 0,
        enabled INTEGER NOT NULL DEFAULT 1,
        sort INTEGER NOT NULL DEFAULT 0,
        routes TEXT NOT NULL DEFAULT \'\'
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS routes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        description TEXT NOT NULL DEFAULT \'\',
        badge TEXT NOT NULL DEFAULT \'\',
        kind TEXT NOT NULL DEFAULT \'socks\',
        host TEXT NOT NULL DEFAULT \'\',
        port INTEGER NOT NULL DEFAULT 0,
        username TEXT NOT NULL DEFAULT \'\',
        password TEXT NOT NULL DEFAULT \'\',
        enabled INTEGER NOT NULL DEFAULT 1,
        is_default INTEGER NOT NULL DEFAULT 0,
        sort INTEGER NOT NULL DEFAULT 0
    )');
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('route_id', $cols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN route_id INTEGER');
    }
    if (!in_array('notices', $cols, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN notices TEXT NOT NULL DEFAULT '{}'");
    }
    if (!in_array('allowed_routes', $cols, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN allowed_routes TEXT NOT NULL DEFAULT ''");
    }
    $rcols = array_column($pdo->query('PRAGMA table_info(routes)')->fetchAll(), 'name');
    if (!in_array('ip_type', $rcols, true)) {
        $pdo->exec("ALTER TABLE routes ADD COLUMN ip_type TEXT NOT NULL DEFAULT 'rotating'");
        $pdo->exec("UPDATE routes SET ip_type = 'sticky' WHERE username LIKE '%{session}%' OR lower(name) LIKE '%sticky%'");
    }
    if (!in_array('ip_source', $rcols, true)) {
        $pdo->exec("ALTER TABLE routes ADD COLUMN ip_source TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('suspended', $rcols, true)) {
        $pdo->exec('ALTER TABLE routes ADD COLUMN suspended INTEGER NOT NULL DEFAULT 0');
        $pdo->exec("ALTER TABLE routes ADD COLUMN suspend_note TEXT NOT NULL DEFAULT ''");
    }
    analytics_tables($pdo);
    chat_tables($pdo);
    browser_tables($pdo);
    bundle_tables($pdo);
    location_tables($pdo);
    wallet_tables($pdo);
    premium_tables($pdo);
    socks_tables($pdo);
    wireguard_tables($pdo);
    moderation_tables($pdo);
    seed_packages($pdo);
    seed_routes($pdo);
    migrate_packages_v2($pdo);
    migrate_packages_v3($pdo);
    migrate_trial_v2($pdo);
    migrate_packages_forever($pdo);
    migrate_orders_keep_after_delete($pdo);
    $pdo->exec('CREATE TABLE IF NOT EXISTS hits (kind TEXT NOT NULL, ip TEXT NOT NULL, at INTEGER NOT NULL)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS hits_idx ON hits(kind, ip, at)');
    return $pdo;
}

// ---------- request helpers ----------

function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('veilo_sess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function require_csrf(): void
{
    start_session();
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit('Your session expired. Go back, reload the page and try again.');
    }
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

/** $title, when given, is shown in bold white above the message. */
function flash(string $msg, string $type = 'ok', string $title = ''): void
{
    start_session();
    $_SESSION['flash'][] = [$type, $msg, $title];
}

function take_flashes(): array
{
    start_session();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** True when this IP made fewer than $max hits of $kind in the last $window seconds; records the hit. */
function rate_ok(string $kind, int $max, int $window): bool
{
    $now = time();
    db()->prepare('DELETE FROM hits WHERE at < ?')->execute([$now - 86400 * 31]);
    $q = db()->prepare('SELECT COUNT(*) FROM hits WHERE kind = ? AND ip = ? AND at > ?');
    $q->execute([$kind, client_ip(), $now - $window]);
    if ((int) $q->fetchColumn() >= $max) {
        return false;
    }
    db()->prepare('INSERT INTO hits(kind, ip, at) VALUES (?,?,?)')->execute([$kind, client_ip(), $now]);
    return true;
}

// ---------- auth ----------

function current_user(): ?array
{
    start_session();
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $q = db()->prepare('SELECT * FROM users WHERE id = ?');
    $q->execute([$_SESSION['uid']]);
    return $q->fetch() ?: null;
}

function require_user(): array
{
    $u = current_user();
    if (!$u) {
        redirect('/login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/account.php'));
    }
    return $u;
}

function login_user(int $id): void
{
    start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
}

function is_admin(): bool
{
    start_session();
    return !empty($_SESSION['admin']);
}

function require_admin(): void
{
    if (!is_admin()) {
        redirect('/admin.php');
    }
}

function site_url(string $path = ''): string
{
    $base = rtrim((string) cfg('base_url', ''), '/');
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    return $base . $path;
}

function money(float $amount, string $currency = 'USD'): string
{
    $sym = ['EUR' => '€', 'USD' => '$', 'GBP' => '£'][strtoupper($currency)] ?? strtoupper($currency) . ' ';
    return $sym . number_format($amount, 2);
}

function human_bytes(int|float $b): string
{
    if ($b <= 0) {
        return '0 GB';
    }
    $gb = $b / 1073741824;
    return $gb >= 1024 ? round($gb / 1024, 2) . ' TB' : round($gb, $gb < 10 ? 2 : 1) . ' GB';
}
