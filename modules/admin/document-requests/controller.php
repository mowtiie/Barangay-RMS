<?php
/**
 * =====================================================================
 * DOCUMENT REQUESTS CONTROLLER  modules/admin/document-requests/controller.php
 * =====================================================================
 * The ONLY staff-side file in this module that writes to the database.
 * Same shape as the Resident Records reference controller: POST-only,
 * CSRF-checked, permission-checked per action, dispatched by ?action=.
 * Every branch calls log_activity() after a successful write (Audit Trail).
 *
 * Since the 2026-10 revision (docs/plans/DOCREQ_REVISION_PLAN.md) staff no
 * longer review requests: online requests are issued automatically
 * (modules/resident/document-request/controller.php and the PayMongo
 * webhook), walk-ins are issued on the spot here. The old edit / advance /
 * reject actions were removed in Phase 5.
 *
 * Actions:
 *   issue_walkin  (Phase 3) Walk-in Issuance: issue a document on the
 *              spot  Completed immediately, QR + validity + N numbered
 *              copies + the Revenue row for the amount actually collected,
 *              in one transaction  then print.
 *   reprint   (Phase 3) one more numbered copy of an issued walk-in.
 *   revoke    (Phase 4) cancel an issued document, with a reason: status
 *              Revoked, its QR codes show REVOKED, no more copies, the
 *              resident is told. With `reissue`, then opens Walk-in
 *              Issuance prefilled with the same person/document/purpose.
 *   grant_copy (Phase 4) one more printable copy on an online document.
 *   archive   soft-delete a request that was never issued (e.g. an online
 *              one left Awaiting Payment); an issued one is revoked instead.
 *
 * NOTIFICATION: revoking calls notify_resident_of_docreq()
 * (includes/document-online.php): SMS via send_sms_notification() (logs to
 * `sms_log`, a real text only if Semaphore is configured) plus the portal
 * bell's unseen flag.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/input-validation.php'; // shared name / contact rules (2026-10)
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/qr.php';
require_once __DIR__ . '/../../../includes/document-online.php'; // notify_resident_of_docreq() (2026-10 revision; loads sms-helper)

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
    case 'archive':
        require_permission('document_requests.revoke'); // unissued requests only; the same people who cancel documents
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
 * Walk-in Issuance (2026-10 revision, docs/plans/DOCREQ_REVISION_PLAN.md §3.2).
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
    $res = null;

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

        // Same shared rules the Resident Records form uses (includes/input-validation.php).
        foreach ([
            input_name_error('First name', $a['firstname']),
            input_name_error('Middle name', $a['midname'], false),
            input_name_error('Last name', $a['lastname']),
        ] as $problem) {
            if ($problem !== null) {
                $errors[] = $problem;
            }
        }
        [$contact_error, $contact] = input_contact_check($a['contactno']);
        if ($contact_error !== null) {
            $errors[] = $contact_error;
        } else {
            $a['contactno'] = $contact;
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

    // --- Details printed on the document (2026-10, includes/document-details.php)
    // A picked resident's come from Resident Records; a typed-in walk-in's
    // as entered (no photo: only a Resident Records photo is trusted).
    $doc_name_s = (string) $doc_name;
    if ($res) {
        $details = docreq_details_from_resident($res, $doc_name_s);
    } else {
        $sex = trim((string) ($_POST['sex'] ?? ''));
        $civil = trim((string) ($_POST['civil_status'] ?? ''));
        if ($sex !== '' && !in_array($sex, DOCREQ_SEX_OPTIONS, true)) {
            $errors[] = 'Please choose a valid sex.';
        }
        if ($civil !== '' && !in_array($civil, DOCREQ_CIVIL_STATUS_OPTIONS, true)) {
            $errors[] = 'Please choose a valid civil status.';
        }
        $details = [
            'address'      => docreq_format_address(mb_substr(trim((string) ($_POST['house_no'] ?? '')), 0, 50), mb_substr(trim((string) ($_POST['sitio'] ?? '')), 0, 50)) ?: null,
            'sex'          => in_array($sex, DOCREQ_SEX_OPTIONS, true) ? $sex : null,
            'civil_status' => in_array($civil, DOCREQ_CIVIL_STATUS_OPTIONS, true) ? $civil : null,
            'photo_path'   => null,
        ];
    }
    [$emergency_errors, $emergency_name, $emergency_contact] = docreq_emergency_validate($_POST, $doc_name_s);
    $errors = array_merge($errors, $emergency_errors);

    // A Clearance says "no pending case", and per the Punong Barangay a
    // respondent in an unsettled blotter case can't get one. Blotter parties
    // are names only, so the one way past a match is staff confirming the
    // applicant is a different person with the same name. The confirmation
    // names the exact cases shown (a case filed since then asks again), and
    // the case numbers go to the Audit Trail.
    $blotter_override = [];
    if ($doc_name_s === DOCREQ_DOCTYPE_CLEARANCE
        && ($blotters = docreq_pending_blotters($pdo, (string) ($a['firstname'] ?? ''), (string) ($a['lastname'] ?? '')))) {
        $ids = array_map(fn ($b) => $b['id'], $blotters);
        $confirmed = array_map('intval', explode(',', (string) ($_POST['blotter_different_person'] ?? '')));
        if (array_diff($ids, $confirmed)) {
            $refs = implode(', ', array_map(fn ($b) => '#' . $b['id'] . ' (' . $b['status'] . ')', $blotters));
            $errors[] = 'A Barangay Clearance can\'t be issued to a respondent in an unsettled blotter case, and this name matches '
                . count($blotters) . ' such case' . (count($blotters) === 1 ? '' : 's') . ": {$refs}."
                . ' Settle the case first, or, if Blotter Records show the applicant is a different person with the same name, tick the confirmation below.';
            $_POST['blotter_match'] = implode(',', $ids);
        } else {
            $blotter_override = $ids;
        }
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
                 dob, pob_city, pob_province, address, sex, civil_status, photo_path, emergency_name, emergency_contact,
                 email, contactno, docreq_status, docreq_purpose, purpose_id,
                 transac_status, qr_code_value, issued_at, validity_months_at_release, signatory_id, issued_by, fee_note, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $ref_code, $resident_id ?: null, DOCREQ_CHANNEL_WALKIN, $doc_type, $payment_type,
            $a['firstname'], $a['midname'], $a['lastname'], $a['dob'], $a['pob_city'], $a['pob_province'],
            $details['address'], $details['sex'], $details['civil_status'], $details['photo_path'], $emergency_name, $emergency_contact,
            $a['email'], $a['contactno'], docreq_status_id($pdo, DOCREQ_STATUS_COMPLETED), $purpose_text, $purpose_id,
            DOCREQ_TRANSAC_PAID, qr_code_token(), docreq_validity_months($doc_type), current_signatory_id($pdo), $staff_id, $stored_note,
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
            . ($blotter_override ? '; staff confirmed applicant is not the respondent in blotter #' . implode(', #', $blotter_override) : '')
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
    // No new copies of an expired document (plan D5e), same rule as the
    // resident's own "Print a copy".
    if (docreq_is_past_validity(docreq_valid_until($r))) {
        redirect($back, 'This document has passed its validity period, so it can\'t be reprinted. Issue a new one instead.', 'error');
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
 * Revoke an issued document (2026-10 revision, docs/plans/DOCREQ_REVISION_PLAN.md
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
