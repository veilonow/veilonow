<?php
require __DIR__ . '/app/bootstrap.php';
require_admin();

$id = (int) ($_GET['id'] ?? 0);
$pdo = db();
$converted = static function (array $c) use ($pdo): array {
    $q = $pdo->prepare("SELECT name FROM events WHERE visitor = ? AND ts >= ? AND name IN ('signup', 'trial_started', 'checkout')");
    $q->execute([$c['visitor'], $c['started']]);
    return array_unique($q->fetchAll(PDO::FETCH_COLUMN));
};
$labels = ['signup' => 'Signed up', 'trial_started' => 'Started trial', 'checkout' => 'Checkout'];

page_head('Chats');
?>
<h1 style="font-size:32px; margin:10px 0">Chats</h1>
<?php admin_nav('/admin-chats.php'); ?>
<?php if (!chat_enabled()): ?>
  <div class="flash err" style="margin-top:14px">The chat assistant is off. Turn it on and add the free API key in <a href="/setup.php#ai">Settings → AI chat assistant</a>.</div>
<?php elseif (($err = last_chat_error()) !== ''): ?>
  <div class="flash err" style="margin-top:14px">Last AI error: <?= e($err) ?></div>
<?php endif; ?>

<?php if ($id):
    $q = $pdo->prepare('SELECT c.*, u.email FROM chats c LEFT JOIN users u ON u.id = c.user_id WHERE c.id = ?');
    $q->execute([$id]);
    $chat = $q->fetch();
    $m = $pdo->prepare('SELECT * FROM chat_messages WHERE chat_id = ? ORDER BY id');
    $m->execute([$id]);
    ?>
  <p style="margin-top:16px"><a href="/admin-chats.php">← All chats</a></p>
  <?php if (!$chat): ?><p class="muted">This chat no longer exists (chats are deleted after <?= CHAT_KEEP_DAYS ?> days).</p><?php else: ?>
  <div class="card">
    <div class="muted" style="margin-bottom:12px; font-size:14px">
      <?= e(date('j M Y H:i', (int) $chat['started'])) ?> · <?= $chat['country'] !== '--' ? badge_html($chat['country']) . ' ' : '' ?><?= e(country_name($chat['country'])) ?>
      · started on <?= e($chat['page'] ?: '/') ?><?= $chat['email'] ? ' · customer ' . e($chat['email']) : '' ?>
      <?php foreach ($converted($chat) as $ev): ?> <span class="pill paid"><?= e($labels[$ev] ?? $ev) ?></span><?php endforeach; ?>
    </div>
    <div class="vchat-log" style="padding:0">
      <?php foreach ($m as $msg): ?>
        <div class="vchat-msg <?= $msg['role'] === 'user' ? 'user' : 'assistant' ?>" title="<?= e(date('H:i', (int) $msg['ts']) . ($msg['model'] ? ' · ' . $msg['model'] : '')) ?>"><?= nl2br(e($msg['content'])) ?></div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
<?php else:
    $chats = $pdo->query("SELECT c.*, (SELECT content FROM chat_messages WHERE chat_id = c.id AND role = 'user' ORDER BY id LIMIT 1) AS first
        FROM chats c ORDER BY c.updated DESC LIMIT 100")->fetchAll();
    $today = (int) $pdo->query("SELECT COUNT(*) FROM chat_messages WHERE role = 'user' AND ts >= " . strtotime('today'))->fetchColumn();
    ?>
  <div class="stats" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); margin-top:14px">
    <div><b><?= (int) $pdo->query('SELECT COUNT(*) FROM chats WHERE started >= ' . (time() - 7 * 86400))->fetchColumn() ?></b><span>Chats, last 7 days</span></div>
    <div><b><?= $today ?> / <?= (int) cfg('ai_daily_cap', 800) ?></b><span>Visitor messages today / daily limit</span></div>
  </div>
  <div class="card" style="overflow-x:auto">
    <table>
      <tr><th>When</th><th>From</th><th>First question</th><th>Messages</th><th>Then they…</th></tr>
      <?php foreach ($chats as $c): ?>
        <tr style="cursor:pointer" onclick="location='?id=<?= (int) $c['id'] ?>'">
          <td style="white-space:nowrap"><a href="?id=<?= (int) $c['id'] ?>"><?= e(date('j M H:i', (int) $c['started'])) ?></a></td>
          <td style="white-space:nowrap"><?= $c['country'] !== '--' ? badge_html($c['country']) . ' ' : '' ?><?= e(country_name($c['country'])) ?></td>
          <td><?= e(mb_strimwidth((string) $c['first'], 0, 90, '…')) ?></td>
          <td><?= (int) $c['turns'] ?></td>
          <td><?php foreach ($converted($c) as $ev): ?><span class="pill paid"><?= e($labels[$ev] ?? $ev) ?></span> <?php endforeach; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$chats): ?><tr><td colspan="5" class="muted">No chats yet.</td></tr><?php endif; ?>
    </table>
  </div>
  <p class="muted" style="font-size:13px">Chats are deleted automatically after <?= CHAT_KEEP_DAYS ?> days.</p>
<?php endif; ?>
<?php page_foot();
