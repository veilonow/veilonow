<?php
// Admin → Browser → Customers: every account that has used Veilo Browser, searchable.
declare(strict_types=1);

$filters = ['all' => 'All', 'active' => 'Paying', 'trial' => 'On trial', 'ended' => 'Ended'];
$filter = isset($filters[$_GET['f'] ?? '']) ? (string) $_GET['f'] : 'all';
$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['p'] ?? 1));
$perPage = 50;

$where = ['(u.browser_until > 0 OR EXISTS (SELECT 1 FROM browser_devices d WHERE d.user_id = u.id))'];
$args = [];
$where[] = match ($filter) {
    'active' => "u.browser_until > $now AND u.browser_plan != 'Trial'",
    'trial' => "u.browser_until > $now AND u.browser_plan = 'Trial'",
    'ended' => "u.browser_until <= $now",
    default => '1 = 1',
};
if ($search !== '') {
    $where[] = 'u.email LIKE ?';
    $args[] = '%' . $search . '%';
}
$sqlWhere = implode(' AND ', $where);
$count = db()->prepare("SELECT COUNT(*) FROM users u WHERE $sqlWhere");
$count->execute($args);
$total = (int) $count->fetchColumn();
$q = db()->prepare("SELECT u.*,
        (SELECT COUNT(*) FROM browser_devices d WHERE d.user_id = u.id) AS computers,
        (SELECT MAX(last_seen) FROM browser_devices d WHERE d.user_id = u.id) AS last_seen,
        (SELECT COUNT(*) FROM user_fps f WHERE f.user_id = u.id) AS premium
    FROM users u WHERE $sqlWhere ORDER BY COALESCE(last_seen, u.created_at) DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$q->execute($args);
$rows = $q->fetchAll();
$link = static fn (array $over) => '/admin-browser.php?' . http_build_query(array_filter(array_merge(['f' => $filter, 'q' => $search, 'p' => $page], $over), static fn ($v) => $v !== '' && $v !== 'all' && $v !== 1));
?>
<form method="get" action="/admin-browser.php" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:12px">
  <?php foreach ($filters as $key => $label): ?>
    <a class="btn small<?= $filter === $key ? '' : ' ghost' ?>" href="<?= e($link(['f' => $key, 'p' => 1])) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
  <?php if ($filter !== 'all'): ?><input type="hidden" name="f" value="<?= e($filter) ?>"><?php endif; ?>
  <input name="q" value="<?= e($search) ?>" placeholder="Search by email" style="margin:0; max-width:260px">
  <button class="btn small" type="submit">Search</button>
  <span class="muted"><?= $total ?> customer<?= $total === 1 ? '' : 's' ?></span>
</form>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>Customer</th><th>Plan</th><th>Profiles</th><th>Computers</th><th>Premium</th><th>Wallet</th><th>Last seen in app</th></tr>
    <?php foreach ($rows as $u): $on = (int) $u['browser_until'] > $now; ?>
      <tr>
        <td><a href="/admin-browser.php?user=<?= (int) $u['id'] ?>"><?= e($u['email']) ?></a></td>
        <td><b><?= e($u['browser_plan'] ?: '—') ?></b> <span class="pill <?= $on ? 'paid' : 'expired' ?>"><?= $on ? 'until ' . e(date('j M', (int) $u['browser_until'])) : 'ended' ?></span></td>
        <td><?= (int) $u['browser_profiles'] ?></td>
        <td><?= (int) $u['computers'] ?> / <?= max(1, (int) $u['browser_devices']) ?></td>
        <td><?= (int) $u['premium'] ?: '—' ?></td>
        <td><?= e(money_cents((int) $u['wallet_cents'])) ?></td>
        <td class="muted"><?= $u['last_seen'] ? e(date('j M H:i', (int) $u['last_seen'])) : 'never' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">No customers match.</td></tr><?php endif; ?>
  </table>
</div>
<?php if ($total > $perPage): ?>
  <div style="display:flex; gap:8px; justify-content:center; margin-top:12px">
    <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e($link(['p' => $page - 1])) ?>">← Newer</a><?php endif; ?>
    <span class="muted">Page <?= $page ?> of <?= (int) ceil($total / $perPage) ?></span>
    <?php if ($page * $perPage < $total): ?><a class="btn small ghost" href="<?= e($link(['p' => $page + 1])) ?>">Older →</a><?php endif; ?>
  </div>
<?php endif; ?>
