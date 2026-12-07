<?php
// Chat widget backend (assets/chat.js). Same-site requests only; rate-limited per network.
require __DIR__ . '/app/bootstrap.php';
header('Content-Type: application/json');
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url(site_url('/'), PHP_URL_HOST))) {
    http_response_code(403);
    exit('{}');
}
if (!chat_enabled()) {
    http_response_code(404);
    exit('{}');
}
$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) {
    http_response_code(400);
    exit('{}');
}
if (!rate_ok('chat', 30, 3600) || !rate_ok('chatday', 120, 86400)) {
    echo json_encode(['t' => (string) ($in['t'] ?? ''), 'reply' => 'You’ve sent a lot of messages. Please wait a little, or contact support at ' . ((string) cfg('support_contact', '') ?: 'the link below') . '.']);
    exit;
}
try {
    echo json_encode(chat_handle((string) ($in['t'] ?? ''), (string) ($in['m'] ?? ''), (string) ($in['p'] ?? '')), JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    chat_record_error($e->getMessage());
    echo json_encode(['t' => (string) ($in['t'] ?? ''), 'reply' => chat_fallback_reply()], JSON_UNESCAPED_UNICODE);
}
