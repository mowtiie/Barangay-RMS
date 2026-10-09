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

// Numbered copies (2026-10 revision, Phase 5  docs/plans/DOCREQ_REVISION_PLAN.md
// §6). A request issued under the revision has a copy limit; each print is
// a copy made by controller.php?action=print_copy, and this page only
// shows that copy. It can be reopened for DOCREQ_COPY_REOPEN_MINUTES (a
// cancelled print dialog, a jammed printer); after that, another print is
// another copy. A pre-revision request (no limit) keeps its single sheet.
if ($r['copies_allowed'] !== null) {
    require_once __DIR__ . '/../../../includes/document-online.php';

    $copy_no = (int) ($_GET['copy'] ?? 0);
    $c = $pdo->prepare(
        'SELECT dc.*, (SELECT COUNT(*) FROM document_copies o WHERE o.docreq_id = dc.docreq_id AND o.kind = \'original\') AS originals
           FROM document_copies dc
          WHERE dc.docreq_id = ? AND dc.copy_no = ? AND dc.printed_by_resident = ?'
    );
    $c->execute([$id, $copy_no, (int) $_SESSION['user_id']]);
    $copy = $c->fetch();

    if (!$copy) {
        redirect('view.php?id=' . $id, 'Use "Print a copy" to print this document.', 'error');
    }
    if (strtotime($copy['printed_at']) < time() - DOCREQ_COPY_REOPEN_MINUTES * 60) {
        redirect(
            'view.php?id=' . $id,
            'Copy ' . $copy_no . ' was printed more than ' . DOCREQ_COPY_REOPEN_MINUTES . ' minutes ago, so it can\'t be reopened. Use "Print a copy" if you need another (it counts as a new copy).',
            'error'
        );
    }

    render_document_printout($r, 'view.php?id=' . $id, [$copy], (int) $r['copies_allowed']);
    exit;
}

render_document_printout($r, 'view.php?id=' . $id);
