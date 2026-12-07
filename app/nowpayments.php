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

    public static function sortRecursive(array $a): array
    {
        ksort($a);
        foreach ($a as $k => $v) {
            if (is_array($v)) {
                $a[$k] = self::sortRecursive($v);
            }
        }
        return $a;
    }

    /** NOWPayments signs the key-sorted JSON body with HMAC-SHA512 using the IPN secret. */
    public static function verifyIpn(string $rawBody, string $signature): ?array
    {
        $secret = (string) cfg('np_ipn_secret', '');
        $data = json_decode($rawBody, true);
        if ($secret === '' || !is_array($data) || $signature === '') {
            return null;
        }
        $sorted = json_encode(self::sortRecursive($data), JSON_UNESCAPED_SLASHES);
        $expected = hash_hmac('sha512', (string) $sorted, $secret);
        return hash_equals($expected, strtolower(trim($signature))) ? $data : null;
    }
}
