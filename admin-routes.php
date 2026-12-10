<?php
require __DIR__ . '/app/bootstrap.php';
require_admin();

$editId = (int) ($_GET['edit'] ?? 0);
$testResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'save') {
        $kind = ($_POST['kind'] ?? '') === 'direct' ? 'direct' : 'socks';
        $f = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'description' => trim((string) ($_POST['description'] ?? '')),
            'badge' => trim((string) ($_POST['badge'] ?? '')),
            'kind' => $kind,
            'host' => trim((string) ($_POST['host'] ?? '')),
            'port' => (int) ($_POST['port'] ?? 0),
            'username' => trim((string) ($_POST['username'] ?? '')),
            'ip_type' => array_key_exists((string) ($_POST['ip_type'] ?? ''), ROUTE_IP_TYPES) ? (string) $_POST['ip_type'] : 'rotating',
            'ip_source' => array_key_exists((string) ($_POST['ip_source'] ?? ''), ROUTE_IP_SOURCES) ? (string) $_POST['ip_source'] : '',
            'enabled' => empty($_POST['enabled']) ? 0 : 1,
            'is_default' => empty($_POST['is_default']) ? 0 : 1,
            'sort' => (int) ($_POST['sort'] ?? 0),
        ];
        $pass = (string) ($_POST['password'] ?? '');
        $err = '';
        if ($f['name'] === '') {
            $err = 'Give the route a name.';
        } elseif ($kind === 'socks' && ($f['host'] === '' || $f['port'] < 1 || $f['port'] > 65535)) {
            $err = 'A SOCKS route needs a host and a port between 1 and 65535.';
        }
        if ($err) {
            flash($err, 'err');
            redirect('/admin-routes.php' . ($id ? '?edit=' . $id : '?new=1'));
        }
        if ($f['is_default']) {
            db()->exec('UPDATE routes SET is_default = 0');
        }
        if ($id) {
            $sets = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($f)));
            $params = $f + ['id' => $id];
            if ($pass !== '') {
                $sets .= ', password = :password';
                $params['password'] = $pass;
            }
            db()->prepare("UPDATE routes SET $sets WHERE id = :id")->execute($params);
        } else {
            $f['password'] = $pass;
            $cols = implode(', ', array_keys($f));
            $vals = implode(', ', array_map(static fn ($k) => ":$k", array_keys($f)));
            db()->prepare("INSERT INTO routes($cols) VALUES ($vals)")->execute($f);
            $id = (int) db()->lastInsertId();
        }
        $synced = try_sync_routing();
        flash('Route saved.' . ($synced ? ' The panel was updated.' : ' But the panel could not be updated yet — see the reason below.'), $synced ? 'ok' : 'err');
        redirect('/admin-routes.php');
    }

    if ($action === 'sync') {
        $ok = try_sync_routing();
        flash($ok ? 'Panel updated: all routes and customer choices are in place.' : 'The panel still could not be updated — see the reason below.', $ok ? 'ok' : 'err');
        redirect('/admin-routes.php');
    }

    if (($action === 'suspend' || $action === 'resume') && $id) {
        $on = $action === 'suspend';
        db()->prepare('UPDATE routes SET suspended = ?, suspend_note = ? WHERE id = ?')
            ->execute([$on ? 1 : 0, $on ? trim((string) ($_POST['note'] ?? '')) : '', $id]);
        flash($on ? 'Customers now see it as out of order and cannot switch to it. Customers already on it keep it and are asked to pick another location.' : 'Customers can pick it again.', 'ok',
            '✓ ' . (route_rows(false)[$id]['name'] ?? 'Route') . ($on ? ' suspended' : ' is back in service'));
        redirect('/admin-routes.php');
    }

    if ($action === 'delete' && $id) {
        $used = db()->prepare('SELECT COUNT(*) FROM users WHERE route_id = ?');
        $used->execute([$id]);
        db()->prepare('DELETE FROM routes WHERE id = ?')->execute([$id]);
        db()->prepare('UPDATE users SET route_id = NULL WHERE route_id = ?')->execute([$id]);
        $synced = try_sync_routing();
        flash('Route deleted' . ((int) $used->fetchColumn() ? '; its customers moved to the default route.' : '.') . ($synced ? '' : ' The panel could not be updated right now.'), $synced ? 'ok' : 'err');
        redirect('/admin-routes.php');
    }

    if ($action === 'test' && $id) {
        $r = route_rows(false)[$id] ?? null;
        try {
            if (!$r || $r['kind'] !== 'socks') {
                throw new RuntimeException('Only SOCKS routes can be tested.');
            }
            $res = Panel::fromConfig()->testOutbound(route_outbound($r, 'shop-test', 0));
            $testResult = [$id, true, is_array($res) ? $res : ['result' => $res]];
        } catch (Throwable $e) {
            $testResult = [$id, false, ['error' => $e->getMessage()]];
        }
    }
}

$routes = route_rows(false);
$counts = [];
foreach (db()->query('SELECT route_id, COUNT(*) c FROM users WHERE client_email IS NOT NULL GROUP BY route_id') as $c) {
    $counts[(int) $c['route_id']] = (int) $c['c'];
}
$editing = $editId ? ($routes[$editId] ?? null) : null;
$showForm = $editing || isset($_GET['new']);
$r = $editing ?? ['name' => '', 'description' => '', 'badge' => '', 'kind' => 'socks', 'host' => '', 'port' => '', 'username' => '', 'password' => '', 'enabled' => 1, 'is_default' => 0, 'sort' => count($routes) * 10];

page_head('Routes');
?>
<h1 style="font-size:32px; margin:10px 0">Routes</h1>
<?php admin_nav('/admin-routes.php'); ?>

<?php if ($syncErr = last_routing_error()): ?>
  <div class="flash err"><b>The panel is out of date.</b> Last attempt to update it failed: <?= e($syncErr) ?></div>
<?php endif; ?>
<form method="post" style="margin:0 0 14px"><?= csrf_field() ?><input type="hidden" name="action" value="sync"><button class="btn small ghost" type="submit">↻ Sync routes with panel</button> <span class="muted" style="font-size:13px">Pushes every route and every customer's choice to the panel.</span></form>

<?php if ($testResult): [$tid, $tok, $tdata] = $testResult; ?>
  <div class="flash <?= $tok ? 'ok' : 'err' ?>">Test of “<?= e($routes[$tid]['name'] ?? '') ?>”:
    <?php foreach ($tdata as $k => $v): ?><div><b><?= e((string) $k) ?>:</b> <?= e(is_scalar($v) ? (string) $v : json_encode($v)) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($showForm): ?>
<div class="card" style="max-width:760px">
  <h2 style="text-align:left"><?= $editing ? 'Edit route' : 'Add a route' ?></h2>
  <form class="form" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int) ($editId ?: 0) ?>">
    <div class="row">
      <div><label>Name (customers see this)</label><input type="text" name="name" value="<?= e($r['name']) ?>" required placeholder="USA · Mobile"></div>
      <div><label>Badge (flag, emoji or country code)</label><input type="text" name="badge" value="<?= e($r['badge']) ?>" placeholder="US"></div>
    </div>
    <div class="hint">Type a two-letter country code such as <b>US</b>, <b>CA</b> or <b>GB</b> (or paste a flag emoji) and customers see the flag on every device. Any other emoji or short text is shown as it is.</div>
    <label>Description (customers see this)</label>
    <input type="text" name="description" value="<?= e($r['description']) ?>" placeholder="US mobile carrier IPs, new IP every connection">
    <label>Type</label>
    <select name="kind">
      <option value="socks" <?= $r['kind'] === 'socks' ? 'selected' : '' ?>>SOCKS5 proxy</option>
      <option value="direct" <?= $r['kind'] === 'direct' ? 'selected' : '' ?>>Direct (the VPN server's own IP)</option>
    </select>
    <div class="row">
      <div><label>SOCKS host</label><input type="text" name="host" value="<?= e($r['host']) ?>" placeholder="gate.provider.com"></div>
      <div><label>Port</label><input type="text" name="port" value="<?= e((string) $r['port']) ?>" placeholder="7000"></div>
    </div>
    <div class="row">
      <div><label>Username</label><input type="text" name="username" value="<?= e($r['username']) ?>" placeholder="user-country-us-session-{session}"></div>
      <div><label>Password</label><input type="password" name="password" value="" placeholder="<?= $editing && $r['password'] !== '' ? 'Saved — leave blank to keep' : '' ?>"></div>
    </div>
    <label>IP type (label customers see)</label>
    <select name="ip_type">
      <?php foreach (ROUTE_IP_TYPES as $k => $label): ?><option value="<?= e($k) ?>"<?= ($r['ip_type'] ?? 'rotating') === $k ? ' selected' : '' ?>><?= e($label ?: 'No label') ?></option><?php endforeach; ?>
    </select>
    <label>Where the IPs come from (shown to customers)</label>
    <select name="ip_source">
      <?php foreach (ROUTE_IP_SOURCES as $k => [$label, $why]): ?><option value="<?= e($k) ?>"<?= ($r['ip_source'] ?? '') === $k ? ' selected' : '' ?>><?= e($label ?: 'Not shown') ?></option><?php endforeach; ?>
    </select>
    <div class="hint">Customers in this market ask this first. Pick what your provider sells for this location.</div>
    <div class="hint">Rotating IP: use the provider's normal username. Sticky IP per customer: put <b>{session}</b> where the provider expects a session ID, and each customer gets their own session (e.g. <code>user-country-us-session-{session}</code>).</div>
    <div class="row">
      <div><label>Order (lower shows first)</label><input type="text" name="sort" value="<?= e((string) $r['sort']) ?>"></div>
    </div>
    <div class="checks">
      <label><input type="checkbox" name="enabled" value="1" <?= $r['enabled'] ? 'checked' : '' ?>> Enabled</label>
      <label><input type="checkbox" name="is_default" value="1" <?= $r['is_default'] ? 'checked' : '' ?>> Default for new customers</label>
    </div>
    <button class="btn" type="submit">Save route</button>
  </form>
  <p class="center"><a href="/admin-routes.php">Cancel</a></p>
</div>
<?php else: ?>
  <p><a class="btn" href="/admin-routes.php?new=1">+ Add a route</a></p>
<?php endif; ?>

<div class="card" style="overflow-x:auto; margin-top:16px">
  <table>
    <tr><th>Route</th><th>Type</th><th>Proxy</th><th>Customers</th><th>Status</th><th></th></tr>
    <?php foreach ($routes as $id => $rt): ?>
      <tr>
        <td><span class="route-badge"><?= badge_html((string) $rt['badge']) ?></span> <?= e($rt['name']) ?><div class="muted" style="font-size:12px"><?= e($rt['description']) ?></div></td>
        <td><?= $rt['kind'] === 'direct' ? 'Direct' : 'SOCKS · ' . e(strtolower(route_ip_label($rt) ?: 'no label')) . (route_is_sticky($rt) ? ' · own session per customer' : '') ?></td>
        <td><?= $rt['kind'] === 'socks' ? e($rt['host'] . ':' . $rt['port']) : '—' ?></td>
        <td><?= $counts[$id] ?? 0 ?></td>
        <td><?= $rt['enabled'] ? 'Enabled' : '<span class="muted">Disabled</span>' ?><?= $rt['is_default'] ? ' · <b>Default</b>' : '' ?><?= route_suspended($rt) ? ' <span class="pill expired">Out of order</span>' : '' ?></td>
        <td class="actions">
          <a class="btn small ghost" href="/admin-routes.php?edit=<?= (int) $id ?>">Edit</a>
          <?php if ($rt['kind'] === 'socks'): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="test"><input type="hidden" name="id" value="<?= (int) $id ?>"><button class="btn small ghost" type="submit">Test</button></form>
          <?php endif; ?>
          <?php if (route_suspended($rt)): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resume"><input type="hidden" name="id" value="<?= (int) $id ?>"><button class="btn small" type="submit">Resume</button></form>
          <?php else: ?>
            <form method="post" style="display:flex; gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="suspend"><input type="hidden" name="id" value="<?= (int) $id ?>"><input name="note" placeholder="Message for customers (optional)" style="margin:0; width:210px"><button class="btn small ghost" type="submit">Suspend</button></form>
          <?php endif; ?>
          <form method="post" onsubmit="return confirm('Delete this route? Its customers move to the default route.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $id ?>"><button class="btn small ghost" type="submit">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php page_foot();
