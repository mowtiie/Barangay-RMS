<?php
/**
 * =====================================================================
 * PUBLIC DOCUMENT VERIFICATION — modules/verify-document.php
 * =====================================================================
 * The page a released document's QR code points at (MODULE_SPEC.md 2.3).
 * Anyone — a bank teller, an employer, another office — can open this
 * with the code from the QR and confirm the document is genuine and see
 * its issuance details. Also reachable by typing in the short reference
 * code printed on the document (Phase 14) for anyone without a working
 * scanner — same `?code=` param either way, disambiguated by length:
 *   - 32 lowercase hex chars -> document_request.qr_code_value (what the
 *     QR encodes; a 128-bit random token — see includes/qr.php)
 *   - 6 chars -> document_request.ref_code (the short code residents
 *     already see everywhere else — tracker, Revenue Records, etc.)
 * Anything else can't be either, so it's treated as a miss without
 * touching the database.
 *
 * PUBLIC: no login. The QR path's token is unguessable, so it carries no
 * meaningful enumeration risk on its own — but ref_code is only 6 chars
 * from a 32-symbol alphabet, guessable at scale, which is what
 * document_verify_is_locked_out() below exists to bound. We still keep
 * the response minimal either way (RA 10173, data minimisation):
 * document type, reference code, the name it was issued to, and the
 * release date. No contact details, no address, no DOB.
 *
 * Every lookup — hit or miss — is written to error_log() (see the note
 * below on why not user_logs), and every MISS also writes a row to
 * document_verify_attempts so a burst of wrong guesses from one IP gets
 * throttled before it can enumerate real documents.
 * =====================================================================
 */

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/document-requests.php';

// ---------------------------------------------------------------------
// Rate limiting for the guessable (ref_code) path — same shape as the
// login throttle in includes/auth-helpers.php (login_is_locked_out() /
// record_failed_login() / clear_login_attempts()), just keyed on IP
// alone: there's no "account" to protect per code the way login protects
// one username from being probed while leaving other users on the same
// IP unaffected — here the whole point is bounding one IP's total
// guesses. Kept local to this file rather than a shared include, since
// this is the only page that will ever need it (unlike the login
// throttle, which backs two separate login pages).
// ---------------------------------------------------------------------
const DOCUMENT_VERIFY_LOCKOUT_THRESHOLD = 10;
const DOCUMENT_VERIFY_LOCKOUT_WINDOW_MINUTES = 15;

function document_verify_is_locked_out(): bool
{
    global $pdo;

    $cutoff = date('Y-m-d H:i:s', time() - DOCUMENT_VERIFY_LOCKOUT_WINDOW_MINUTES * 60);
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM document_verify_attempts WHERE ip_address = ? AND attempt_time > ?'
    );
    // login_client_ip() (includes/auth-helpers.php) is generic despite
    // its name — REMOTE_ADDR only, never a client-settable header —
    // already loaded unconditionally by includes/init.php.
    $stmt->execute([login_client_ip(), $cutoff]);

    return (int) $stmt->fetchColumn() >= DOCUMENT_VERIFY_LOCKOUT_THRESHOLD;
}

function record_failed_document_verify(): void
{
    global $pdo;

    $pdo->prepare('INSERT INTO document_verify_attempts (ip_address, attempt_time) VALUES (?, NOW())')
        ->execute([login_client_ip()]);

    // Opportunistic prune, same convention as record_failed_login().
    $pdo->prepare('DELETE FROM document_verify_attempts WHERE attempt_time < ?')
        ->execute([date('Y-m-d H:i:s', time() - 86400)]);
}

function clear_document_verify_attempts(): void
{
    global $pdo;

    $pdo->prepare('DELETE FROM document_verify_attempts WHERE ip_address = ?')
        ->execute([login_client_ip()]);
}

$code = trim($_GET['code'] ?? '');
$record = null;
$looked_up = false;
$locked_out = false;

if ($code !== '') {
    $looked_up = true;

    if (strlen($code) === 6) {
        // Only the ref_code path is meaningfully guessable — see the
        // file header.
        $locked_out = document_verify_is_locked_out();
    }

    if ($locked_out) {
        error_log('Document verification: rate limit hit, ip=' . login_client_ip());
    } elseif (strlen($code) === 32 && ctype_xdigit($code)) {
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
    } elseif (strlen($code) === 6) {
        $stmt = $pdo->prepare(
            "SELECT dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.docreq_purpose,
                    dr.date_modified, dr.date_added, dt.doctype_name, drs.status_name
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
    // Any other length/shape can't be either kind of code — falls
    // through as a miss below with no DB query and no throttle hit.

    // Best-effort audit line. user_logs.user_id is NOT NULL with an FK
    // to the staff `users` table and this is an unauthenticated request,
    // so there's no real user id to record — fall back to error_log,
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
