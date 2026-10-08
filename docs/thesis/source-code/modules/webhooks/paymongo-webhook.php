<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/document-requests.php';
require_once __DIR__ . '/../../includes/paymongo-helper.php';
require_once __DIR__ . '/../../includes/court-reservations.php';
require_once __DIR__ . '/../../includes/payment-acknowledgement.php';
require_once __DIR__ . '/../../includes/document-online.php';

header('Content-Type: text/plain');

$payload = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';
$webhook_secret = paymongo_config()['webhook_secret'];

if ($webhook_secret === '') {

    error_log('PayMongo webhook: PAYMONGO_WEBHOOK_SECRET is not set; rejecting delivery.');
    http_response_code(503);
    echo 'Webhook not configured.';
    exit;
}

if (!verify_webhook_signature($payload, $signature, $webhook_secret)) {
    error_log('PayMongo webhook: signature verification FAILED (ip=' . ($_SERVER['REMOTE_ADDR'] ?? '?') . ')  rejected.');
    http_response_code(400);
    echo 'Invalid signature.';
    exit;
}

$event = json_decode($payload, true);
if (!is_array($event)) {
    http_response_code(400);
    echo 'Malformed payload.';
    exit;
}

$event_type = $event['data']['attributes']['type'] ?? '';
$resource   = $event['data']['attributes']['data'] ?? [];
$resource_attr = $resource['attributes'] ?? [];

$link_id = null;
if (($resource['type'] ?? '') === 'link') {
    $link_id = $resource['id'] ?? null;
}

$ref_hint = $resource_attr['remarks'] ?? ($resource_attr['description'] ?? '');

$request = null;
if ($link_id !== null) {
    $stmt = $pdo->prepare(
        'SELECT * FROM document_request WHERE paymongo_link_id = ? LIMIT 1'
    );
    $stmt->execute([$link_id]);
    $request = $stmt->fetch() ?: null;
}
if ($request === null && $ref_hint !== '' && preg_match('/\b([A-Z2-9]{6})\b/', $ref_hint, $m)) {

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

    error_log('PayMongo webhook: ignoring event type "' . $event_type . '".');
    http_response_code(200);
    echo 'Ignored.';
    exit;
}

if ($request === null && $court_reservation === null) {

    error_log('PayMongo webhook: ' . $event_type . ' could not be matched to a document_request or court_reservations row (link_id=' . ($link_id ?? 'none') . ').');
    http_response_code(200);
    echo 'No matching request.';
    exit;
}

if ($request !== null) {
    $request_id = (int) $request['id'];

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

        if ($request['archive'] === null) {
            $issued_now = docreq_issue_online($pdo, $request_id, (int) $request['doc_type'], DOCREQ_TRANSAC_SUCCESS);
        }

        $exists = $pdo->prepare('SELECT 1 FROM transactions WHERE docreq_id = ?');
        $exists->execute([$request_id]);

        if ($exists->fetchColumn() === false) {
            $paymongo_type_id = payment_type_id($pdo, PAYMENT_TYPE_PAYMONGO);
            $ins = $pdo->prepare(
                'INSERT INTO transactions (docreq_id, payment_type, firstname, midname, lastname, amount, transac_date)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())'
            );
            $ins->execute([$request_id, $paymongo_type_id, $request['firstname'], $request['midname'], $request['lastname'], $amount_pesos]);

            payment_ack_queue($pdo, 'docreq', (int) $pdo->lastInsertId());
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('PayMongo webhook: DB error handling paid event for request #' . $request_id . ': ' . $e->getMessage());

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

$reservation_id = (int) $court_reservation['id'];

if ($is_failed_event) {
    error_log(sprintf(
        'PayMongo webhook: court reservation #%d (ref %s) payment FAILED  no column to update, relying on the payment-window expiry sweep.',
        $reservation_id, $court_reservation['ref_code']
    ));
    http_response_code(200);
    echo 'Recorded failure.';
    exit;
}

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

$res_date = $court_reservation['reservation_date'];
if (!court_date_lock($pdo, $res_date)) {
    error_log('PayMongo webhook: court reservation #' . $reservation_id . ': could not take the date lock; asking PayMongo to retry.');
    http_response_code(503);
    echo 'Busy, retry.';
    exit;
}

$outcome = 'none';
try {
    $pdo->beginTransaction();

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

        payment_ack_queue($pdo, 'court', (int) $pdo->lastInsertId());
    }

    $cur = $pdo->prepare('SELECT status, refund_status FROM court_reservations WHERE id = ? FOR UPDATE');
    $cur->execute([$reservation_id]);
    $cur = $cur->fetch();
    $status = $cur['status'] ?? null;

    if ($status === COURT_STATUS_PENDING_PAYMENT || $status === COURT_STATUS_EXPIRED) {

        $conflict = court_slot_conflict(
            $pdo, $res_date, $court_reservation['time_start'], $court_reservation['time_end'], $reservation_id
        );
        if ($conflict === null) {
            $pdo->prepare('UPDATE court_reservations SET status = ?, confirmed_at = NOW() WHERE id = ? AND status = ?')
                ->execute([COURT_STATUS_CONFIRMED, $reservation_id, $status]);
            $outcome = $status === COURT_STATUS_EXPIRED ? 'late_confirmed' : 'confirmed';
        } else {

            $pdo->prepare('UPDATE court_reservations SET status = ?, refund_status = ? WHERE id = ? AND status = ?')
                ->execute([COURT_STATUS_EXPIRED, COURT_REFUND_DUE, $reservation_id, $status]);
            $outcome = 'refund_due';
        }
    } elseif (in_array($status, [COURT_STATUS_CANCELLED, COURT_STATUS_REJECTED], true) && $cur['refund_status'] === null) {
        $pdo->prepare('UPDATE court_reservations SET refund_status = ? WHERE id = ? AND refund_status IS NULL')
            ->execute([COURT_REFUND_DUE, $reservation_id]);
        $outcome = 'refund_due';
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    court_date_unlock($pdo, $res_date);
    error_log('PayMongo webhook: DB error handling paid event for court reservation #' . $reservation_id . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Temporary error.';
    exit;
}
court_date_unlock($pdo, $res_date);

$system_id = system_actor_user_id($pdo);
$ref = $court_reservation['ref_code'];
$when = court_when($court_reservation);
if ($outcome === 'confirmed' || $outcome === 'late_confirmed') {
    if ($system_id !== null) {
        log_activity($system_id, $outcome === 'confirmed'
            ? "Payment confirmed; confirmed court reservation {$ref} (#{$reservation_id})"
            : "Late payment received; confirmed court reservation {$ref} (#{$reservation_id})");
    }
    court_notify_resident($pdo, $court_reservation,
        "Your court reservation for {$when} is confirmed. Reference: {$ref}.");
} elseif ($outcome === 'refund_due') {
    if ($system_id !== null) {
        log_activity($system_id, "Payment received for court reservation {$ref} (#{$reservation_id}); slot no longer available, refund due");
    }
    court_notify_resident($pdo, $court_reservation,
        "We received your payment for the court on {$when}, but that time is no longer available. "
        . 'The barangay will contact you to arrange a new schedule or a refund. Reference: ' . $ref . '.');
}

error_log(sprintf(
    'PayMongo webhook: court reservation #%d (ref %s) PAID ₱%.2f  outcome: %s',
    $reservation_id, $ref, $amount_pesos, $outcome
));

http_response_code(200);
echo 'OK.';
