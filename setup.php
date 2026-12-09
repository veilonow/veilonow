<?php
// First run: unlocked with the one-time setup key. Afterwards: admin login required.
require __DIR__ . '/app/bootstrap.php';
start_session();

$firstRun = !is_configured();
if (!$firstRun && !is_admin()) {
    redirect('/admin.php');
}
$cfg = config() + [
    'site_name' => 'Veilo', 'base_url' => site_url(), 'panel_url' => '', 'panel_token' => '',
    'inbound_ids' => '', 'sub_base' => '', 'flow' => 'xtls-rprx-vision', 'limit_ip' => 0,
    'np_api_key' => '', 'np_ipn_secret' => '', 'np_sandbox' => false,
    'admin_email' => '', 'admin_pass_hash' => '', 'support_contact' => '', 'mail_from' => '', 'telegram_url' => 'https://t.me/veilonow',
    'smtp_host' => '', 'smtp_pass' => '',
    'ai_enabled' => false, 'ai_key' => '', 'ai_base' => '', 'ai_models' => '', 'ai_bot_name' => '', 'ai_welcome' => '', 'ai_extra' => '', 'ai_daily_cap' => 800, 'ai_greet_delay' => 12, 'ai_greet_mode' => 'bubble', 'ai_greet' => '',
];
$secretFields = ['panel_token', 'np_api_key', 'np_ipn_secret', 'smtp_pass', 'ai_key'];
$errors = [];
$inbounds = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $firstRun && ($_POST['action'] ?? '') === 'restore') {
    require_csrf();
    $key = (string) ($_POST['setup_key'] ?? '');
    $up = $_FILES['backup'] ?? null;
    if (!rate_ok('setup', 10, 3600) || !hash_equals((string) require APP_DIR . '/setup_hash.php', hash('sha256', $key))) {
        flash('Wrong setup key.', 'err');
    } elseif (!$up || $up['error'] !== UPLOAD_ERR_OK) {
        flash('Choose a backup ZIP to upload.', 'err');
    } else {
        try {
            backup_restore($up['tmp_name']);
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            flash('Everything from the backup is back: customers, orders, packages, routes and settings. Check the panel connection below.', 'ok', '✓ Shop restored from backup');
        } catch (Throwable $e) {
            flash($e->getMessage(), 'err');
        }
    }
    redirect('/setup.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$firstRun && ($_POST['action'] ?? '') === 'test_mail') {
    require_csrf();
    $ok = mail_template((string) cfg('admin_email'), 'Test email from ' . cfg('site_name', 'Veilo'), 'Email is working',
        ['This is a test from your shop. Customers now get emails when they sign up, start a trial and pay.']);
    flash($ok ? 'Test email sent to ' . cfg('admin_email') . '. Check the inbox (and spam, the first time).' : 'Sending failed: ' . last_mail_error(), $ok ? 'ok' : 'err');
    redirect('/setup.php#email');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if ($firstRun) {
        $key = (string) ($_POST['setup_key'] ?? '');
        if (!rate_ok('setup', 10, 3600) || !hash_equals((string) require APP_DIR . '/setup_hash.php', hash('sha256', $key))) {
            $errors[] = 'Wrong setup key.';
        }
    }
    $new = $cfg;
    foreach (['site_name', 'base_url', 'panel_url', 'inbound_ids', 'sub_base', 'flow', 'admin_email', 'support_contact', 'telegram_url', 'mail_from', 'smtp_host', 'ai_base', 'ai_models', 'ai_bot_name', 'ai_welcome', 'ai_extra', 'ai_greet', 'socks_host'] as $f) {
        $new[$f] = trim((string) ($_POST[$f] ?? ''));
    }
    foreach ($secretFields as $f) {
        $v = trim((string) ($_POST[$f] ?? ''));
        if ($v !== '') {
            $new[$f] = $v; // blank keeps the stored secret
        }
    }
    $new['limit_ip'] = max(0, (int) ($_POST['limit_ip'] ?? 0));
    $new['np_sandbox'] = !empty($_POST['np_sandbox']);
    $new['ai_enabled'] = !empty($_POST['ai_enabled']);
    $new['ai_daily_cap'] = max(0, (int) ($_POST['ai_daily_cap'] ?? 800));
    $new['ai_greet_delay'] = max(0, min(300, (int) ($_POST['ai_greet_delay'] ?? 12)));
    $new['ai_greet_mode'] = ($_POST['ai_greet_mode'] ?? '') === 'open' ? 'open' : 'bubble';
    $pass = (string) ($_POST['admin_password'] ?? '');
    if ($pass !== '') {
        if (strlen($pass) < 10) {
            $errors[] = 'Admin password must be at least 10 characters.';
        } else {
            $new['admin_pass_hash'] = password_hash($pass, PASSWORD_DEFAULT);
        }
    }
    if (!filter_var($new['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid admin email.';
    }
    if ($new['admin_pass_hash'] === '') {
        $errors[] = 'Choose an admin password.';
    }
    $new['base_url'] = rtrim($new['base_url'], '/');
    $new['panel_url'] = rtrim($new['panel_url'], '/');
    $new['first_topup_bonus'] = max(0, min(100, (int) ($_POST['first_topup_bonus'] ?? 25)));
    $new['socks_inbound_id'] = max(0, (int) ($_POST['socks_inbound_id'] ?? 0));
    $new['wg_inbound_id'] = max(0, (int) ($_POST['wg_inbound_id'] ?? 0));
    $new['socks_port'] = 0;
    if ($new['socks_inbound_id'] > 0 || $new['wg_inbound_id'] > 0) {
        try {
            $byId = [];
            foreach ((new Panel($new['panel_url'], $new['panel_token']))->inbounds() as $ib) {
                $byId[(int) ($ib['id'] ?? 0)] = $ib;
            }
            $socksIb = $byId[$new['socks_inbound_id']] ?? null;
            if ($new['socks_inbound_id'] > 0 && ($socksIb['protocol'] ?? '') !== 'mixed') {
                $errors[] = 'The SOCKS5 inbound must be a "mixed" inbound on the panel.';
            } elseif ($socksIb) {
                $new['socks_port'] = (int) $socksIb['port'];
            }
            if ($new['wg_inbound_id'] > 0 && ($byId[$new['wg_inbound_id']]['protocol'] ?? '') !== 'wireguard') {
                $errors[] = 'The WireGuard inbound must be a "wireguard" inbound on the panel.';
            }
        } catch (Throwable $e) {
            $errors[] = 'Couldn\'t check the inbounds on the panel: ' . $e->getMessage();
        }
    }
    if (!$errors) {
        save_config($new);
        if ($firstRun) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
        }
        flash('Settings saved.');
        redirect('/setup.php');
    }
    $cfg = $new;
}

if (!$firstRun && $cfg['panel_url'] && $cfg['panel_token']) {
    try {
        $inbounds = (new Panel($cfg['panel_url'], $cfg['panel_token']))->inbounds();
    } catch (Throwable $e) {
        $inbounds = $e->getMessage();
    }
}

function field(string $name, string $label, $value, string $type = 'text', string $hint = ''): void
{
    echo '<label for="' . e($name) . '">' . e($label) . '</label>';
    echo '<input id="' . e($name) . '" type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '">';
    if ($hint) {
        echo '<div class="hint">' . $hint . '</div>';
    }
}

page_head('Settings');
if (!$firstRun) {
    admin_nav('/setup.php');
}
?>
<div class="card" style="max-width:720px; margin:20px auto 0">
  <h2 style="text-align:left"><?= $firstRun ? 'Set up your shop' : 'Shop settings' ?></h2>
  <?php foreach ($errors as $err): ?><div class="flash err"><?= e($err) ?></div><?php endforeach; ?>

  <?php if (is_array($inbounds)): ?>
    <?php $chosen = array_filter(array_map('intval', preg_split('/[\s,]+/', (string) $cfg['inbound_ids']))); ?>
    <div class="flash ok">✓ Website is connected to your panel. Inbounds on the panel:
      <?php foreach ($inbounds as $ib): $id = (int) ($ib['id'] ?? 0); ?>
        <div>ID <b><?= $id ?></b> — <?= e(($ib['remark'] ?? '') . ' · ' . ($ib['protocol'] ?? '') . ' · port ' . ($ib['port'] ?? '')) ?><?= empty($ib['enable']) ? ' (disabled)' : '' ?><?= in_array($id, $chosen, true) ? ' — <b>new customers are added here ✓</b>' : '' ?></div>
      <?php endforeach; ?>
      <?php if (!$chosen): ?><div style="margin-top:6px">⚠ Enter an inbound ID below and save, so customers can be created.</div><?php endif; ?>
    </div>
  <?php elseif (is_string($inbounds)): ?>
    <div class="flash err">Couldn't reach the panel: <?= e($inbounds) ?></div>
  <?php endif; ?>

  <?php if ($firstRun): ?>
  <form class="form card" method="post" enctype="multipart/form-data" style="margin-bottom:22px">
    <h3 style="margin:0">Moving or rebuilding? Restore from a backup</h3>
    <p class="muted" style="margin:6px 0 0">Upload a Veilo backup ZIP to bring back all customers, orders and settings in one go. Otherwise fill in the form below.</p>
    <?= csrf_field() ?><input type="hidden" name="action" value="restore">
    <?php field('setup_key', 'Setup key', '', 'password'); ?>
    <label>Backup ZIP</label><input type="file" name="backup" accept=".zip" required>
    <button class="btn" type="submit">Restore from backup</button>
  </form>
  <?php endif; ?>

  <form class="form" method="post" autocomplete="off">
    <?= csrf_field() ?>
    <?php if ($firstRun): ?>
      <?php field('setup_key', 'Setup key', '', 'password', 'The one-time key you were given. Not needed after this first save.'); ?>
    <?php endif; ?>

    <h3 style="margin:26px 0 0">Shop</h3>
    <?php field('site_name', 'Shop name', $cfg['site_name']); ?>
    <?php field('base_url', 'Website address', $cfg['base_url'], 'url', 'e.g. https://veilonow.io'); ?>
    <?php field('first_topup_bonus', 'First wallet top-up bonus (%)', (string) ($cfg['first_topup_bonus'] ?? 25), 'text', 'Extra credit added to a customer\'s first wallet top-up, e.g. 25 turns €40 into €50. 0 turns it off.'); ?>
    <?php field('telegram_url', 'Telegram channel', $cfg['telegram_url'], 'text', 'Shown in the footer, on the homepage, in emails and by the chat assistant. Clear it to hide.'); ?>
    <?php field('support_contact', 'Support contact (email or link)', $cfg['support_contact'], 'text', 'Shown in the footer, e.g. support@veilonow.io or https://t.me/yourchannel'); ?>

    <h3 id="email" style="margin:26px 0 0">Email</h3>
    <?php field('mail_from', 'Send emails from (mailbox)', $cfg['mail_from'], 'email', 'A mailbox you created in Hostinger, e.g. admin@veilonow.io. Customers get welcome, trial, payment and password-reset emails from it; you get one for every sale.'); ?>
    <?php field('smtp_pass', 'Mailbox password', '', 'password', $cfg['smtp_pass'] ? 'Saved. Leave blank to keep it.' : 'The password of that mailbox. Without it, emails often land in spam or are not delivered at all.'); ?>
    <?php field('smtp_host', 'Mail server (optional)', $cfg['smtp_host'], 'text', 'Leave blank for Hostinger (smtp.hostinger.com:465).'); ?>

    <h3 style="margin:26px 0 0">Veilo panel</h3>
    <?php field('panel_url', 'Panel address', $cfg['panel_url'], 'url', 'Full address you open the panel with, including the port and secret path, e.g. https://vpn.example.com:5984/XBNJ8a6q92oKM4feOW'); ?>
    <?php field('panel_token', 'Panel API token', '', 'password', $cfg['panel_token'] ? 'Saved. Leave blank to keep it.' : 'Panel → Settings → Security → API Token.'); ?>
    <?php field('inbound_ids', 'Inbound ID(s) for customers', $cfg['inbound_ids'], 'text', 'Save once, then pick from the list shown above. Several IDs: 1,3'); ?>
    <?php field('sub_base', 'Subscription address', $cfg['sub_base'], 'url', 'Your panel\'s Reverse Proxy URI, e.g. https://vpn.example.com:2096/0zmjkh2whtkrws8a/'); ?>
    <?php field('socks_inbound_id', 'SOCKS5 inbound ID (optional)', (string) ($cfg['socks_inbound_id'] ?? ''), 'text', 'A "mixed" inbound on the panel. When set, customers can turn on a SOCKS5 login for their own tools on their account page. Leave blank to hide it.'); ?>
    <?php field('socks_host', 'SOCKS5 address shown to customers', (string) ($cfg['socks_host'] ?? ''), 'text', 'Leave blank to use the panel\'s host name, e.g. vpn.veilonow.io.'); ?>
    <?php field('wg_inbound_id', 'WireGuard inbound ID (optional)', (string) ($cfg['wg_inbound_id'] ?? ''), 'text', 'A "wireguard" inbound on the panel. When set, customers can turn on WireGuard for the official WireGuard app on their account page. Leave blank to hide it.'); ?>
    <?php field('flow', 'Flow', $cfg['flow'], 'text', 'xtls-rprx-vision for VLESS + Reality. Leave blank for other protocols.'); ?>
    <?php field('limit_ip', 'Max devices (IPs) per customer, 0 = no limit', (string) $cfg['limit_ip'], 'text', 'Only enforced when Fail2ban/IP Limit is enabled on the server.'); ?>

    <h3 style="margin:26px 0 0">NOWPayments (crypto)</h3>
    <?php field('np_api_key', 'API key', '', 'password', $cfg['np_api_key'] ? 'Saved. Leave blank to keep it.' : 'NOWPayments dashboard → Settings → Payments → API keys.'); ?>
    <?php field('np_ipn_secret', 'IPN secret key', '', 'password', ($cfg['np_ipn_secret'] ? 'Saved. Leave blank to keep it. ' : '') . 'NOWPayments → Settings → Payments → Instant payment notifications. Callback URL: <b>' . e(site_url('/ipn.php')) . '</b>'); ?>
    <label class="check"><input type="checkbox" name="np_sandbox" value="1" <?= $cfg['np_sandbox'] ? 'checked' : '' ?>> Sandbox mode (test payments, no real money)</label>

    <h3 id="ai" style="margin:26px 0 0">AI chat assistant</h3>
    <label class="check"><input type="checkbox" name="ai_enabled" value="1" <?= $cfg['ai_enabled'] ? 'checked' : '' ?>> Show the chat assistant on the website</label>
    <?php field('ai_key', 'AI API key', '', 'password', $cfg['ai_key'] ? 'Saved. Leave blank to keep it.' : 'Free: create an account at <a href="https://console.groq.com/keys" target="_blank" rel="noopener">console.groq.com/keys</a> (no card needed) and paste the key here.'); ?>
    <?php field('ai_bot_name', 'Assistant name', $cfg['ai_bot_name'], 'text', 'Shown at the top of the chat, e.g. "Veilo assistant".'); ?>
    <?php field('ai_greet_delay', 'Greet visitors after this many seconds (0 = never)', (string) $cfg['ai_greet_delay'], 'text', 'The assistant says hello by itself once per visit. Costs no AI quota until the visitor writes back.'); ?>
    <label for="ai_greet_mode">How it greets</label>
    <select id="ai_greet_mode" name="ai_greet_mode">
      <option value="bubble"<?= $cfg['ai_greet_mode'] !== 'open' ? ' selected' : '' ?>>Small message bubble next to the chat button (recommended)</option>
      <option value="open"<?= $cfg['ai_greet_mode'] === 'open' ? ' selected' : '' ?>>Open the whole chat on computers (phones still get the bubble)</option>
    </select>
    <?php field('ai_greet', 'Greeting text (optional)', $cfg['ai_greet'], 'text', 'Leave blank for automatic greetings that match the page (home, downloads, sign-up, account).'); ?>
    <?php field('ai_welcome', 'First message', $cfg['ai_welcome'], 'text', 'What the assistant says when the chat opens. Leave blank for the default.'); ?>
    <label for="ai_extra">Extra things the assistant should know (optional)</label>
    <textarea id="ai_extra" name="ai_extra" rows="3" placeholder="e.g. We reply to support emails within a few hours."><?= e($cfg['ai_extra']) ?></textarea>
    <div class="hint">Packages, prices, locations and trial details are given to it automatically from your settings, so you don't need to type them here.</div>
    <?php field('ai_daily_cap', 'Max visitor messages per day', (string) $cfg['ai_daily_cap'], 'text', 'After this many, the chat points visitors to the free trial and support instead. Protects the free quota.'); ?>
    <?php field('ai_models', 'Models, tried in order (advanced)', $cfg['ai_models'], 'text', 'Leave blank for Groq\'s free models: openai/gpt-oss-120b, qwen/qwen3.8-27b, openai/gpt-oss-20b.'); ?>
    <?php field('ai_base', 'API address (advanced)', $cfg['ai_base'], 'text', 'Leave blank for Groq. Any OpenAI-compatible API works.'); ?>
    <?php $chatErr = last_chat_error(); if ($chatErr !== ''): ?><div class="flash err" style="margin-top:12px">Last AI error: <?= e($chatErr) ?></div><?php endif; ?>

    <h3 style="margin:26px 0 0">Admin login</h3>
    <?php field('admin_email', 'Admin email', $cfg['admin_email'], 'email'); ?>
    <?php field('admin_password', 'Admin password', '', 'password', $cfg['admin_pass_hash'] ? 'Leave blank to keep the current password.' : 'At least 10 characters.'); ?>

    <button class="btn" type="submit">Save settings</button>
  </form>
  <?php if (!$firstRun): ?>
    <?php $mailErr = last_mail_error(); if ($mailErr !== ''): ?><div class="flash err" style="margin-top:18px">Last email failed: <?= e($mailErr) ?></div><?php endif; ?>
    <form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="test_mail">
      <button class="btn ghost" type="submit">Send test email to <?= e((string) cfg('admin_email')) ?></button></form>
  <?php endif; ?>
</div>
<?php page_foot();
