<?php
/**
 * =====================================================================
 * PAYMENT ACKNOWLEDGEMENT (staff side)
 * modules/admin/payment-acknowledgements/view.php?type=docreq|court&id=
 * =====================================================================
 * Printable copy of a resident's Electronic Payment Acknowledgement
 * (includes/payment-acknowledgement.php). Opened from the "Payment
 * acknowledgement" panel on a document request / court reservation.
 * Gated by the parent record's own view permission.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/payment-acknowledgement.php';

require_login();

$kind = (string) ($_GET['type'] ?? '');
if (!in_array($kind, PAYMENT_ACK_KINDS, true)) {
    http_response_code(400);
    die('Unknown acknowledgement type.');
}
require_permission(payment_ack_permission($kind, 'view'));

$a = payment_ack_load($pdo, $kind, (int) ($_GET['id'] ?? 0));
if ($a === null) {
    http_response_code(404);
    die('No online payment on record for this request.');
}

render_payment_ack_page($a);
