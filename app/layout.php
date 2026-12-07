<?php
declare(strict_types=1);

function page_head(string $title, string $description = ''): void
{
    $user = current_user();
    $site = cfg('site_name', 'Veilo');
    $desc = $description ?: 'Fast, private VPN that works where others get blocked. Instant setup, pay with crypto.';
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title === $site ? $site . ' — Fast, private VPN' : $title . ' · ' . $site) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32.png">
<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
<link rel="stylesheet" href="/assets/app.css?v=3">
</head>
<body>
<div class="wrap">
  <header class="top">
    <a class="brand" href="/"><img src="/assets/logo.svg" alt=""><?= e($site) ?></a>
    <nav>
      <a href="/#pricing">Pricing</a>
      <a href="/#faq">FAQ</a>
      <?php if ($user): ?>
        <a class="btn small" href="/account.php">My account</a>
      <?php else: ?>
        <a href="/login.php">Log in</a>
        <a class="btn small" href="/signup.php">Sign up</a>
      <?php endif; ?>
    </nav>
  </header>
  <?php foreach (take_flashes() as [$type, $msg]): ?>
    <div class="flash <?= e($type) ?>"><?= e($msg) ?></div>
  <?php endforeach; ?>
<?php
}

function page_foot(): void
{
    $site = cfg('site_name', 'Veilo');
    $support = cfg('support_contact', '');
    ?>
  <footer>
    <span>© <?= date('Y') ?> <?= e($site) ?></span>
    <span class="links">
      <?php if ($support): ?><a href="<?= e(str_contains($support, '@') && !str_starts_with($support, 'http') ? 'mailto:' . $support : $support) ?>">Support</a><?php endif; ?>
      <a href="/terms.php">Terms</a>
      <a href="/privacy.php">Privacy</a>
    </span>
  </footer>
</div>
</body>
</html>
<?php
}

function plan_card(string $id, array $p, bool $loggedIn): void
{
    ?>
    <div class="plan<?= !empty($p['popular']) ? ' popular' : '' ?>">
      <?php if (!empty($p['popular'])): ?><span class="tag">Most popular</span><?php endif; ?>
      <h3><?= e($p['name']) ?></h3>
      <div class="price"><?= e(money((float) $p['price'], plan_currency())) ?></div>
      <p class="note"><?= e($p['note']) ?></p>
      <form method="post" action="/buy.php">
        <?= csrf_field() ?>
        <input type="hidden" name="plan" value="<?= e($id) ?>">
        <button class="btn<?= !empty($p['popular']) ? '' : ' ghost' ?>" type="submit"><?= $loggedIn ? 'Buy now' : 'Get started' ?></button>
      </form>
    </div>
<?php
}
