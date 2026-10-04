<?php
/**
 * =====================================================================
 * DOCUMENT REQUESTS CONTROLLER  modules/admin/document-requests/controller.php
 * =====================================================================
 * The ONLY file in this module that writes to the database. Same shape
 * as the Resident Records reference controller: POST-only, CSRF-checked,
 * role-guarded once at the top, dispatched by ?action=. Every branch
 * calls log_activity() after a successful write (Audit Trail, 2.8.2).
 *
 * Actions:
 *   edit      fix applicant/purpose/payment before release (blocked
 *              once Completed)
 *   advance   forward-only status step: Submitted -> Evaluation, or
 *              Evaluation -> Completed. Completing a request also
 *              generates its QR verification token, marks the fee Paid,
 *              and writes the transactions (Revenue Records) row  all
 *              three in one DB transaction so they can't half-happen.
 *   reject    the request won't be issued: soft-archive it, with the
 *              reason recorded in the activity log.
 *   archive   plain soft-delete from the detail page  only for a
 *              request not yet issued (an issued one is revoked instead).
 *   revoke    (2026-10 revision, Phase 4) cancel an issued document, with
 *              a reason: status Revoked, its QR codes show REVOKED, no more
 *              copies. With `reissue`, then opens Walk-in Issuance
 *              prefilled with the same person/document/purpose.
 *   grant_copy (Phase 4) one more printable copy on an online document.
 *   issue_walkin  (2026-10 revision, Phase 3) Walk-in Issuance: issue a
 *              document on the spot  Completed immediately, QR + validity
 *              + N numbered copies + the Revenue row for the amount
 *              actually collected, in one transaction  then print.
 *   reprint   (Phase 3) one more numbered copy of an issued walk-in.
 *
 * `edit` / `advance` / `reject` are the pre-revision Submitted ->
 * Evaluation -> Completed flow (docs/DOCREQ_REVISION_PLAN.md), kept for
 * requests already in it until Phases 4-5. The old `add` (a Submitted
 * walk-in) was removed in Phase 3: walk-ins use `issue_walkin`.
 *
 * -----------------------------------------------------------------
 * NOTIFICATION: every status change a resident would care about
 * (Submitted -> Evaluation, Evaluation -> Completed, or Rejected) calls
 * notify_resident_of_docreq(), same SMS-fallback pattern as
 * notify_resident_of_reservation() in the Court Reservations controller
 *  send_sms_notification() in includes/sms-helper.php logs to `sms_log`
 * and fires a real text only if Semaphore is configured. The in-app half
 * is the resident's Request Tracker, which already reflects the current
 * status.
 * -----------------------------------------------------------------
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/qr.php';
require_once __DIR__ . '/../../../includes/sms-helper.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/document-requests/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'edit':
        require_permission('document_requests.edit');
        handle_edit();
        break;
    case 'advance':
        require_permission('document_requests.process');
        handle_advance();
        break;
    case 'reject':
        require_permission('document_requests.process');
        handle_reject();
        break;
    case 'archive':
        require_permission('document_requests.process');
        handle_archive();
        break;
    case 'issue_walkin':
        require_permission('document_walkin.issue');
        handle_issue_walkin();
        break;
    case 'reprint':
        require_permission('document_walkin.issue');
        handle_reprint();
        break;
    case 'revoke':
        require_permission('document_requests.revoke');
        // Revoke & Re-issue also opens Walk-in Issuance, so it needs that too.
        if (!empty($_POST['reissue'])) {
            require_permission('document_walkin.issue');
        }
        handle_revoke();
        break;
    case 'grant_copy':
        require_permission('document_requests.grant_copy');
        handle_grant_copy();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/**
 * Shared validation for add + edit. Mirrors the client-side checks in
 * _form.php; the server is the copy that's actually enforced.
 *
 * @return array{0: string[], 1: array}  [errors, cleaned data]
 */
function validate_docreq_input(array $post): array
{
    global $pdo;
    $errors = [];
    $d = [];

    $d['firstname'] = trim($post['firstname'] ?? '');
    $d['midname'] = trim($post['midname'] ?? '') ?: null;
    $d['lastname'] = trim($post['lastname'] ?? '');
    $d['dob'] = trim($post['dob'] ?? '') ?: null;
    [$pob_errors, $d['pob_city'], $d['pob_province']] = pob_validate($post);
    $errors = array_merge($errors, $pob_errors);
    $d['email'] = trim($post['email'] ?? '') ?: null;
    $d['contactno'] = trim($post['contactno'] ?? '') ?: null;
    $d['doc_type'] = ($post['doc_type'] ?? '') !== '' ? (int) $post['doc_type'] : 0;
    $d['purpose_id'] = null;
    $d['docreq_purpose'] = null;
    $d['payment_type'] = ($post['payment_type'] ?? '') !== '' ? (int) $post['payment_type'] : null;

    if ($d['firstname'] === '') {
        $errors[] = 'First name is required.';
    }
    if ($d['lastname'] === '') {
        $errors[] = 'Last name is required.';
    }

    if ($d['doc_type'] <= 0) {
        $errors[] = 'Please choose a document.';
    } else {
        $stmt = $pdo->prepare('SELECT 1 FROM document_type WHERE id = ?');
        $stmt->execute([$d['doc_type']]);
        if ($stmt->fetchColumn() === false) {
            $errors[] = 'That document type does not exist.';
        } else {
            // Predefined purpose (must belong to this document) or "Other"
            // + text. Stores the id AND a label snapshot (plan §8).
            [$purpose_errors, $d['purpose_id'], $d['docreq_purpose']] = docreq_purpose_validate($pdo, $d['doc_type'], $post);
            $errors = array_merge($errors, $purpose_errors);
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

    if ($d['payment_type'] !== null) {
        $stmt = $pdo->prepare('SELECT 1 FROM payment_type WHERE id = ?');
        $stmt->execute([$d['payment_type']]);
        if ($stmt->fetchColumn() === false) {
            $errors[] = 'That payment method does not exist.';
        }
    }

    return [$errors, $d];
}

/**
 * Notify the resident that their document request's status changed.
 * SMS goes out via send_sms_notification() (sms_log, real send only if
 * Semaphore is configured); the in-app side is the Request Tracker,
 * which already shows the current status.
 *
 * @param array  $req      document_request row, needs ref_code/contactno
 * @param string $doc_name document_type.doctype_name
 * @param string $status   'Evaluation' | 'Completed' | 'Rejected' | 'Revoked'
 * @param string $reason   rejection reason, or '' otherwise
 */
function notify_resident_of_docreq(array $req, string $doc_name, string $status, string $reason = ''): void
{
    $msg = match ($status) {
        DOCREQ_STATUS_EVALUATION => "Your {$doc_name} request ({$req['ref_code']}) is now under evaluation.",
        DOCREQ_STATUS_COMPLETED  => "Your {$doc_name} request ({$req['ref_code']}) has been released. "
            . "You may download it from the Request Tracker.",
        'Rejected' => "Your {$doc_name} request ({$req['ref_code']}) was not approved."
            . ($reason !== '' ? ' Reason: ' . $reason : ''),
        DOCREQ_STATUS_REVOKED => "Your {$doc_name} ({$req['ref_code']}) was revoked by the barangay and is no longer valid."
            . ($reason !== '' ? ' Reason: ' . $reason : ''),
        default => null,
    };

    if ($msg === null) {
        return;
    }

    global $pdo;

    // Phase 18: flip the in-app "unseen" flag regardless of the SMS
    // preference below  that toggle only controls texting, not the
    // resident portal's own bell (see modules/resident/portal/partials/
    // header.php). Cleared again the next time the resident opens the
    // Request Tracker or this request's own detail page.
    if (!empty($req['resident_id'])) {
        $pdo->prepare('UPDATE document_request SET resident_seen = 0 WHERE id = ?')
            ->execute([(int) $req['id']]);
    }

    // Phase 17: only a portal resident (resident_id set) has a
    // notification preference to check  a walk-in request has no
    // account to opt out from, so it's always notified.
    if (!empty($req['resident_id']) && !resident_wants_sms($pdo, (int) $req['resident_id'], 'document_request')) {
        return;
    }

    send_sms_notification($req['contactno'] ?? null, $msg);
}

function handle_edit(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing request id.');
    }

    $stmt = $pdo->prepare(
        'SELECT dr.*, drs.status_name
         FROM document_request dr
         JOIN document_request_status drs ON dr.docreq_status = drs.id
         WHERE dr.id = ? AND dr.archive IS NULL'
    );
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Document request not found or archived.');
    }

    if ($existing['status_name'] === DOCREQ_STATUS_COMPLETED) {
        http_response_code(409);
        die('This request is already Completed and can no longer be edited.');
    }

    [$errors, $d] = validate_docreq_input($_POST);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/document-requests/form.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE document_request SET
                doc_type = ?, payment_type = ?, firstname = ?, midname = ?, lastname = ?,
                dob = ?, pob_city = ?, pob_province = ?, email = ?, contactno = ?, docreq_purpose = ?, purpose_id = ?, date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $d['doc_type'], $d['payment_type'], $d['firstname'], $d['midname'], $d['lastname'],
            $d['dob'], $d['pob_city'], $d['pob_province'], $d['email'], $d['contactno'], $d['docreq_purpose'], $d['purpose_id'], $id,
        ]);

        log_activity(
            (int) $_SESSION['user_id'],
            "Edited document request {$existing['ref_code']} (#{$id})"
        );

        redirect(
            BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id,
            'Request updated.',
            'success'
        );
    } catch (PDOException $e) {
        error_log('Edit document request failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/document-requests/form.php?id=' . $id);
    }
}

function handle_advance(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing request id.');
    }

    $stmt = $pdo->prepare(
        'SELECT dr.*, drs.status_name, dt.doctype_name
         FROM document_request dr
         JOIN document_request_status drs ON dr.docreq_status = drs.id
         JOIN document_type dt ON dr.doc_type = dt.id
         WHERE dr.id = ? AND dr.archive IS NULL'
    );
    $stmt->execute([$id]);
    $req = $stmt->fetch();

    if (!$req) {
        http_response_code(404);
        die('Document request not found or archived.');
    }

    // PayMongo gate (Phase 10): a request paid online can't be worked on
    // until PayMongo has actually confirmed the payment via webhook
    // (transac_status = 'Success'). Walk-in / E-Wallet / Bank Transfer
    // requests are manual-payment and unaffected  staff confirm those
    // at release time as before.
    $paymongo_type_id = payment_type_id($pdo, PAYMENT_TYPE_PAYMONGO);
    $is_paymongo = ($paymongo_type_id !== null && (int) $req['payment_type'] === $paymongo_type_id);

    if ($is_paymongo && $req['transac_status'] !== DOCREQ_TRANSAC_SUCCESS) {
        redirect(
            BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id,
            'This request is awaiting online payment confirmation from PayMongo. '
                . 'It can be evaluated once the payment shows as confirmed.',
            'error'
        );
    }

    $current = $req['status_name'];
    $next = docreq_next_status($current);

    if ($next === null) {
        redirect(
            BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id,
            'This request is already Completed  nothing to advance.',
            'error'
        );
    }

    // Guard against a stale form: the page the button was on must have
    // shown the same "from" status we're actually transitioning out of.
    $expected_from = $_POST['from_status'] ?? '';
    if ($expected_from !== '' && $expected_from !== $current) {
        redirect(
            BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id,
            'This request moved on since you loaded the page. Please review its current status.',
            'error'
        );
    }

    $next_id = docreq_status_id($pdo, $next);
    $completing = ($next === DOCREQ_STATUS_COMPLETED);

    try {
        $pdo->beginTransaction();

        if ($completing) {
            $qr_token = qr_code_token();
            // docs/WALKIN_DOCUMENT_FEE_PLAN.md  a staff-encoded walk-in
            // (resident_id NULL) is free; only an online request owes the
            // document's fee. This is the one call site that actually
            // controls the money  Revenue Records and every report read
            // from the transactions row this produces, not from
            // docreq_fee() directly.
            $fee = docreq_effective_fee($req['channel'], (int) $req['doc_type']);

            // Don't downgrade a PayMongo request that the webhook already
            // marked 'Success'  for manual-payment requests, releasing
            // the document is the point the fee is considered collected
            // ('Paid').
            $transac_status = $req['transac_status'] === DOCREQ_TRANSAC_SUCCESS
                ? DOCREQ_TRANSAC_SUCCESS
                : DOCREQ_TRANSAC_PAID;

            // Document validity (includes/document-validity.php): freeze
            // TODAY's validity_months onto this request at the moment it's
            // released, so a later change to the document type's policy
            // never retroactively shortens/lengthens a document already
            // issued  see validity_months_at_release's comment in
            // docs/DATABASE_SCHEMA.sql.
            $validity_months = docreq_validity_months((int) $req['doc_type']);

            $upd = $pdo->prepare(
                'UPDATE document_request
                 SET docreq_status = ?, qr_code_value = ?, transac_status = ?,
                     validity_months_at_release = ?, issued_at = NOW(), date_modified = NOW()
                 WHERE id = ?'
            );
            $upd->execute([$next_id, $qr_token, $transac_status, $validity_months, $id]);

            // One transactions row per released document. A PayMongo
            // request already has one, written by the webhook the moment
            // payment was confirmed (real amount, payment_type
            // 'PayMongo (Test Mode)')  this check makes sure we don't
            // insert a second, competing row here. Manual-payment
            // requests get their row created here for the first time.
            $exists = $pdo->prepare('SELECT 1 FROM transactions WHERE docreq_id = ?');
            $exists->execute([$id]);
            if ($exists->fetchColumn() === false) {
                $ins = $pdo->prepare(
                    'INSERT INTO transactions (docreq_id, payment_type, firstname, midname, lastname, amount, transac_date)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())'
                );
                $ins->execute([$id, $req['payment_type'], $req['firstname'], $req['midname'], $req['lastname'], $fee]);
            }
        } else {
            $upd = $pdo->prepare(
                'UPDATE document_request SET docreq_status = ?, date_modified = NOW() WHERE id = ?'
            );
            $upd->execute([$next_id, $id]);
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Advance document request failed: ' . $e->getMessage());
        redirect(
            BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id,
            'Something went wrong updating this request. Please try again.',
            'error'
        );
    }

    log_activity(
        (int) $_SESSION['user_id'],
        "Document request {$req['ref_code']} (#{$id}): {$current} -> {$next}"
            . ($completing ? ' (document released, QR issued)' : '')
    );

    notify_resident_of_docreq($req, $req['doctype_name'], $next);

    redirect(
        BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id,
        $completing
            ? "Document released. Reference {$req['ref_code']} is now Completed."
            : "Request moved to {$next}.",
        'success'
    );
}

function handle_reject(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing request id.');
    }

    $stmt = $pdo->prepare(
        'SELECT dr.ref_code, dr.firstname, dr.lastname, dr.contactno, drs.status_name, dt.doctype_name
         FROM document_request dr
         JOIN document_request_status drs ON dr.docreq_status = drs.id
         JOIN document_type dt ON dr.doc_type = dt.id
         WHERE dr.id = ? AND dr.archive IS NULL'
    );
    $stmt->execute([$id]);
    $req = $stmt->fetch();

    if (!$req) {
        http_response_code(404);
        die('Document request not found or archived.');
    }

    if ($req['status_name'] === DOCREQ_STATUS_COMPLETED) {
        redirect(
            BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id,
            'A Completed request cannot be rejected  a document was already issued.',
            'error'
        );
    }

    $reason = trim($_POST['reason'] ?? '');

    $stmt = $pdo->prepare('UPDATE document_request SET archive = NOW(), date_modified = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int) $_SESSION['user_id'],
        "Rejected document request {$req['ref_code']} (#{$id})"
            . ($reason !== '' ? '  reason: ' . $reason : '')
    );

    notify_resident_of_docreq($req, $req['doctype_name'], 'Rejected', $reason);

    redirect(
        BASE_URL . '/modules/admin/document-requests/index.php',
        "Request {$req['ref_code']} rejected.",
        'success'
    );
}

function handle_archive(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing request id.');
    }

    $stmt = $pdo->prepare(
        'SELECT dr.ref_code, drs.status_name FROM document_request dr
           JOIN document_request_status drs ON drs.id = dr.docreq_status
          WHERE dr.id = ? AND dr.archive IS NULL'
    );
    $stmt->execute([$id]);
    $req = $stmt->fetch();

    if (!$req) {
        http_response_code(404);
        die('Document request not found or already archived.');
    }

    // An issued (or revoked) document isn't archived: archiving would make
    // its QR code silently stop verifying, with no reason on record.
    // Revoke is the audited way to cancel one (2026-10 revision, plan §9).
    if (in_array($req['status_name'], [DOCREQ_STATUS_COMPLETED, DOCREQ_STATUS_REVOKED], true)) {
        redirect(
            BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id,
            'An issued document can\'t be archived. Use Revoke to cancel it; the reason is recorded and its QR code shows it as revoked.',
            'error'
        );
    }

    $stmt = $pdo->prepare('UPDATE document_request SET archive = NOW(), date_modified = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int) $_SESSION['user_id'],
        "Archived document request {$req['ref_code']} (#{$id})"
    );

    redirect(
        BASE_URL . '/modules/admin/document-requests/index.php',
        "Request {$req['ref_code']} archived.",
        'success'
    );
}

/**
 * Walk-in Issuance (2026-10 revision, docs/DOCREQ_REVISION_PLAN.md §3.2).
 * The document is issued on the spot: no Submitted/Evaluation steps.
 *
 * Applicant details: when a resident was picked in the autofill search
 * (resident_id posted), they are re-read from Resident Records and the
 * posted copies are ignored  a tampered form can't issue a document in
 * a resident's name with someone else's details. Otherwise they're
 * validated as typed (someone not in the census yet).
 *
 * Amount: defaults to fee x copies; staff may change or waive it, but
 * then must say why (fee_note). Revenue records what was actually
 * collected, ₱0 included. Replaces the old "walk-in is always free" rule.
 */
function handle_issue_walkin(): void
{
    global $pdo;

    $back = BASE_URL . '/modules/admin/document-requests/walkin.php';
    $errors = [];
    $a = [];

    // --- Who ------------------------------------------------------------
    $resident_id = (int) ($_POST['resident_id'] ?? 0);
    if ($resident_id > 0) {
        $res = docreq_walkin_resident($pdo, $resident_id);
        if (!$res) {
            $errors[] = 'That resident can no longer be selected (archived, moved out, or not verified). Search again or enter the details manually.';
            $resident_id = 0;
        } else {
            $a = [
                'firstname' => $res['firstname'], 'midname' => $res['midname'] ?: null, 'lastname' => $res['lastname'],
                'dob' => $res['dob'] ?: null, 'pob_city' => $res['pob_city'] ?: null, 'pob_province' => $res['pob_province'] ?: null,
                'email' => $res['email'] ?: null, 'contactno' => $res['contact_no'] ?: null,
            ];
        }
    } else {
        $a['firstname'] = trim($_POST['firstname'] ?? '');
        $a['midname'] = trim($_POST['midname'] ?? '') ?: null;
        $a['lastname'] = trim($_POST['lastname'] ?? '');
        $a['dob'] = trim($_POST['dob'] ?? '') ?: null;
        [$pob_errors, $a['pob_city'], $a['pob_province']] = pob_validate($_POST);
        $a['email'] = trim($_POST['email'] ?? '') ?: null;
        $a['contactno'] = trim($_POST['contactno'] ?? '') ?: null;

        if ($a['firstname'] === '') {
            $errors[] = 'First name is required.';
        }
        if ($a['lastname'] === '') {
            $errors[] = 'Last name is required.';
        }
        $errors = array_merge($errors, $pob_errors);
        if ($a['email'] !== null && !is_valid_email($a['email'])) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($a['dob'] !== null) {
            $dt = DateTime::createFromFormat('Y-m-d', $a['dob']);
            if (!$dt || $dt->format('Y-m-d') !== $a['dob']) {
                $errors[] = 'Date of birth is not a valid date.';
            } elseif ($dt > new DateTime()) {
                $errors[] = 'Date of birth cannot be in the future.';
            }
        }
    }

    // --- What -----------------------------------------------------------
    $doc_type = (int) ($_POST['doc_type'] ?? 0);
    $purpose_id = null;
    $purpose_text = null;
    $stmt = $pdo->prepare('SELECT doctype_name FROM document_type WHERE id = ?');
    $stmt->execute([$doc_type]);
    $doc_name = $stmt->fetchColumn();
    if ($doc_type <= 0 || $doc_name === false) {
        $errors[] = 'Please choose a document.';
    } else {
        [$purpose_errors, $purpose_id, $purpose_text] = docreq_purpose_validate($pdo, $doc_type, $_POST);
        $errors = array_merge($errors, $purpose_errors);
    }

    // --- Copies & payment -----------------------------------------------
    $copies_raw = trim((string) ($_POST['copies'] ?? ''));
    $copies = ctype_digit($copies_raw) ? (int) $copies_raw : 0;
    if ($copies < 1 || $copies > DOCREQ_WALKIN_MAX_COPIES) {
        $errors[] = 'Copies must be a whole number from 1 to ' . DOCREQ_WALKIN_MAX_COPIES . '.';
    }

    $payment_types = docreq_walkin_payment_types($pdo);
    $payment_type = (int) ($_POST['payment_type'] ?? 0);
    if (!isset($payment_types[$payment_type])) {
        $errors[] = 'Please choose how the fee was paid.';
    }

    $expected = ($doc_name !== false && $copies > 0) ? round(docreq_fee($doc_type) * $copies, 2) : 0.0;
    $waived = !empty($_POST['fee_waived']);
    $fee_note = trim((string) ($_POST['fee_note'] ?? ''));
    $amount_raw = trim((string) ($_POST['amount'] ?? ''));
    if ($waived) {
        $amount = 0.0;
    } elseif (preg_match('/^\d{1,6}(\.\d{1,2})?$/', $amount_raw)) {
        $amount = round((float) $amount_raw, 2);
    } else {
        $amount = null;
        $errors[] = 'Amount collected must be a peso amount, e.g. 150 or 150.00.';
    }
    if (mb_strlen($fee_note) > 255) {
        $errors[] = 'The reason can be at most 255 characters.';
    }
    $differs = $amount !== null && abs($amount - $expected) >= 0.005;
    if ($differs && $fee_note === '') {
        $errors[] = $waived
            ? 'Give a reason for waiving the fee.'
            : 'Give a reason when the amount collected differs from ₱' . number_format($expected, 2) . ' (fee × copies).';
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect($back);
    }

    $staff_id = (int) $_SESSION['user_id'];
    $stored_note = $differs ? ($waived ? 'Waived: ' : '') . $fee_note : null;

    try {
        $pdo->beginTransaction();

        $ref_code = generate_ref_code($pdo);
        $stmt = $pdo->prepare(
            'INSERT INTO document_request
                (ref_code, resident_id, channel, doc_type, payment_type, firstname, midname, lastname,
                 dob, pob_city, pob_province, email, contactno, docreq_status, docreq_purpose, purpose_id,
                 transac_status, qr_code_value, issued_at, validity_months_at_release, issued_by, fee_note, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $ref_code, $resident_id ?: null, DOCREQ_CHANNEL_WALKIN, $doc_type, $payment_type,
            $a['firstname'], $a['midname'], $a['lastname'], $a['dob'], $a['pob_city'], $a['pob_province'],
            $a['email'], $a['contactno'], docreq_status_id($pdo, DOCREQ_STATUS_COMPLETED), $purpose_text, $purpose_id,
            DOCREQ_TRANSAC_PAID, qr_code_token(), docreq_validity_months($doc_type), $staff_id, $stored_note,
        ]);
        $id = (int) $pdo->lastInsertId();

        // Revenue Records: what was actually collected, ₱0 included.
        $pdo->prepare(
            'INSERT INTO transactions (docreq_id, payment_type, firstname, midname, lastname, amount, transac_date)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        )->execute([$id, $payment_type, $a['firstname'], $a['midname'], $a['lastname'], $amount]);

        $numbers = docreq_add_copies($pdo, $id, $copies, 'original', $staff_id);

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Walk-in issuance failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while issuing the document. Nothing was saved; please try again.'], $_POST);
        redirect($back);
    }

    log_activity(
        $staff_id,
        "Issued walk-in document request {$ref_code} (#{$id}), {$copies} " . ($copies === 1 ? 'copy' : 'copies')
            . ', ₱' . number_format($amount, 2) . ($waived ? ' (fee waived)' : ($differs ? ' (amount changed)' : ''))
    );

    redirect(
        BASE_URL . '/modules/admin/document-requests/print.php?id=' . $id
            . '&from=' . $numbers[0] . '&to=' . end($numbers) . '&back=walkin',
        "Issued {$ref_code}: {$doc_name}, {$copies} " . ($copies === 1 ? 'copy' : 'copies') . '.',
        'success'
    );
}

/**
 * One more numbered copy of an issued walk-in ("Reprint, Copy n"):
 * a jammed printer, a lost copy, or a second one wanted later. Same
 * document, same validity; a new copy row with its own QR code. No fee
 * is recorded here (plan §3.2); charge it as a new issuance if one is due.
 */
function handle_reprint(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    $back_to = ($_POST['back'] ?? '') === 'view' ? 'view' : 'walkin';
    $back = BASE_URL . '/modules/admin/document-requests/' . ($back_to === 'view' ? 'view.php?id=' . $id : 'walkin.php');

    $stmt = $pdo->prepare(
        'SELECT dr.*, drs.status_name FROM document_request dr
           JOIN document_request_status drs ON drs.id = dr.docreq_status
          WHERE dr.id = ? AND dr.archive IS NULL'
    );
    $stmt->execute([$id]);
    $r = $stmt->fetch();

    if (!$r || $r['channel'] !== DOCREQ_CHANNEL_WALKIN || $r['status_name'] !== DOCREQ_STATUS_COMPLETED || $r['revoked_at'] !== null) {
        redirect($back, 'Only an issued walk-in document can be reprinted here.', 'error');
    }
    if (docreq_is_expired($r)) {
        redirect($back, 'This document\'s personal details were erased under the data retention policy, so it can\'t be reprinted. Issue a new one instead.', 'error');
    }

    try {
        $pdo->beginTransaction();
        [$copy_no] = docreq_add_copies($pdo, $id, 1, 'reprint', (int) $_SESSION['user_id']);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Reprint failed: ' . $e->getMessage());
        redirect($back, 'Something went wrong. Please try again.', 'error');
    }

    log_activity((int) $_SESSION['user_id'], "Reprinted document request {$r['ref_code']} (#{$id}), copy {$copy_no}");

    redirect(
        BASE_URL . '/modules/admin/document-requests/print.php?id=' . $id . '&from=' . $copy_no . '&to=' . $copy_no
            . ($back_to === 'walkin' ? '&back=walkin' : ''),
        "Reprinted {$r['ref_code']} as copy {$copy_no}.",
        'success'
    );
}

/**
 * Revoke an issued document (2026-10 revision, docs/DOCREQ_REVISION_PLAN.md
 * §9): a walk-in typo, a verification later found fake, or a document
 * issued by mistake. Status -> Revoked with who/when/why. Its QR codes
 * then show REVOKED on the verify page (every copy, printed or not), no
 * more copies can be printed, and the resident is told (SMS + bell).
 *
 * Not a refund: a paid online request is refunded by hand in the PayMongo
 * dashboard, and its Revenue row stays (anything with a payment is never
 * deleted).
 *
 * With `reissue` (walk-ins): after revoking, opens Walk-in Issuance with
 * the same person, document, purpose, copies and payment method filled
 * in. The new issue is a separate request and Revenue row; no SMS, since
 * the person is at the counter.
 */
function handle_revoke(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    $view = BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id;
    $reason = trim((string) ($_POST['reason'] ?? ''));
    $reissue = !empty($_POST['reissue']);

    $stmt = $pdo->prepare(
        'SELECT dr.*, drs.status_name, dt.doctype_name FROM document_request dr
           JOIN document_request_status drs ON drs.id = dr.docreq_status
           JOIN document_type dt ON dt.id = dr.doc_type
          WHERE dr.id = ? AND dr.archive IS NULL'
    );
    $stmt->execute([$id]);
    $r = $stmt->fetch();

    if (!$r || $r['status_name'] !== DOCREQ_STATUS_COMPLETED) {
        redirect($view, 'Only an issued document can be revoked.', 'error');
    }
    if ($reason === '') {
        redirect($view, 'Give a reason for revoking. It is recorded, and the resident sees it.', 'error');
    }
    if (mb_strlen($reason) > 500) {
        redirect($view, 'The reason can be at most 500 characters.', 'error');
    }
    if ($reissue && $r['channel'] !== DOCREQ_CHANNEL_WALKIN) {
        redirect($view, 'Re-issue is for walk-in documents. An online resident files a new request.', 'error');
    }

    $staff_id = (int) $_SESSION['user_id'];
    $upd = $pdo->prepare(
        'UPDATE document_request
            SET docreq_status = ?, revoked_at = NOW(), revoked_by = ?, revoke_reason = ?, date_modified = NOW()
          WHERE id = ? AND docreq_status = ?'
    );
    $upd->execute([
        docreq_status_id($pdo, DOCREQ_STATUS_REVOKED), $staff_id, $reason,
        $id, docreq_status_id($pdo, DOCREQ_STATUS_COMPLETED),
    ]);
    if ($upd->rowCount() === 0) {
        redirect($view, 'This document changed since you loaded the page. Please check its current status.', 'error');
    }

    log_activity(
        $staff_id,
        "Revoked document request {$r['ref_code']} (#{$id})" . ($reissue ? ' for re-issue' : '') . "  reason: {$reason}"
    );

    if (!$reissue) {
        notify_resident_of_docreq($r, $r['doctype_name'], DOCREQ_STATUS_REVOKED, $reason);
        redirect($view, "{$r['ref_code']} revoked. Its QR codes now show it as revoked.", 'success');
    }

    // Prefill Walk-in Issuance through the same flash the form already reads
    // after a failed submit (no errors, just values). A linked resident is
    // passed by id so their details are re-read; walkin.php drops it if they
    // can no longer be autofilled.
    $prefill = [
        'doc_type'       => (string) $r['doc_type'],
        'purpose_choice' => $r['purpose_id'] !== null ? (string) $r['purpose_id'] : DOCREQ_PURPOSE_OTHER,
        'purpose_other'  => $r['purpose_id'] !== null ? '' : (string) $r['docreq_purpose'],
        'copies'         => (string) max(1, count(array_filter(docreq_copies($pdo, $id), fn ($c) => $c['kind'] === 'original'))),
        'payment_type'   => (string) $r['payment_type'],
    ];
    if ($r['resident_id'] !== null && docreq_walkin_resident($pdo, (int) $r['resident_id'])) {
        $prefill['resident_id'] = (string) $r['resident_id'];
    } else {
        foreach (['firstname', 'midname', 'lastname', 'dob', 'pob_city', 'pob_province', 'email', 'contactno'] as $f) {
            $prefill[$f] = (string) ($r[$f] ?? '');
        }
    }
    flash_form_errors([], $prefill);

    redirect(
        BASE_URL . '/modules/admin/document-requests/walkin.php',
        "{$r['ref_code']} revoked. Correct the details below and issue it again.",
        'success'
    );
}

/**
 * One more printable copy on an online document (plan §6): a resident's
 * print failed or a copy was spoiled. copies_granted + 1, with the reason
 * logged. The resident prints it from the portal like any other copy.
 */
function handle_grant_copy(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    $view = BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id;
    $reason = trim((string) ($_POST['reason'] ?? ''));

    $stmt = $pdo->prepare(
        'SELECT dr.ref_code, dr.channel, drs.status_name FROM document_request dr
           JOIN document_request_status drs ON drs.id = dr.docreq_status
          WHERE dr.id = ? AND dr.archive IS NULL'
    );
    $stmt->execute([$id]);
    $r = $stmt->fetch();

    if (!$r || $r['channel'] !== DOCREQ_CHANNEL_ONLINE || $r['status_name'] !== DOCREQ_STATUS_COMPLETED) {
        redirect($view, 'Extra copies can only be granted on an issued online document.', 'error');
    }
    if ($reason === '' || mb_strlen($reason) > 255) {
        redirect($view, 'Give a short reason (up to 255 characters) for the extra copy.', 'error');
    }

    $pdo->prepare('UPDATE document_request SET copies_granted = copies_granted + 1, date_modified = NOW() WHERE id = ?')
        ->execute([$id]);

    log_activity((int) $_SESSION['user_id'], "Granted extra copy on document request {$r['ref_code']} (#{$id})  reason: {$reason}");

    redirect($view, "Granted one extra copy on {$r['ref_code']}.", 'success');
}
