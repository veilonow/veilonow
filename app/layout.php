<?php
declare(strict_types=1);

function page_head(string $title, string $description = ''): void
{
    $user = current_user();
    $site = cfg('site_name', 'Veilo');
    $desc = $description ?: 'Veilo Browser, an antidetect browser with a separate fingerprint and proxy per profile, and Veilo Proxies, private VLESS connections for any app. Pay with crypto.';
    $fullTitle = $title === $site ? $site . ' — Antidetect browser and private proxies' : (str_starts_with($title, $site) ? $title : $title . ' · ' . $site);
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($fullTitle) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<meta property="og:site_name" content="<?= e($site) ?>">
<meta property="og:title" content="<?= e($fullTitle) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:type" content="website">
<meta property="og:image" content="<?= e(site_url('/assets/apple-touch-icon.png')) ?>">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32.png">
<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
<script>
(function () {
  var mq = matchMedia('(prefers-color-scheme: light)'), saved;
  try { saved = localStorage.getItem('theme'); } catch (e) {}
  document.documentElement.dataset.theme = saved || (mq.matches ? 'light' : 'dark');
  mq.addEventListener && mq.addEventListener('change', function (e) {
    var s; try { s = localStorage.getItem('theme'); } catch (x) {}
    if (!s) document.documentElement.dataset.theme = e.matches ? 'light' : 'dark';
  });
})();
function toggleTheme() {
  var t = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
  document.documentElement.dataset.theme = t;
  try { localStorage.setItem('theme', t); } catch (e) {}
}
</script>
<link rel="stylesheet" href="/assets/app.css?v=19d">
<script src="/assets/a.js?v=7" defer></script>
<?php if (chat_enabled() && !preg_match('#^/(admin|setup)#', (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))): ?>
<?php [$greet, $chips] = chat_greeting((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), (bool) $user); ?>
<script src="/assets/chat.js?v=3" defer data-greet-delay="<?= (int) cfg('ai_greet_delay', 12) ?>" data-greet-mode="<?= e((string) cfg('ai_greet_mode', 'bubble')) ?>" data-greet="<?= e($greet) ?>" data-greet-chips="<?= e(implode('|', $chips)) ?>" data-name="<?= e(chat_bot_name()) ?>" data-welcome="<?= e(trim((string) cfg('ai_welcome', '')) ?: 'Hi! 👋 Ask me anything about Veilo Browser or Veilo Proxies: plans, fingerprints, locations, setup or payment. You can also try them free.') ?>"></script>
<?php endif; ?>
</head>
<body<?= str_starts_with(basename((string) ($_SERVER["SCRIPT_NAME"] ?? "")), "admin") ? " class=\"admin\"" : "" ?>>
<div class="wrap">
  <header class="top">
    <a class="brand" href="/"><img src="/assets/logo.svg" alt=""><?= e($site) ?></a>
    <nav>
      <button class="theme-toggle" type="button" onclick="toggleTheme()" title="Light / dark" aria-label="Switch light or dark mode"></button>
      <a href="/browser.php">Browser</a>
      <a href="/proxies.php">Proxies</a>
      <a href="/#pricing">Pricing</a>
      <a href="/download.php">Download</a>
      <a href="/tools.php">Free tools</a>
      <a href="/#faq">FAQ</a>
      <?php if ($user): ?>
        <a class="btn small" href="/account.php">My account</a>
      <?php else: ?>
        <a href="/login.php">Log in</a>
        <a class="btn small" href="/signup.php">Sign up</a>
      <?php endif; ?>
    </nav>
  </header>
  <?php foreach (take_flashes() as $f): [$type, $msg] = $f; $title = $f[2] ?? ''; ?>
    <div class="flash <?= e($type) ?>"><?php if ($title !== ''): ?><b class="flash-title"><?= e($title) ?></b><?php endif; ?><?= e($msg) ?></div>
  <?php endforeach; ?>
<?php
}

/** The shop's Telegram channel, or '' when the admin cleared it in Settings. */
function telegram_url(): string
{
    // Read config() directly: cfg() turns a cleared field back into the default.
    $c = config();
    return trim((string) (array_key_exists('telegram_url', $c) ? $c['telegram_url'] : 'https://t.me/veilonow'));
}

function page_foot(): void
{
    $site = cfg('site_name', 'Veilo');
    $support = cfg('support_contact', '');
    ?>
  <footer>
    <span>© <?= date('Y') ?> <?= e($site) ?></span>
    <span class="links">
      <?php if (telegram_url() !== ''): ?><a href="<?= e(telegram_url()) ?>" target="_blank" rel="noopener">Telegram</a><?php endif; ?>
      <?php if ($support): ?><a href="<?= e(str_contains($support, '@') && !str_starts_with($support, 'http') ? 'mailto:' . $support : $support) ?>">Support</a><?php endif; ?>
      <a href="/about.php">About</a>
      <a href="/guides.php">Guides</a>
      <a href="/my-ip.php">What is my IP</a>
      <a href="/fingerprint-test.php">Fingerprint test</a>
      <a href="/terms.php">Terms</a>
      <a href="/privacy.php">Privacy</a>
    </span>
  </footer>
</div>
</body>
</html>
<?php
}

/**
 * A terminal-style code window with language tabs, Copy and Run. Run plays back $output
 * line by line; it is a demo of what the request returns, not a live call.
 * @param array<string,string> $tabs label => code
 * @param string[] $output
 */
function code_window(string $file, array $tabs, array $output, string $footer = ''): void
{
    $first = array_key_first($tabs);
    ?>
    <div class="codewin" data-codewin>
      <div class="cw-bar">
        <span class="cw-dots"><i></i><i></i><i></i></span>
        <span class="cw-file"><?= e($file) ?></span>
        <span class="cw-actions"><button type="button" class="cw-copy">Copy</button><button type="button" class="cw-run">▶ Run</button></span>
      </div>
      <div class="cw-tabs">
        <?php foreach ($tabs as $label => $code): ?><button type="button" class="<?= $label === $first ? 'on' : '' ?>" data-cw-tab="<?= e($label) ?>"><?= e($label) ?></button><?php endforeach; ?>
      </div>
      <?php foreach ($tabs as $label => $code): ?><pre class="cw-code" data-cw-pane="<?= e($label) ?>"<?= $label === $first ? '' : ' hidden' ?>><code><?= e($code) ?></code></pre><?php endforeach; ?>
      <div class="cw-out" hidden><div class="cw-out-head"><span>Output</span><span class="cw-status"></span></div><pre data-lines="<?= e(json_encode($output)) ?>"></pre></div>
      <?php if ($footer !== ''): ?><div class="cw-foot"><?= e($footer) ?></div><?php endif; ?>
    </div>
    <?php
}

/** The shiny Veilo Browser free-trial callout: 'pill' for heroes and cards, 'banner' for sections. */
function browser_trial_badge(string $style = 'pill'): void
{
    $t = browser_trial();
    $proxy = trial_plan()['enabled'] ? ' + Veilo proxies (' . trial_plan()['note'] . ')' : '';
    if ($style === 'banner') {
        ?>
        <div class="trial-shine banner">
          <div class="ts-text">
            <span class="ts-gift">🎁</span>
            <div><b>Try Veilo Browser free for <?= (int) $t['days'] ?> days</b>
              <span><?= (int) $t['profiles'] ?> profiles<?= e($proxy) ?> · no card · starts when you first sign in to the app</span></div>
          </div>
          <a class="btn" href="/browser.php#download">Download &amp; start free</a>
        </div>
        <?php
        return;
    }
    ?><a class="trial-shine pill" href="/browser.php#download">🎁 <b>FREE <?= (int) $t['days'] ?>-DAY TRIAL</b> · <?= (int) $t['profiles'] ?> profiles<?= e($proxy !== '' ? ' + proxies' : '') ?> · no card</a><?php
}

function plan_card(string $id, array $p, bool $loggedIn): void
{
    ?>
    <div class="plan<?= !empty($p['popular']) ? ' popular' : '' ?>">
      <?php if (!empty($p['popular'])): ?><span class="tag">Most popular</span><?php endif; ?>
      <h3><?= e($p['name']) ?></h3>
      <div class="price"><?= e(money((float) $p['price'], plan_currency())) ?></div>
      <p class="note"><?= e($p['note']) ?></p>
      <?php $rn = plan_route_names($p); if ($rn !== ''): ?><p class="routes-note"><?= e($rn) ?></p><?php endif; ?>
      <?php buy_buttons($id, (float) $p['price'], $loggedIn, !empty($p['popular']), $loggedIn ? 'Buy now' : 'Get started'); ?>
    </div>
<?php
}

function browser_plan_card(string $code, array $p, bool $loggedIn): void
{
    ?>
    <div class="plan<?= $p['popular'] ? ' popular' : '' ?>">
      <?php if ($p['popular']): ?><span class="tag">Most popular</span><?php endif; ?>
      <h3><?= e($p['short']) ?></h3>
      <div class="price"><?= e(money($p['price'], plan_currency())) ?><span class="per"> / <?= (int) $p['days'] ?> days</span></div>
      <p class="note"><?= e($p['note']) ?></p>
      <?php buy_buttons($code, (float) $p['price'], $loggedIn, (bool) $p['popular'], $loggedIn ? 'Buy now' : 'Get started'); ?>
    </div>
<?php
}

/** Short "which locations" line for a package card; empty when there is only one route anyway. */
function plan_route_names(array $p): string
{
    $routes = route_rows();
    if (count($routes) < 2) {
        return '';
    }
    $ids = $p['routes'] ?: array_keys($routes);
    $names = [];
    foreach ($ids as $id) {
        if (isset($routes[$id])) {
            $names[] = trim(($routes[$id]['badge'] ? $routes[$id]['badge'] . ' ' : '') . $routes[$id]['name']);
        }
    }
    if (!$p['routes'] || count($names) === count($routes)) {
        return 'All locations';
    }
    return implode(' · ', $names);
}

function admin_nav(string $active): void
{
    $links = ['/admin.php' => 'Orders & accounts', '/admin-analytics.php' => 'Analytics', '/admin-chats.php' => 'Chats', '/admin-routes.php' => 'Routes', '/admin-packages.php' => 'Packages', '/admin-browser.php' => 'Browser', '/admin-backups.php' => 'Backups', '/setup.php' => 'Settings'];
    echo '<div class="admin-nav">';
    foreach ($links as $href => $label) {
        echo '<a class="btn small ' . ($href === $active ? '' : 'ghost') . '" href="' . e($href) . '">' . e($label) . '</a>';
    }
    if (($panel = (string) cfg('panel_url', '')) !== '') {
        echo '<a class="btn small ghost" href="' . e($panel . '/') . '" target="_blank" rel="noopener noreferrer">VPN panel ↗</a>';
    }
    echo '<form method="post" action="/admin.php" style="margin:0">' . csrf_field()
        . '<input type="hidden" name="action" value="logout"><button class="btn small ghost" type="submit">Log out</button></form>';
    echo '</div>';
}
