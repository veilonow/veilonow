<?php
declare(strict_types=1);

/** NOWPayments crypto invoices and signed IPN callbacks. */
final class NowPayments
{
    public static function apiBase(): string
    {
        if (cfg('np_api_base')) {
            return rtrim((string) cfg('np_api_base'), '/');
        }
        return cfg('np_sandbox') ? 'https://api-sandbox.nowpayments.io/v1' : 'https://api.nowpayments.io/v1';
    }

    /** Creates a hosted invoice and returns [invoice_id, invoice_url]. */
    public static function createInvoice(int $orderId, float $amount, string $currency, string $description): array
    {
        $key = (string) cfg('np_api_key', '');
        if ($key === '') {
            throw new RuntimeException('Payments are not configured yet.');
        }
        $payload = [
            'price_amount' => $amount,
            'price_currency' => strtolower($currency),
            'order_id' => (string) $orderId,
            'order_description' => $description,
            'ipn_callback_url' => site_url('/ipn.php'),
            'success_url' => site_url('/account.php?paid=' . $orderId),
            'cancel_url' => site_url('/account.php?cancelled=' . $orderId),
        ];
        $ch = curl_init(self::apiBase() . '/invoice');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => ['x-api-key: ' . $key, 'Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        if (!is_array($json) || empty($json['invoice_url']) || empty($json['id'])) {
            throw new RuntimeException('Payment provider error (HTTP ' . $code . '): ' . ($json['message'] ?? 'no invoice returned'));
        }
        return [(string) $json['id'], (string) $json['invoice_url']];
    }

    /** Looks up a payment by its NOWPayments payment ID (server-side, so it cannot be forged). */
    public static function getPayment(string $paymentId): array
    {
        $key = (string) cfg('np_api_key', '');
        if ($key === '' || !preg_match('/^\d{1,20}$/', $paymentId)) {
            throw new RuntimeException('That is not a valid NOWPayments payment ID.');
        }
        $ch = curl_init(self::apiBase() . '/payment/' . $paymentId);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['x-api-key: ' . $key],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        if ($code !== 200 || !is_array($json) || !isset($json['payment_status'])) {
            throw new RuntimeException('NOWPayments did not return that payment (HTTP ' . $code . '): ' . (is_array($json) ? ($json['message'] ?? '') : ''));
        }
        return $json;
    }

    /**
     * NOWPayments signs JSON.stringify() of the key-sorted body. PHP's own json_encode writes
     * small numbers differently (2.7e-6 instead of 0.0000027), so rebuild the body the JS way.
     */
    public static function jsJson($v): string
    {
        if ($v instanceof stdClass) {
            $props = get_object_vars($v);
            ksort($props, SORT_STRING);
            $out = [];
            foreach ($props as $k => $item) {
                $out[] = self::jsString((string) $k) . ':' . self::jsJson($item);
            }
            return '{' . implode(',', $out) . '}';
        }
        if (is_array($v)) {
            return '[' . implode(',', array_map([self::class, 'jsJson'], $v)) . ']';
        }
        if (is_string($v)) {
            return self::jsString($v);
        }
        if (is_float($v)) {
            return self::jsNumber($v);
        }
        return json_encode($v);
    }

    private static function jsString(string $s): string
    {
        return (string) json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);
    }

    /** ECMAScript Number.prototype.toString for a finite float. */
    public static function jsNumber(float $f): string
    {
        if ($f == 0.0) {
            return '0';
        }
        $s = (string) json_encode($f);
        $sign = '';
        if ($s[0] === '-') {
            $sign = '-';
            $s = substr($s, 1);
        }
        $exp = 0;
        if (preg_match('/^([0-9.]+)[eE]([+-]?\d+)$/', $s, $m)) {
            $s = $m[1];
            $exp = (int) $m[2];
        }
        [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
        $digits = $int . $frac;
        $n = strlen($int) + $exp;
        $trimmed = ltrim($digits, '0');
        $n -= strlen($digits) - strlen($trimmed);
        $digits = rtrim($trimmed, '0');
        $k = strlen($digits);
        if ($k <= $n && $n <= 21) {
            return $sign . $digits . str_repeat('0', $n - $k);
        }
        if (0 < $n && $n <= 21) {
            return $sign . substr($digits, 0, $n) . '.' . substr($digits, $n);
        }
        if (-6 < $n && $n <= 0) {
            return $sign . '0.' . str_repeat('0', -$n) . $digits;
        }
        $e = $n - 1;
        $mant = $k === 1 ? $digits : $digits[0] . '.' . substr($digits, 1);
        return $sign . $mant . 'e' . ($e < 0 ? '-' : '+') . abs($e);
    }

    /** Returns the decoded IPN body if the HMAC-SHA512 signature matches, otherwise null. */
    public static function verifyIpn(string $rawBody, string $signature): ?array
    {
        $secret = (string) cfg('np_ipn_secret', '');
        $obj = json_decode($rawBody);
        $data = json_decode($rawBody, true);
        if ($secret === '' || !$obj instanceof stdClass || !is_array($data) || $signature === '') {
            return null;
        }
        $expected = hash_hmac('sha512', self::jsJson($obj), $secret);
        return hash_equals($expected, strtolower(trim($signature))) ? $data : null;
    }
}
