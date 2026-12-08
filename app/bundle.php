<?php
declare(strict_types=1);

// Bundles: a browser plan plus a proxy package in one checkout, at a discount.
// The price is derived from the two parts, so changing a part's price moves the bundle.

const BUNDLE_PREFIX = 'bd-';

function bundle_tables(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS bundles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE,
        browser_code TEXT NOT NULL,
        package_code TEXT NOT NULL,
        discount_pct REAL NOT NULL DEFAULT 20,
        popular INTEGER NOT NULL DEFAULT 0,
        enabled INTEGER NOT NULL DEFAULT 1,
        sort INTEGER NOT NULL DEFAULT 0
    )');
    if ((int) $pdo->query('SELECT COUNT(*) FROM bundles')->fetchColumn() === 0) {
        $ins = $pdo->prepare('INSERT INTO bundles(code, browser_code, package_code, discount_pct, popular, sort) VALUES (?,?,?,20,?,?)');
        foreach ([['bd-solo', 'br-solo', 'g5', 0], ['bd-pro', 'br-pro', 'g30', 1], ['bd-team', 'br-team', 'g75', 0]] as $i => $b) {
            $ins->execute([$b[0], $b[1], $b[2], $b[3], $i * 10]);
        }
    }
}

/** Full price of the parts, minus the discount, rounded to the cent. */
function bundle_price(float $browserPrice, float $packagePrice, float $discountPct): float
{
    return round(($browserPrice + $packagePrice) * (1 - $discountPct / 100), 2);
}

function bundle_row_to_plan(array $r): ?array
{
    $b = browser_plan((string) $r['browser_code']);
    $p = plan((string) $r['package_code']);
    if (!$b || !$p) {
        return null;
    }
    $full = $b['price'] + $p['price'];
    return [
        'product' => 'bundle',
        'code' => $r['code'],
        'name' => 'Bundle: Veilo Browser ' . $b['short'] . ' + ' . $p['name'],
        'short' => $b['short'] . ' + ' . rtrim(rtrim(number_format($p['gb'], 1), '0'), '.') . ' GB',
        'browser' => $b,
        'package' => $p,
        'discount' => (float) $r['discount_pct'],
        'full_price' => round($full, 2),
        'price' => bundle_price($b['price'], $p['price'], (float) $r['discount_pct']),
        'note' => $b['note'] . ' · ' . rtrim(rtrim(number_format($p['gb'], 1), '0'), '.') . ' GB proxies for ' . $p['days'] . ' days',
        'popular' => (bool) $r['popular'],
        // A bundle is only for sale while both of its parts are.
        'enabled' => (bool) $r['enabled'] && $b['enabled'] && $p['enabled'],
    ];
}

function bundles(): array
{
    $out = [];
    foreach (db()->query('SELECT * FROM bundles WHERE enabled = 1 ORDER BY sort, id') as $r) {
        $plan = bundle_row_to_plan($r);
        if ($plan && $plan['enabled']) {
            $out[$r['code']] = $plan;
        }
    }
    return $out;
}

function bundle(string $code): ?array
{
    if (!str_starts_with($code, BUNDLE_PREFIX)) {
        return null;
    }
    $q = db()->prepare('SELECT * FROM bundles WHERE code = ?');
    $q->execute([$code]);
    $r = $q->fetch();
    return $r ? bundle_row_to_plan($r) : null;
}

/**
 * Applies both parts. The proxy part goes first: it talks to the panel and may fail,
 * and a failed order is retried whole, so the local browser part must not run twice.
 */
function apply_bundle(array $user, array $bundle): array
{
    $proxyFields = apply_plan($user, $bundle['package']);
    $q = db()->prepare('SELECT * FROM users WHERE id = ?');
    $q->execute([$user['id']]);
    $browserFields = apply_browser_plan($q->fetch(), $bundle['browser']);
    return ['proxy' => $proxyFields, 'browser' => $browserFields];
}

function bundle_plan_card(string $code, array $p, bool $loggedIn): void
{
    ?>
    <div class="plan bundle<?= $p['popular'] ? ' popular' : '' ?>">
      <span class="tag">Save <?= e(rtrim(rtrim(number_format($p['discount'], 1), '0'), '.')) ?>%</span>
      <h3><?= e($p['short']) ?></h3>
      <div class="price"><?= e(money($p['price'], plan_currency())) ?> <s class="was"><?= e(money($p['full_price'], plan_currency())) ?></s></div>
      <p class="note">Veilo Browser <?= e($p['browser']['short']) ?> (<?= e($p['browser']['note']) ?>, <?= (int) $p['browser']['days'] ?> days) + <?= e($p['package']['name']) ?> proxies (valid <?= (int) $p['package']['days'] ?> days)</p>
      <form method="post" action="/buy.php">
        <?= csrf_field() ?>
        <input type="hidden" name="plan" value="<?= e($code) ?>">
        <button class="btn<?= $p['popular'] ? '' : ' ghost' ?>" type="submit"><?= $loggedIn ? 'Buy bundle' : 'Get started' ?></button>
      </form>
    </div>
<?php
}
