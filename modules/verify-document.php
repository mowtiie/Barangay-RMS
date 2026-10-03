<?php
/**
 * =====================================================================
 * PUBLIC DOCUMENT VERIFICATION  modules/verify-document.php
 * =====================================================================
 * The page a released document's QR code points at (MODULE_SPEC.md 2.3).
 * Anyone  a bank teller, an employer, another office  can open this
 * with the code from the QR and confirm the document is genuine and see
 * its issuance details. Also reachable by typing in the short reference
 * code printed on the document (Phase 14) for anyone without a working
 * scanner  same `?code=` param either way, disambiguated by length:
 *   - 32 lowercase hex chars -> document_request.qr_code_value (what the
 *     QR encodes; a 128-bit random token  see includes/qr.php)
 *   - 6 chars -> document_request.ref_code (the short code residents
 *     already see everywhere else  tracker, Revenue Records, etc.)
 * Anything else can't be either, so it's treated as a miss without
 * touching the database.
 *
 * PUBLIC: no login. The QR path's token is unguessable, so it carries no
 * meaningful enumeration risk on its own  but ref_code is only 6 chars
 * from a 32-symbol alphabet, guessable at scale, which is what
 * document_verify_is_locked_out() (includes/document-requests.php) exists
 * to bound. We still keep the response minimal either way (RA 10173, data minimisation):
 * document type, reference code, the name it was issued to, and the
 * release date. No contact details, no address, no DOB.
 *
 * Every lookup  hit or miss  is written to error_log() (see the note
 * below on why not user_logs), and every MISS also writes a row to
 * document_verify_attempts so a burst of wrong guesses from one IP gets
 * throttled before it can enumerate real documents.
 * =====================================================================
 */

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/document-requests.php';

// Rate limiting (document_verify_is_locked_out() / record_failed_document_verify() /
// clear_document_verify_attempts(), DOCUMENT_VERIFY_LOCKOUT_*) now lives in
// includes/document-requests.php, shared with the chatbot's code lookup
// (modules/resident/chatbot/controller.php)  see that file's own doc
// comment for why.

$code = trim($_GET['code'] ?? '');
$record = null;
$looked_up = false;
$locked_out = false;

if ($code !== '') {
    $looked_up = true;

    if (strlen($code) === 6) {
        // Only the ref_code path is meaningfully guessable  see the
        // file header.
        $locked_out = document_verify_is_locked_out();
    }

    if ($locked_out) {
        error_log('Document verification: rate limit hit, ip=' . login_client_ip());
    } elseif (strlen($code) === 32 && ctype_xdigit($code)) {
        $stmt = $pdo->prepare(
            "SELECT dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.docreq_purpose,
                    dr.date_modified, dr.date_added, dt.doctype_name, dr.validity_months_at_release, drs.status_name
             FROM document_request dr
             LEFT JOIN document_type dt ON dr.doc_type = dt.id
             LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
             WHERE dr.qr_code_value = ?
               AND dr.archive IS NULL
               AND drs.status_name = ?"
        );
        $stmt->execute([$code, DOCREQ_STATUS_COMPLETED]);
        $record = $stmt->fetch() ?: null;
    } elseif (strlen($code) === 6) {
        $stmt = $pdo->prepare(
            "SELECT dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.docreq_purpose,
                    dr.date_modified, dr.date_added, dt.doctype_name, dr.validity_months_at_release, drs.status_name
             FROM document_request dr
             LEFT JOIN document_type dt ON dr.doc_type = dt.id
             LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
             WHERE dr.ref_code = ?
               AND dr.archive IS NULL
               AND drs.status_name = ?"
        );
        $stmt->execute([strtoupper($code), DOCREQ_STATUS_COMPLETED]);
        $record = $stmt->fetch() ?: null;

        if ($record) {
            clear_document_verify_attempts();
        } else {
            record_failed_document_verify();
        }
    }
    // Any other length/shape can't be either kind of code  falls
    // through as a miss below with no DB query and no throttle hit.

    // Best-effort audit line. user_logs.user_id is NOT NULL with an FK
    // to the staff `users` table and this is an unauthenticated request,
    // so there's no real user id to record  fall back to error_log,
    // same approach register.php uses for resident-initiated actions.
    if (!$locked_out) {
        error_log(sprintf(
            'Document verification: code=%s result=%s ip=%s',
            substr($code, 0, 12) . '…',
            $record ? 'valid (' . $record['ref_code'] . ')' : 'no match',
            login_client_ip()
        ));
    }
}

$full_name = $record
    ? trim($record['firstname'] . ' ' . ($record['midname'] ? $record['midname'] . ' ' : '') . $record['lastname'])
    : '';
$released_on = $record ? ($record['date_modified'] ?: $record['date_added']) : null;

// Document validity (includes/document-validity.php): whether this
// document is still valid for its purpose, as opposed to whether it's
// GENUINE (a separate question, answered above by $record itself). A
// record whose data was later scrubbed by data retention (purpose/dob/
// etc. set NULL  includes/data-retention.php) is still looked up and
// shown here exactly the same; only the minimal fields this page ever
// displays (type, ref code, name, release date) are needed either way.
// Uses validity_months_at_release (frozen at release), never a live
// document_type lookup  a later policy change must not retroactively
// flip an already-issued document to "expired" or back.
$valid_until = $record ? docreq_valid_until_from_months($released_on, (int) ($record['validity_months_at_release'] ?? 0)) : null;
$past_validity = docreq_is_past_validity($valid_until);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Verification  Barangay Balibago</title>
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
        .verify-head.warn { background: var(--color-warning); }
        .verify-head h1 { margin: 8px 0 0; font-size: 20px; }
        .verify-body { padding: 24px; }
        .verify-body dl { margin: 0; }
        .verify-body dt { font-size: 12px; text-transform: uppercase; color: var(--color-text-light); margin-bottom: 2px; }
        .verify-body dd { margin: 0 0 16px; font-weight: 600; }
        .brand { text-align: center; margin-bottom: 24px; }
        .brand .logo { display: inline-block; width: 44px; height: 44px; line-height: 44px; border-radius: 50%; background: var(--color-primary); color: #fff; font-weight: 700; }
        .muted { color: var(--color-text-light); font-size: 13px; text-align: center; margin-top: 16px; }
        .verify-form { display: flex; gap: 8px; margin-top: 16px; }
        .verify-form input { flex: 1; min-width: 0; text-transform: uppercase; }
        .verify-form-label { font-size: 13px; color: var(--color-text-light); margin: 24px 0 4px; text-align: center; }
    </style>
</head>
<body>
    <div class="verify-wrap">
        <div class="brand">
            <span class="logo">BB</span>
            <div>Barangay Balibago &bull; Lian, Batangas</div>
        </div>

        <div class="verify-card">
            <?php if ($locked_out): ?>
                <div class="verify-head bad">
                    <h1>Too many attempts</h1>
                </div>
                <div class="verify-body">
                    <p>Too many lookup attempts from your network. Please wait
                    <?= DOCUMENT_VERIFY_LOCKOUT_WINDOW_MINUTES ?> minutes and try
                    again, or contact the barangay hall directly.</p>
                </div>
            <?php elseif ($record): ?>
                <?php if ($past_validity): ?>
                    <div class="verify-head warn">
                        &#9888;
                        <h1>Genuine, but expired</h1>
                    </div>
                <?php else: ?>
                    <div class="verify-head ok">
                        &#10004;
                        <h1>Genuine document</h1>
                    </div>
                <?php endif; ?>
                <div class="verify-body">
                    <p>
                        This document was issued by Barangay Balibago and is recorded as released.
                        <?php if ($past_validity): ?>
                            However, it has <strong>passed its validity period</strong> and is no
                            longer valid for its original purpose  the bearer should be asked to
                            request a fresh one.
                        <?php endif; ?>
                    </p>
                    <dl>
                        <dt>Document</dt><dd><?= esc($record['doctype_name'] ?? 'Barangay document') ?></dd>
                        <dt>Reference code</dt><dd><?= esc($record['ref_code']) ?></dd>
                        <dt>Issued to</dt><dd><?= esc($full_name) ?></dd>
                        <dt>Purpose</dt><dd><?= esc($record['docreq_purpose'] ?: '') ?></dd>
                        <dt>Date released</dt><dd><?= esc(format_date($released_on, 'F d, Y')) ?></dd>
                        <dt>Valid until</dt>
                        <dd>
                            <?= $valid_until ? esc(format_date($valid_until, 'F d, Y')) : 'Does not expire' ?>
                            <?php if ($past_validity): ?> &mdash; <strong>EXPIRED</strong><?php endif; ?>
                        </dd>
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
                    <p>Scan the QR code printed on a barangay document, or type in its
                    reference code below, to verify it here.</p>
                </div>
            <?php endif; ?>
        </div>

        <p class="verify-form-label">Have a reference code instead of a QR code? Enter it here.</p>
        <form method="get" action="verify-document.php" class="verify-form">
            <input type="text" name="code" maxlength="6" placeholder="e.g. HTTV5P"
                   value="<?= strlen($code) === 6 ? esc($code) : '' ?>" required>
            <button type="submit" class="btn btn-primary">Verify</button>
        </form>

        <p class="muted">
            <a href="<?= esc(BASE_URL) ?>/modules/resident/index.php">Barangay Balibago portal</a>
        </p>
    </div>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
