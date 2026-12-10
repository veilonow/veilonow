<?php
declare(strict_types=1);

// SOCKS5 logins: the customer's panel client is attached to a "mixed" inbound, where it
// signs in with its email and the password the panel mints. Same data, expiry and route.

function socks_tables(PDO $pdo): void
{
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('socks_on', $cols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN socks_on INTEGER NOT NULL DEFAULT 0');
        $pdo->exec("ALTER TABLE users ADD COLUMN socks_pass TEXT NOT NULL DEFAULT ''");
    }
}

/** SOCKS5 is offered once the admin has picked the panel's mixed inbound for it. */
function socks_available(): bool
{
    return (int) cfg('socks_inbound_id', 0) > 0 && (int) cfg('socks_port', 0) > 0 && socks_host() !== '';
}

function socks_host(): string
{
    $host = trim((string) cfg('socks_host', ''));
    if ($host === '') {
        $host = (string) (parse_url((string) cfg('panel_url', ''), PHP_URL_HOST) ?: '');
    }
    return $host;
}

/** host:port:user:pass and socks5:// forms, the two formats other tools ask for. */
function socks_login(array $user): ?array
{
    if (empty($user['socks_on']) || (string) $user['socks_pass'] === '' || empty($user['client_email'])) {
        return null;
    }
    $host = socks_host();
    $port = (int) cfg('socks_port', 0);
    $name = (string) $user['client_email'];
    $pass = (string) $user['socks_pass'];
    return [
        'host' => $host,
        'port' => $port,
        'user' => $name,
        'pass' => $pass,
        'line' => "$host:$port:$name:$pass",
        'url' => 'socks5://' . rawurlencode($name) . ':' . rawurlencode($pass) . "@$host:$port",
    ];
}

function socks_turn_on(array $user, ?Panel $panel = null): void
{
    if (!socks_available()) {
        throw new RuntimeException('SOCKS5 is not available right now.');
    }
    refuse_if_suspended($user);
    if (!empty($user['socks_blocked'])) {
        throw new RuntimeException('SOCKS5 is turned off for your account. Contact us if you think this is a mistake.');
    }
    if (empty($user['client_email']) || empty($user['sub_id'])) {
        throw new RuntimeException('Start a proxy plan or the free trial first.');
    }
    $panel ??= Panel::fromConfig();
    $panel->attachClient((string) $user['client_email'], [(int) cfg('socks_inbound_id')]);
    $client = $panel->clientBySubId((string) $user['sub_id'])['client'] ?? [];
    $pass = (string) ($client['password'] ?? '');
    if ($pass === '') {
        throw new RuntimeException('The SOCKS5 login was created but its password could not be read. Please try again.');
    }
    db()->prepare('UPDATE users SET socks_on = 1, socks_pass = ? WHERE id = ?')->execute([$pass, $user['id']]);
}

function socks_turn_off(array $user, ?Panel $panel = null): void
{
    if (!empty($user['client_email']) && (int) cfg('socks_inbound_id', 0) > 0) {
        ($panel ?? Panel::fromConfig())->detachClient((string) $user['client_email'], [(int) cfg('socks_inbound_id')]);
    }
    db()->prepare("UPDATE users SET socks_on = 0, socks_pass = '' WHERE id = ?")->execute([$user['id']]);
}
