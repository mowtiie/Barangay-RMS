<?php
require_once __DIR__ . '/../config/db.php';

const PAYMONGO_API_BASE = 'https://api.paymongo.com/v1';

const PAYMONGO_MIN_AMOUNT_CENTAVOS = 10000;

function paymongo_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $env_file = dirname(__DIR__) . '/.env';
    $env = is_readable($env_file) ? parse_ini_file($env_file) : [];
    if ($env === false) {
        $env = [];
    }

    $cfg = [
        'secret_key'     => trim($env['PAYMONGO_SECRET_KEY'] ?? ''),
        'public_key'     => trim($env['PAYMONGO_PUBLIC_KEY'] ?? ''),
        'webhook_secret' => trim($env['PAYMONGO_WEBHOOK_SECRET'] ?? ''),
    ];
    return $cfg;
}

function paymongo_is_configured(): bool
{
    return paymongo_config()['secret_key'] !== '';
}

function paymongo_request(string $method, string $path, ?array $body = null): array
{
    $secret = paymongo_config()['secret_key'];
    if ($secret === '') {
        return ['ok' => false, 'status' => 0, 'body' => [], 'error' => 'PayMongo secret key is not configured (.env PAYMONGO_SECRET_KEY).'];
    }

    $ch = curl_init(PAYMONGO_API_BASE . $path);
    $headers = [
        'Authorization: Basic ' . base64_encode($secret . ':'),
        'Accept: application/json',
    ];

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);

    if ($method === 'POST' && $body !== null) {

        $json = json_encode($body);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        $headers[] = 'Content-Type: application/json';
    }

    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $raw = curl_exec($ch);
    $curl_errno = curl_errno($ch);
    $curl_error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curl_errno !== 0) {
        return ['ok' => false, 'status' => 0, 'body' => [], 'error' => 'Network error talking to PayMongo: ' . $curl_error];
    }

    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        $decoded = [];
    }

    if ($status < 200 || $status >= 300) {

        $detail = $decoded['errors'][0]['detail'] ?? ('HTTP ' . $status);
        return ['ok' => false, 'status' => $status, 'body' => $decoded, 'error' => $detail];
    }

    return ['ok' => true, 'status' => $status, 'body' => $decoded, 'error' => null];
}

function create_payment_link(float $amount, string $description, string $reference_number): array
{
    $centavos = (int) round($amount * 100);

    if ($centavos < PAYMONGO_MIN_AMOUNT_CENTAVOS) {
        return [
            'ok'           => false,
            'checkout_url' => null,
            'link_id'      => null,
            'error'        => sprintf(
                'Amount ₱%.2f is below PayMongo\'s ₱%.2f minimum for payment links.',
                $amount,
                PAYMONGO_MIN_AMOUNT_CENTAVOS / 100
            ),
        ];
    }

    $res = paymongo_request('POST', '/links', [
        'data' => [
            'attributes' => [
                'amount'      => $centavos,
                'description' => mb_substr($description, 0, 255),
                'remarks'     => mb_substr($reference_number, 0, 255),
            ],
        ],
    ]);

    if (!$res['ok']) {
        return ['ok' => false, 'checkout_url' => null, 'link_id' => null, 'error' => $res['error']];
    }

    $attr = $res['body']['data']['attributes'] ?? [];
    $link_id = $res['body']['data']['id'] ?? null;
    $checkout_url = $attr['checkout_url'] ?? null;

    if ($link_id === null || $checkout_url === null) {
        return ['ok' => false, 'checkout_url' => null, 'link_id' => null, 'error' => 'PayMongo did not return a checkout URL.'];
    }

    return ['ok' => true, 'checkout_url' => $checkout_url, 'link_id' => $link_id, 'error' => null];
}

function paymongo_get_link(string $link_id): ?array
{
    $res = paymongo_request('GET', '/links/' . rawurlencode($link_id));
    if (!$res['ok']) {
        error_log('paymongo_get_link failed for ' . $link_id . ': ' . $res['error']);
        return null;
    }
    return $res['body']['data'] ?? null;
}

function verify_webhook_signature(string $payload, string $signature_header, string $webhook_secret, int $tolerance = 300): bool
{
    if ($webhook_secret === '' || trim($signature_header) === '') {
        return false;
    }

    $parts = [];
    foreach (explode(',', $signature_header) as $piece) {
        $kv = explode('=', trim($piece), 2);
        if (count($kv) === 2) {
            $parts[trim($kv[0])] = trim($kv[1]);
        }
    }

    $timestamp = $parts['t'] ?? '';
    if ($timestamp === '' || !ctype_digit($timestamp)) {
        return false;
    }

    if ($tolerance > 0 && abs(time() - (int) $timestamp) > $tolerance) {
        error_log('PayMongo webhook rejected: signature timestamp outside tolerance.');
        return false;
    }

    $candidates = array_filter([$parts['te'] ?? null, $parts['li'] ?? null]);
    if (empty($candidates)) {
        return false;
    }

    $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $webhook_secret);

    foreach ($candidates as $provided) {
        if (is_string($provided) && hash_equals($expected, $provided)) {
            return true;
        }
    }

    return false;
}
