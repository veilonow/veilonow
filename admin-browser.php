<?php
// Admin: Veilo Browser plans, bundles, browser trial, premium fingerprints and wallet totals.
require __DIR__ . '/app/bootstrap.php';
require_admin();

$num = static fn (string $k, float $d = 0) => (float) str_replace(',', '.', (string) ($_POST[$k] ?? $d));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'plan') {
        $f = ['name' => trim((string) ($_POST['name'] ?? '')), 'price' => round($num('price'), 2), 'days' => (int) $num('days'),
            'profiles' => (int) $num('profiles'), 'devices' => (int) $num('devices'), 'note' => trim((string) ($_POST['note'] ?? '')),
            'popular' => empty($_POST['popular']) ? 0 : 1, 'enabled' => empty($_POST['enabled']) ? 0 : 1];
        if ($f['name'] === '' || $f['price'] <= 0 || $f['days'] < 1 || $f['profiles'] < 1 || $f['devices'] < 1) {
            flash('A browser plan needs a name, a price, days, profiles and computers above 0.', 'err');
        } elseif ($id) {
            $sets = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($f)));
            db()->prepare("UPDATE browser_plans SET $sets WHERE id = :id")->execute($f + ['id' => $id]);
            flash('Browser plan saved. Existing subscribers keep what they bought.');
        } else {
            $f['code'] = BROWSER_PLAN_PREFIX . bin2hex(random_bytes(3));
            $f['sort'] = 100;
            $cols = implode(', ', array_keys($f));
            db()->prepare("INSERT INTO browser_plans($cols) VALUES (" . implode(', ', array_map(static fn ($k) => ":$k", array_keys($f))) . ')')->execute($f);
            flash('Browser plan added.');
        }
    } elseif ($action === 'bundle' && $id) {
        db()->prepare('UPDATE bundles SET browser_code = ?, package_code = ?, discount_pct = ?, popular = ?, enabled = ? WHERE id = ?')
            ->execute([(string) $_POST['browser_code'], (string) $_POST['package_code'], max(0, min(90, $num('discount', 20))),
                empty($_POST['popular']) ? 0 : 1, empty($_POST['enabled']) ? 0 : 1, $id]);
        flash('Bundle saved.');
    } elseif ($action === 'fp' && $id) {
        db()->prepare('UPDATE premium_fps SET price_cents = ?, enabled = ? WHERE id = ?')
            ->execute([max(1, cents($num('price', 1))), empty($_POST['enabled']) ? 0 : 1, $id]);
        flash('Premium fingerprint saved.');
    } elseif ($action === 'signout' && $id) {
        db()->prepare('DELETE FROM browser_devices WHERE id = ?')->execute([$id]);
        flash('That computer is signed out of Veilo Browser and needs the password to sign in again.');
        redirect('/admin-browser.php?user=' . (int) ($_POST['user'] ?? 0));
    } elseif ($action === 'trial') {
        $cfg = config();
        $cfg['browser_trial_days'] = max(1, (int) $num('days', 3));
        $cfg['browser_trial_profiles'] = max(1, (int) $num('profiles', 5));
        save_config($cfg);
        flash('Browser trial saved.');
    }
    redirect('/admin-browser.php?tab=settings');
}

$tab = ($_GET['tab'] ?? '') === 'settings' ? 'settings' : 'customers';
$detail = null;
if (isset($_GET['user'])) {
    $q = db()->prepare('SELECT * FROM users WHERE id = ?');
    $q->execute([(int) $_GET['user']]);
    $detail = $q->fetch() ?: null;
}

$plans = db()->query('SELECT * FROM browser_plans ORDER BY sort, id')->fetchAll();
$bundles = db()->query('SELECT * FROM bundles ORDER BY sort, id')->fetchAll();
$fps = premium_catalog(false);
$fpSold = db()->query('SELECT fp_code, COUNT(*) FROM user_fps GROUP BY fp_code')->fetchAll(PDO::FETCH_KEY_PAIR);
$now = time();
$stats = [
    'Active browser subscriptions' => (int) db()->query("SELECT COUNT(*) FROM users WHERE browser_until > $now AND browser_plan != 'Trial'")->fetchColumn(),
    'Browser trials running' => (int) db()->query("SELECT COUNT(*) FROM users WHERE browser_until > $now AND browser_plan = 'Trial'")->fetchColumn(),
    'Customer wallets (total)' => money_cents((int) db()->query('SELECT COALESCE(SUM(wallet_cents), 0) FROM users')->fetchColumn()),
    'Premium fingerprints sold' => array_sum($fpSold),
];
$pkgs = db()->query('SELECT code, name FROM packages WHERE enabled = 1 ORDER BY sort, id')->fetchAll(PDO::FETCH_KEY_PAIR);
$bTrial = browser_trial();

page_head('Browser');
?>
<h1 style="font-size:32px; margin:10px 0">Browser</h1>
<?php admin_nav('/admin-browser.php'); ?>

<div class="stats-row">
  <?php foreach ($stats as $label => $v): ?><div class="card"><b style="font-size:22px"><?= e((string) $v) ?></b><div class="muted"><?= e($label) ?></div></div><?php endforeach; ?>
</div>

<div class="tabs" style="display:flex; gap:8px; margin:6px 0 18px">
  <a class="btn small<?= $tab === 'customers' ? '' : ' ghost' ?>" href="/admin-browser.php">Customers</a>
  <a class="btn small<?= $tab === 'settings' ? '' : ' ghost' ?>" href="/admin-browser.php?tab=settings">Plans &amp; prices</a>
</div>

<?php if ($tab === 'customers' && $detail): require __DIR__ . '/app/admin_browser_customer.php'; ?>
<?php elseif ($tab === 'customers'): require __DIR__ . '/app/admin_browser_customers.php'; ?>
<?php else: ?>


<h2 style="text-align:left; font-size:22px; margin-top:26px">Browser plans</h2>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>Name</th><th>Price $</th><th>Days</th><th>Profiles</th><th>Computers</th><th>Note</th><th>Popular</th><th>For sale</th><th></th></tr>
    <?php foreach (array_merge($plans, [['id' => 0, 'name' => '', 'price' => '', 'days' => 30, 'profiles' => 10, 'devices' => 1, 'note' => '', 'popular' => 0, 'enabled' => 1]]) as $p): ?>
      <?php $fid = 'plan' . (int) $p['id']; ?>
      <tr>
        <td><form id="<?= $fid ?>" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="plan"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"></form><input form="<?= $fid ?>" name="name" value="<?= e($p['name']) ?>" placeholder="<?= $p['id'] ? '' : 'New plan' ?>" style="min-width:90px"></td>
        <td><input form="<?= $fid ?>" name="price" value="<?= e((string) $p['price']) ?>" style="width:70px"></td>
        <td><input form="<?= $fid ?>" name="days" value="<?= (int) $p['days'] ?>" style="width:55px"></td>
        <td><input form="<?= $fid ?>" name="profiles" value="<?= (int) $p['profiles'] ?>" style="width:65px"></td>
        <td><input form="<?= $fid ?>" name="devices" value="<?= (int) $p['devices'] ?>" style="width:55px"></td>
        <td><input form="<?= $fid ?>" name="note" value="<?= e($p['note']) ?>" style="min-width:160px"></td>
        <td><input form="<?= $fid ?>" type="checkbox" name="popular" value="1" <?= $p['popular'] ? 'checked' : '' ?>></td>
        <td><input form="<?= $fid ?>" type="checkbox" name="enabled" value="1" <?= $p['enabled'] ? 'checked' : '' ?>></td>
        <td><button form="<?= $fid ?>" class="btn small<?= $p['id'] ? ' ghost' : '' ?>" type="submit"><?= $p['id'] ? 'Save' : 'Add' ?></button></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<h2 style="text-align:left; font-size:22px; margin-top:26px">Bundles</h2>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>Browser plan</th><th>Proxy package</th><th>Discount %</th><th>Price now</th><th>Popular</th><th>For sale</th><th></th></tr>
    <?php foreach ($bundles as $bd): $bp = bundle_row_to_plan($bd); ?>
      <?php $fid = 'bd' . (int) $bd['id']; ?>
      <tr>
        <td><form id="<?= $fid ?>" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="bundle"><input type="hidden" name="id" value="<?= (int) $bd['id'] ?>"></form><select form="<?= $fid ?>" name="browser_code"><?php foreach ($plans as $p): ?><option value="<?= e($p['code']) ?>"<?= $p['code'] === $bd['browser_code'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></td>
        <td><select form="<?= $fid ?>" name="package_code"><?php foreach ($pkgs as $code => $name): ?><option value="<?= e($code) ?>"<?= $code === $bd['package_code'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></td>
        <td><input form="<?= $fid ?>" name="discount" value="<?= e((string) (float) $bd['discount_pct']) ?>" style="width:60px"></td>
        <td><?= $bp ? e(money($bp['price'])) . ' <s class="muted">' . e(money($bp['full_price'])) . '</s>' : '<span class="muted">part missing</span>' ?></td>
        <td><input form="<?= $fid ?>" type="checkbox" name="popular" value="1" <?= $bd['popular'] ? 'checked' : '' ?>></td>
        <td><input form="<?= $fid ?>" type="checkbox" name="enabled" value="1" <?= $bd['enabled'] ? 'checked' : '' ?>></td>
        <td><button form="<?= $fid ?>" class="btn small ghost" type="submit">Save</button></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card" style="max-width:560px; margin-top:26px">
  <h2 style="text-align:left; margin-top:0">Browser free trial</h2>
  <p class="muted">Starts on an account's first sign-in to the app, once per account. The proxy trial (Packages page) starts with it for new accounts.</p>
  <form class="form" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="trial">
    <div class="row">
      <div><label>Days</label><input name="days" value="<?= (int) $bTrial['days'] ?>"></div>
      <div><label>Profiles</label><input name="profiles" value="<?= (int) $bTrial['profiles'] ?>"></div>
    </div>
    <button class="btn" type="submit">Save trial</button>
  </form>
</div>

<h2 style="text-align:left; font-size:22px; margin-top:26px">Premium fingerprints</h2>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>Device</th><th>Category</th><th>Hardware</th><th>Sold</th><th>Price $</th><th>For sale</th><th></th></tr>
    <?php foreach ($fps as $code => $r): ?>
      <?php $fid = 'fp' . (int) $r['id']; ?>
      <tr>
        <td><form id="<?= $fid ?>" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="fp"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"></form><?= e($r['name']) ?><div class="muted" style="font-size:12px"><?= e($r['brand']) ?> · <?= $r['platform_version'] === '10.0.0' ? 'Windows 10' : 'Windows 11' ?></div></td>
        <td><?= e($r['category']) ?></td>
        <td style="font-size:13px"><?= e(preg_replace('/^ANGLE \([^,]+, (.*?) \(0x.*$/', '$1', $r['gpu_renderer'])) ?> · <?= (int) $r['cores'] ?> threads</td>
        <td><?= (int) ($fpSold[$code] ?? 0) ?></td>
        <td><input form="<?= $fid ?>" name="price" value="<?= e(number_format($r['price_cents'] / 100, 2, '.', '')) ?>" style="width:65px"></td>
        <td><input form="<?= $fid ?>" type="checkbox" name="enabled" value="1" <?= $r['enabled'] ? 'checked' : '' ?>></td>
        <td><button form="<?= $fid ?>" class="btn small ghost" type="submit">Save</button></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php endif; ?>
<?php page_foot();
