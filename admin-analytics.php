<?php
require __DIR__ . '/app/bootstrap.php';
require_admin();

$ranges = ['today' => 'Today', '7' => '7 days', '30' => '30 days', '90' => '90 days'];
$r = array_key_exists((string) ($_GET['r'] ?? ''), $ranges) ? (string) $_GET['r'] : '7';
$from = $r === 'today' ? strtotime('today') : strtotime('today') - ((int) $r - 1) * 86400;
$now = time();
$pdo = db();

$one = static function (string $sql, array $p = []) use ($pdo) {
    $q = $pdo->prepare($sql);
    $q->execute($p);
    return $q->fetchColumn();
};
$all = static function (string $sql, array $p = []) use ($pdo): array {
    $q = $pdo->prepare($sql);
    $q->execute($p);
    return $q->fetchAll();
};

// Sessions in range, each with its first page (entry), source, country and device.
$pdo->exec('DROP TABLE IF EXISTS temp.s');
$pdo->prepare('CREATE TEMP TABLE s AS
    SELECT session, MIN(ts) AS start, MAX(ts + duration) AS last, COUNT(*) AS pages, SUM(duration) AS secs,
           MIN(id) AS first_id, visitor
    FROM pageviews WHERE ts >= ? GROUP BY session')->execute([$from]);

$visitors = (int) $one('SELECT COUNT(DISTINCT visitor) FROM pageviews WHERE ts >= ?', [$from]);
$sessions = (int) $one('SELECT COUNT(*) FROM s');
$views = (int) $one('SELECT COUNT(*) FROM pageviews WHERE ts >= ?', [$from]);
$avgVisit = (int) $one('SELECT AVG(secs) FROM s');
$bounce = $sessions ? (int) round(100 * (int) $one('SELECT COUNT(*) FROM s WHERE pages = 1') / $sessions) : 0;
$live = (int) $one('SELECT COUNT(DISTINCT visitor) FROM pageviews WHERE ts + duration >= ? OR ts >= ?', [$now - 300, $now - 300]);

// Visitors per day.
$days = [];
for ($t = $from; $t <= $now; $t += 86400) {
    $days[date('Y-m-d', $t)] = ['v' => 0, 'p' => 0];
}
foreach ($all("SELECT date(ts, 'unixepoch', 'localtime') AS d, COUNT(DISTINCT visitor) AS v, COUNT(*) AS p FROM pageviews WHERE ts >= ? GROUP BY d", [$from]) as $row) {
    if (isset($days[$row['d']])) {
        $days[$row['d']] = ['v' => (int) $row['v'], 'p' => (int) $row['p']];
    }
}
$maxDay = max(1, ...array_values(array_map(static fn ($d) => $d['p'], $days)));

$pages = $all('SELECT path, COUNT(*) AS views, COUNT(DISTINCT visitor) AS people, AVG(NULLIF(duration, 0)) AS secs, AVG(scroll) AS scroll
    FROM pageviews WHERE ts >= ? GROUP BY path ORDER BY views DESC LIMIT 12', [$from]);
$dim = static fn (string $col) => $all("SELECT p.$col AS k, COUNT(*) AS n FROM s JOIN pageviews p ON p.id = s.first_id GROUP BY p.$col ORDER BY n DESC LIMIT 10");
$sources = $dim('source');
$countries = $dim('country');
$devices = $dim('device');
$browsers = $dim('browser');
$oses = $dim('os');
$clicks = $all("SELECT detail, COUNT(*) AS n FROM events WHERE name = 'click' AND ts >= ? GROUP BY detail ORDER BY n DESC LIMIT 15", [$from]);

$funnel = [
    'Visitors' => $visitors,
    'Opened the sign-up page' => (int) $one("SELECT COUNT(DISTINCT visitor) FROM pageviews WHERE ts >= ? AND path = '/signup.php'", [$from]),
    'Created an account' => (int) $one('SELECT COUNT(*) FROM users WHERE created_at >= ?', [$from]),
    'Started the free trial' => (int) $one("SELECT COUNT(*) FROM events WHERE name = 'trial_started' AND ts >= ?", [$from]),
    'Went to checkout' => (int) $one("SELECT COUNT(DISTINCT visitor) FROM events WHERE name = 'checkout' AND ts >= ?", [$from]),
    'Paid' => (int) $one("SELECT COUNT(*) FROM orders WHERE status = 'paid' AND paid_at >= ?", [$from]),
];

$recent = $all('SELECT s.*, p.country, p.device, p.browser, p.os, p.source FROM s JOIN pageviews p ON p.id = s.first_id ORDER BY s.start DESC LIMIT 30');
$pathsBy = [];
$eventsBy = [];
if ($recent) {
    $ids = array_column($recent, 'session');
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach ($all("SELECT session, path, duration FROM pageviews WHERE session IN ($in) ORDER BY id", $ids) as $row) {
        $pathsBy[$row['session']][] = $row;
    }
    foreach ($all("SELECT session, name, detail FROM events WHERE session IN ($in) AND name != 'click' ORDER BY id", $ids) as $row) {
        $eventsBy[$row['session']][$row['name']] = $row;
    }
}

function dur(int $s): string
{
    return $s < 60 ? $s . 's' : intdiv($s, 60) . 'm ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . 's';
}

function dim_table(string $title, array $rows, int $total, ?callable $label = null): void
{
    echo '<div class="card"><h3 style="margin:0 0 10px">' . e($title) . '</h3>';
    if (!$rows) {
        echo '<p class="muted">No data yet.</p></div>';
        return;
    }
    echo '<table>';
    foreach ($rows as $row) {
        $pct = $total ? (int) round(100 * $row['n'] / $total) : 0;
        echo '<tr><td>' . ($label ? $label((string) $row['k']) : e((string) $row['k'] ?: '—')) . '<div class="bar" style="margin-top:4px;height:5px"><i style="width:' . $pct . '%"></i></div></td>'
            . '<td style="text-align:right;white-space:nowrap">' . (int) $row['n'] . ' <span class="muted">' . $pct . '%</span></td></tr>';
    }
    echo '</table></div>';
}

$flag = static fn (string $cc) => ($cc !== '--' ? badge_html($cc) . ' ' : '') . e(country_name($cc));
$eventNames = ['signup' => 'Signed up', 'trial_started' => 'Started trial', 'checkout' => 'Checkout', 'chat' => 'Chatted'];

page_head('Analytics');
?>
<h1 style="font-size:32px; margin:10px 0">Analytics</h1>
<?php admin_nav('/admin-analytics.php'); ?>

<div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin:14px 0">
  <?php foreach ($ranges as $k => $label): ?>
    <a class="btn small <?= $k === $r ? '' : 'ghost' ?>" href="?r=<?= e($k) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
  <span class="pill paid" style="margin-left:auto">● <?= $live ?> on the site now</span>
</div>

<div class="stats" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">
  <div><b><?= $visitors ?></b><span>Visitors</span></div>
  <div><b><?= $sessions ?></b><span>Visits</span></div>
  <div><b><?= $views ?></b><span>Page views</span></div>
  <div><b><?= e(dur($avgVisit)) ?></b><span>Avg. visit length</span></div>
  <div><b><?= $bounce ?>%</b><span>Left after one page</span></div>
</div>

<div class="card">
  <h3 style="margin:0 0 12px">Page views per day</h3>
  <div style="display:flex; align-items:flex-end; gap:4px; height:140px">
    <?php foreach ($days as $d => $v): ?>
      <div title="<?= e(date('j M', strtotime($d))) ?>: <?= $v['v'] ?> visitors, <?= $v['p'] ?> page views" style="flex:1; display:flex; flex-direction:column; justify-content:flex-end; height:100%">
        <div style="height:<?= max(2, (int) round(100 * $v['p'] / $maxDay)) ?>%; background:linear-gradient(180deg,#8b7bff,#5b47f5); border-radius:5px 5px 2px 2px"></div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="muted" style="display:flex; justify-content:space-between; font-size:12px; margin-top:6px"><span><?= e(date('j M', $from)) ?></span><span>Hover a bar for the numbers</span><span><?= e(date('j M', $now)) ?></span></div>
</div>

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); margin-top:16px">
  <div class="card">
    <h3 style="margin:0 0 10px">Sign-up funnel</h3>
    <table>
      <?php $top = max(1, $funnel['Visitors']); foreach ($funnel as $step => $n): ?>
        <tr><td><?= e($step) ?><div class="bar" style="margin-top:4px;height:5px"><i style="width:<?= min(100, (int) round(100 * $n / $top)) ?>%"></i></div></td>
          <td style="text-align:right"><b><?= $n ?></b> <span class="muted"><?= $top ? round(100 * $n / $top, 1) : 0 ?>%</span></td></tr>
      <?php endforeach; ?>
    </table>
  </div>
  <div class="card">
    <h3 style="margin:0 0 10px">Pages</h3>
    <table>
      <tr><th>Page</th><th style="text-align:right">Views</th><th style="text-align:right">Avg. time</th><th style="text-align:right">Scrolled</th></tr>
      <?php foreach ($pages as $p): ?>
        <tr><td><?= e($p['path']) ?></td><td style="text-align:right"><?= (int) $p['views'] ?></td>
          <td style="text-align:right"><?= $p['secs'] !== null ? e(dur((int) $p['secs'])) : '—' ?></td>
          <td style="text-align:right"><?= (int) $p['scroll'] ?>%</td></tr>
      <?php endforeach; ?>
      <?php if (!$pages): ?><tr><td colspan="4" class="muted">No visits yet.</td></tr><?php endif; ?>
    </table>
  </div>
  <?php dim_table('Where visitors come from', $sources, $sessions); ?>
  <?php dim_table('Countries', $countries, $sessions, $flag); ?>
  <?php dim_table('Devices', $devices, $sessions); ?>
  <?php dim_table('Browsers', $browsers, $sessions); ?>
  <?php dim_table('Operating systems', $oses, $sessions); ?>
  <div class="card">
    <h3 style="margin:0 0 10px">What they click</h3>
    <table>
      <?php foreach ($clicks as $c): ?><tr><td><?= e($c['detail']) ?></td><td style="text-align:right"><?= (int) $c['n'] ?></td></tr><?php endforeach; ?>
      <?php if (!$clicks): ?><tr><td class="muted">No clicks yet.</td></tr><?php endif; ?>
    </table>
  </div>
</div>

<h2 style="text-align:left; font-size:22px; margin-top:30px">Recent visits</h2>
<div class="card" style="overflow-x:auto">
  <table>
    <tr><th>When</th><th>From</th><th>Device</th><th>Came via</th><th>Pages they viewed</th><th>Time</th></tr>
    <?php foreach ($recent as $s): ?>
      <tr>
        <td style="white-space:nowrap"><?= e(date('j M H:i', (int) $s['start'])) ?></td>
        <td style="white-space:nowrap"><?= $flag((string) $s['country']) ?></td>
        <td><?= e($s['device']) ?><div class="muted" style="font-size:12px"><?= e($s['os'] . ' · ' . $s['browser']) ?></div></td>
        <td><?= e($s['source'] ?: 'Direct') ?></td>
        <td style="font-size:13px"><?= implode(' → ', array_map(static fn ($p) => e($p['path']) . ($p['duration'] ? ' <span class="muted">(' . e(dur((int) $p['duration'])) . ')</span>' : ''), $pathsBy[$s['session']] ?? [])) ?>
          <?php foreach ($eventsBy[$s['session']] ?? [] as $ev): ?> <span class="pill paid"><?= e($eventNames[$ev['name']] ?? $ev['name']) ?></span><?php endforeach; ?></td>
        <td style="white-space:nowrap"><?= e(dur((int) $s['secs'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="6" class="muted">No visits yet. Visits from you while logged in as admin are not counted.</td></tr><?php endif; ?>
  </table>
</div>
<p class="muted" style="font-size:13px; margin-top:14px">Private analytics: no cookies, no outside trackers. A visitor is counted once per day; IP addresses are not stored. Visitors whose browser sends “Global Privacy Control”, bots and your own admin visits are left out.
Countries: <a href="https://db-ip.com">IP Geolocation by DB-IP</a>.</p>
<?php page_foot();
