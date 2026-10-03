<?php
/**
 * =====================================================================
 * PAYMENT ACKNOWLEDGEMENT (resident side)
 * modules/resident/payment-acknowledgement.php?type=docreq|court&id=
 * =====================================================================
 * The resident's own copy of the Electronic Payment Acknowledgement that
 * was emailed after a PayMongo payment (includes/payment-acknowledgement.php),
 * so it is never lost with the email. Linked from the request view and
 * My Reservations, and from the email itself.
 *
 * Ownership is checked against the logged-in resident; "not yours" and
 * "doesn't exist" both get the same 404.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/payment-acknowledgement.php';

require_resident_login();

$kind = (string) ($_GET['type'] ?? '');
$id = (int) ($_GET['id'] ?? 0);

$a = (in_array($kind, PAYMENT_ACK_KINDS, true) && $id > 0) ? payment_ack_load($pdo, $kind, $id) : null;

if ($a === null || $a['resident_id'] !== (int) $_SESSION['user_id']) {
    http_response_code(404);
    die('Payment acknowledgement not found.');
}

render_payment_ack_page($a);
