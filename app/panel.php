<?php
declare(strict_types=1);

/** Minimal client for the Veilo panel REST API (Bearer token from Settings → Security). */
final class Panel
{
    public function __construct(private string $baseUrl, private string $token)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public static function fromConfig(): self
    {
        $url = (string) cfg('panel_url', '');
        $token = (string) cfg('panel_token', '');
        if ($url === '' || $token === '') {
            throw new RuntimeException('Panel connection is not configured.');
        }
        return new self($url, $token);
    }

    /** @return mixed the "obj" field of a successful response */
    public function call(string $method, string $path, ?array $body = null, bool $form = false)
    {
        $ch = curl_init($this->baseUrl . $path);
        $headers = ['Authorization: Bearer ' . $this->token, 'Accept: application/json'];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
        ];
        if ($body !== null && $form) {
            $opts[CURLOPT_POSTFIELDS] = http_build_query($body);
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        } elseif ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES);
            $headers[] = 'Content-Type: application/json';
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException("Panel unreachable: $err");
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            throw new RuntimeException("Panel returned HTTP $code with an unexpected body.");
        }
        if (empty($json['success'])) {
            throw new RuntimeException('Panel error: ' . ($json['msg'] ?? "HTTP $code"));
        }
        return $json['obj'] ?? null;
    }

    /** @return array{xraySetting: string, outboundTestUrl: string} */
    public function xrayTemplate(): array
    {
        // The panel answers with obj as a JSON string whose xraySetting is a raw JSON object;
        // decode to objects (not arrays) so empty sections like "log": {} survive the round trip.
        $obj = $this->call('POST', '/panel/api/xray/', []);
        $data = is_string($obj) ? json_decode($obj) : json_decode((string) json_encode($obj));
        if (!$data instanceof stdClass || !isset($data->xraySetting)) {
            throw new RuntimeException('The panel did not return its Xray config.');
        }
        $setting = $data->xraySetting;
        return [
            'xraySetting' => is_string($setting) ? $setting : (string) json_encode($setting, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'outboundTestUrl' => (string) ($data->outboundTestUrl ?? ''),
        ];
    }

    public function saveXrayTemplate(string $json, string $testUrl): void
    {
        $fields = ['xraySetting' => $json];
        if ($testUrl !== '') {
            $fields['outboundTestUrl'] = $testUrl;
        }
        $this->call('POST', '/panel/api/xray/update', $fields, true);
    }

    /** Probes an outbound through the panel; returns the panel's result object. */
    public function testOutbound(array $outbound)
    {
        return $this->call('POST', '/panel/api/xray/testOutbound', ['outbound' => json_encode($outbound, JSON_UNESCAPED_SLASHES)], true);
    }

    /** The panel's whole database as the panel exports it: [bytes, file name for the backup]. */
    public function downloadDb(): array
    {
        $ch = curl_init($this->baseUrl . '/panel/api/server/getDb');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->token],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 120,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false || $raw === '') {
            throw new RuntimeException('Panel unreachable: ' . ($err ?: 'empty reply'));
        }
        if (str_starts_with($raw, "SQLite format 3\0")) {
            return [$raw, 'veilo.db'];
        }
        if (str_starts_with($raw, 'PGDMP')) {
            return [$raw, 'veilo.dump'];
        }
        $json = json_decode($raw, true);
        throw new RuntimeException('The panel did not send its database (HTTP ' . $code . ')' . (is_array($json) && !empty($json['msg']) ? ': ' . $json['msg'] : '.'));
    }

    public function inbounds(): array
    {
        return (array) $this->call('GET', '/panel/api/inbounds/list');
    }

    public function addClient(array $client, array $inboundIds): void
    {
        $this->call('POST', '/panel/api/clients/add', ['client' => $client, 'inboundIds' => $inboundIds]);
    }

    public function updateClient(string $email, array $fields): void
    {
        $this->call('POST', '/panel/api/clients/update/' . rawurlencode($email), $fields + ['email' => $email]);
    }

    /** @param int[] $inboundIds */
    public function attachClient(string $email, array $inboundIds): void
    {
        $this->call('POST', '/panel/api/clients/' . rawurlencode($email) . '/attach', ['inboundIds' => array_values($inboundIds)]);
    }

    /** @return string[] share links of every inbound the client is attached to */
    public function clientLinks(string $email): array
    {
        return array_map('strval', (array) $this->call('GET', '/panel/api/clients/links/' . rawurlencode($email)));
    }

    /** @param int[] $inboundIds */
    public function detachClient(string $email, array $inboundIds): void
    {
        $this->call('POST', '/panel/api/clients/' . rawurlencode($email) . '/detach', ['inboundIds' => array_values($inboundIds)]);
    }

    public function deleteClient(string $email): void
    {
        $this->call('POST', '/panel/api/clients/del/' . rawurlencode($email));
    }

    public function resetTraffic(string $email): void
    {
        $this->call('POST', '/panel/api/clients/resetTraffic/' . rawurlencode($email));
    }

    /** @return array{client: array, usedTraffic: int}|null */
    public function clientBySubId(string $subId): ?array
    {
        try {
            $rows = $this->call('GET', '/panel/api/clients/get/subId/' . rawurlencode($subId));
        } catch (RuntimeException $e) {
            return null;
        }
        if (!is_array($rows) || !$rows) {
            return null;
        }
        $row = $rows[0];
        return ['client' => $row['client'] ?? [], 'usedTraffic' => (int) ($row['usedTraffic'] ?? 0)];
    }
}
