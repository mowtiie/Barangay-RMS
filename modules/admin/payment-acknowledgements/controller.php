<?php
/**
 * =====================================================================
 * PAYMENT ACKNOWLEDGEMENT CONTROLLER  modules/admin/payment-acknowledgements/controller.php
 * =====================================================================
 * action=resend  email a resident's Electronic Payment Acknowledgement
 * again (includes/payment-acknowledgement.php). Always to the resident's
 * CURRENT account email, never an address typed in here, so this can't
 * be used to send a resident's payment details elsewhere. Sent right
 * away (staff are waiting for the result); if that fails, the queue
 * retries it like any other email. Logged to the Audit Trail.
 *
 * Gated by the parent record's own permission (payment_ack_permission()):
 * document_requests.view or court_reservations.manage.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/payment-acknowledgement.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . admin_landing_url());
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$kind = (string) ($_POST['type'] ?? '');
if (!in_array($kind, PAYMENT_ACK_KINDS, true)) {
    http_response_code(400);
    die('Unknown acknowledgement type.');
}

switch ($_GET['action'] ?? '') {
    case 'resend':
        require_permission(payment_ack_permission($kind, 'resend'));
        handle_resend($kind);
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function handle_resend(string $kind): void
{
    global $pdo;

    $id = (int) ($_POST['id'] ?? 0);
    $back = $kind === 'docreq'
        ? BASE_URL . '/modules/admin/document-requests/view.php?id=' . $id
        : BASE_URL . '/modules/admin/court-reservations/view.php?id=' . $id;

    $a = $id > 0 ? payment_ack_load($pdo, $kind, $id) : null;
    if ($a === null) {
        redirect($back, 'There is no online payment on record to acknowledge.', 'error');
    }

    if (payment_ack_recipient($pdo, $a['resident_id'], $a['request_email']) === null) {
        redirect($back, 'The resident has no email address on file, so the acknowledgement can\'t be emailed.', 'error');
    }

    $email_id = payment_ack_queue($pdo, $kind, $a['txn_id'], (int) $_SESSION['user_id']);
    if ($email_id === null) {
        redirect($back, 'Something went wrong while queuing the email. Please try again.', 'error');
    }

    $record = $kind === 'docreq' ? 'document request' : 'court reservation';
    log_activity((int) $_SESSION['user_id'], "Resent payment acknowledgement for {$record} #{$id} (email #{$email_id})");

    $status = email_send_row($pdo, $email_id);
    if ($status === EMAIL_STATUS_SENT) {
        redirect($back, 'Payment acknowledgement emailed to the resident.', 'success');
    }
    if ($status === EMAIL_STATUS_LOGGED) {
        redirect($back, 'Email sending isn\'t set up on this server, so a preview copy was saved instead of sending.', 'error');
    }
    redirect($back, 'The email couldn\'t be sent right now. It will be retried automatically; check the status below.', 'error');
}
