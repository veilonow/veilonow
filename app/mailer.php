<?php
declare(strict_types=1);

// Outgoing email. With a mailbox password saved in Settings, mail goes out through that mailbox
// over SMTP (signed with the domain's DKIM, so it reaches inboxes); otherwise PHP mail() is used.

/** Sends a text + HTML email. Never throws: failures are logged and shown on the Settings page. */
function send_mail(string $to, string $subject, string $text, ?string $html = null): bool
{
    try {
        $from = mail_from_address();
        $boundary = 'b' . bin2hex(random_bytes(12));
        $headers = [
            'Date' => date('r'),
            'From' => mail_header_name((string) cfg('site_name', 'Veilo')) . " <$from>",
            'To' => $to,
            'Subject' => mail_header_name($subject),
            'Message-ID' => '<' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>',
            'MIME-Version' => '1.0',
        ];
        $support = (string) cfg('support_contact', '');
        if (filter_var($support, FILTER_VALIDATE_EMAIL) && strcasecmp($support, $from) !== 0) {
            $headers['Reply-To'] = $support;
        }
        if ($html === null) {
            $headers['Content-Type'] = 'text/plain; charset=UTF-8';
            $headers['Content-Transfer-Encoding'] = 'base64';
            $body = chunk_split(base64_encode($text));
        } else {
            $headers['Content-Type'] = 'multipart/alternative; boundary="' . $boundary . '"';
            $body = '';
            foreach (['text/plain' => $text, 'text/html' => $html] as $type => $part) {
                $body .= "--$boundary\r\nContent-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                    . chunk_split(base64_encode($part));
            }
            $body .= "--$boundary--\r\n";
        }

        if ((string) cfg('smtp_pass', '') !== '') {
            smtp_send($from, $to, $headers, $body);
        } else {
            $extra = $headers;
            unset($extra['To'], $extra['Subject']);
            $lines = [];
            foreach ($extra as $k => $v) {
                $lines[] = "$k: $v";
            }
            if (!@mail($to, $headers['Subject'], $body, implode("\r\n", $lines), '-f' . $from)) {
                throw new RuntimeException('PHP mail() refused the message. Save the mailbox password in Settings to send through SMTP.');
            }
        }
        @unlink(DATA_DIR . '/mail-error.txt');
        return true;
    } catch (Throwable $e) {
        @file_put_contents(DATA_DIR . '/mail-error.txt', date('j M Y H:i') . ' — to ' . $to . ': ' . $e->getMessage());
        error_log('Veilo shop: email to ' . $to . ' failed: ' . $e->getMessage());
        return false;
    }
}

function last_mail_error(): string
{
    return is_file(DATA_DIR . '/mail-error.txt') ? (string) file_get_contents(DATA_DIR . '/mail-error.txt') : '';
}

function mail_from_address(): string
{
    $from = trim((string) cfg('mail_from', ''));
    return filter_var($from, FILTER_VALIDATE_EMAIL) ? $from : 'no-reply@' . (parse_url(site_url(), PHP_URL_HOST) ?: 'localhost');
}

function mail_header_name(string $s): string
{
    return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

/** Minimal SMTP client: implicit TLS on 465 (Hostinger), plain + STARTTLS on other ports. */
function smtp_send(string $from, string $to, array $headers, string $body): void
{
    $server = trim((string) cfg('smtp_host', '')) ?: 'smtp.hostinger.com';
    [$host, $port] = array_pad(explode(':', $server, 2), 2, '465');
    $port = (int) $port;
    $errno = 0;
    $errstr = '';
    $sock = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15);
    if (!$sock) {
        throw new RuntimeException("Cannot reach the mail server $host:$port ($errstr).");
    }
    stream_set_timeout($sock, 20);
    $expect = static function (int $code) use ($sock): string {
        $reply = '';
        while (($line = fgets($sock, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        if ((int) substr($reply, 0, 3) !== $code) {
            throw new RuntimeException('Mail server said: ' . trim($reply ?: 'nothing (connection closed)'));
        }
        return $reply;
    };
    $say = static function (string $cmd, int $code) use ($sock, $expect): string {
        fwrite($sock, $cmd . "\r\n");
        return $expect($code);
    };
    try {
        $expect(220);
        $helo = parse_url(site_url(), PHP_URL_HOST) ?: 'localhost';
        $ehlo = $say("EHLO $helo", 250);
        if ($port !== 465 && stripos($ehlo, 'STARTTLS') !== false) {
            $say('STARTTLS', 220);
            if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Could not start TLS with the mail server.');
            }
            $say("EHLO $helo", 250);
        }
        $user = trim((string) cfg('smtp_user', '')) ?: $from;
        $say('AUTH LOGIN', 334);
        $say(base64_encode($user), 334);
        try {
            $say(base64_encode((string) cfg('smtp_pass', '')), 235);
        } catch (RuntimeException $e) {
            throw new RuntimeException('The mailbox password was refused for ' . $user . '. ' . $e->getMessage());
        }
        $say("MAIL FROM:<$from>", 250);
        $say("RCPT TO:<$to>", 250);
        $say('DATA', 354);
        $lines = [];
        foreach ($headers as $k => $v) {
            $lines[] = "$k: $v";
        }
        $data = implode("\r\n", $lines) . "\r\n\r\n" . $body;
        $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $data));
        fwrite($sock, $data . "\r\n.\r\n");
        $expect(250);
        $say('QUIT', 221);
    } finally {
        fclose($sock);
    }
}

/** Builds [text, html] for a branded email. $rows are label => value lines; $button is [label, url]. */
function email_content(string $heading, array $paragraphs, array $rows = [], ?array $button = null): array
{
    $site = (string) cfg('site_name', 'Veilo');
    $text = $heading . "\n\n" . implode("\n\n", $paragraphs);
    $html = '';
    foreach ($paragraphs as $p) {
        $html .= '<p style="margin:0 0 14px;line-height:1.55">' . nl2br(e($p)) . '</p>';
    }
    if ($rows) {
        $text .= "\n";
        $html .= '<table style="width:100%;border-collapse:collapse;margin:6px 0 18px;font-size:14px">';
        foreach ($rows as $k => $v) {
            $text .= "\n$k: $v";
            $html .= '<tr><td style="padding:8px 0;color:#8a8aa3;border-bottom:1px solid #26263a">' . e($k) . '</td>'
                . '<td style="padding:8px 0;text-align:right;border-bottom:1px solid #26263a"><b>' . e($v) . '</b></td></tr>';
        }
        $html .= '</table>';
    }
    if ($button) {
        $text .= "\n\n{$button[0]}: {$button[1]}";
        $html .= '<p style="margin:22px 0"><a href="' . e($button[1]) . '" style="background:#7c6cff;color:#fff;text-decoration:none;'
            . 'padding:12px 22px;border-radius:10px;font-weight:600;display:inline-block">' . e($button[0]) . '</a></p>';
    }
    $support = (string) cfg('support_contact', '');
    $foot = $support !== '' ? 'Questions? Contact us: ' . $support : 'Questions? Just reply to this email.';
    if (telegram_url() !== '') {
        $foot .= ' · News on Telegram: ' . preg_replace('#^https?://#', '', telegram_url());
    }
    $text .= "\n\n— $site\n$foot\n" . site_url('/');
    $html = '<!doctype html><html><body style="margin:0;background:#0d0e17;padding:28px 12px;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#e8e8f2">'
        . '<div style="max-width:520px;margin:0 auto;background:#171827;border:1px solid #26263a;border-radius:16px;padding:28px">'
        . '<div style="font-size:20px;font-weight:700;margin-bottom:18px"><span style="color:#8b7bff">●</span> ' . e($site) . '</div>'
        . '<h1 style="font-size:20px;margin:0 0 14px">' . e($heading) . '</h1>' . $html . '</div>'
        . '<p style="max-width:520px;margin:14px auto 0;text-align:center;color:#8a8aa3;font-size:12px">' . e($foot)
        . ' · <a href="' . e(site_url('/')) . '" style="color:#8a8aa3">' . e(parse_url(site_url('/'), PHP_URL_HOST) ?: $site) . '</a></p>'
        . '</body></html>';
    return [$text, $html];
}

function mail_template(string $to, string $subject, string $heading, array $paragraphs, array $rows = [], ?array $button = null): bool
{
    [$text, $html] = email_content($heading, $paragraphs, $rows, $button);
    return send_mail($to, $subject, $text, $html);
}

// ---------- the emails the shop sends ----------

function email_welcome(string $to): void
{
    $site = (string) cfg('site_name', 'Veilo');
    mail_template($to, "Welcome to $site", "Your $site account is ready",
        ['Thanks for signing up. Pick a package or start your free trial, and you are ready in a minute: sign in to Veilo Browser with this email, or scan the QR code on your account page with Hiddify or v2rayNG to use the proxies in your own apps.'],
        ['Account' => $to], ['Open my account', site_url('/account.php')]);
}

/** $fields are the panel client fields apply_plan() set (expiryTime ms, totalGB bytes). */
function plan_rows(array $plan, array $fields): array
{
    $rows = ['Package' => $plan['name']];
    $rows['Data'] = (int) ($fields['totalGB'] ?? 0) > 0 ? human_bytes((int) $fields['totalGB']) . ' available' : 'Unlimited';
    if (!empty($fields['expiryTime'])) {
        $rows['Valid until'] = date('j M Y, H:i', intdiv((int) $fields['expiryTime'], 1000));
    }
    return $rows;
}

function email_plan_active(array $user, array $plan, array $fields, ?array $order = null): void
{
    $site = (string) cfg('site_name', 'Veilo');
    $rows = plan_rows($plan, $fields);
    if ($order) {
        $rows = ['Order' => '#' . $order['id'], 'Paid' => money((float) $order['amount'], $order['currency'])
            . ($order['pay_currency'] ? ' in ' . strtoupper((string) $order['pay_currency']) : '')] + $rows;
    }
    $paras = $order
        ? ['We received your payment and your VPN is active. If you already set up the app, just refresh your subscription in it; nothing else to do.']
        : ['Your free trial is active. Scan the QR code on your account page with Hiddify or v2rayNG, then tap connect.'];
    $sub = subscription_url($user);
    if ($sub) {
        $paras[] = "Your subscription link (keep it private):\n$sub";
    }
    mail_template((string) $user['email'], $order ? "Payment received — your $site VPN is active" : "Your $site free trial is active",
        $order ? 'Payment received, you are all set' : 'Your free trial has started', $paras, $rows, ['Open my account', site_url('/account.php')]);
}

function email_admin(string $subject, string $heading, array $rows): void
{
    $admin = (string) cfg('admin_email', '');
    if (filter_var($admin, FILTER_VALIDATE_EMAIL)) {
        mail_template($admin, $subject, $heading, [], $rows, ['Open admin', site_url('/admin.php')]);
    }
}
