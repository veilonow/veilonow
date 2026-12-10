<?php
declare(strict_types=1);

// Exit routes: "direct" leaves through the VPN server's own IP; "socks" leaves through a SOCKS5 proxy.
// A socks username containing {session} gives every customer their own sticky session (own IP).

const ROUTE_TAG_PREFIX = 'shop-';

function seed_routes(PDO $pdo): void
{
    if ((int) $pdo->query('SELECT COUNT(*) FROM routes')->fetchColumn() > 0) {
        return;
    }
    $pdo->prepare("INSERT INTO routes(name, description, badge, kind, enabled, is_default, sort) VALUES (?,?,?, 'direct', 1, 1, 0)")
        ->execute(['Standard', 'Fast connection through our main server.', '⚡']);
}

function route_rows(bool $enabledOnly = true): array
{
    $sql = 'SELECT * FROM routes' . ($enabledOnly ? ' WHERE enabled = 1' : '') . ' ORDER BY sort, id';
    $rows = [];
    foreach (db()->query($sql) as $r) {
        $rows[(int) $r['id']] = $r;
    }
    return $rows;
}

const ROUTE_IP_TYPES = ['rotating' => 'Rotating IP', 'sticky' => 'Sticky IP', 'static' => 'Static IP', 'none' => ''];

/** Where a location's IPs come from: label customers see, and a one-line explanation. */
const ROUTE_IP_SOURCES = [
    '' => ['', ''],
    'mobile' => ['Mobile carrier', 'IPs from a mobile phone network, the type sites trust most.'],
    'residential' => ['Residential', 'IPs from home internet connections, like an ordinary visitor.'],
    'isp' => ['ISP', 'Static IPs registered to an internet provider: fast like a data centre, trusted like a home connection.'],
    'datacenter' => ['Data centre', 'Fast server IPs, best for speed and price; more sites recognise them as servers.'],
];

function route_ip_source(array $r): string
{
    return ROUTE_IP_SOURCES[(string) ($r['ip_source'] ?? '')][0] ?? '';
}

/** Both labels as pills, e.g. "Mobile carrier" + "Rotating IP". */
function route_pills(array $r): string
{
    $out = '';
    [$source, $why] = ROUTE_IP_SOURCES[(string) ($r['ip_source'] ?? '')] ?? ['', ''];
    if ($source !== '') {
        $out .= '<span class="pill" title="' . e($why) . '">' . e($source) . ' IP</span> ';
    }
    if (route_ip_label($r) !== '') {
        $out .= '<span class="pill">' . e(route_ip_label($r)) . '</span>';
    }
    return trim($out);
}

/** The IP label customers see, as chosen by the admin for the route. */
function route_ip_label(array $r): string
{
    if ($r['kind'] !== 'socks') {
        return '';
    }
    $type = (string) ($r['ip_type'] ?? '');
    return ROUTE_IP_TYPES[$type] ?? (route_is_sticky($r) ? 'Sticky IP' : 'Rotating IP');
}

/**
 * Badge as HTML. Flag emojis and two-letter country codes become flag images, because
 * Windows shows flag emojis as plain letters.
 */
/** "DE" from a badge written as "de" or as the 🇩🇪 flag; "" otherwise. */
function badge_country(string $badge): string
{
    $badge = trim($badge);
    if (preg_match('/^[A-Za-z]{2}$/', $badge)) {
        return strtoupper($badge);
    }
    $chars = preg_split('//u', $badge, -1, PREG_SPLIT_NO_EMPTY);
    if (count($chars) !== 2) {
        return '';
    }
    $out = '';
    foreach ($chars as $c) {
        $cp = mb_ord($c, 'UTF-8');
        if ($cp < 0x1F1E6 || $cp > 0x1F1FF) {
            return '';
        }
        $out .= chr(65 + $cp - 0x1F1E6);
    }
    return $out;
}

function badge_html(string $badge): string
{
    $badge = trim($badge) ?: '🌐';
    $chars = preg_split('//u', $badge, -1, PREG_SPLIT_NO_EMPTY);
    $codes = [];
    if (count($chars) === 2 && preg_match('/^[A-Za-z]{2}$/', $badge)) {
        foreach ($chars as $c) {
            $codes[] = dechex(0x1F1E6 + ord(strtoupper($c)) - 65);
        }
    } elseif (count($chars) === 2) {
        foreach ($chars as $c) {
            $cp = mb_ord($c, 'UTF-8');
            if ($cp < 0x1F1E6 || $cp > 0x1F1FF) {
                return e($badge);
            }
            $codes[] = dechex($cp);
        }
    }
    $file = '/assets/flags/' . implode('-', $codes) . '.svg';
    if ($codes && is_file(PUBLIC_DIR . $file)) {
        return '<img class="flag" src="' . $file . '" alt="' . e($badge) . '">';
    }
    return e($badge);
}

function route_is_sticky(array $r): bool
{
    return $r['kind'] === 'socks' && str_contains((string) $r['username'], '{session}');
}

/** A suspended route stays configured but customers see it as out of order and can't pick it. */
function route_suspended(array $r): bool
{
    return !empty($r['suspended']);
}

function route_out_of_order_text(array $r): string
{
    return trim((string) ($r['suspend_note'] ?? '')) ?: 'Temporarily out of order. We are working on it; please pick another location for now.';
}

function default_route_id(array $allowed): ?int
{
    $routes = route_rows();
    $working = array_values(array_filter($allowed, static fn ($id) => isset($routes[$id]) && !route_suspended($routes[$id])));
    foreach ($routes as $id => $r) {
        if ($r['is_default'] && in_array($id, $working, true)) {
            return $id;
        }
    }
    return $working[0] ?? ($allowed[0] ?? null);
}

/**
 * Route IDs the user's current package allows, in display order. Empty CSV means every enabled route,
 * and so does a package whose routes were all deleted: with no rule the customer would exit unrouted.
 */
function allowed_route_ids(array $user): array
{
    $enabled = array_keys(route_rows());
    $allowed = array_values(array_intersect($enabled, csv_ids((string) ($user['allowed_routes'] ?? ''))));
    return $allowed ?: $enabled;
}

function user_route_id(array $user): ?int
{
    $allowed = allowed_route_ids($user);
    $chosen = (int) ($user['route_id'] ?? 0);
    return in_array($chosen, $allowed, true) ? $chosen : default_route_id($allowed);
}

function route_outbound(array $r, string $tag, ?int $userId): array
{
    $server = ['address' => (string) $r['host'], 'port' => (int) $r['port']];
    if ((string) $r['username'] !== '') {
        $user = str_replace('{session}', 'vn' . ($userId ?? 0), (string) $r['username']);
        $server['users'] = [['user' => $user, 'pass' => (string) $r['password']]];
    }
    return ['tag' => $tag, 'protocol' => 'socks', 'settings' => ['servers' => [$server]]];
}

/** Desired shop-owned outbounds and routing rules for every customer with a panel user. */
function desired_routing(): array
{
    $routes = route_rows();
    $outbounds = [];
    $groups = [];
    $rules = [];
    foreach ($routes as $id => $r) {
        if ($r['kind'] === 'socks' && !route_is_sticky($r)) {
            $outbounds[] = route_outbound($r, ROUTE_TAG_PREFIX . 'r' . $id, null);
        }
    }
    $users = db()->query('SELECT * FROM users WHERE client_email IS NOT NULL ORDER BY id')->fetchAll();
    $stickyDone = [];
    foreach ($users as $u) {
        // The main client follows the account's choice; browser location clients are fixed.
        $pairs = [[(string) $u['client_email'], user_route_id($u)]];
        foreach (location_clients_of((int) $u['id']) as $rid => $l) {
            $pairs[] = [(string) $l['email'], $rid];
        }
        foreach ($pairs as [$email, $rid]) {
            if ($rid === null || !isset($routes[$rid]) || $routes[$rid]['kind'] !== 'socks') {
                continue;
            }
            if (route_is_sticky($routes[$rid])) {
                $tag = ROUTE_TAG_PREFIX . 'r' . $rid . '-u' . $u['id'];
                if (!isset($stickyDone[$tag])) {
                    $outbounds[] = route_outbound($routes[$rid], $tag, (int) $u['id']);
                    $rules[$tag] = ['type' => 'field', 'ruleTag' => $tag, 'user' => [], 'outboundTag' => $tag];
                    $stickyDone[$tag] = true;
                }
                $rules[$tag]['user'][] = $email;
            } else {
                $groups[$rid][] = $email;
            }
        }
    }
    $rules = array_values($rules);
    foreach ($groups as $rid => $emails) {
        $tag = ROUTE_TAG_PREFIX . 'r' . $rid;
        $rules[] = ['type' => 'field', 'ruleTag' => $tag, 'user' => $emails, 'outboundTag' => $tag];
    }
    return [$outbounds, $rules];
}

/** Rewrites the shop-owned parts of the panel's Xray config; the panel applies it live. */
function sync_routing(?Panel $panel = null): void
{
    $panel ??= Panel::fromConfig();
    $lock = fopen(DATA_DIR . '/routing.lock', 'c');
    flock($lock, LOCK_EX);
    try {
        $state = $panel->xrayTemplate();
        // Decode as objects, not arrays: Xray needs empty sections like "stats": {} to stay objects.
        $cfg = json_decode((string) ($state['xraySetting'] ?? ''));
        if (!$cfg instanceof stdClass) {
            throw new RuntimeException('Could not read the Xray config from the panel.');
        }
        $before = json_encode($cfg);
        $notOurs = static fn ($item, string $field) => !str_starts_with((string) ($item->$field ?? ''), ROUTE_TAG_PREFIX);

        [$outbounds, $rules] = desired_routing();
        $cfg->outbounds = array_merge(
            array_values(array_filter((array) ($cfg->outbounds ?? []), static fn ($o) => $notOurs($o, 'tag'))),
            json_decode(json_encode($outbounds))
        );
        if (!isset($cfg->routing) || !$cfg->routing instanceof stdClass) {
            $cfg->routing = new stdClass();
        }
        $cfg->routing->rules = array_merge(
            array_values(array_filter((array) ($cfg->routing->rules ?? []), static fn ($r) => $notOurs($r, 'ruleTag'))),
            json_decode(json_encode($rules))
        );
        if (json_encode($cfg) === $before) {
            return;
        }
        $panel->saveXrayTemplate(
            json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            (string) ($state['outboundTestUrl'] ?? '')
        );
        @unlink(DATA_DIR . '/routing-error.txt');
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Sync without failing the caller; problems are logged for the admin. */
function try_sync_routing(): bool
{
    try {
        sync_routing();
        @unlink(DATA_DIR . '/routing-error.txt');
        return true;
    } catch (Throwable $e) {
        record_routing_error($e);
        return false;
    }
}

function record_routing_error(Throwable $e): void
{
    error_log('Veilo shop: routing sync failed: ' . $e->getMessage());
    @file_put_contents(DATA_DIR . '/routing-error.txt', date('Y-m-d H:i') . ' — ' . $e->getMessage());
}

function last_routing_error(): string
{
    return is_file(DATA_DIR . '/routing-error.txt') ? (string) file_get_contents(DATA_DIR . '/routing-error.txt') : '';
}
