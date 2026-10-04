<?php
/**
 * =====================================================================
 * PAYMONGO WEBHOOK ENDPOINT  modules/webhooks/paymongo-webhook.php
 * =====================================================================
 * Phase 10. PayMongo calls this URL directly (server-to-server) after a
 * payment on one of our links succeeds. It is PUBLIC  no login, no
 * CSRF token (the caller is PayMongo, not a browser)  so its ONLY
 * defence against a spoofed "mark this request paid" request is the
 * signature check, which runs first and rejects anything that doesn't
 * verify against PAYMONGO_WEBHOOK_SECRET.
 *
 * Register this URL in the PayMongo dashboard:
 *   {APP_BASE_URL from .env}/modules/webhooks/paymongo-webhook.php
 * e.g. https://xxxx.ngrok-free.app/Barangay-RMS/modules/webhooks/paymongo-webhook.php
 * while tunnelling, or https://yourdomain.com/modules/webhooks/paymongo-webhook.php
 * once deployed  see .env.example's APP_BASE_URL comment (Phase 12A).
 * PayMongo's Links API has no field to pass this per-link; it's wired
 * up out-of-band in the dashboard, once, and re-registered by hand
 * whenever APP_BASE_URL changes (ngrok restart, going live).
 *
 * Subscribe it to  link.payment.paid   that's the only event PayMongo
 * Links actually emits (confirmed against PayMongo's docs 2026-09;
 * there is no "link.payment.failed"  that name doesn't exist for the
 * Links product, so the dashboard correctly won't offer it as an
 * option). This isn't a gap: a Payment Link stays open/reusable until
 * paid rather than expiring after one failed attempt, and a request
 * that hasn't been paid just sits at transac_status = 'Pending', which
 * the resident's "Complete Payment" button already treats as
 * retryable  nothing needs to actively transition it to a "Failed"
 * state for a retry to work.
 *
 * Flow:
 *   1. Read the raw body + Paymongo-Signature header.
 *   2. verify_webhook_signature()  reject (HTTP 400) if it fails.
 *   3. link.payment.paid  -> find the request by its stored link id,
 *                            set transac_status = 'Success', write the
 *                            transactions (Revenue Records) row using the
 *                            REAL amount from PayMongo. Phase 5A's
 *                            release flow then sees a transaction already
 *                            exists and won't insert a duplicate.
 *                            Also queues the resident's Electronic Payment
 *                            Acknowledgement email (email_log row, same DB
 *                            transaction). Sending happens elsewhere, see
 *                            includes/payment-acknowledgement.php.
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
 * the staff `users` table, and a webhook has no staff user  same wall
 * modules/verify-document.php and the resident-side controllers hit. We
 * fall back to error_log(); the transactions row itself is the durable
 * record of the payment, and it shows up in Revenue Records + on the
 * request's staff detail page.
 * =====================================================================
 */

require_once __DIR__ . '/../../config/db.php';           // $pdo
require_once __DIR__ . '/../../includes/document-requests.php'; // constants + payment_type_id()
require_once __DIR__ . '/../../includes/paymongo-helper.php';
require_once __DIR__ . '/../../includes/court-reservations.php'; // Phase 13  court_reservation_fee(), COURT_STATUS_*
require_once __DIR__ . '/../../includes/payment-acknowledgement.php'; // payment_ack_queue()  queues the receipt email, never sends it here
require_once __DIR__ . '/../../includes/document-online.php'; // 2026-10 revision: docreq_issue_online(), notify_resident_of_docreq(); also loads the activity logger + system actor

header('Content-Type: text/plain');

// --- 1. raw body + signature header ----------------------------------
$payload = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';
$webhook_secret = paymongo_config()['webhook_secret'];

if ($webhook_secret === '') {
    // Nothing to verify against  refuse rather than trust blindly.
    error_log('PayMongo webhook: PAYMONGO_WEBHOOK_SECRET is not set; rejecting delivery.');
    http_response_code(503);
    echo 'Webhook not configured.';
    exit;
}

// --- 2. signature check (before we parse or trust anything) ----------
if (!verify_webhook_signature($payload, $signature, $webhook_secret)) {
    error_log('PayMongo webhook: signature verification FAILED (ip=' . ($_SERVER['REMOTE_ADDR'] ?? '?') . ')  rejected.');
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

// --- helper: locate our document_request row (or, failing that, a
// court_reservations row  Phase 13) --------------------------------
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

$court_reservation = null;
if ($request === null) {
    if ($link_id !== null) {
        $stmt = $pdo->prepare(
            'SELECT cr.*, rr.firstname, rr.midname, rr.lastname
             FROM court_reservations cr JOIN resident_records rr ON cr.resident_id = rr.id
             WHERE cr.paymongo_link_id = ? LIMIT 1'
        );
        $stmt->execute([$link_id]);
        $court_reservation = $stmt->fetch() ?: null;
    }
    if ($court_reservation === null && $ref_hint !== '' && preg_match('/\b([A-Z2-9]{6})\b/', $ref_hint, $m)) {
        $stmt = $pdo->prepare(
            'SELECT cr.*, rr.firstname, rr.midname, rr.lastname
             FROM court_reservations cr JOIN resident_records rr ON cr.resident_id = rr.id
             WHERE cr.ref_code = ? LIMIT 1'
        );
        $stmt->execute([$m[1]]);
        $court_reservation = $stmt->fetch() ?: null;
    }
}

$is_paid_event   = in_array($event_type, ['link.payment.paid', 'payment.paid'], true);
$is_failed_event = in_array($event_type, ['link.payment.failed', 'payment.failed'], true);

if (!$is_paid_event && !$is_failed_event) {
    // Some other event we're not interested in  acknowledge so PayMongo
    // stops retrying.
    error_log('PayMongo webhook: ignoring event type "' . $event_type . '".');
    http_response_code(200);
    echo 'Ignored.';
    exit;
}

if ($request === null && $court_reservation === null) {
    // Verified as genuinely from PayMongo, but we can't tie it to a
    // request or reservation (already handled? test event? a link made
    // outside this app?). Acknowledge  retrying won't help.
    error_log('PayMongo webhook: ' . $event_type . ' could not be matched to a document_request or court_reservations row (link_id=' . ($link_id ?? 'none') . ').');
    http_response_code(200);
    echo 'No matching request.';
    exit;
}

// =====================================================================
// DOCUMENT REQUEST (issues an online request on payment since the 2026-10 revision, Phase 5)
// =====================================================================
if ($request !== null) {
    $request_id = (int) $request['id'];

    // --- FAILED ---
    if ($is_failed_event) {
        $stmt = $pdo->prepare(
            'UPDATE document_request SET transac_status = ?, date_modified = NOW() WHERE id = ?'
        );
        $stmt->execute([DOCREQ_TRANSAC_FAILED, $request_id]);

        error_log(sprintf(
            'PayMongo webhook: request #%d (ref %s) payment FAILED  transac_status set to Failed, request left open for retry.',
            $request_id, $request['ref_code']
        ));

        http_response_code(200);
        echo 'Recorded failure.';
        exit;
    }

    // --- PAID ---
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

    $issued_now = false;
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'UPDATE document_request SET transac_status = ?, date_modified = NOW() WHERE id = ?'
        );
        $stmt->execute([DOCREQ_TRANSAC_SUCCESS, $request_id]);

        // 2026-10 revision, Phase 5 (docs/DOCREQ_REVISION_PLAN.md §3.1): the
        // payment IS the go-ahead  an online request still Awaiting Payment
        // (and not cancelled by the resident) is issued right here, in the
        // same transaction as its Revenue row. docreq_issue_online() is
        // guarded on that status, so a repeated delivery is a no-op.
        if ($request['archive'] === null) {
            $issued_now = docreq_issue_online($pdo, $request_id, (int) $request['doc_type'], DOCREQ_TRANSAC_SUCCESS);
        }

        // One transactions row per request  the webhook can be delivered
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

            // Queue (not send) the resident's Electronic Payment
            // Acknowledgement, only when this delivery recorded the
            // payment. Never throws, so it can't fail the payment.
            payment_ack_queue($pdo, 'docreq', (int) $pdo->lastInsertId());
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
        'PayMongo webhook: request #%d (ref %s) PAID ₱%.2f  transac_status = Success, transactions row ensured%s.',
        $request_id, $request['ref_code'], $amount_pesos,
        $issued_now ? ', document ISSUED' : ($request['archive'] !== null ? '; request was cancelled before payment, NOT issued, refund may be owed' : '')
    ));

    if ($issued_now) {
        // Audit Trail: the payment confirmation issued it, not a person
        // (plan §10.3), so it's logged under the archived `system` account.
        $system_id = system_actor_user_id($pdo);
        if ($system_id !== null) {
            log_activity($system_id, "Payment confirmed; issued document request {$request['ref_code']} (#{$request_id})");
        }
        $doc = $pdo->prepare('SELECT doctype_name FROM document_type WHERE id = ?');
        $doc->execute([(int) $request['doc_type']]);
        notify_resident_of_docreq($request, (string) $doc->fetchColumn(), DOCREQ_STATUS_COMPLETED);
    } elseif ($request['archive'] !== null) {
        $system_id = system_actor_user_id($pdo);
        if ($system_id !== null) {
            log_activity($system_id, "Payment received for cancelled document request {$request['ref_code']} (#{$request_id}); not issued, refund may be owed");
        }
    }

    http_response_code(200);
    echo 'OK.';
    exit;
}

// =====================================================================
// COURT RESERVATION (Phase 13)
// =====================================================================
$reservation_id = (int) $court_reservation['id'];

// --- FAILED ---
// court_reservations has no transac_status-equivalent column to flip 
// and per this file's own header, *.failed doesn't actually fire for the
// Links product anyway. Just log; court_expire_stale_pending_payments()
// (no cron  called on page load, see includes/court-reservations.php)
// is the real backstop for an abandoned/declined attempt.
if ($is_failed_event) {
    error_log(sprintf(
        'PayMongo webhook: court reservation #%d (ref %s) payment FAILED  no column to update, relying on the payment-window expiry sweep.',
        $reservation_id, $court_reservation['ref_code']
    ));
    http_response_code(200);
    echo 'Recorded failure.';
    exit;
}

// --- PAID ---
$amount_centavos = null;
if (isset($resource_attr['amount']) && is_numeric($resource_attr['amount'])) {
    $amount_centavos = (int) $resource_attr['amount'];
} elseif (!empty($resource_attr['payments'][0]['data']['attributes']['amount'])) {
    $amount_centavos = (int) $resource_attr['payments'][0]['data']['attributes']['amount'];
} elseif ($link_id !== null) {
    $link = paymongo_get_link($link_id);
    if ($link !== null && isset($link['attributes']['amount'])) {
        $amount_centavos = (int) $link['attributes']['amount'];
    }
}
$amount_pesos = $amount_centavos !== null ? $amount_centavos / 100 : court_reservation_fee();

try {
    $pdo->beginTransaction();

    // One transactions row per reservation, idempotent  same guard as
    // the document branch (a repeated webhook delivery is a no-op here).
    $exists = $pdo->prepare('SELECT 1 FROM court_reservation_transactions WHERE reservation_id = ?');
    $exists->execute([$reservation_id]);

    if ($exists->fetchColumn() === false) {
        $paymongo_type_id = payment_type_id($pdo, PAYMENT_TYPE_PAYMONGO);
        $ins = $pdo->prepare(
            'INSERT INTO court_reservation_transactions (reservation_id, payment_type, firstname, midname, lastname, amount, transac_date)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $ins->execute([
            $reservation_id, $paymongo_type_id,
            $court_reservation['firstname'], $court_reservation['midname'], $court_reservation['lastname'],
            $amount_pesos,
        ]);

        // Same as the document branch: queue the acknowledgement email.
        payment_ack_queue($pdo, 'court', (int) $pdo->lastInsertId());
    }

    // Only move it into the staff queue if it's still the Pending-Payment
    // hold we expect. If it already expired or was rejected (a late-
    // payment race  payment cleared after the window lapsed, or staff
    // acted on something else entirely), do NOT resurrect it: forcing it
    // back to 'Pending' could itself collide with uq_court_active_slot if
    // someone else already took the identical slot in the meantime. The
    // transaction row above still stands as the paper trail for the
    // manual refund this then owes (see the "Refund due" indicator on
    // the admin Court Reservations queue).
    $upd = $pdo->prepare('UPDATE court_reservations SET status = ? WHERE id = ? AND status = ?');
    $upd->execute([COURT_STATUS_PENDING, $reservation_id, COURT_STATUS_PENDING_PAYMENT]);
    $moved_to_queue = $upd->rowCount() > 0;

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PayMongo webhook: DB error handling paid event for court reservation #' . $reservation_id . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Temporary error.';
    exit;
}

error_log(sprintf(
    'PayMongo webhook: court reservation #%d (ref %s) PAID ₱%.2f  %s',
    $reservation_id, $court_reservation['ref_code'], $amount_pesos,
    $moved_to_queue
        ? 'status = Pending, now visible to staff, transactions row ensured.'
        : 'payment confirmed AFTER the row left Pending Payment (expired/rejected)  NOT resurrected; transactions row ensured, refund may be owed.'
));

http_response_code(200);
echo 'OK.';
