<?php
/**
 * =====================================================================
 * DOCUMENT REQUEST CONTROLLER (resident side)  modules/resident/document-request/controller.php
 * =====================================================================
 * The only file here that writes to document_request. POST-only,
 * CSRF-checked, resident-gated, re-validated server-side  same
 * conventions as every other controller in this codebase.
 *
 * Reuses generate_ref_code() and the status lookup from
 * includes/document-requests.php  the SAME helper the staff-side
 * controller (modules/admin/document-requests/controller.php) already
 * uses, not a re-implementation.
 *
 * GOTCHA  no log_activity() here: user_logs.user_id is NOT NULL with a
 * foreign key to the STAFF `users` table (see
 * includes/activity-logger.php's top comment and
 * modules/resident/register.php / login.php, which hit the same wall).
 * A resident has no row there, so calling log_activity() with
 * resident_records.id would throw a foreign-key violation. We fall back
 * to error_log() here, same as those two pages. The request still gets
 * a full audit trail from this point on: every status change staff make
 * to it (Evaluation, Completed, reject, archive) DOES call
 * log_activity(), because that side is staff-initiated.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/paymongo-helper.php';

require_resident_login();
require_feature('eservice.document_request');  // System Administrator can switch this e-service off (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/resident/document-request/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$resident_id = (int) $_SESSION['user_id'];

// Re-check verification status against the LIVE row, not just "this
// session exists"  a resident only ever gets a session once Verified,
// but staff could have reversed that mid-session, and this is a
// state-changing action worth the extra query.
$stmt = $pdo->prepare(
    'SELECT verification_status FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([$resident_id]);
$resident = $stmt->fetch();

if (!$resident || $resident['verification_status'] !== VERIFICATION_VERIFIED) {
    redirect(
        BASE_URL . '/modules/resident/document-request/index.php',
        'Your account is not currently verified, so this request could not be submitted.',
        'error'
    );
}

// -----------------------------------------------------------------
// Validation  same shape as the staff-side controller's
// validate_docreq_input(), plus a required payment_type (the staff
// walk-in form allows "cash at counter" instead; an online submission
// needs an actual method on file).
// -----------------------------------------------------------------
$errors = [];
$d = [];

$d['firstname'] = trim($_POST['firstname'] ?? '');
$d['midname'] = trim($_POST['midname'] ?? '') ?: null;
$d['lastname'] = trim($_POST['lastname'] ?? '');
$d['dob'] = trim($_POST['dob'] ?? '') ?: null;
[$pob_errors, $d['pob_city'], $d['pob_province']] = pob_validate($_POST);
$d['email'] = trim($_POST['email'] ?? '') ?: null;
$d['contactno'] = trim($_POST['contactno'] ?? '') ?: null;
$d['doc_type'] = ($_POST['doc_type'] ?? '') !== '' ? (int) $_POST['doc_type'] : 0;
$d['docreq_purpose'] = trim($_POST['docreq_purpose'] ?? '');
$d['payment_type'] = ($_POST['payment_type'] ?? '') !== '' ? (int) $_POST['payment_type'] : 0;

if ($d['firstname'] === '') {
    $errors[] = 'First name is required.';
}
if ($d['lastname'] === '') {
    $errors[] = 'Last name is required.';
}
if ($d['docreq_purpose'] === '') {
    $errors[] = 'Purpose is required.';
}
$errors = array_merge($errors, $pob_errors);

if ($d['doc_type'] <= 0) {
    $errors[] = 'Please choose a document.';
} else {
    $check = $pdo->prepare('SELECT 1 FROM document_type WHERE id = ?');
    $check->execute([$d['doc_type']]);
    if ($check->fetchColumn() === false) {
        $errors[] = 'That document type does not exist.';
    }
}

if ($d['payment_type'] <= 0) {
    $errors[] = 'Please choose a payment method.';
} else {
    $check = $pdo->prepare('SELECT 1 FROM payment_type WHERE id = ?');
    $check->execute([$d['payment_type']]);
    if ($check->fetchColumn() === false) {
        $errors[] = 'That payment method does not exist.';
    }
}

if ($d['email'] !== null && !is_valid_email($d['email'])) {
    $errors[] = 'Please enter a valid email address.';
}

if ($d['dob'] !== null) {
    $dt = DateTime::createFromFormat('Y-m-d', $d['dob']);
    if (!$dt || $dt->format('Y-m-d') !== $d['dob']) {
        $errors[] = 'Date of birth is not a valid date.';
    } elseif ($dt > new DateTime()) {
        $errors[] = 'Date of birth cannot be in the future.';
    }
}

if (!empty($errors)) {
    flash_form_errors($errors, $_POST);
    redirect(BASE_URL . '/modules/resident/document-request/index.php');
}

try {
    $submitted_id = docreq_status_id($pdo, DOCREQ_STATUS_SUBMITTED);

    // Same belt-and-braces re-roll as the staff-side controller: the
    // UNIQUE constraint on ref_code makes a collision safe either way,
    // this just avoids surfacing that as a hard error to the resident.
    for ($try = 0; $try < 2; $try++) {
        $ref_code = generate_ref_code($pdo);
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO document_request
                    (ref_code, resident_id, doc_type, payment_type, firstname, midname, lastname,
                     dob, pob_city, pob_province, email, contactno, docreq_status, docreq_purpose, transac_status, date_added)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([
                $ref_code, $resident_id, $d['doc_type'], $d['payment_type'], $d['firstname'], $d['midname'],
                $d['lastname'], $d['dob'], $d['pob_city'], $d['pob_province'], $d['email'], $d['contactno'], $submitted_id,
                $d['docreq_purpose'], DOCREQ_TRANSAC_PENDING,
            ]);
            break;
        } catch (PDOException $e) {
            if ($try === 0 && str_contains($e->getMessage(), 'ref_code')) {
                continue;
            }
            throw $e;
        }
    }

    $new_id = (int) $pdo->lastInsertId();

    error_log(sprintf(
        'Resident document request: resident_records.id=%d submitted request #%d (ref %s)',
        $resident_id, $new_id, $ref_code
    ));

    // -----------------------------------------------------------------
    // PayMongo path (Phase 10)
    // -----------------------------------------------------------------
    // Only when the resident picked "PayMongo (Test Mode)". E-Wallet /
    // Bank Transfer are unchanged  the request sits at Pending and
    // staff confirm the payment manually at release time.
    //
    // The request row already exists (status Submitted, transac_status
    // Pending) regardless of what happens next  so a failed / abandoned
    // checkout just leaves a normal unpaid request the resident (or
    // staff) can deal with, rather than losing the submission.
    $paymongo_type_id = payment_type_id($pdo, PAYMENT_TYPE_PAYMONGO);
    $is_paymongo = ($paymongo_type_id !== null && $d['payment_type'] === $paymongo_type_id);
    $fee = docreq_fee($d['doc_type']);

    if ($is_paymongo && $fee > 0 && paymongo_is_configured()) {
        $doc_name = DOC_TYPES[$d['doc_type']] ?? 'Barangay document';
        $link = create_payment_link(
            $fee,
            $doc_name . ' fee  Barangay Balibago (Ref ' . $ref_code . ')',
            $ref_code
        );

        if ($link['ok']) {
            $upd = $pdo->prepare(
                'UPDATE document_request
                 SET paymongo_link_id = ?, paymongo_checkout_url = ?, date_modified = NOW()
                 WHERE id = ?'
            );
            $upd->execute([$link['link_id'], $link['checkout_url'], $new_id]);

            error_log(sprintf(
                'Resident document request #%d (ref %s): PayMongo link %s created, sending resident to their request page to pay',
                $new_id, $ref_code, $link['link_id']
            ));

            // NOT a straight redirect to PayMongo's checkout_url  Links
            // (unlike Checkout Sessions) has no success_url, so a resident
            // sent there directly lands on PayMongo's own confirmation
            // page after paying with no way back to this site. Send them
            // to their own request page instead; its "Complete Payment"
            // button (view.php) opens checkout in a NEW TAB, so this tab
            // stays put and is what they land back on to see the updated
            // status once the webhook records the payment.
            redirect(
                BASE_URL . '/modules/resident/document-request/view.php?id=' . $new_id,
                "Request submitted (reference {$ref_code}). Complete the payment below to move it forward.",
                'success'
            );
        }

        // Link creation failed (misconfigured keys, amount below
        // PayMongo's ₱100 minimum, PayMongo down...). Don't strand the
        // resident  the request is already saved; tell them to pay at
        // the counter and let staff take it from there.
        error_log(sprintf(
            'Resident document request #%d (ref %s): PayMongo link creation failed  %s',
            $new_id, $ref_code, $link['error']
        ));
        redirect(
            BASE_URL . '/modules/resident/document-request/index.php#my-requests',
            "Request submitted (reference {$ref_code}), but online payment couldn't be started right now. "
                . 'Please settle the fee at the barangay hall when you claim your document.',
            'success'
        );
    }

    redirect(
        BASE_URL . '/modules/resident/document-request/index.php#my-requests',
        "Request submitted. Your reference code is {$ref_code}  keep it for your records.",
        'success'
    );
} catch (PDOException $e) {
    error_log('Resident document request insert failed: ' . $e->getMessage());
    flash_form_errors(['Something went wrong while submitting your request. Please try again.'], $_POST);
    redirect(BASE_URL . '/modules/resident/document-request/index.php');
}
