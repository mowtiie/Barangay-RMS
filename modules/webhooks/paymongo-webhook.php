<?php
/**
 * =====================================================================
 * PAYMONGO WEBHOOK ENDPOINT — modules/webhooks/paymongo-webhook.php
 * =====================================================================
 * Phase 10. PayMongo calls this URL directly (server-to-server) after a
 * payment on one of our links succeeds. It is PUBLIC — no login, no
 * CSRF token (the caller is PayMongo, not a browser) — so its ONLY
 * defence against a spoofed "mark this request paid" request is the
 * signature check, which runs first and rejects anything that doesn't
 * verify against PAYMONGO_WEBHOOK_SECRET.
 *
 * Register this URL in the PayMongo dashboard:
 *   {APP_BASE_URL from .env}/modules/webhooks/paymongo-webhook.php
 * e.g. https://xxxx.ngrok-free.app/Barangay-RMS/modules/webhooks/paymongo-webhook.php
 * while tunnelling, or https://yourdomain.com/modules/webhooks/paymongo-webhook.php
 * once deployed — see .env.example's APP_BASE_URL comment (Phase 12A).
 * PayMongo's Links API has no field to pass this per-link; it's wired
 * up out-of-band in the dashboard, once, and re-registered by hand
 * whenever APP_BASE_URL changes (ngrok restart, going live).
 *
 * Subscribe it to  link.payment.paid  — that's the only event PayMongo
 * Links actually emits (confirmed against PayMongo's docs 2026-09;
 * there is no "link.payment.failed" — that name doesn't exist for the
 * Links product, so the dashboard correctly won't offer it as an
 * option). This isn't a gap: a Payment Link stays open/reusable until
 * paid rather than expiring after one failed attempt, and a request
 * that hasn't been paid just sits at transac_status = 'Pending', which
 * the resident's "Complete Payment" button already treats as
 * retryable — nothing needs to actively transition it to a "Failed"
 * state for a retry to work.
 *
 * Flow:
 *   1. Read the raw body + Paymongo-Signature header.
 *   2. verify_webhook_signature() — reject (HTTP 400) if it fails.
 *   3. link.payment.paid  -> find the request by its stored link id,
 *                            set transac_status = 'Success', write the
 *                            transactions (Revenue Records) row using the
 *                            REAL amount from PayMongo. Phase 5A's
 *                            release flow then sees a transaction already
 *                            exists and won't insert a duplicate.
 *   4. payment.failed / link.payment.failed -> handled below too, defensively,
 *                            in case PayMongo ever sends one for a link-
 *                            originated payment (it currently doesn't) or
 *                            adds the event type later: sets
 *                            transac_status = 'Failed'. Not required to be
 *                            subscribed in the dashboard for the app to work.
 *   5. Respond HTTP 200 for anything handled (or safely ignored) so
 *      PayMongo marks the delivery successful and doesn't keep retrying.
 *
 * NO log_activity() here: user_logs.user_id is NOT NULL with an FK to
 * the staff `users` table, and a webhook has no staff user — same wall
 * modules/verify-document.php and the resident-side controllers hit. We
 * fall back to error_log(); the transactions row itself is the durable
 * record of the payment, and it shows up in Revenue Records + on the
 * request's staff detail page.
 * =====================================================================
 */

require_once __DIR__ . '/../../config/db.php';           // $pdo
require_once __DIR__ . '/../../includes/document-requests.php'; // constants + payment_type_id()
require_once __DIR__ . '/../../includes/paymongo-helper.php';

header('Content-Type: text/plain');

// --- 1. raw body + signature header ----------------------------------
$payload = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';
$webhook_secret = paymongo_config()['webhook_secret'];

if ($webhook_secret === '') {
    // Nothing to verify against — refuse rather than trust blindly.
    error_log('PayMongo webhook: PAYMONGO_WEBHOOK_SECRET is not set; rejecting delivery.');
    http_response_code(503);
    echo 'Webhook not configured.';
    exit;
}

// --- 2. signature check (before we parse or trust anything) ----------
if (!verify_webhook_signature($payload, $signature, $webhook_secret)) {
    error_log('PayMongo webhook: signature verification FAILED (ip=' . ($_SERVER['REMOTE_ADDR'] ?? '?') . ') — rejected.');
    http_response_code(400);
    echo 'Invalid signature.';
    exit;
}

// --- 3. parse the (now trusted) event ------------------------------
$event = json_decode($payload, true);
if (!is_array($event)) {
    http_response_code(400);
    echo 'Malformed payload.';
    exit;
}

$event_type = $event['data']['attributes']['type'] ?? '';
$resource   = $event['data']['attributes']['data'] ?? [];   // the link / payment object
$resource_attr = $resource['attributes'] ?? [];

/**
 * Pull the PayMongo link id out of the event, whichever shape it is:
 *   - link.payment.paid/failed : $resource IS the link  -> $resource['id']
 *   - payment.paid/failed      : $resource is a payment; a link payment
 *                                carries no link id, so fall back to the
 *                                remarks (we store the ref_code there)
 */
$link_id = null;
if (($resource['type'] ?? '') === 'link') {
    $link_id = $resource['id'] ?? null;
}

$ref_hint = $resource_attr['remarks'] ?? ($resource_attr['description'] ?? '');

// --- helper: locate our document_request row ------------------------
$request = null;
if ($link_id !== null) {
    $stmt = $pdo->prepare(
        'SELECT * FROM document_request WHERE paymongo_link_id = ? LIMIT 1'
    );
    $stmt->execute([$link_id]);
    $request = $stmt->fetch() ?: null;
}
if ($request === null && $ref_hint !== '' && preg_match('/\b([A-Z2-9]{6})\b/', $ref_hint, $m)) {
    // Fallback match by ref_code lifted from the remarks/description.
    $stmt = $pdo->prepare('SELECT * FROM document_request WHERE ref_code = ? LIMIT 1');
    $stmt->execute([$m[1]]);
    $request = $stmt->fetch() ?: null;
}

$is_paid_event   = in_array($event_type, ['link.payment.paid', 'payment.paid'], true);
$is_failed_event = in_array($event_type, ['link.payment.failed', 'payment.failed'], true);

if (!$is_paid_event && !$is_failed_event) {
    // Some other event we're not interested in — acknowledge so PayMongo
    // stops retrying.
    error_log('PayMongo webhook: ignoring event type "' . $event_type . '".');
    http_response_code(200);
    echo 'Ignored.';
    exit;
}

if ($request === null) {
    // Verified as genuinely from PayMongo, but we can't tie it to a
    // request (already handled? test event? a link made outside this
    // app?). Acknowledge — retrying won't help.
    error_log('PayMongo webhook: ' . $event_type . ' could not be matched to a document_request (link_id=' . ($link_id ?? 'none') . ').');
    http_response_code(200);
    echo 'No matching request.';
    exit;
}

$request_id = (int) $request['id'];

// -------------------------------------------------------------------
// FAILED
// -------------------------------------------------------------------
if ($is_failed_event) {
    $stmt = $pdo->prepare(
        'UPDATE document_request SET transac_status = ?, date_modified = NOW() WHERE id = ?'
    );
    $stmt->execute([DOCREQ_TRANSAC_FAILED, $request_id]);

    error_log(sprintf(
        'PayMongo webhook: request #%d (ref %s) payment FAILED — transac_status set to Failed, request left open for retry.',
        $request_id, $request['ref_code']
    ));

    http_response_code(200);
    echo 'Recorded failure.';
    exit;
}

// -------------------------------------------------------------------
// PAID
// -------------------------------------------------------------------
// Work out the amount actually paid, in centavos, from the payload.
$amount_centavos = null;
if (isset($resource_attr['amount']) && is_numeric($resource_attr['amount'])) {
    $amount_centavos = (int) $resource_attr['amount'];
} elseif (!empty($resource_attr['payments'][0]['data']['attributes']['amount'])) {
    $amount_centavos = (int) $resource_attr['payments'][0]['data']['attributes']['amount'];
} elseif ($link_id !== null) {
    // Last resort: ask PayMongo for the link and read its amount.
    $link = paymongo_get_link($link_id);
    if ($link !== null && isset($link['attributes']['amount'])) {
        $amount_centavos = (int) $link['attributes']['amount'];
    }
}

// If PayMongo somehow gave us nothing, fall back to our own fee table
// so Revenue Records still balances.
$amount_pesos = $amount_centavos !== null
    ? $amount_centavos / 100
    : docreq_fee((int) $request['doc_type']);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'UPDATE document_request SET transac_status = ?, date_modified = NOW() WHERE id = ?'
    );
    $stmt->execute([DOCREQ_TRANSAC_SUCCESS, $request_id]);

    // One transactions row per request — the webhook can be delivered
    // more than once, and Phase 5A's release flow also guards on this
    // same check, so whichever runs first wins and the other is a no-op.
    $exists = $pdo->prepare('SELECT 1 FROM transactions WHERE docreq_id = ?');
    $exists->execute([$request_id]);

    if ($exists->fetchColumn() === false) {
        $paymongo_type_id = payment_type_id($pdo, PAYMENT_TYPE_PAYMONGO);
        $ins = $pdo->prepare(
            'INSERT INTO transactions (docreq_id, payment_type, firstname, midname, lastname, amount, transac_date)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $ins->execute([$request_id, $paymongo_type_id, $request['firstname'], $request['midname'], $request['lastname'], $amount_pesos]);
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PayMongo webhook: DB error handling paid event for request #' . $request_id . ': ' . $e->getMessage());
    // 500 -> PayMongo will retry the delivery, which is what we want
    // when it's our database that briefly failed.
    http_response_code(500);
    echo 'Temporary error.';
    exit;
}

error_log(sprintf(
    'PayMongo webhook: request #%d (ref %s) PAID ₱%.2f — transac_status = Success, transactions row ensured.',
    $request_id, $request['ref_code'], $amount_pesos
));

http_response_code(200);
echo 'OK.';
