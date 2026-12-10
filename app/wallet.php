<?php
declare(strict_types=1);

// Wallet: a prepaid balance (in plan_currency()) per account, topped up with crypto and spent in one
// click on any product or on premium fingerprints. Amounts are integer cents; every
// change is a row in wallet_tx so the balance can always be explained.

const WALLET_PREFIX = 'wallet-';
const WALLET_TOPUPS = [10, 25, 50, 100];

function wallet_tables(PDO $pdo): void
{
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('wallet_cents', $cols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN wallet_cents INTEGER NOT NULL DEFAULT 0');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS wallet_tx (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id),
        amount_cents INTEGER NOT NULL,
        kind TEXT NOT NULL,
        note TEXT NOT NULL DEFAULT \'\',
        order_id INTEGER,
        created_at INTEGER NOT NULL
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS wallet_tx_user ON wallet_tx(user_id, id)');
}

function cents(float $eur): int
{
    return (int) round($eur * 100);
}

function money_cents(int $cents): string
{
    return money($cents / 100, plan_currency());
}

/** Top-up "product" for checkout, e.g. wallet-25. */
function wallet_topup(string $code): ?array
{
    if (!preg_match('/^' . WALLET_PREFIX . '(\d+)$/', $code, $m) || !in_array((int) $m[1], WALLET_TOPUPS, true)) {
        return null;
    }
    $eur = (int) $m[1];
    return ['product' => 'wallet', 'code' => $code, 'name' => 'Wallet top-up ' . money($eur, plan_currency()),
        'price' => (float) $eur, 'note' => 'Added to your Veilo balance', 'enabled' => true, 'popular' => false];
}

function wallet_balance(int $userId): int
{
    $q = db()->prepare('SELECT wallet_cents FROM users WHERE id = ?');
    $q->execute([$userId]);
    return (int) $q->fetchColumn();
}

/** Adds (or with a negative amount removes) money and logs it. Returns the new balance. */
function wallet_credit(int $userId, int $amountCents, string $kind, string $note, ?int $orderId = null): int
{
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE users SET wallet_cents = MAX(0, wallet_cents + ?) WHERE id = ?')->execute([$amountCents, $userId]);
    $pdo->prepare('INSERT INTO wallet_tx(user_id, amount_cents, kind, note, order_id, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$userId, $amountCents, $kind, $note, $orderId, time()]);
    $pdo->commit();
    return wallet_balance($userId);
}

/** Percentage added to a customer's first wallet top-up; 0 turns the offer off. */
function first_topup_bonus_pct(): int
{
    return max(0, min(100, (int) cfg('first_topup_bonus', 25)));
}

function has_topped_up(int $userId): bool
{
    $q = db()->prepare("SELECT 1 FROM wallet_tx WHERE user_id = ? AND kind = 'topup' LIMIT 1");
    $q->execute([$userId]);
    return (bool) $q->fetchColumn();
}

/** Credits a paid top-up, plus the first-top-up bonus when this is the customer's first. */
function wallet_topup_credit(int $userId, int $amountCents, string $note, int $orderId): int
{
    $first = !has_topped_up($userId);
    $balance = wallet_credit($userId, $amountCents, 'topup', $note, $orderId);
    $pct = first_topup_bonus_pct();
    if ($first && $pct > 0 && $amountCents > 0) {
        $balance = wallet_credit($userId, intdiv($amountCents * $pct, 100), 'bonus', "First top-up bonus (+$pct%)", $orderId);
    }
    return $balance;
}

/**
 * Takes money if the balance covers it, atomically, so two clicks can never spend
 * the same money twice. Returns false (and changes nothing) when it does not.
 */
function wallet_spend(int $userId, int $amountCents, string $note, ?int $orderId = null): bool
{
    if ($amountCents <= 0) {
        return true;
    }
    $pdo = db();
    $pdo->beginTransaction();
    $q = $pdo->prepare('UPDATE users SET wallet_cents = wallet_cents - ? WHERE id = ? AND wallet_cents >= ?');
    $q->execute([$amountCents, $userId, $amountCents]);
    if ($q->rowCount() !== 1) {
        $pdo->rollBack();
        return false;
    }
    $pdo->prepare('INSERT INTO wallet_tx(user_id, amount_cents, kind, note, order_id, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$userId, -$amountCents, 'purchase', $note, $orderId, time()]);
    $pdo->commit();
    return true;
}

function wallet_history(int $userId, int $limit = 15): array
{
    $q = db()->prepare('SELECT * FROM wallet_tx WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit));
    $q->execute([$userId]);
    return $q->fetchAll();
}

/**
 * Buys any product with the balance: the order is recorded as paid "wallet" and goes
 * through the normal fulfilment, so it activates exactly like a crypto payment.
 * Returns the order id, or null when the balance is too low.
 */
function wallet_buy(array $user, string $code): ?int
{
    $p = sellable_plan($code);
    if (!$p || ($p['product'] ?? '') === 'wallet') {
        throw new RuntimeException('That item cannot be bought with your balance.');
    }
    $price = cents((float) $p['price']);
    $pdo = db();
    $pdo->prepare("INSERT INTO orders(user_id, plan, amount, currency, status, created_at) VALUES (?,?,?,?, 'pending', ?)")
        ->execute([$user['id'], $code, $p['price'], plan_currency(), time()]);
    $orderId = (int) $pdo->lastInsertId();
    if (!wallet_spend((int) $user['id'], $price, $p['name'], $orderId)) {
        $pdo->prepare("UPDATE orders SET status = 'failed', error = 'Balance too low' WHERE id = ?")->execute([$orderId]);
        return null;
    }
    $pdo->prepare("UPDATE orders SET status = 'paid', paid_at = ?, pay_currency = 'wallet' WHERE id = ?")->execute([time(), $orderId]);
    fulfil_order($orderId);
    return $orderId;
}

/** Buy buttons for a product card: crypto checkout, plus the balance when it covers the price. */
function buy_buttons(string $code, float $price, bool $loggedIn, bool $primary, string $label): void
{
    $user = $loggedIn ? current_user() : null;
    $canWallet = $user && (int) $user['wallet_cents'] >= cents($price);
    ?>
      <form method="post" action="/buy.php">
        <?= csrf_field() ?>
        <input type="hidden" name="plan" value="<?= e($code) ?>">
        <button class="btn<?= $primary ? '' : ' ghost' ?>" type="submit"><?= e($label) ?></button>
        <?php if ($canWallet): ?>
          <button class="btn small ghost wallet-pay" type="submit" name="method" value="wallet">Pay from balance (<?= e(money_cents((int) $user['wallet_cents'])) ?>)</button>
        <?php endif; ?>
      </form>
<?php
}
