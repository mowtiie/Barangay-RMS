<?php
/**
 * =====================================================================
 * DOCUMENT REQUEST CONTROLLER (resident side) — modules/resident/document-request/controller.php
 * =====================================================================
 * The only file here that writes to document_request. POST-only,
 * CSRF-checked, resident-gated, re-validated server-side — same
 * conventions as every other controller in this codebase.
 *
 * Reuses generate_ref_code() and the status lookup from
 * includes/document-requests.php — the SAME helper the staff-side
 * controller (modules/admin/document-requests/controller.php) already
 * uses, not a re-implementation.
 *
 * GOTCHA — no log_activity() here: user_logs.user_id is NOT NULL with a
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

require_resident_login();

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
// session exists" — a resident only ever gets a session once Verified,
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
// Validation — same shape as the staff-side controller's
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
$d['pob'] = trim($_POST['pob'] ?? '') ?: null;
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
                     dob, pob, email, contactno, docreq_status, docreq_purpose, transac_status, date_added)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([
                $ref_code, $resident_id, $d['doc_type'], $d['payment_type'], $d['firstname'], $d['midname'],
                $d['lastname'], $d['dob'], $d['pob'], $d['email'], $d['contactno'], $submitted_id,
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

    redirect(
        BASE_URL . '/modules/resident/document-request/tracker.php',
        "Request submitted. Your reference code is {$ref_code} — keep it for your records.",
        'success'
    );
} catch (PDOException $e) {
    error_log('Resident document request insert failed: ' . $e->getMessage());
    flash_form_errors(['Something went wrong while submitting your request. Please try again.'], $_POST);
    redirect(BASE_URL . '/modules/resident/document-request/index.php');
}
