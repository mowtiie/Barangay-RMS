<?php
/**
 * =====================================================================
 * PAYMONGO HELPER (test mode) — includes/paymongo-helper.php
 * =====================================================================
 * Phase 10. Everything that talks to the PayMongo REST API lives here,
 * so the rest of the app never sees an API key or a curl handle.
 *
 * Two public jobs:
 *   1. create_payment_link()      — POST /v1/links, hand the resident a
 *                                   hosted checkout page for a document
 *                                   fee.
 *   2. verify_webhook_signature() — prove an incoming webhook really
 *                                   came from PayMongo before we act on
 *                                   it, so modules/webhooks/paymongo-webhook.php
 *                                   can't be spoofed into marking a
 *                                   request paid.
 *
 * MODE: test mode only for the capstone demo (docs/MODULE_SPEC.md
 * "Deployment notes"). The keys below come from .env — never hardcoded,
 * never committed (CLAUDE.md "Security & compliance"). Test keys look
 * like  sk_test_xxx / pk_test_xxx ; the webhook signing secret looks
 * like  whsk_xxx  and is shown once when you create the webhook in the
 * PayMongo dashboard (or via their API).
 *
 * NOT auto-loaded by includes/init.php — require_once this only on the
 * two files that need it (the resident document-request controller and
 * the webhook endpoint).
 * =====================================================================
 */

require_once __DIR__ . '/../config/db.php'; // not strictly needed, but keeps the include style consistent with sms-helper.php

const PAYMONGO_API_BASE = 'https://api.paymongo.com/v1';

/**
 * PayMongo's Links API minimum charge, in centavos (₱100.00). A fee
 * below this can't be collected through a payment link — the resident
 * controller checks this before even calling create_payment_link() and
 * falls back to manual "pay at the counter".
 */
const PAYMONGO_MIN_AMOUNT_CENTAVOS = 10000;

/**
 * Read the PayMongo settings out of .env once and cache them.
 * config/db.php already parsed .env into $env at include time, but that
 * variable isn't reliably in scope here (this file can be required from
 * a controller function), so we parse the same file again — cheap, and
 * it keeps this helper self-contained the way config/db.php is.
 *
 * @return array{secret_key: string, public_key: string, webhook_secret: string}
 */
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

/**
 * True when a secret key is present — the resident controller uses this
 * to decide whether the PayMongo path is even available (a fresh
 * clone / a teammate who hasn't filled in .env yet should degrade to
 * manual payment, not throw).
 */
function paymongo_is_configured(): bool
{
    return paymongo_config()['secret_key'] !== '';
}

/**
 * Low-level authenticated request to the PayMongo API.
 *
 * PayMongo uses HTTP Basic auth with the secret key as the username and
 * an empty password:  Authorization: Basic base64("sk_test_xxx:")
 *
 * @param string     $method  'GET' or 'POST'
 * @param string     $path    e.g. '/links' or '/links/link_abc123'
 * @param array|null $body    decoded body for POST (json-encoded here), or null
 * @return array{ok: bool, status: int, body: array, error: ?string}
 */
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
        // PayMongo wants a JSON body under a top-level "data" -> "attributes".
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
        // PayMongo returns errors as { "errors": [ { "detail": "..." } ] }
        $detail = $decoded['errors'][0]['detail'] ?? ('HTTP ' . $status);
        return ['ok' => false, 'status' => $status, 'body' => $decoded, 'error' => $detail];
    }

    return ['ok' => true, 'status' => $status, 'body' => $decoded, 'error' => null];
}

/**
 * Create a PayMongo hosted payment link for one document-request fee.
 *
 * @param float  $amount            fee in PESOS (e.g. 100.00) — converted
 *                                  to centavos for the API
 * @param string $description       shown on the checkout page, e.g.
 *                                  "Barangay Clearance — Barangay Balibago"
 * @param string $reference_number  our own reference (the request's
 *                                  ref_code) — stored in the link's
 *                                  "remarks" so it's visible in the
 *                                  PayMongo dashboard next to the payment
 *
 * @return array{ok: bool, checkout_url: ?string, link_id: ?string, error: ?string}
 *         On success, redirect the resident to checkout_url and store
 *         link_id on the document_request row (document_request.paymongo_link_id).
 */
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

    // POST /v1/links — creates the link and returns it with a
    // checkout_url the resident's browser can be sent straight to.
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

/**
 * Fetch a link by id — used by the webhook as a fallback to read the
 * real paid amount straight from PayMongo when the event payload
 * doesn't carry it. Returns the decoded "data" object or null.
 *
 * @return array|null
 */
function paymongo_get_link(string $link_id): ?array
{
    $res = paymongo_request('GET', '/links/' . rawurlencode($link_id));
    if (!$res['ok']) {
        error_log('paymongo_get_link failed for ' . $link_id . ': ' . $res['error']);
        return null;
    }
    return $res['body']['data'] ?? null;
}

/**
 * Verify a PayMongo webhook signature.
 *
 * PayMongo signs every webhook delivery. The signature travels in the
 * `Paymongo-Signature` header, which looks like:
 *
 *     t=1650623000,te=<hex sig>,li=<hex sig>
 *
 *   t  — the unix timestamp when PayMongo generated the signature
 *   te — HMAC-SHA256 signature for TEST-mode webhooks
 *   li — HMAC-SHA256 signature for LIVE-mode webhooks
 *
 * The signed message is  "<t>.<raw request body>"  and the key is the
 * webhook's signing secret (whsk_xxx). We recompute the HMAC and
 * compare it, in constant time, against whichever of te/li is present.
 * If neither matches, the request is not from PayMongo (or the body was
 * tampered with in transit) and must be rejected.
 *
 * @param string $payload           the RAW request body, exactly as
 *                                  received (php://input) — NOT a
 *                                  re-encoded array
 * @param string $signature_header  value of the Paymongo-Signature header
 * @param string $webhook_secret    the webhook signing secret from .env
 * @param int    $tolerance         max age of the signature in seconds
 *                                  (0 = don't check age). Guards against
 *                                  someone replaying an old captured
 *                                  webhook.
 * @return bool  true only if the signature is present, fresh, and valid
 */
function verify_webhook_signature(string $payload, string $signature_header, string $webhook_secret, int $tolerance = 300): bool
{
    if ($webhook_secret === '' || trim($signature_header) === '') {
        return false;
    }

    // Parse "t=...,te=...,li=..." into an associative array.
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

    // Candidate signatures we'll accept (test first, then live — a demo
    // uses test keys, but accepting either means flipping to live keys
    // later doesn't silently break verification).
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
