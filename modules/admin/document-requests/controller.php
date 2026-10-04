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
 *   add       create a walk-in request (channel 'walkin', resident_id
 *              NULL, status Submitted, generated ref_code)
 *   edit      fix applicant/purpose/payment before release (blocked
 *              once Completed)
 *   advance   forward-only status step: Submitted -> Evaluation, or
 *              Evaluation -> Completed. Completing a request also
 *              generates its QR verification token, marks the fee Paid,
 *              and writes the transactions (Revenue Records) row  all
 *              three in one DB transaction so they can't half-happen.
 *   reject    the request won't be issued: soft-archive it, with the
 *              reason recorded in the activity log.
 *   archive   plain soft-delete from the detail page.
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
    case 'add':
        require_permission('document_requests.add');
        handle_add();
        break;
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
 * @param string $status   'Evaluation' | 'Completed' | 'Rejected'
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

function handle_add(): void
{
    global $pdo;

    [$errors, $d] = validate_docreq_input($_POST);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/document-requests/form.php');
    }

    try {
        $submitted_id = docreq_status_id($pdo, DOCREQ_STATUS_SUBMITTED);

        // Retry once on the astronomically unlikely event that a
        // concurrent insert grabbed the same ref_code between our
        // uniqueness check and this INSERT (the UNIQUE constraint would
        // throw; we re-roll and try again).
        for ($try = 0; $try < 2; $try++) {
            $ref_code = generate_ref_code($pdo);
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO document_request
                        (ref_code, resident_id, channel, doc_type, payment_type, firstname, midname, lastname,
                         dob, pob_city, pob_province, email, contactno, docreq_status, docreq_purpose, purpose_id, transac_status, date_added)
                     VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
                );
                $stmt->execute([
                    $ref_code, DOCREQ_CHANNEL_WALKIN, $d['doc_type'], $d['payment_type'], $d['firstname'], $d['midname'], $d['lastname'],
                    $d['dob'], $d['pob_city'], $d['pob_province'], $d['email'], $d['contactno'], $submitted_id, $d['docreq_purpose'], $d['purpose_id'],
                    DOCREQ_TRANSAC_PENDING,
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

        log_activity(
            (int) $_SESSION['user_id'],
            "Added walk-in document request {$ref_code} (#{$new_id})"
        );

        redirect(
            BASE_URL . '/modules/admin/document-requests/view.php?id=' . $new_id,
            "Walk-in request created. Reference code: {$ref_code}",
            'success'
        );
    } catch (PDOException $e) {
        error_log('Add document request failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/document-requests/form.php');
    }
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

    $stmt = $pdo->prepare('SELECT ref_code FROM document_request WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $req = $stmt->fetch();

    if (!$req) {
        http_response_code(404);
        die('Document request not found or already archived.');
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
