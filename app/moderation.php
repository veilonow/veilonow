<?php
declare(strict_types=1);

// Admin controls over one customer: suspend/resume the whole account, block SOCKS5,
// revoke the browser licence. Every action is written to account_events.

function moderation_tables(PDO $pdo): void
{
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('suspended_at', $cols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN suspended_at INTEGER NOT NULL DEFAULT 0');
        $pdo->exec("ALTER TABLE users ADD COLUMN suspend_note TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('socks_blocked', $cols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN socks_blocked INTEGER NOT NULL DEFAULT 0');
    }
    if (!in_array('beta_iphone', $cols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN beta_iphone INTEGER NOT NULL DEFAULT 0');
    }
    if (!in_array('beta_traffic', $cols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN beta_traffic INTEGER NOT NULL DEFAULT 0');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS account_events (id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL, at INTEGER NOT NULL, action TEXT NOT NULL, note TEXT NOT NULL DEFAULT \'\')');
    $pdo->exec('CREATE INDEX IF NOT EXISTS account_events_user ON account_events(user_id, at)');
}

function account_suspended(array $user): bool
{
    return (int) ($user['suspended_at'] ?? 0) > 0;
}

/** The sentence a suspended customer sees everywhere. */
function suspended_message(array $user): string
{
    $note = trim((string) ($user['suspend_note'] ?? ''));
    $contact = trim((string) cfg('support_contact', ''));
    return 'Your Veilo account is suspended' . ($note !== '' ? ': ' . rtrim($note, '.') . '.' : '.')
        . ($contact !== '' ? ' Contact ' . $contact . ' if you think this is a mistake.' : ' Contact us if you think this is a mistake.');
}

/** Throws the customer-facing reason when the account may not start or change a service. */
function refuse_if_suspended(array $user): void
{
    if (account_suspended($user)) {
        throw new RuntimeException(suspended_message($user));
    }
}

function log_account_event(int $userId, string $action, string $note = ''): void
{
    db()->prepare('INSERT INTO account_events(user_id, at, action, note) VALUES (?,?,?,?)')
        ->execute([$userId, time(), $action, mb_substr($note, 0, 300)]);
}

/** Newest first, keyed by user id; for the admin table. */
function account_events_by_user(array $userIds, int $perUser = 3): array
{
    if (!$userIds) {
        return [];
    }
    $q = db()->query('SELECT * FROM account_events WHERE user_id IN (' . implode(',', array_map('intval', $userIds)) . ') ORDER BY at DESC, id DESC');
    $out = [];
    foreach ($q->fetchAll() as $ev) {
        if (count($out[$ev['user_id']] ?? []) < $perUser) {
            $out[$ev['user_id']][] = $ev;
        }
    }
    return $out;
}

function reload_user(int $id): array
{
    $q = db()->prepare('SELECT * FROM users WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: throw new RuntimeException('Customer not found.');
}

/** Stops every proxy connection and signs out every browser computer; data and days are kept. */
function suspend_account(array $user, string $note, ?Panel $panel = null): void
{
    db()->prepare('UPDATE users SET suspended_at = ?, suspend_note = ? WHERE id = ?')->execute([time(), mb_substr(trim($note), 0, 200), $user['id']]);
    db()->prepare('DELETE FROM browser_devices WHERE user_id = ?')->execute([$user['id']]);
    log_account_event((int) $user['id'], 'suspended', $note);
    if (!empty($user['client_email'])) {
        $panel ??= Panel::fromConfig();
        $panel->updateClient((string) $user['client_email'], ['enable' => false]);
        sync_location_usage(reload_user((int) $user['id']), $panel);
    }
}

function resume_account(array $user, ?Panel $panel = null): void
{
    db()->prepare("UPDATE users SET suspended_at = 0, suspend_note = '' WHERE id = ?")->execute([$user['id']]);
    log_account_event((int) $user['id'], 'resumed');
    if (!empty($user['client_email'])) {
        $panel ??= Panel::fromConfig();
        $s = panel_client_stats($panel)[(string) $user['client_email']] ?? null;
        if ($s) {
            $expiry = (int) $s['expiryTime'];
            $total = (int) $s['total'];
            $live = ($expiry <= 0 || $expiry > microtime(true) * 1000) && ($total === 0 || (int) $s['up'] + (int) $s['down'] < $total);
            $panel->updateClient((string) $user['client_email'], ['enable' => $live]);
        }
        sync_location_usage(reload_user((int) $user['id']), $panel);
    }
}

function set_socks_blocked(array $user, bool $blocked, ?Panel $panel = null): void
{
    if ($blocked && !empty($user['socks_on'])) {
        socks_turn_off($user, $panel);
    }
    db()->prepare('UPDATE users SET socks_blocked = ? WHERE id = ?')->execute([$blocked ? 1 : 0, $user['id']]);
    log_account_event((int) $user['id'], $blocked ? 'socks blocked' : 'socks allowed');
}

/**
 * orders.user_id was NOT NULL REFERENCES users(id), so an account with orders could never be
 * deleted. SQLite can't alter a column, so the table is rebuilt once with ON DELETE SET NULL.
 */
function migrate_orders_keep_after_delete(PDO $pdo): void
{
    if ($pdo->query("SELECT 1 FROM meta WHERE k = 'orders_user_nullable'")->fetchColumn()) {
        return;
    }
    $pdo->exec('PRAGMA foreign_keys=OFF');
    $pdo->beginTransaction();
    try {
        $pdo->exec('CREATE TABLE orders_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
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
        $cols = 'id, user_id, plan, amount, currency, status, invoice_id, payment_id, pay_currency, created_at, paid_at, provisioned_at, error';
        $pdo->exec("INSERT INTO orders_new($cols) SELECT $cols FROM orders");
        $pdo->exec('DROP TABLE orders');
        $pdo->exec('ALTER TABLE orders_new RENAME TO orders');
        $pdo->exec("INSERT INTO meta(k, v) VALUES ('orders_user_nullable', '1')");
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    } finally {
        $pdo->exec('PRAGMA foreign_keys=ON');
    }
}

/**
 * Creates an account for a customer, optionally with a package given free (any enabled
 * package, or "trial"). Returns [user, password]; the password is shown to the admin once.
 */
function admin_create_account(string $email, string $password, string $planCode): array
{
    $email = trim($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        throw new RuntimeException('Enter a valid email address.');
    }
    $password = $password !== '' ? $password : rtrim(strtr(base64_encode(random_bytes(9)), '+/', 'Kx'), '=');
    if (strlen($password) < 8) {
        throw new RuntimeException('Use a password of at least 8 characters, or leave it empty for a random one.');
    }
    try {
        db()->prepare('INSERT INTO users(email, pass, created_at) VALUES (?,?,?)')
            ->execute([$email, password_hash($password, PASSWORD_DEFAULT), time()]);
    } catch (PDOException) {
        throw new RuntimeException('An account with this email already exists.');
    }
    $user = reload_user((int) db()->lastInsertId());
    log_account_event((int) $user['id'], 'created by admin', $planCode);
    if ($planCode !== '') {
        $plan = $planCode === 'trial' ? trial_plan() : plan($planCode);
        if (!$plan) {
            throw new RuntimeException('The account was created, but that package no longer exists.');
        }
        apply_plan($user, $plan);
        if ($planCode === 'trial') {
            db()->prepare('UPDATE users SET trial_used = 1 WHERE id = ?')->execute([$user['id']]);
        }
        $user = reload_user((int) $user['id']);
    }
    return [$user, $password];
}

/**
 * Removes a suspended account for good: its panel clients, devices, purchases of premium
 * fingerprints, wallet and chats. Paid orders stay for the revenue figures.
 */
function admin_delete_account(array $user, ?Panel $panel = null): void
{
    if (!account_suspended($user)) {
        throw new RuntimeException('Only a suspended account can be deleted. Suspend it first.');
    }
    // Database first inside a transaction, panel second: a panel error rolls the account back,
    // and a database error can no longer leave an account whose VPN users are already gone.
    $emails = empty($user['client_email']) ? []
        : array_merge([(string) $user['client_email']], array_column(location_clients_of((int) $user['id']), 'email'));
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach (['browser_devices', 'location_clients', 'user_fps', 'wallet_tx', 'chats', 'account_events'] as $t) {
            $pdo->prepare("DELETE FROM $t WHERE user_id = ?")->execute([$user['id']]);
        }
        $pdo->prepare("UPDATE orders SET status = 'removed' WHERE user_id = ? AND status IN ('pending', 'expired', 'failed')")->execute([$user['id']]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$user['id']]);
        if ($emails) {
            $panel ??= Panel::fromConfig();
            foreach ($emails as $e) {
                try {
                    $panel->deleteClient($e);
                } catch (Throwable $err) {
                    // Already gone on the panel is fine; anything else stops the delete.
                    if (stripos($err->getMessage(), 'not found') === false) {
                        throw new RuntimeException('The panel could not remove ' . $e . ': ' . $err->getMessage());
                    }
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Invite-only app features: feature name => users column. */
const BETA_FEATURES = ['iphone' => 'beta_iphone', 'traffic' => 'beta_traffic'];

/** Invite-only features the app shows for this account, e.g. ["iphone", "traffic"]. */
function account_features(array $user): array
{
    return array_keys(array_filter(BETA_FEATURES, fn ($col) => !empty($user[$col])));
}

function set_beta_feature(array $user, string $feature, bool $on): void
{
    $col = BETA_FEATURES[$feature] ?? throw new InvalidArgumentException("Unknown beta feature $feature");
    db()->prepare("UPDATE users SET $col = ? WHERE id = ?")->execute([$on ? 1 : 0, $user['id']]);
    log_account_event((int) $user['id'], "$feature beta " . ($on ? 'on' : 'off'));
}

/** Ends the browser plan now and signs out every computer. The used trial stays used. */
function revoke_browser_licence(array $user): void
{
    db()->prepare('UPDATE users SET browser_until = ? WHERE id = ? AND browser_until > ?')->execute([time(), $user['id'], time()]);
    db()->prepare('DELETE FROM browser_devices WHERE user_id = ?')->execute([$user['id']]);
    log_account_event((int) $user['id'], 'browser revoked');
}
