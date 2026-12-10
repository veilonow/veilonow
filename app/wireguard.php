<?php
declare(strict_types=1);

// WireGuard for the official app: the customer's panel client is attached to a WireGuard
// inbound, and the panel's wireguard:// link is turned into a .conf file and QR code.

function wireguard_tables(PDO $pdo): void
{
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('wg_on', $cols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN wg_on INTEGER NOT NULL DEFAULT 0');
        $pdo->exec("ALTER TABLE users ADD COLUMN wg_conf TEXT NOT NULL DEFAULT ''");
    }
}

function wireguard_available(): bool
{
    return (int) cfg('wg_inbound_id', 0) > 0;
}

/** Builds a WireGuard .conf from the panel's wireguard://<privkey>@host:port?publickey=…&address=… link. */
function wireguard_conf_from_link(string $link): ?string
{
    $u = parse_url(trim($link));
    if (!$u || ($u['scheme'] ?? '') !== 'wireguard' || empty($u['user']) || empty($u['host']) || empty($u['port'])) {
        return null;
    }
    parse_str((string) ($u['query'] ?? ''), $q);
    if (empty($q['publickey']) || empty($q['address'])) {
        return null;
    }
    $host = str_contains($u['host'], ':') && $u['host'][0] !== '[' ? '[' . $u['host'] . ']' : $u['host'];
    $lines = ['[Interface]', 'PrivateKey = ' . rawurldecode($u['user']), 'Address = ' . $q['address'], 'DNS = ' . ($q['dns'] ?? '1.1.1.1, 8.8.8.8')];
    if (!empty($q['mtu'])) {
        $lines[] = 'MTU = ' . (int) $q['mtu'];
    }
    $lines[] = '';
    $lines[] = '[Peer]';
    $lines[] = 'PublicKey = ' . $q['publickey'];
    if (!empty($q['presharedkey'])) {
        $lines[] = 'PresharedKey = ' . $q['presharedkey'];
    }
    $lines[] = 'AllowedIPs = 0.0.0.0/0, ::/0';
    $lines[] = 'Endpoint = ' . $host . ':' . (int) $u['port'];
    $lines[] = 'PersistentKeepalive = ' . (!empty($q['keepalive']) ? (int) $q['keepalive'] : 25);
    return implode("\n", $lines) . "\n";
}

function wireguard_turn_on(array $user, ?Panel $panel = null): void
{
    if (!wireguard_available()) {
        throw new RuntimeException('WireGuard is not available right now.');
    }
    refuse_if_suspended($user);
    if (empty($user['client_email'])) {
        throw new RuntimeException('Start a proxy plan or the free trial first.');
    }
    $panel ??= Panel::fromConfig();
    $email = (string) $user['client_email'];
    $panel->attachClient($email, [(int) cfg('wg_inbound_id')]);
    $conf = null;
    foreach ($panel->clientLinks($email) as $block) {
        foreach (preg_split('/\R/', (string) $block) as $line) {
            if (str_starts_with($line, 'wireguard://') && ($conf = wireguard_conf_from_link($line))) {
                break 2;
            }
        }
    }
    if ($conf === null) {
        throw new RuntimeException('WireGuard was turned on but its settings could not be read. Please try again in a minute.');
    }
    db()->prepare('UPDATE users SET wg_on = 1, wg_conf = ? WHERE id = ?')->execute([$conf, $user['id']]);
}

function wireguard_turn_off(array $user, ?Panel $panel = null): void
{
    if (!empty($user['client_email']) && wireguard_available()) {
        ($panel ?? Panel::fromConfig())->detachClient((string) $user['client_email'], [(int) cfg('wg_inbound_id')]);
    }
    db()->prepare("UPDATE users SET wg_on = 0, wg_conf = '' WHERE id = ?")->execute([$user['id']]);
}
