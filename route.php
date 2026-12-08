<?php
// Customer switches their exit route; the panel applies it live.
require __DIR__ . '/app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/account.php#route');
}
require_csrf();
$user = require_user();
$routeId = (int) ($_POST['route'] ?? 0);

if (empty($user['client_email'])) {
    flash('Start a plan first, then pick your route.', 'err');
    redirect('/account.php#route');
}
if (!in_array($routeId, allowed_route_ids($user), true)) {
    flash('That route is not included in your plan.', 'err');
    redirect('/account.php#route');
}
if (route_suspended(route_rows()[$routeId] ?? [])) {
    flash('That location is out of order right now. Please pick another one.', 'err');
    redirect('/account.php#route');
}
if (!rate_ok('route', 30, 3600)) {
    flash('Too many route changes. Please wait a few minutes.', 'err');
    redirect('/account.php#route');
}

$previous = $user['route_id'];
db()->prepare('UPDATE users SET route_id = ? WHERE id = ?')->execute([$routeId, $user['id']]);
try {
    sync_routing();
    $name = route_rows()[$routeId]['name'] ?? 'the new route';
    flash('New connections use it right away. If a site still shows your old location, disconnect and reconnect your VPN app.', 'ok', '✓ Switched to ' . $name);
} catch (Throwable $e) {
    db()->prepare('UPDATE users SET route_id = ? WHERE id = ?')->execute([$previous, $user['id']]);
    record_routing_error($e);
    flash('We could not switch your route right now. Your current route still works; please try again shortly.', 'err');
}
redirect('/account.php#route');
