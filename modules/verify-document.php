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
 * to bound. We still keep the response minimal either way (RA 10173, data
 * minimisation): document type, reference code, the name it was issued
 * to, its purpose, the release date and validity. Purpose stays because
 * a verifier needs to know what the document was issued FOR (e.g. a
 * clearance for employment, presented for something else). No contact
 * details, no address, no DOB.
 *
 * Every lookup  hit or miss  is written to error_log() (see the note
 * below on why not user_logs), and every MISS also writes a row to
 * document_verify_attempts so a burst of wrong guesses from one IP gets
 * throttled before it can enumerate real documents.
 *
 * UI (2026-10 revamp): uses the public portal's top bar + footer. With
 * no code it's a form-first landing page (it used to open on a red "No
 * code provided" error); with a code it shows one clear result state
 * genuine / genuine but expired / not found / too many attempts  plus a
 * "Checked on" time (people screenshot it as proof) and a way to check
 * another document.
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

// Forgiving input, before the length check below decides which kind of
// code this is: someone may paste the whole verify link (or the QR's URL)
// instead of just the code, or type the short code with a space/dash in
// the middle ("HTT V5P"). Neither changes what is looked up, only how
// much the person had to get exactly right.
if (preg_match('~[?&]code=([A-Za-z0-9]+)~', $code, $m)) {
    $code = $m[1];
}
$code = preg_replace('/[\s-]+/', '', $code);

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
        // 2026-10 revision: each numbered printed copy has its own token
        // (document_copies.qr_token, includes/document-copies.php), so a
        // scan can say WHICH copy this is. Tried first; a pre-revision
        // document's QR carries the request-level qr_code_value below.
        $stmt = $pdo->prepare(
            "SELECT dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.docreq_purpose,
                    dr.issued_at, dr.date_modified, dr.date_added, dt.doctype_name, dr.validity_months_at_release, drs.status_name, dr.revoked_at,
                    dr.channel, dr.copies_allowed, dr.copies_granted,
                    dc.copy_no, dc.kind, dc.printed_at,
                    (SELECT COUNT(*) FROM document_copies o WHERE o.docreq_id = dr.id AND o.kind = 'original') AS originals
             FROM document_copies dc
             JOIN document_request dr ON dr.id = dc.docreq_id
             LEFT JOIN document_type dt ON dr.doc_type = dt.id
             LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
             WHERE dc.qr_token = ?
               AND dr.archive IS NULL
               AND drs.status_name IN (?, ?)"
        );
        $stmt->execute([strtolower($code), DOCREQ_STATUS_COMPLETED, DOCREQ_STATUS_REVOKED]);
        $record = $stmt->fetch() ?: null;
    }
    if (!$locked_out && $record === null && strlen($code) === 32 && ctype_xdigit($code)) {
        $stmt = $pdo->prepare(
            "SELECT dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.docreq_purpose,
                    dr.issued_at, dr.date_modified, dr.date_added, dt.doctype_name, dr.validity_months_at_release, drs.status_name, dr.revoked_at
             FROM document_request dr
             LEFT JOIN document_type dt ON dr.doc_type = dt.id
             LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
             WHERE dr.qr_code_value = ?
               AND dr.archive IS NULL
               AND drs.status_name IN (?, ?)"
        );
        $stmt->execute([strtolower($code), DOCREQ_STATUS_COMPLETED, DOCREQ_STATUS_REVOKED]);
        $record = $stmt->fetch() ?: null;
    } elseif (!$locked_out && strlen($code) === 6) {
        $stmt = $pdo->prepare(
            "SELECT dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.docreq_purpose,
                    dr.issued_at, dr.date_modified, dr.date_added, dt.doctype_name, dr.validity_months_at_release, drs.status_name, dr.revoked_at
             FROM document_request dr
             LEFT JOIN document_type dt ON dr.doc_type = dt.id
             LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
             WHERE dr.ref_code = ?
               AND dr.archive IS NULL
               AND drs.status_name IN (?, ?)"
        );
        $stmt->execute([strtoupper($code), DOCREQ_STATUS_COMPLETED, DOCREQ_STATUS_REVOKED]);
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
$released_on = $record ? docreq_issued_on($record) : null;

// Document validity (includes/document-validity.php): whether this
// document is still valid for its purpose, as opposed to whether it's
// GENUINE (a separate question, answered above by $record itself). A
// record whose data was later scrubbed by data retention (purpose/dob/
// etc. set NULL  includes/data-retention.php) is still looked up and
// shown here exactly the same; only the minimal fields this page ever
// displays are needed either way.
// Uses validity_months_at_release (frozen at release), never a live
// document_type lookup  a later policy change must not retroactively
// flip an already-issued document to "expired" or back.
$valid_until = $record ? docreq_valid_until_from_months($released_on, (int) ($record['validity_months_at_release'] ?? 0)) : null;
$past_validity = docreq_is_past_validity($valid_until);

// Result state for the view: '' (landing form) | genuine | expired |
// revoked | notfound | locked. Revoked (2026-10 revision, plan §9) wins
// over expired: a cancelled document is void whatever its dates say.
if (!$looked_up) {
    $state = '';
} elseif ($locked_out) {
    $state = 'locked';
} elseif ($record) {
    $state = $record['status_name'] === DOCREQ_STATUS_REVOKED ? 'revoked' : ($past_validity ? 'expired' : 'genuine');
} else {
    $state = 'notfound';
}

// "Not found" typing hint: short codes never use I, O, 0 or 1
// (generate_ref_code()'s alphabet leaves out look-alikes), so if the
// typed code has one, say exactly which  that's the likeliest typo.
$lookalikes = [];
if ($state === 'notfound' && strlen($code) === 6) {
    $lookalikes = array_values(array_unique(array_intersect(str_split(strtoupper($code)), ['I', 'O', '0', '1'])));
}

$checked_at = date('M j, Y, g:i A');
$verify_url = BASE_URL . '/modules/verify-document.php';

// Shown back in the retry box only when it was a short code: a 32-char
// QR token isn't something a person retypes.
$retry_value = strlen($code) === 6 ? strtoupper($code) : '';

$page_title = 'Verify a Document | Barangay Balibago, Lian, Batangas';
// Shows a resident's name and document details: never list it in search
// results (RA 10173). Deliberately NOT disallowed in robots.txt, so a
// crawler can read this noindex instead of listing the bare URL.
$robots = 'noindex, nofollow';
require __DIR__ . '/resident/partials/header.php';
?>

<style>
    /* Page-local, like the hero styles on index.php: nothing else uses
       these. Card look matches the Home page's .service-card/.about-card
       (surface, 12px radius, border, soft shadow). */
    .verify {
        max-width: 560px;
        margin: 0 auto;
    }

    .verify-intro {
        text-align: center;
        margin-bottom: var(--spacing-24);
    }

    .verify-intro h1 {
        margin: var(--spacing-12) 0 var(--spacing-8);
        font-size: var(--font-size-xl);
    }

    .verify-intro p {
        margin: 0;
        color: var(--color-text-light);
        line-height: 1.6;
    }

    .verify-intro-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 56px;
        height: 56px;
        border-radius: 14px;
        background-color: var(--color-surface-3);
        color: var(--color-accent);
    }

    .verify-intro-icon svg {
        width: 28px;
        height: 28px;
    }

    .verify-card {
        background-color: var(--color-surface);
        border: 1px solid var(--color-border);
        border-radius: 12px;
        box-shadow: var(--shadow-sm);
        overflow: hidden;
    }

    .verify-card + .verify-card,
    .verify-card + .verify-actions {
        margin-top: var(--spacing-16);
    }

    .verify-card-body {
        padding: var(--spacing-24);
    }

    /* --- The code form ------------------------------------------------ */

    .verify-form label {
        display: block;
        font-weight: 600;
        margin-bottom: var(--spacing-8);
    }

    .verify-form-row {
        display: flex;
        gap: var(--spacing-8);
    }

    /* Big, monospaced, spaced-out: easy to compare character by
       character against the printout. */
    .verify-form input {
        flex: 1;
        min-width: 0;
        height: 52px;
        padding: 0 var(--spacing-16);
        font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
        font-size: 20px;
        letter-spacing: 0.2em;
        text-transform: uppercase;
    }

    .verify-form input::placeholder {
        letter-spacing: normal;
        font-family: inherit;
        font-size: var(--font-size-base);
        text-transform: none;
    }

    .verify-form .btn {
        height: 52px;
        padding: 0 var(--spacing-24);
    }

    .verify-help {
        margin: var(--spacing-12) 0 0;
        font-size: var(--font-size-small);
        color: var(--color-text-light);
        line-height: 1.6;
    }

    .verify-qr-tip {
        display: flex;
        gap: var(--spacing-12);
        align-items: flex-start;
        margin-top: var(--spacing-16);
        padding-top: var(--spacing-16);
        border-top: 1px solid var(--color-border);
        color: var(--color-text-light);
        font-size: var(--font-size-small);
        line-height: 1.6;
    }

    .verify-qr-tip svg {
        flex-shrink: 0;
        width: 22px;
        height: 22px;
        color: var(--color-accent);
    }

    /* --- Result band -------------------------------------------------- */

    /* One-second read: big icon + headline on a solid colour. The white
       text on these four fills is the same pairing the app's buttons and
       badges already use. */
    .verify-result {
        display: flex;
        align-items: center;
        gap: var(--spacing-16);
        padding: var(--spacing-24);
        color: #fff;
    }

    .verify-result--genuine  { background-color: #15803d; }
    .verify-result--expired  { background-color: #b45309; }
    .verify-result--notfound { background-color: #b91c1c; }
    .verify-result--revoked  { background-color: #b91c1c; }
    .verify-result--locked   { background-color: #475569; }

    .verify-result-icon {
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 52px;
        height: 52px;
        border-radius: 50%;
        background-color: rgba(255, 255, 255, 0.2);
    }

    .verify-result-icon svg {
        width: 30px;
        height: 30px;
    }

    .verify-result h1 {
        margin: 0;
        font-size: var(--font-size-xl);
        line-height: 1.2;
        color: #fff;
    }

    .verify-result p {
        margin: var(--spacing-4) 0 0;
        opacity: 0.95;
    }

    .verify-card-body > p {
        margin: 0 0 var(--spacing-16);
        line-height: 1.6;
    }

    /* --- Details list ------------------------------------------------- */

    .verify-details {
        margin: 0;
        display: grid;
        grid-template-columns: 1fr;
        gap: var(--spacing-12);
    }

    .verify-details div {
        padding-bottom: var(--spacing-12);
        border-bottom: 1px solid var(--color-border);
    }

    .verify-details div:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }

    .verify-details dt {
        font-size: var(--font-size-small);
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--color-text-light);
        margin-bottom: 2px;
    }

    .verify-details dd {
        margin: 0;
        font-weight: 600;
        overflow-wrap: anywhere;
    }

    .verify-code {
        font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
        letter-spacing: 0.15em;
    }

    .verify-expired-tag {
        display: inline-block;
        margin-left: var(--spacing-8);
        padding: 0 var(--spacing-8);
        border-radius: 999px;
        font-size: var(--font-size-small);
        background-color: #b45309;
        color: #fff;
    }

    .verify-warning {
        display: flex;
        gap: var(--spacing-8);
        margin-top: var(--spacing-16);
        padding: var(--spacing-12);
        border-radius: var(--border-radius-md);
        background-color: var(--color-surface-2);
        font-size: var(--font-size-small);
        line-height: 1.6;
    }

    .verify-warning svg {
        flex-shrink: 0;
        width: 18px;
        height: 18px;
        margin-top: 2px;
        color: #b45309;
    }

    .verify-checked {
        margin: var(--spacing-16) 0 0;
        font-size: var(--font-size-small);
        color: var(--color-text-light);
    }

    .verify-actions {
        text-align: center;
    }

    @media (min-width: 560px) {
        .verify-details {
            grid-template-columns: 1fr 1fr;
            column-gap: var(--spacing-24);
        }

        /* Name and purpose can be long: give them the full row. */
        .verify-details .verify-details-wide {
            grid-column: 1 / -1;
        }

        .verify-details div:nth-last-child(2):not(.verify-details-wide) {
            border-bottom: none;
            padding-bottom: 0;
        }
    }
</style>

<?php
// Inline SVG icons (stroke, currentColor), same family as the Home page.
$icon = [
    'shield'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="m9 12 2 2 4-4"></path>',
    'check'   => '<path d="M20 6 9 17l-5-5"></path>',
    'alert'   => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path>',
    'x'       => '<path d="M18 6 6 18"></path><path d="m6 6 12 12"></path>',
    'clock'   => '<circle cx="12" cy="12" r="10"></circle><path d="M12 6v6l4 2"></path>',
    'qr'      => '<rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><path d="M14 14h3v3h-3z"></path><path d="M20 14v.01"></path><path d="M14 20h.01"></path><path d="M17 17h4v4h-4z"></path>',
];
$svg = static fn (string $name): string =>
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icon[$name] . '</svg>';

// The code form: the landing page's main card, and the "try again" box
// inside a not-found result. Not autofocused on a result page, so a
// screen reader starts at the result headline instead.
$render_form = static function (string $value, bool $autofocus) use ($verify_url): void { ?>
    <form method="get" action="<?= esc($verify_url) ?>" class="verify-form" data-verify-form>
        <label for="verify-code">Reference code</label>
        <div class="verify-form-row">
            <input type="text" id="verify-code" name="code" value="<?= esc($value) ?>"
                   placeholder="e.g. HTTV5P"
                   autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false"
                   aria-describedby="verify-code-help" required<?= $autofocus ? ' autofocus' : '' ?>>
            <button type="submit" class="btn btn-primary">Verify</button>
        </div>
        <p class="verify-help" id="verify-code-help">
            6 characters, printed on the document next to its QR code. You can also paste the full verification link.
        </p>
    </form>
<?php };
?>

<div class="verify">

<?php if ($state === ''): ?>

    <div class="verify-intro">
        <span class="verify-intro-icon"><?= $svg('shield') ?></span>
        <h1>Verify a barangay document</h1>
        <p>Check that a Barangay Clearance, Certificate or Barangay ID was really issued by <?= esc(BARANGAY_NAME) ?>.</p>
    </div>

    <div class="verify-card">
        <div class="verify-card-body">
            <?php $render_form('', true); ?>
            <div class="verify-qr-tip">
                <?= $svg('qr') ?>
                <span>Have the paper document? Scan its QR code with your phone's camera instead: it opens this page with the result.</span>
            </div>
        </div>
    </div>

<?php elseif ($state === 'genuine' || $state === 'expired' || $state === 'revoked'): ?>

    <div class="verify-card">
        <div class="verify-result verify-result--<?= $state ?>">
            <span class="verify-result-icon"><?= $svg($state === 'genuine' ? 'check' : ($state === 'revoked' ? 'x' : 'alert')) ?></span>
            <div>
                <?php if ($state === 'genuine'): ?>
                    <h1>Genuine document</h1>
                    <p>Issued by <?= esc(BARANGAY_NAME) ?> and still valid.</p>
                <?php elseif ($state === 'revoked'): ?>
                    <h1>Revoked: not valid</h1>
                    <p>Issued by <?= esc(BARANGAY_NAME) ?>, then cancelled on <?= esc(format_date($record['revoked_at'], 'F d, Y')) ?>.</p>
                <?php else: ?>
                    <h1>Genuine, but expired</h1>
                    <p>Issued by <?= esc(BARANGAY_NAME) ?>, but past its validity period.</p>
                <?php endif; ?>
            </div>
        </div>
        <div class="verify-card-body">
            <?php if ($state === 'expired'): ?>
                <p>It is no longer valid for its original purpose. Ask the bearer to request a new one.</p>
            <?php elseif ($state === 'revoked'): ?>
                <p><strong>Do not accept this document.</strong> The barangay has revoked it. If the bearer needs it, they should contact the barangay hall.</p>
            <?php endif; ?>

            <dl class="verify-details">
                <div class="verify-details-wide">
                    <dt>Issued to</dt>
                    <dd><?= esc($full_name) ?></dd>
                </div>
                <div>
                    <dt>Document</dt>
                    <dd><?= esc($record['doctype_name'] ?? 'Barangay document') ?></dd>
                </div>
                <div>
                    <dt>Reference code</dt>
                    <dd class="verify-code"><?= esc($record['ref_code']) ?></dd>
                </div>
                <?php if (!empty($record['copy_no'])): ?>
                    <?php
                    // Which numbered copy this QR belongs to (2026-10
                    // revision). An online copy counts against its limit;
                    // a walk-in against how many were printed at issue.
                    $copy_allowed = $record['channel'] === DOCREQ_CHANNEL_ONLINE && $record['copies_allowed'] !== null
                        ? (int) $record['copies_allowed'] // the limit printed on the copy; grants are labelled "Extra copy"
                        : null;
                    ?>
                    <div class="verify-details-wide">
                        <dt>Copy</dt>
                        <dd><?= esc(docreq_copy_label($record, $copy_allowed)) ?>, printed <?= esc(format_date($record['printed_at'], 'F d, Y g:i A')) ?></dd>
                    </div>
                <?php endif; ?>
                <div class="verify-details-wide">
                    <dt>Purpose</dt>
                    <dd><?= esc($record['docreq_purpose'] ?: 'Not recorded') ?></dd>
                </div>
                <div>
                    <dt>Date released</dt>
                    <dd><?= esc(format_date($released_on, 'F d, Y')) ?></dd>
                </div>
                <div>
                    <dt>Valid until</dt>
                    <dd>
                        <?= $valid_until ? esc(format_date($valid_until, 'F d, Y')) : 'Does not expire' ?>
                        <?php if ($state === 'expired'): ?><span class="verify-expired-tag">Expired</span><?php endif; ?>
                    </dd>
                </div>
            </dl>

            <div class="verify-warning">
                <?= $svg('alert') ?>
                <span>If any detail here differs from the printout in front of you, don't accept the document, and contact the barangay hall.</span>
            </div>

            <p class="verify-checked">Checked on <?= esc($checked_at) ?></p>
        </div>
    </div>

    <div class="verify-actions">
        <a href="<?= esc($verify_url) ?>" class="btn btn-secondary">Verify another document</a>
    </div>

<?php elseif ($state === 'notfound'): ?>

    <div class="verify-card">
        <div class="verify-result verify-result--notfound">
            <span class="verify-result-icon"><?= $svg('x') ?></span>
            <div>
                <h1>No matching document</h1>
                <p>We couldn't find a released document with this code.</p>
            </div>
        </div>
        <div class="verify-card-body">
            <p>
                It may have been mistyped, or the document may not be genuine.
                If someone gave you this document, contact the barangay hall
                before relying on it.
            </p>

            <?php if ($lookalikes): ?>
                <p>
                    <strong>Check your typing:</strong> codes never use the letters I or O
                    or the numbers 0 or 1, but the code you entered has
                    <strong><?= esc(implode(', ', $lookalikes)) ?></strong>.
                </p>
            <?php endif; ?>

            <?php $render_form($retry_value, false); ?>

            <p class="verify-checked">Checked on <?= esc($checked_at) ?></p>
        </div>
    </div>

<?php else: /* locked */ ?>

    <div class="verify-card">
        <div class="verify-result verify-result--locked">
            <span class="verify-result-icon"><?= $svg('clock') ?></span>
            <div>
                <h1>Too many attempts</h1>
                <p>Please wait <?= (int) DOCUMENT_VERIFY_LOCKOUT_WINDOW_MINUTES ?> minutes.</p>
            </div>
        </div>
        <div class="verify-card-body">
            <p>
                There have been too many lookups from your network. Try again in
                <?= (int) DOCUMENT_VERIFY_LOCKOUT_WINDOW_MINUTES ?> minutes, scan
                the document's QR code instead, or contact the barangay hall
                (details below).
            </p>
        </div>
    </div>

<?php endif; ?>

</div>

<script>
    // Smart code box: as the person types or pastes, keep just the code.
    // A pasted verify link becomes its code; spaces and dashes go;
    // letters go uppercase. The server does the same cleanup, so this is
    // only so what they see matches what gets checked.
    document.querySelectorAll('[data-verify-form] input[name="code"]').forEach(function (input) {
        input.addEventListener('input', function () {
            var v = input.value;
            var m = v.match(/[?&]code=([A-Za-z0-9]+)/);
            if (m) {
                v = m[1];
            }
            v = v.replace(/[\s-]+/g, '');
            // 32-character QR tokens are lowercase hex: leave those alone.
            if (v.length <= 6) {
                v = v.toUpperCase();
            }
            if (v !== input.value) {
                input.value = v;
            }
        });
    });
</script>

<?php require __DIR__ . '/resident/partials/footer.php'; ?>
