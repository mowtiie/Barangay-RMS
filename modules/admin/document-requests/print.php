<?php
/**
 * =====================================================================
 * PRINT RELEASED DOCUMENT — modules/admin/document-requests/print.php
 * =====================================================================
 * A print-ready sheet for a Completed request, carrying the QR code
 * that links to the public verification page (MODULE_SPEC.md 2.3).
 * The actual sheet markup lives in includes/document-print.php — shared
 * with the resident's own download.php (Phase 7A) so the letterhead
 * only exists in one place.
 *
 * Role: same as the rest of the module (Admin / Chairman / Secretary).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/qr.php';
require_once __DIR__ . '/../../../includes/document-print.php';

require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Missing request id.');
}

$stmt = $pdo->prepare(
    "SELECT dr.*, dt.doctype_name, drs.status_name
     FROM document_request dr
     LEFT JOIN document_type dt ON dr.doc_type = dt.id
     LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
     WHERE dr.id = ? AND dr.archive IS NULL"
);
$stmt->execute([$id]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    die('Document request not found or archived.');
}

if ($r['status_name'] !== DOCREQ_STATUS_COMPLETED || empty($r['qr_code_value'])) {
    http_response_code(409);
    die('This request has not been released yet — nothing to print.');
}

render_document_printout($r, 'view.php?id=' . $id);
