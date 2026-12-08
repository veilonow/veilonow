<?php
declare(strict_types=1);

// Expiry / low-data reminders, sent by app/cron.php once an hour. Each notice is sent once per
// package: the marker stored in users.notices is the expiry (or data total) it was sent for.

const REMIND_DAYS = 3;
const REMIND_DATA_SHARE = 0.2;

/** Panel traffic stats for every client, keyed by client email. */
function panel_client_stats(Panel $panel): array
{
    $out = [];
    foreach ($panel->inbounds() as $inbound) {
        foreach ((array) ($inbound['clientStats'] ?? []) as $s) {
            if (!empty($s['email'])) {
                $out[(string) $s['email']] = $s;
            }
        }
    }
    return $out;
}

/** Which notice (if any) a customer is due, and the marker that keeps it from repeating. */
function due_notice(array $stats, array $notices, int $nowMs): ?array
{
    $expiry = (int) ($stats['expiryTime'] ?? 0);
    $total = (int) ($stats['total'] ?? 0);
    $used = (int) ($stats['up'] ?? 0) + (int) ($stats['down'] ?? 0);
    $day = 86400000;

    if ($expiry > 0 && $expiry <= $nowMs) {
        // Only just-ended packages: customers who left weeks ago are not chased.
        return $expiry > $nowMs - 3 * $day && ($notices['expired'] ?? null) !== $expiry ? ['expired', $expiry] : null;
    }
    if ($total > 0 && $used >= $total) {
        return ($notices['data_out'] ?? null) !== $total ? ['data_out', $total] : null;
    }
    if ($expiry > 0 && $expiry - $nowMs <= REMIND_DAYS * $day && ($notices['expiring'] ?? null) !== $expiry) {
        return ['expiring', $expiry];
    }
    if ($total > 0 && $total - $used <= $total * REMIND_DATA_SHARE && ($notices['data_low'] ?? null) !== $total) {
        return ['data_low', $total];
    }
    return null;
}

function send_notice(array $user, string $kind, array $stats): void
{
    $site = (string) cfg('site_name', 'Veilo');
    $trial = ($user['plan_kind'] ?? '') === 'trial';
    $expiry = (int) ($stats['expiryTime'] ?? 0);
    $total = (int) ($stats['total'] ?? 0);
    $left = max(0, $total - (int) ($stats['up'] ?? 0) - (int) ($stats['down'] ?? 0));
    $when = $expiry > 0 ? date('j M Y, H:i', intdiv($expiry, 1000)) : '';
    $what = $trial ? 'free trial' : 'package';
    $button = ['Choose a package', site_url('/account.php#plans')];
    $rows = [];
    if ($total > 0) {
        $rows['Data left'] = human_bytes($left);
    }
    if ($when !== '') {
        $rows[$kind === 'expired' ? 'Ended' : 'Valid until'] = $when;
    }

    [$subject, $heading, $text] = match ($kind) {
        'expiring' => ["Your $site $what ends on " . date('j M', intdiv($expiry, 1000)), "Your $what ends soon",
            "Your VPN stays on until $when. Renew before then and nothing changes for you: no new setup, and any time and data you have left are kept."],
        'expired' => ["Your $site $what has ended", "Your $what has ended",
            "Your VPN stopped on $when. Pick a package to switch it back on. Your app is already set up, so it reconnects by itself."],
        'data_low' => ["You've used most of your $site data", 'Your data is running low',
            'You have ' . human_bytes($left) . " left. Top up any time: a new package adds its data to what you still have."],
        'data_out' => ["Your $site data is used up", 'Your data is used up',
            "Your VPN paused because the data in your $what is used up. Pick a package to continue; your app reconnects by itself."],
    };
    mail_template((string) $user['email'], $subject, $heading, [$text], $rows, $button);
}

/** Checks every customer once; returns how many emails went out. */
function run_reminders(?Panel $panel = null): int
{
    $panel ??= Panel::fromConfig();
    $stats = panel_client_stats($panel);
    $nowMs = (int) (microtime(true) * 1000);
    $sent = 0;
    $users = db()->query('SELECT * FROM users WHERE client_email IS NOT NULL')->fetchAll();
    $save = db()->prepare('UPDATE users SET notices = ? WHERE id = ?');
    foreach ($users as $u) {
        $s = $stats[(string) $u['client_email']] ?? null;
        if ($s === null) {
            continue; // not on the panel (deleted there by hand)
        }
        $s = with_location_usage($s, $u);
        $notices = json_decode((string) ($u['notices'] ?? ''), true) ?: [];
        $due = due_notice($s, $notices, $nowMs);
        if ($due === null) {
            continue;
        }
        [$kind, $marker] = $due;
        $notices[$kind] = $marker;
        $save->execute([json_encode($notices), $u['id']]);
        send_notice($u, $kind, $s);
        $sent++;
    }
    @file_put_contents(DATA_DIR . '/reminders-last.txt', date('j M Y H:i') . " — checked " . count($users) . " customers, sent $sent");
    return $sent;
}

function last_reminder_run(): string
{
    return is_file(DATA_DIR . '/reminders-last.txt') ? (string) file_get_contents(DATA_DIR . '/reminders-last.txt') : '';
}
