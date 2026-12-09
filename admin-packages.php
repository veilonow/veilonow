<?php
require __DIR__ . '/app/bootstrap.php';
require_admin();

$editId = (int) ($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $routeIds = implode(',', csv_ids(implode(',', (array) ($_POST['routes'] ?? []))));

    if ($action === 'save') {
        $f = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'price' => round((float) str_replace(',', '.', (string) ($_POST['price'] ?? '0')), 2),
            'days' => (int) ($_POST['days'] ?? 0),
            'gb' => max(0, (float) str_replace(',', '.', (string) ($_POST['gb'] ?? '0'))),
            'note' => trim((string) ($_POST['note'] ?? '')),
            'popular' => empty($_POST['popular']) ? 0 : 1,
            'enabled' => empty($_POST['enabled']) ? 0 : 1,
            'sort' => (int) ($_POST['sort'] ?? 0),
            'routes' => $routeIds,
        ];
        if ($f['name'] === '' || $f['days'] < 0 || ($f['days'] < 1 && $f['gb'] <= 0) || $f['price'] <= 0) {
            flash('A package needs a name, a price above 0, and at least 1 day (0 days is allowed only for data packages that never expire).', 'err');
            redirect('/admin-packages.php' . ($id ? '?edit=' . $id : '?new=1'));
        }
        if ($id) {
            $sets = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($f)));
            db()->prepare("UPDATE packages SET $sets WHERE id = :id")->execute($f + ['id' => $id]);
        } else {
            $f['code'] = 'p' . bin2hex(random_bytes(3));
            $cols = implode(', ', array_keys($f));
            $vals = implode(', ', array_map(static fn ($k) => ":$k", array_keys($f)));
            db()->prepare("INSERT INTO packages($cols) VALUES ($vals)")->execute($f);
        }
        flash('Package saved. Existing customers keep what they bought; the change applies to new purchases.');
        redirect('/admin-packages.php');
    }

    if ($action === 'trial') {
        $cfg = config();
        $cfg['trial_enabled'] = !empty($_POST['trial_enabled']);
        $cfg['trial_days'] = max(1, (int) ($_POST['trial_days'] ?? 1));
        $cfg['trial_gb'] = max(0.1, (float) str_replace(',', '.', (string) ($_POST['trial_gb'] ?? '1')));
        $cfg['trial_routes'] = $routeIds;
        save_config($cfg);
        flash('Free trial settings saved.');
        redirect('/admin-packages.php');
    }

    if ($action === 'toggle' && $id) {
        db()->prepare('UPDATE packages SET enabled = 1 - enabled WHERE id = ?')->execute([$id]);
        redirect('/admin-packages.php');
    }
}

$routes = route_rows(false);
$packages = db()->query('SELECT * FROM packages ORDER BY sort, id')->fetchAll();
$sold = [];
foreach (db()->query("SELECT plan, COUNT(*) c FROM orders WHERE status = 'paid' GROUP BY plan") as $s) {
    $sold[$s['plan']] = (int) $s['c'];
}
$editing = null;
foreach ($packages as $p) {
    if ((int) $p['id'] === $editId) {
        $editing = $p;
    }
}
$showForm = $editing || isset($_GET['new']);
$pk = $editing ?? ['name' => '', 'price' => '', 'days' => 30, 'gb' => 0, 'note' => '', 'popular' => 0, 'enabled' => 1, 'sort' => count($packages) * 10, 'routes' => ''];
$pkRoutes = csv_ids((string) $pk['routes']);
$trial = trial_plan();

function route_checks(array $routes, array $selected): void
{
    echo '<div class="checks">';
    foreach ($routes as $id => $r) {
        echo '<label><input type="checkbox" name="routes[]" value="' . (int) $id . '"' . (in_array($id, $selected, true) ? ' checked' : '') . '> '
            . e(trim($r['badge'] . ' ' . $r['name'])) . ($r['enabled'] ? '' : ' <span class="muted">(disabled)</span>') . '</label>';
    }
    echo '</div><div class="hint">Tick none to include every route.</div>';
}

page_head('Packages');
?>
<h1 style="font-size:32px; margin:10px 0">Packages</h1>
<?php admin_nav('/admin-packages.php'); ?>

<?php if ($showForm): ?>
<div class="card" style="max-width:760px">
  <h2 style="text-align:left"><?= $editing ? 'Edit package' : 'Add a package' ?></h2>
  <form class="form" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int) $editId ?>">
    <div class="row">
      <div><label>Name</label><input type="text" name="name" value="<?= e($pk['name']) ?>" required placeholder="USA Mobile · 10 GB"></div>
      <div><label>Price (EUR)</label><input type="text" name="price" value="<?= e((string) $pk['price']) ?>" required placeholder="9.99"></div>
    </div>
    <div class="row">
      <div><label>Days</label><input type="text" name="days" value="<?= e((string) $pk['days']) ?>" required></div>
      <div><label>Data (GB, 0 = unlimited)</label><input type="text" name="gb" value="<?= e((string) $pk['gb']) ?>"></div>
      <div><label>Order</label><input type="text" name="sort" value="<?= e((string) $pk['sort']) ?>"></div>
    </div>
    <label>Short note under the price</label>
    <input type="text" name="note" value="<?= e($pk['note']) ?>" placeholder="Unlimited data · save 20%">
    <label>Routes included</label>
    <?php route_checks($routes, $pkRoutes); ?>
    <div class="checks" style="margin-top:14px">
      <label><input type="checkbox" name="enabled" value="1" <?= $pk['enabled'] ? 'checked' : '' ?>> For sale</label>
      <label><input type="checkbox" name="popular" value="1" <?= $pk['popular'] ? 'checked' : '' ?>> Highlight as “Most popular”</label>
    </div>
    <div class="hint">Unlimited packages (0 GB) add their days to the customer's time left. Packages with data start a fresh allowance for their number of days. A data package with <b>0 days never expires</b>: buying it removes the end date from the account, so all remaining data lasts until used.</div>
    <button class="btn" type="submit">Save package</button>
  </form>
  <p class="center"><a href="/admin-packages.php">Cancel</a></p>
</div>
<?php else: ?>
  <p><a class="btn" href="/admin-packages.php?new=1">+ Add a package</a></p>
<?php endif; ?>

<div class="card" style="overflow-x:auto; margin-top:16px">
  <table>
    <tr><th>Package</th><th>Price</th><th>Days</th><th>Data</th><th>Routes</th><th>Sold</th><th>Status</th><th></th></tr>
    <?php foreach ($packages as $p): $pl = package_row_to_plan($p); ?>
      <tr>
        <td><?= e($p['name']) ?><?= $p['popular'] ? ' <span class="pill">popular</span>' : '' ?><div class="muted" style="font-size:12px"><?= e($p['note']) ?></div></td>
        <td><?= e(money((float) $p['price'])) ?></td>
        <td><?= (int) $p['days'] ?></td>
        <td><?= (float) $p['gb'] > 0 ? e(rtrim(rtrim(number_format((float) $p['gb'], 1), '0'), '.')) . ' GB' : 'Unlimited' ?></td>
        <td style="font-size:13px"><?= e(plan_route_names($pl) ?: 'All') ?></td>
        <td><?= $sold[$p['code']] ?? 0 ?></td>
        <td><?= $p['enabled'] ? 'For sale' : '<span class="muted">Hidden</span>' ?></td>
        <td class="actions">
          <a class="btn small ghost" href="/admin-packages.php?edit=<?= (int) $p['id'] ?>">Edit</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn small ghost" type="submit"><?= $p['enabled'] ? 'Hide' : 'Show' ?></button></form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card" style="max-width:760px; margin-top:24px">
  <h2 style="text-align:left">Free trial</h2>
  <form class="form" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="trial">
    <div class="checks"><label><input type="checkbox" name="trial_enabled" value="1" <?= $trial['enabled'] ? 'checked' : '' ?>> Offer a free trial</label></div>
    <div class="row">
      <div><label>Days</label><input type="text" name="trial_days" value="<?= (int) $trial['days'] ?>"></div>
      <div><label>Data (GB)</label><input type="text" name="trial_gb" value="<?= e((string) $trial['gb']) ?>"></div>
    </div>
    <label>Routes in the trial</label>
    <?php route_checks($routes, $trial['routes']); ?>
    <button class="btn" type="submit">Save trial</button>
  </form>
</div>
<?php page_foot();
