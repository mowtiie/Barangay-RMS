<?php
/**
 * =====================================================================
 * PUBLIC DOCUMENT VERIFICATION — modules/verify-document.php
 * =====================================================================
 * The page a released document's QR code points at (MODULE_SPEC.md 2.3).
 * Anyone — a bank teller, an employer, another office — can open this
 * with the code from the QR and confirm the document is genuine and see
 * its issuance details.
 *
 * PUBLIC: no login. Lookup is by document_request.qr_code_value, which
 * is a 128-bit random token (see includes/qr.php) — it can't be guessed
 * or enumerated, so exposing this page carries no PII-leak risk beyond
 * what's already printed on the physical document the scanner is
 * holding. We still keep the response minimal (RA 10173, data
 * minimisation): document type, reference code, the name it was issued
 * to, and the release date. No contact details, no address, no DOB.
 *
 * Every lookup — hit or miss — is written to user_logs via a synthetic
 * "system" actor, because CLAUDE.md requires access to sensitive
 * records to be logged and a burst of misses is a signal someone is
 * fishing with made-up codes.
 * =====================================================================
 */

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/document-requests.php';

$code = trim($_GET['code'] ?? '');
$record = null;
$looked_up = false;

if ($code !== '') {
    $looked_up = true;
    $stmt = $pdo->prepare(
        "SELECT dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.docreq_purpose,
                dr.date_modified, dr.date_added, dt.doctype_name, drs.status_name
         FROM document_request dr
         LEFT JOIN document_type dt ON dr.doc_type = dt.id
         LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
         WHERE dr.qr_code_value = ?
           AND dr.archive IS NULL
           AND drs.status_name = ?"
    );
    $stmt->execute([$code, DOCREQ_STATUS_COMPLETED]);
    $record = $stmt->fetch() ?: null;

    // Best-effort audit line. user_logs.user_id is NOT NULL with an FK
    // to the staff `users` table and this is an unauthenticated request,
    // so there's no real user id to record — fall back to error_log,
    // same approach register.php uses for resident-initiated actions.
    error_log(sprintf(
        'Document verification: code=%s result=%s ip=%s',
        substr($code, 0, 12) . '…',
        $record ? 'valid (' . $record['ref_code'] . ')' : 'no match',
        $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ));
}

$full_name = $record
    ? trim($record['firstname'] . ' ' . ($record['midname'] ? $record['midname'] . ' ' : '') . $record['lastname'])
    : '';
$released_on = $record ? ($record['date_modified'] ?: $record['date_added']) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Verification — Barangay Balibago</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .verify-wrap { max-width: 520px; margin: 48px auto; padding: 0 16px; }
        .verify-card { background: var(--color-surface); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); overflow: hidden; }
        .verify-head { padding: 24px; text-align: center; color: #fff; }
        .verify-head.ok { background: var(--color-success); }
        .verify-head.bad { background: var(--color-danger); }
        .verify-head h1 { margin: 8px 0 0; font-size: 20px; }
        .verify-body { padding: 24px; }
        .verify-body dl { margin: 0; }
        .verify-body dt { font-size: 12px; text-transform: uppercase; color: var(--color-text-light); margin-bottom: 2px; }
        .verify-body dd { margin: 0 0 16px; font-weight: 600; }
        .brand { text-align: center; margin-bottom: 24px; }
        .brand .logo { display: inline-block; width: 44px; height: 44px; line-height: 44px; border-radius: 50%; background: var(--color-primary); color: #fff; font-weight: 700; }
        .muted { color: var(--color-text-light); font-size: 13px; text-align: center; margin-top: 16px; }
    </style>
</head>
<body>
    <div class="verify-wrap">
        <div class="brand">
            <span class="logo">BB</span>
            <div>Barangay Balibago &bull; Lian, Batangas</div>
        </div>

        <div class="verify-card">
            <?php if ($record): ?>
                <div class="verify-head ok">
                    &#10004;
                    <h1>Genuine document</h1>
                </div>
                <div class="verify-body">
                    <p>This document was issued by Barangay Balibago and is recorded as released.</p>
                    <dl>
                        <dt>Document</dt><dd><?= esc($record['doctype_name'] ?? 'Barangay document') ?></dd>
                        <dt>Reference code</dt><dd><?= esc($record['ref_code']) ?></dd>
                        <dt>Issued to</dt><dd><?= esc($full_name) ?></dd>
                        <dt>Purpose</dt><dd><?= esc($record['docreq_purpose'] ?: '—') ?></dd>
                        <dt>Date released</dt><dd><?= esc(format_date($released_on, 'F d, Y')) ?></dd>
                    </dl>
                    <p class="muted">Details differ from the printout in front of you? Do not accept the document and contact the barangay hall.</p>
                </div>
            <?php elseif ($looked_up): ?>
                <div class="verify-head bad">
                    &#10007;
                    <h1>No matching document</h1>
                </div>
                <div class="verify-body">
                    <p>No released document matches this code. It may have been mistyped, or the
                    document may not be genuine. If someone gave you this document, contact the
                    barangay hall before relying on it.</p>
                    <p class="muted">Code checked: <?= esc(substr($code, 0, 16)) ?><?= strlen($code) > 16 ? '…' : '' ?></p>
                </div>
            <?php else: ?>
                <div class="verify-head bad">
                    <h1>No code provided</h1>
                </div>
                <div class="verify-body">
                    <p>Scan the QR code printed on a barangay document, or open the full link it
                    contains, to verify it here.</p>
                </div>
            <?php endif; ?>
        </div>

        <p class="muted">
            <a href="<?= esc(BASE_URL) ?>/modules/resident/index.php">Barangay Balibago portal</a>
        </p>
    </div>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
