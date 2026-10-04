<?php
/**
 * =====================================================================
 * DOWNLOAD DOCUMENT (resident side)  modules/resident/document-request/download.php
 * =====================================================================
 * The resident's own copy of a released document  same printable
 * sheet the staff side prints from (includes/document-print.php), just
 * gated by ownership instead of a staff role. "Download" here means a
 * browser print-to-PDF of this page (window.print() fires automatically,
 * see the shared template) rather than a server-generated PDF file 
 * no PDF library is part of this stack (CLAUDE.md: no framework/
 * Composer-heavy stack).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/qr.php';
require_once __DIR__ . '/../../../includes/document-print.php';

require_resident_login();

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
     WHERE dr.id = ? AND dr.resident_id = ? AND dr.archive IS NULL"
);
$stmt->execute([$id, (int) $_SESSION['user_id']]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    die('Request not found.');
}

if ($r['status_name'] !== DOCREQ_STATUS_COMPLETED || empty($r['qr_code_value'])) {
    http_response_code(409);
    die('This request has not been released yet  nothing to download.');
}

// A walk-in issued to this resident (picked from Resident Records at the
// counter) shows in their portal read-only: its numbered copies were
// printed at the barangay hall, and a download here would be an
// unnumbered, unlimited extra (2026-10 revision, plan D15).
if ($r['channel'] === DOCREQ_CHANNEL_WALKIN) {
    http_response_code(403);
    die('This document was issued at the barangay hall, and its copies were printed there. For another copy, ask at the barangay hall.');
}

// Data retention: the downloadable copy expires docreq_retention_days() after
// release, when its personal details are erased (includes/data-retention.php).
if (docreq_is_expired($r)) {
    http_response_code(410);
    die('The download period for this document has ended and its details were erased under the data retention policy. Please file a new request if you need another copy.');
}

render_document_printout($r, 'view.php?id=' . $id);
