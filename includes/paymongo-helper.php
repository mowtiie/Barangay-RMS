<?php
/**
 * Everything that talks to the PayMongo REST API, so the rest of the app never sees a key or a curl
 * handle. create_checkout_session() makes a hosted checkout for a fee; verify_webhook_signature() proves a
 * webhook came from PayMongo before we act on it.
 * Test mode only for the capstone demo. Keys come from .env, never hardcoded or committed (CLAUDE.md);
 * test keys are sk_test_ / pk_test_, the webhook secret is whsk_.
 * Not auto-loaded: only the resident document-request controller and the webhook endpoint need it.
 */

require_once __DIR__ . '/money.php';
require_once __DIR__ . '/document-requests.php'; // PAYMENT_TYPE_* names
require_once __DIR__ . '/../config/db.php'; // not strictly needed, but keeps the include style consistent with sms-helper.php

const PAYMONGO_API_BASE = 'https://api.paymongo.com/v1';

/** Smallest amount collected through PayMongo (₱1.00, PayMongo's documented minimum; BDO alone needs ₱100, so it is not offered). */
const PAYMONGO_MIN_AMOUNT_CENTAVOS = 100;

/** Offered at checkout: GCash, Maya, GrabPay (all recorded as E-Wallet) and card. */
const PAYMONGO_METHODS = ['gcash', 'paymaya', 'grab_pay', 'card'];

/** A walk-in paid at the counter through PayMongo is limited to what staff chose: e-wallets, or online banking (BPI, UnionBank, Landbank). */
const PAYMONGO_EWALLET_METHODS = ['gcash', 'paymaya', 'grab_pay'];
const PAYMONGO_BANK_METHODS = ['dob', 'dob_ubp', 'brankas_landbank'];

/**
 * Read the PayMongo settings out of .env once and cache them.
 * config/db.php already parsed .env into $env at include time, but that
 * variable isn't reliably in scope here (this file can be required from
 * a controller function), so we parse the same file again, cheap, and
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
 * True when a secret key is present, the resident controller uses this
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
 * @param string     $method, 'GET' or 'POST'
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
 * Create a hosted Checkout Session for one fee. The methods are named here (not left to the dashboard), so
 * the resident always sees E-Wallets (GCash, Maya, GrabPay) and Credit/Debit Card. Plan:
 * docs/plans/PAYMONGO_CHECKOUT_PLAN.md.
 *
 * @return array{ok: bool, checkout_url: ?string, session_id: ?string, error: ?string}
 */
function create_checkout_session(int $centavos, string $description, string $reference_number, string $success_url, string $cancel_url, array $methods = PAYMONGO_METHODS): array
{
    $fail = static fn (string $why): array => ['ok' => false, 'checkout_url' => null, 'session_id' => null, 'error' => $why];

    if ($centavos < PAYMONGO_MIN_AMOUNT_CENTAVOS) {
        return $fail(sprintf('Amount %s is below the %s online-payment minimum.', peso($centavos / 100), peso(PAYMONGO_MIN_AMOUNT_CENTAVOS / 100)));
    }

    $res = paymongo_request('POST', '/checkout_sessions', [
        'data' => [
            'attributes' => [
                'line_items'           => [[
                    'name'     => mb_substr($description, 0, 255),
                    'amount'   => $centavos,
                    'currency' => 'PHP',
                    'quantity' => 1,
                ]],
                'payment_method_types' => $methods,
                'description'          => mb_substr($description, 0, 255),
                'reference_number'     => mb_substr($reference_number, 0, 255),
                'success_url'          => $success_url,
                'cancel_url'           => $cancel_url,
            ],
        ],
    ]);
    if (!$res['ok']) {
        return $fail((string) $res['error']);
    }

    $session_id = $res['body']['data']['id'] ?? null;
    $checkout_url = $res['body']['data']['attributes']['checkout_url'] ?? null;
    if ($session_id === null || $checkout_url === null) {
        return $fail('PayMongo did not return a checkout URL.');
    }
    return ['ok' => true, 'checkout_url' => $checkout_url, 'session_id' => $session_id, 'error' => null];
}

/**
 * The payment that settled a paid event, as [attributes, source type]. A checkout session lists its
 * attempts under payments[] (the paid one is the one to read); an older payment link carries
 * payments[0].data. Both shapes are accepted so links issued before the switch still settle.
 *
 * @return array{0: array, 1: ?string}
 */
function paymongo_paid_payment(array $resource_attr): array
{
    foreach ((array) ($resource_attr['payments'] ?? []) as $p) {
        $p = $p['data'] ?? $p;
        $attr = $p['attributes'] ?? $p;
        $status = $attr['status'] ?? $p['status'] ?? 'paid';
        if ($status === 'paid') {
            return [$attr, $attr['source']['type'] ?? null];
        }
    }
    return [[], null];
}

/** The payment_type name a PayMongo source type is recorded under. */
function paymongo_method_type_name(?string $source_type): string
{
    return match ($source_type) {
        'card' => PAYMENT_TYPE_CARD,
        'gcash', 'paymaya', 'grab_pay' => PAYMENT_TYPE_EWALLET,
        'dob', 'dob_ubp', 'brankas', 'brankas_landbank', 'brankas_bdo', 'brankas_metrobank' => 'Bank Transfer',
        default => PAYMENT_TYPE_PAYMONGO,
    };
}

/**
 * Fetch a link by id, used by the webhook as a fallback to read the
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
 *   t   the unix timestamp when PayMongo generated the signature
 *   te, HMAC-SHA256 signature for TEST-mode webhooks
 *   li, HMAC-SHA256 signature for LIVE-mode webhooks
 *
 * The signed message is, "<t>.<raw request body>", and the key is the
 * webhook's signing secret (whsk_xxx). We recompute the HMAC and
 * compare it, in constant time, against whichever of te/li is present.
 * If neither matches, the request is not from PayMongo (or the body was
 * tampered with in transit) and must be rejected.
 *
 * @param string $payload           the RAW request body, exactly as
 *                                  received (php://input), NOT a
 *                                  re-encoded array
 * @param string $signature_header, value of the Paymongo-Signature header
 * @param string $webhook_secret    the webhook signing secret from .env
 * @param int    $tolerance         max age of the signature in seconds
 *                                  (0 = don't check age). Guards against
 *                                  someone replaying an old captured
 *                                  webhook.
 * @return bool, true only if the signature is present, fresh, and valid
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

    // Candidate signatures we'll accept (test first, then live, a demo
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

/**
 * Centavos a request or booking should have paid: the fee frozen when it was filed, else (rows from before
 * the column existed) the current fee.
 */
function paymongo_expected_centavos(?string $fee_charged, int $current_fee_centavos): int
{
    return $fee_charged !== null ? money_to_centavos($fee_charged) : $current_fee_centavos;
}

/**
 * The amount PayMongo reports is what gets recorded (it is what the resident actually paid). When it differs
 * from what was expected the payment is still honoured, but the difference is written to the Audit Trail
 * under the System account so the Chairman can look into it.
 */
function paymongo_audit_amount_mismatch(PDO $pdo, string $what, int $id, int $paid_centavos, int $expected_centavos): void
{
    if ($paid_centavos === $expected_centavos) {
        return;
    }
    $note = sprintf('%s #%d: PayMongo paid %s but %s was expected', $what, $id, peso($paid_centavos / 100), peso($expected_centavos / 100));
    error_log('PayMongo webhook: ' . $note);
    require_once __DIR__ . '/system-actor.php';
    $actor = system_actor_user_id($pdo);
    if ($actor !== null) {
        log_activity($actor, 'Payment amount mismatch, ' . $note, $pdo);
    }
}
