<?php
/**
 * =====================================================================
 * PRINT RELEASED DOCUMENT  modules/admin/document-requests/print.php
 * =====================================================================
 * A print-ready sheet for a Completed request, carrying the QR code
 * that links to the public verification page (MODULE_SPEC.md 2.3).
 * The actual sheet markup lives in includes/document-print.php  shared
 * with the resident's own download.php (Phase 7A) so the letterhead
 * only exists in one place.
 *
 * Access: document_requests.view (the request list) OR
 * document_walkin.issue (Walk-in Issuance prints straight here).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/qr.php';
require_once __DIR__ . '/../../../includes/document-print.php';

require_any_permission(['document_requests.view', 'document_walkin.issue']);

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
    die('This request has not been released yet  nothing to print.');
}

// Data retention: past docreq_retention_days() the request's personal details
// are erased (includes/data-retention.php), so a reprint would be incomplete.
if (docreq_is_expired($r)) {
    http_response_code(410);
    die('This document was released more than ' . docreq_retention_days() . ' days ago; its personal details were erased under the data retention policy, so it can no longer be reprinted. File a new request to issue another copy.');
}

// Numbered copies (2026-10 revision): ?from=&to= prints exactly that
// range  what Walk-in Issuance and Reprint redirect here with, so the
// print job matches the copy rows just recorded. With no range, every
// copy already recorded is shown again (same numbers and QR codes, no new
// rows). A pre-revision request has no copy rows and prints its single
// legacy sheet.
$from = isset($_GET['from']) ? (int) $_GET['from'] : null;
$to = isset($_GET['to']) ? (int) $_GET['to'] : null;
$copies = ($from !== null && $to !== null && $from >= 1 && $to >= $from)
    ? docreq_copies($pdo, $id, $from, $to)
    : docreq_copies($pdo, $id);

// Back to wherever the copies came from: the walk-in counter for a
// walk-in printed from there, else the request's detail page.
$back = ($_GET['back'] ?? '') === 'walkin' ? 'walkin.php' : 'view.php?id=' . $id;

render_document_printout($r, $back, $copies);
