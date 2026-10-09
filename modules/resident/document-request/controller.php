<?php
/**
 * =====================================================================
 * DOCUMENT REQUEST CONTROLLER (resident side)  modules/resident/document-request/controller.php
 * =====================================================================
 * The only resident-side file that writes to document_request. POST-only,
 * CSRF-checked, resident-gated, verification re-checked against the live
 * row. 2026-10 revision, Phase 5 (docs/plans/DOCREQ_REVISION_PLAN.md §3.1, §6, §7):
 * no staff review, the document is issued instantly.
 *
 * Actions (?action=):
 *   (none)      submit a request. Applicant details are copied from the
 *               resident's own verified record (plan D2); anything posted
 *               for them is ignored. Refused if the same document +
 *               purpose is still valid with copies left, or awaiting
 *               payment (plan §7). A free document is issued on the spot;
 *               a paid one is saved as Awaiting Payment with a PayMongo
 *               link, and the webhook issues it once payment is confirmed.
 *               PayMongo only (plan D1): if the link can't be created the
 *               request is deleted again, never left unpaid.
 *   print_copy  print one numbered copy (counts against the limit; row
 *               locked so a double-click can't spend two)
 *   cancel      withdraw a request still Awaiting Payment
 *
 * Every action is logged with log_resident_activity() (plan §10).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-online.php';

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
$action = $_GET['action'] ?? '';

// Printing and cancelling what you already have stays open even if the
// e-service is switched off; only NEW requests are gated (same rule as the
// tracker / view pages, module 2.8.4).
if ($action === '') {
    require_feature('eservice.document_request');
}

$stmt = $pdo->prepare(
    'SELECT id, firstname, midname, lastname, dob, pob_city, pob_province, email, contact_no, verification_status,
            house_no, sitio, gender, civil_status, image
       FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([$resident_id]);
$resident = $stmt->fetch();

if (!$resident || $resident['verification_status'] !== VERIFICATION_VERIFIED) {
    redirect(
        BASE_URL . '/modules/resident/document-request/index.php',
        'Your account is not currently verified, so this could not be done.',
        'error'
    );
}

switch ($action) {
    case '':
        handle_submit($resident);
        break;
    case 'print_copy':
        handle_print_copy($resident_id);
        break;
    case 'cancel':
        handle_cancel($resident_id);
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function handle_submit(array $resident): void
{
    global $pdo;

    $form = BASE_URL . '/modules/resident/document-request/index.php';
    $resident_id = (int) $resident['id'];
    $errors = [];

    $doc_type = (int) ($_POST['doc_type'] ?? 0);
    $doc_name = null;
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

    if (!$errors) {
        $avail = docreq_online_availability($doc_type);
        if (!$avail['ok']) {
            $errors[] = $doc_name . ' can\'t be requested online right now. ' . $avail['message'];
        }
    }

    // 2026-10 printed-document redesign (includes/document-details.php):
    // the Barangay ID's emergency contact, and the Clearance's blotter
    // check. A same-name open blotter sends them to the hall, where staff
    // decide; it may be someone else with the same name.
    [$emergency_errors, $emergency_name, $emergency_contact] = $doc_name !== false
        ? docreq_emergency_validate($_POST, (string) $doc_name) : [[], null, null];
    $errors = array_merge($errors, $emergency_errors);
    if (!$errors && $doc_name === DOCREQ_DOCTYPE_CLEARANCE
        && docreq_pending_blotters($pdo, $resident['firstname'], $resident['lastname'])) {
        $errors[] = 'We can\'t issue a Barangay Clearance online for you right now. Please visit the barangay hall, where staff will check your records and issue it there.';
    }

    if (!$errors) {
        $block = docreq_duplicate_block($pdo, $resident_id, $doc_type, $purpose_id, $purpose_text);
        if ($block !== null) {
            $errors[] = $block['kind'] === 'awaiting'
                ? "You already have this request waiting for payment (ref {$block['ref']}). Complete or cancel it from My Documents first."
                : "You already have a valid {$doc_name} for this purpose (ref {$block['ref']}) with copies left. Print another copy from My Documents instead.";
        }
    }

    if ($errors) {
        flash_form_errors($errors, $_POST);
        redirect($form);
    }

    $fee = docreq_fee($doc_type);
    $free = $fee <= 0;
    $paymongo_id = payment_type_id($pdo, PAYMENT_TYPE_PAYMONGO);
    $details = docreq_details_from_resident($resident, (string) $doc_name);

    try {
        $pdo->beginTransaction();

        $ref_code = generate_ref_code($pdo);
        $pdo->prepare(
            'INSERT INTO document_request
                (ref_code, resident_id, channel, doc_type, payment_type, firstname, midname, lastname,
                 dob, pob_city, pob_province, address, sex, civil_status, photo_path, emergency_name, emergency_contact,
                 email, contactno, docreq_status, docreq_purpose, purpose_id,
                 transac_status, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        )->execute([
            $ref_code, $resident_id, DOCREQ_CHANNEL_ONLINE, $doc_type, $free ? null : $paymongo_id,
            $resident['firstname'], $resident['midname'] ?: null, $resident['lastname'], $resident['dob'] ?: null,
            $resident['pob_city'] ?: null, $resident['pob_province'] ?: null,
            $details['address'], $details['sex'], $details['civil_status'], $details['photo_path'], $emergency_name, $emergency_contact,
            $resident['email'] ?: null,
            $resident['contact_no'] ?: null, docreq_status_id($pdo, DOCREQ_STATUS_AWAITING_PAYMENT),
            $purpose_text, $purpose_id, DOCREQ_TRANSAC_PENDING,
        ]);
        $id = (int) $pdo->lastInsertId();

        if ($free) {
            // Free: issued now. Revenue still gets a ₱0 row (a free document
            // is still logged in Revenue Records, MODULE_SPEC 2.6.1).
            docreq_issue_online($pdo, $id, $doc_type, DOCREQ_TRANSAC_PAID);
            $pdo->prepare(
                'INSERT INTO transactions (docreq_id, payment_type, firstname, midname, lastname, amount, transac_date)
                 VALUES (?, NULL, ?, ?, ?, 0, NOW())'
            )->execute([$id, $resident['firstname'], $resident['midname'] ?: null, $resident['lastname']]);
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Resident document request failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while submitting your request. Please try again.'], $_POST);
        redirect($form);
    }

    log_resident_activity($resident_id, "Submitted document request {$ref_code} (#{$id})");

    if ($free) {
        log_resident_activity($resident_id, "Issued document request {$ref_code} (#{$id}) (no fee)");
        redirect(
            BASE_URL . '/modules/resident/document-request/view.php?id=' . $id,
            "Your {$doc_name} is ready (reference {$ref_code}). Print your copies below.",
            'success'
        );
    }

    $link = create_payment_link($fee, $doc_name . ' fee - ' . BARANGAY_NAME . ' (Ref ' . $ref_code . ')', $ref_code);
    if (!empty($link['ok'])) {
        $pdo->prepare('UPDATE document_request SET paymongo_link_id = ?, paymongo_checkout_url = ?, date_modified = NOW() WHERE id = ?')
            ->execute([$link['link_id'], $link['checkout_url'], $id]);
        // To the request page, not straight to PayMongo: Links has no return
        // URL, so its "Complete payment" button opens checkout in a new tab
        // and this tab is where the resident sees the document appear.
        redirect(
            BASE_URL . '/modules/resident/document-request/view.php?id=' . $id,
            "Request saved (reference {$ref_code}). Pay ₱" . number_format($fee, 2) . ' below and your document is issued as soon as the payment goes through.',
            'success'
        );
    }

    // No pay-at-the-counter fallback (plan D1): remove it rather than leave
    // an unpaid request that would block a retry under the duplicate rule.
    error_log("Resident document request #{$id} (ref {$ref_code}): PayMongo link creation failed  " . ($link['error'] ?? 'unknown') . '. Request removed.');
    $pdo->prepare('DELETE FROM document_request WHERE id = ? AND docreq_status = ?')
        ->execute([$id, docreq_status_id($pdo, DOCREQ_STATUS_AWAITING_PAYMENT)]);
    log_resident_activity($resident_id, "Document request {$ref_code} (#{$id}) withdrawn automatically: online payment could not be started");

    flash_form_errors(['We couldn\'t start the online payment just now, so nothing was saved. Please try again in a moment, or request it at the barangay hall.'], $_POST);
    redirect($form);
}

/**
 * One numbered copy (plan D5a): checked and counted under a row lock, so
 * two clicks can't both pass the "copies left" check. Copies within the
 * frozen limit are 'original' ("Copy 2 of 3"); ones staff granted beyond
 * it are 'granted'. Then opens the printout for that copy.
 */
function handle_print_copy(int $resident_id): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    $view = BASE_URL . '/modules/resident/document-request/view.php?id=' . $id;

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'SELECT dr.*, s.status_name FROM document_request dr
               JOIN document_request_status s ON s.id = dr.docreq_status
              WHERE dr.id = ? AND dr.resident_id = ? AND dr.archive IS NULL
              FOR UPDATE'
        );
        $stmt->execute([$id, $resident_id]);
        $r = $stmt->fetch();
        if (!$r) {
            $pdo->rollBack();
            http_response_code(404);
            die('Request not found.');
        }

        $cnt = $pdo->prepare('SELECT COUNT(*) FROM document_copies WHERE docreq_id = ?');
        $cnt->execute([$id]);
        $used = (int) $cnt->fetchColumn();
        $state = docreq_print_state($r, $used);
        if (!$state['can']) {
            $pdo->rollBack();
            redirect($view, $state['reason'], 'error');
        }

        $kind = $used < (int) $r['copies_allowed'] ? 'original' : 'granted';
        [$copy_no] = docreq_add_copies($pdo, $id, 1, $kind, null, $resident_id);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Resident print copy failed: ' . $e->getMessage());
        redirect($view, 'Something went wrong. Please try again; no copy was used.', 'error');
    }

    log_resident_activity($resident_id, "Printed copy {$copy_no}" . ($kind === 'granted' ? ' (extra, granted by staff)' : '') . " of document request {$r['ref_code']} (#{$id})");

    redirect(BASE_URL . '/modules/resident/document-request/download.php?id=' . $id . '&copy=' . $copy_no);
}

/** Withdraw a request still waiting for payment (nothing was issued or paid). */
function handle_cancel(int $resident_id): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    $upd = $pdo->prepare(
        'UPDATE document_request SET archive = NOW(), date_modified = NOW()
          WHERE id = ? AND resident_id = ? AND archive IS NULL AND docreq_status = ?
            AND NOT EXISTS (SELECT 1 FROM transactions t WHERE t.docreq_id = document_request.id)'
    );
    $upd->execute([$id, $resident_id, docreq_status_id($pdo, DOCREQ_STATUS_AWAITING_PAYMENT)]);

    if ($upd->rowCount() === 0) {
        redirect(BASE_URL . '/modules/resident/document-request/view.php?id=' . $id, 'Only a request still waiting for payment can be cancelled.', 'error');
    }

    $ref = $pdo->prepare('SELECT ref_code FROM document_request WHERE id = ?');
    $ref->execute([$id]);
    log_resident_activity($resident_id, 'Cancelled document request ' . $ref->fetchColumn() . " (#{$id}) before paying");

    redirect(BASE_URL . '/modules/resident/document-request/index.php?tab=documents', 'Request cancelled.', 'success');
}
