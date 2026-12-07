<?php
require __DIR__ . '/app/bootstrap.php';
require_admin();

if (isset($_GET['download'])) {
    $file = backup_path((string) $_GET['download']);
    if (!$file) {
        http_response_code(404);
        exit('Backup not found.');
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . basename($file) . '"');
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: no-store');
    readfile($file);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'create') {
            [$name, $notes] = backup_create();
            $panelMissing = (bool) preg_grep('/NOT included/', $notes);
            flash(implode(' ', $notes) . ' Download it below to keep a copy on your computer.', $panelMissing ? 'err' : 'ok', '✓ Backup created: ' . $name);
        } elseif ($action === 'delete') {
            $file = backup_path((string) ($_POST['name'] ?? ''));
            if ($file) {
                unlink($file);
                flash('Backup deleted.');
            }
        } elseif ($action === 'restore') {
            $up = $_FILES['backup'] ?? null;
            if (!$up || $up['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Choose a backup ZIP to upload.');
            }
            if (($_POST['confirm'] ?? '') !== 'RESTORE') {
                throw new RuntimeException('Type RESTORE to confirm. Nothing was changed.');
            }
            $undo = backup_restore($up['tmp_name']);
            flash('The shop now has the data from the uploaded backup.' . ($undo ? ' What was here before is saved as ' . $undo . ' if you need to go back.' : ''), 'ok', '✓ Backup restored');
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'err');
    }
    redirect('/admin-backups.php');
}

$backups = backup_list();
$last = last_backup_note();
page_head('Backups');
?>
<h1 style="font-size:32px; margin:10px 0">Backups</h1>
<?php admin_nav('/admin-backups.php'); ?>

<div class="card" style="margin-top:14px">
  <h3 style="margin:0 0 6px">What a backup contains</h3>
  <p class="muted" style="margin:0 0 12px">Everything needed to bring the business back: the shop's database (customers, orders, packages, routes, chats, analytics) and settings, plus the <b>VPN panel's database</b> (every customer's VPN user, inbounds, Reality keys and routing), downloaded from the panel. A backup is made automatically every day and the last <?= BACKUP_KEEP ?> are kept here.</p>
  <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="create"><button class="btn" type="submit">Make a backup now</button></form>
  <?php if ($last !== ''): ?><p class="muted" style="font-size:13px; margin:12px 0 0">Last backup: <?= e($last) ?></p><?php endif; ?>
</div>

<div class="card" style="overflow-x:auto; margin-top:16px">
  <table>
    <tr><th>Backup</th><th>Made</th><th>Size</th><th></th></tr>
    <?php foreach ($backups as $b): ?>
      <tr>
        <td><?= e($b['name']) ?></td>
        <td><?= e(date('j M Y H:i', $b['time'])) ?></td>
        <td><?= e(file_size_text($b['size'])) ?></td>
        <td class="actions" style="display:flex; gap:6px; justify-content:flex-end">
          <a class="btn small" href="?download=<?= e(rawurlencode($b['name'])) ?>">Download</a>
          <form method="post" style="margin:0" onsubmit="return confirm('Delete this backup?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="name" value="<?= e($b['name']) ?>"><button class="btn small ghost" type="submit">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$backups): ?><tr><td colspan="4" class="muted">No backups yet. Click “Make a backup now”.</td></tr><?php endif; ?>
  </table>
</div>
<p class="muted" style="font-size:13px">Keep downloaded backups private: they contain your customers' data and your API keys and passwords.</p>

<div class="card" style="margin-top:16px">
  <h3 style="margin:0 0 6px">Restore a backup</h3>
  <p class="muted" style="margin:0 0 6px">Replaces the shop's database and settings with the ones in the backup. What's here now is saved as a backup first, so you can undo it. The panel part is restored on the panel itself: Panel → Settings → Backup &amp; Restore → Import, using <code>panel/veilo.db</code> from the ZIP.</p>
  <form class="form" method="post" enctype="multipart/form-data" style="margin:0">
    <?= csrf_field() ?><input type="hidden" name="action" value="restore">
    <label>Backup ZIP</label><input type="file" name="backup" accept=".zip" required>
    <label>Type RESTORE to confirm</label><input type="text" name="confirm" autocomplete="off" required>
    <button class="btn ghost" type="submit">Restore</button>
  </form>
</div>
<?php page_foot();
