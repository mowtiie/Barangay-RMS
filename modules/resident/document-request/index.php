<?php
/**
 * =====================================================================
 * DOCUMENT REQUEST (resident side)  modules/resident/document-request/index.php
 * =====================================================================
 * MODULE_SPEC.md 1.1.1. Feeds the exact same `document_request` table
 * and status flow as the staff side (modules/admin/document-requests/,
 * Phase 5A)  this just sets resident_id instead of leaving it NULL.
 *
 * ACCESS: only role 'Resident', and only once verification_status =
 * 'Verified' (Phase 6B). A resident account only gets a session at all
 * once Verified (see modules/resident/login.php), so an unverified
 * visitor here would have to be a Pending/Rejected account whose status
 * changed mid-session  re-checked against the live row below rather
 * than trusted from login time.
 *
 * A resident's portal account IS their resident_records row (there is
 * no separate accounts table for residents  see the schema comment on
 * resident_records.username/password, and modules/resident/login.php,
 * which sets $_SESSION['user_id'] = resident_records.id). So "pre-fill
 * from the resident's own resident_records row" and "the logged-in
 * resident" are the same lookup: WHERE id = $_SESSION['user_id'].
 *
 * 2026-10 revision, Phase 5 (docs/DOCREQ_REVISION_PLAN.md §5.4): the
 * applicant details are shown read-only (the controller copies them from
 * this record, plan D2); no payment-method choice (PayMongo only, or free);
 * documents that can't be requested online are listed but disabled; the
 * duplicate rule (plan §7) warns before submitting (initDocreqForm() in
 * ui.js; the controller enforces it). "My Requests" is now "My Documents".
 *
 * TWO TABS (2026-10 UX pass), same .page-tabs bar as the staff side's
 * Document Requests (includes/docreq-tabs.php), but one page:
 *   ?tab=request    the request form
 *   ?tab=documents  My Documents (?show=history for revoked/expired ones)
 * With no ?tab, a resident with something to act on (a document ready to
 * print, or a request awaiting payment) lands on My Documents; everyone
 * else, and any failed submit, lands on the form. Old #my-requests links
 * are forwarded to ?tab=documents by the small script below.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-online.php';

require_resident_login();
require_feature('eservice.document_request');  // System Administrator can switch this e-service off (module 2.8.4)

$resident_id = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare(
    'SELECT firstname, midname, lastname, dob, pob_city, pob_province, email, contact_no, verification_status
     FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([$resident_id]);
$resident = $stmt->fetch();

// Shouldn't happen (the session itself came from this row), but a
// staff member could have archived the resident record after login
// treat a missing/archived row the same as "not verified" below rather
// than crashing on null array access.
$is_verified = $resident && $resident['verification_status'] === VERIFICATION_VERIFIED;

$my_req_stmt = $pdo->prepare(
    "SELECT dr.id, dr.ref_code, dr.date_added, dr.date_modified, dr.issued_at, dr.revoked_at, dr.channel, dr.doc_type,
            dr.docreq_purpose, dr.copies_allowed, dr.copies_granted, dr.validity_months_at_release,
            dr.transac_status, dr.paymongo_checkout_url,
            dt.doctype_name, drs.status_name,
            (SELECT COUNT(*) FROM document_copies dc WHERE dc.docreq_id = dr.id) AS used
     FROM document_request dr
     LEFT JOIN document_type dt ON dr.doc_type = dt.id
     LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
     WHERE dr.resident_id = ? AND dr.archive IS NULL
     ORDER BY dr.date_added DESC"
);
$my_req_stmt->execute([$resident_id]);
$my_requests = $my_req_stmt->fetchAll();

$active_docs = [];
$history_docs = [];
$needs_action = false;
foreach ($my_requests as $r) {
    $r['summary'] = docreq_resident_summary($r, (int) $r['used']);
    if (in_array($r['summary']['state'], ['ready', 'awaiting'], true)) {
        $needs_action = true;
    }
    if ($r['summary']['active']) {
        $active_docs[] = $r;
    } else {
        $history_docs[] = $r;
    }
}

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
$message = get_message();

$tab = $_GET['tab'] ?? '';
if (!in_array($tab, ['request', 'documents'], true)) {
    $tab = !$errors && $needs_action ? 'documents' : 'request';
}
$show_history = $tab === 'documents' && ($_GET['show'] ?? '') === 'history';

// Phase 18: opening My Documents is where the notification bell's
// "unseen" flag gets cleared  same "viewing the list marks it read"
// convention the Announcements bell uses. Only on that tab now: the form
// tab doesn't show the list. (view.php clears its own request too.)
if ($tab === 'documents') {
    $pdo->prepare('UPDATE document_request SET resident_seen = 1 WHERE resident_id = ? AND resident_seen = 0')
        ->execute([$resident_id]);
}

$doc_types = [];
foreach ($pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id') as $row) {
    $doc_types[(int) $row['id']] = $row['doctype_name'];
}
$availability = [];
foreach ($doc_types as $id => $name) {
    $availability[$id] = docreq_online_availability($id);
    // A Clearance states "no pending case": a same-name open blotter sends
    // the resident to the hall instead (includes/document-details.php). The
    // wording doesn't say why, since the match may be someone else.
    if ($name === DOCREQ_DOCTYPE_CLEARANCE && $availability[$id]['ok'] && $is_verified
        && docreq_pending_blotters($pdo, $resident['firstname'], $resident['lastname'])) {
        $availability[$id] = ['ok' => false, 'fee' => $availability[$id]['fee'], 'message' => 'Please request it at the barangay hall, where staff will check your records and issue it there.'];
    }
}
$copy_limit = docreq_online_copy_limit();
// For the inline duplicate-rule warning; the controller re-checks.
$blocking = $is_verified ? docreq_blocking_requests($pdo, $resident_id) : [];

/** A failed re-submit's value for a field (the applicant details are never posted). */
$val = fn (string $key) => $old[$key] ?? '';

$self = 'index.php';
$page_title = ($tab === 'documents' ? 'My Documents' : 'Request a Document') . '  Barangay Balibago Portal';
$active = 'document_request';
require __DIR__ . '/../portal/partials/header.php';
?>

<?php if ($tab !== 'documents'): ?>
    <script>
        // Old links/bookmarks to the former single-page "#my-requests" section.
        if (location.hash === '#my-requests') {
            location.replace('index.php?tab=documents');
        }
    </script>
<?php endif; ?>

<style>
    .docreq-panel {
        background: var(--color-surface);
        border-radius: var(--border-radius-lg);
        box-shadow: var(--shadow-sm);
        padding: var(--spacing-24);
        max-width: 760px;
    }

    .docreq-step { margin-bottom: var(--spacing-24); }
    .docreq-step h3 { font-size: var(--font-size-large); margin: 0 0 var(--spacing-8) 0; color: var(--color-text); }

    .docreq-summary {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: var(--spacing-12) var(--spacing-24);
        margin: 0 0 var(--spacing-16);
        padding: var(--spacing-16);
        border-radius: var(--border-radius-md);
        background: var(--color-surface-2);
    }
    .docreq-summary dt { font-size: var(--font-size-small); color: var(--color-text-light); text-transform: uppercase; }
    .docreq-summary dd { margin: 2px 0 0; font-weight: var(--font-weight-bold); }
    .docreq-summary[hidden] { display: none; }

    .docreq-issued-to { margin: 0 0 var(--spacing-16); font-size: var(--font-size-small); color: var(--color-text-light); }
    .docreq-issued-to strong { color: var(--color-text); }
    .docreq-pay-note { margin: var(--spacing-8) 0 0; font-size: var(--font-size-small); color: var(--color-text-light); }
    .docreq-pay-note[hidden], [data-dup-warning][hidden], [data-emergency][hidden] { display: none; }
    .form-row { display: flex; gap: var(--spacing-16); flex-wrap: wrap; }
    .form-row-2col > .form-group { flex: 1; min-width: 200px; }

    /* My Documents */
    .docs-filter { display: flex; gap: var(--spacing-8); margin-bottom: var(--spacing-16); flex-wrap: wrap; }
    .docs-filter a {
        padding: var(--spacing-4) var(--spacing-12);
        border: 1px solid var(--color-border);
        border-radius: 999px;
        font-size: var(--font-size-small);
        font-weight: var(--font-weight-bold);
        color: var(--color-text-light);
        text-decoration: none;
    }
    .docs-filter a.is-active { background: var(--color-accent); border-color: var(--color-accent); color: #fff; }

    .doc-card {
        background: var(--color-surface);
        border: 1px solid var(--color-border);
        border-left: 4px solid var(--doc-color, var(--color-border));
        border-radius: var(--border-radius-lg);
        padding: var(--spacing-16);
        margin-bottom: var(--spacing-12);
    }
    .doc-card__head { display: flex; justify-content: space-between; align-items: flex-start; gap: var(--spacing-16); }
    .doc-card__title { margin: 0; font-size: var(--font-size-large); }
    .doc-card__title a { color: var(--color-text); text-decoration: none; }
    .doc-card__title a:hover { text-decoration: underline; }
    .doc-card__sub { margin: 2px 0 0; font-size: var(--font-size-small); color: var(--color-text-light); }
    .doc-card__note { margin: var(--spacing-12) 0 0; font-size: var(--font-size-small); color: var(--color-text); }
    .doc-card__actions {
        display: flex; gap: var(--spacing-8); align-items: center; flex-wrap: wrap;
        margin-top: var(--spacing-12); padding-top: var(--spacing-12); border-top: 1px solid var(--color-border);
    }
    .doc-card__actions form { margin: 0; }

    .docs-empty {
        text-align: center;
        padding: var(--spacing-48) var(--spacing-16);
        background: var(--color-surface);
        border-radius: var(--border-radius-lg);
        box-shadow: var(--shadow-sm);
    }
    .docs-empty h3 { margin: 0 0 var(--spacing-8) 0; }
    .docs-empty p { margin: 0 0 var(--spacing-16); color: var(--color-text-light); }

    @media (max-width: 640px) {
        .docreq-panel { padding: var(--spacing-16); }
        .doc-card__head { flex-direction: column; gap: var(--spacing-8); }
    }
</style>

<nav class="page-tabs" aria-label="Document Request">
    <a href="<?= $self ?>?tab=request" class="page-tab<?= $tab === 'request' ? ' is-active" aria-current="page' : '' ?>">Request a Document</a>
    <a href="<?= $self ?>?tab=documents" class="page-tab<?= $tab === 'documents' ? ' is-active" aria-current="page' : '' ?>">My Documents<?= $active_docs ? ' (' . count($active_docs) . ')' : '' ?></a>
</nav>

<?php if ($message): ?>
    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
<?php endif; ?>

<?php if ($tab === 'request'): ?>

    <div class="page-header">
        <h1>Request a Document</h1>
        <p class="text-muted">Get a Barangay Clearance, Certificate of Indigency, Certificate of Residency, or Barangay ID online. Free documents are issued right away, paid ones as soon as your online payment goes through, and you print it yourself.</p>
    </div>

    <?php if (!$is_verified): ?>
        <?php $notice_service = 'Document requests'; $notice_verb = 'apply'; require __DIR__ . '/../partials/verification-notice.php'; ?>
    <?php else: ?>
        <div class="docreq-panel">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" style="margin-bottom:var(--spacing-24);">
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= esc($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" action="controller.php" id="docreq-form" data-docreq-form>
                <?= csrf_input() ?>

                <div class="docreq-step">
                    <h3>1. Document</h3>
                    <div class="form-group">
                        <label for="doc_type">Document *</label>
                        <select id="doc_type" name="doc_type" class="form-select" required>
                            <option value="">-- Select a document --</option>
                            <?php foreach ($doc_types as $id => $name): $a = $availability[$id]; ?>
                                <option value="<?= (int) $id ?>"
                                        data-fee="<?= esc(number_format($a['fee'], 2, '.', '')) ?>"
                                        data-validity="<?= (int) docreq_validity_months($id) ?>"
                                        data-name="<?= esc($name) ?>"
                                        <?= $a['ok'] ? '' : 'disabled' ?>
                                        <?= $a['ok'] && (string) $val('doc_type') === (string) $id ? 'selected' : '' ?>>
                                    <?= esc($name) ?>  <?= $a['fee'] > 0 ? '₱' . number_format($a['fee'], 2) : 'Free' ?><?= $a['ok'] ? '' : ' (not available online)' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php $unavailable = array_filter($availability, fn ($a) => !$a['ok']); ?>
                        <?php if ($unavailable): ?>
                            <small class="text-muted">
                                <?php foreach ($unavailable as $id => $a): ?>
                                    <strong><?= esc($doc_types[$id]) ?>:</strong> <?= esc($a['message']) ?><br>
                                <?php endforeach; ?>
                            </small>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="docreq-step">
                    <h3>2. Purpose</h3>
                    <?php
                    // Predefined purposes + "Other" (includes/document-purposes.php).
                    render_purpose_fields(
                        $doc_types,
                        docreq_purposes_by_doctype($pdo),
                        (string) $val('purpose_choice'),
                        (string) $val('purpose_other')
                    );
                    ?>
                    <div class="alert alert-warning" data-dup-warning hidden></div>
                </div>

                <?php // Barangay ID only (printed on the back of the card); shown by initDocreqForm(), required by the controller. ?>
                <div class="docreq-step" data-emergency hidden>
                    <h3>3. Emergency contact</h3>
                    <p class="text-muted" style="margin-top:0;">Printed on the back of your Barangay ID: who to contact if something happens to you.</p>
                    <div class="form-row form-row-2col">
                        <div class="form-group">
                            <label for="emergency_name">Contact person *</label>
                            <input type="text" id="emergency_name" name="emergency_name" class="form-input" maxlength="100"
                                   value="<?= esc((string) $val('emergency_name')) ?>" placeholder="e.g. Maria Dela Cruz">
                        </div>
                        <div class="form-group">
                            <label for="emergency_contact">Their phone number *</label>
                            <input type="text" id="emergency_contact" name="emergency_contact" class="form-input" maxlength="20"
                                   value="<?= esc((string) $val('emergency_contact')) ?>" placeholder="e.g. 0917 123 4567">
                        </div>
                    </div>
                </div>

                <?php // Filled by initDocreqForm() (ui.js) once a document is picked. ?>
                <dl class="docreq-summary" data-summary hidden>
                    <div><dt>Fee</dt><dd data-summary-fee></dd></div>
                    <div><dt>Printable copies</dt><dd><?= $copy_limit ?></dd></div>
                    <div><dt>Valid for</dt><dd data-summary-validity></dd></div>
                </dl>
                <script type="application/json" id="docreq-blocking"><?= json_encode($blocking, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

                <?php $pob = pob_format($resident['pob_city'], $resident['pob_province']); ?>
                <p class="docreq-issued-to">
                    Issued to <strong><?= esc(trim($resident['firstname'] . ' ' . ($resident['midname'] ? $resident['midname'] . ' ' : '') . $resident['lastname'])) ?></strong><?php
                    if ($resident['dob']): ?> · born <?= esc(format_date($resident['dob'], 'F j, Y')) ?><?php endif;
                    if ($pob !== ''): ?> in <?= esc($pob) ?><?php endif; ?>.
                    These come from your verified record; to correct them, visit the barangay hall.
                </p>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary" data-submit-label>Get Document</button>
                    <a href="<?= esc(resident_landing_url()) ?>" class="btn btn-secondary">Cancel</a>
                </div>
                <p class="docreq-pay-note" data-pay-note hidden>
                    Next you'll pay online through PayMongo. Your document is issued as soon as the payment goes through.
                </p>
            </form>
        </div>
    <?php endif; ?>

<?php else: ?>

    <div class="page-header" id="my-requests">
        <h1>My Documents</h1>
        <p class="text-muted">Every document you've requested online or been issued at the barangay hall.</p>
    </div>

    <?php if (empty($my_requests)): ?>
        <div class="docs-empty">
            <h3>No documents yet</h3>
            <p>Documents you request here, or get at the barangay hall, will show up on this tab.</p>
            <a href="<?= $self ?>?tab=request" class="btn btn-primary">Request a document</a>
        </div>
    <?php else: ?>
        <div class="docs-filter">
            <a href="<?= $self ?>?tab=documents" class="<?= $show_history ? '' : 'is-active' ?>">Active (<?= count($active_docs) ?>)</a>
            <a href="<?= $self ?>?tab=documents&amp;show=history" class="<?= $show_history ? 'is-active' : '' ?>">Expired &amp; revoked (<?= count($history_docs) ?>)</a>
        </div>

        <?php $list = $show_history ? $history_docs : $active_docs; ?>
        <?php if (empty($list)): ?>
            <div class="docs-empty">
                <?php if ($show_history): ?>
                    <h3>Nothing here</h3>
                    <p>Expired and revoked documents will be listed here.</p>
                <?php else: ?>
                    <h3>No active documents</h3>
                    <p>None of your documents are still valid.</p>
                    <a href="<?= $self ?>?tab=request" class="btn btn-primary">Request a document</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php foreach ($list as $r): $s = $r['summary']; $view_url = 'view.php?id=' . (int) $r['id']; ?>
            <article class="doc-card" style="--doc-color:<?= $s['color'] ?>;">
                <div class="doc-card__head">
                    <div>
                        <h2 class="doc-card__title"><a href="<?= esc($view_url) ?>"><?= esc($r['doctype_name'] ?? 'Unknown document') ?></a></h2>
                        <p class="doc-card__sub">Ref <?= esc($r['ref_code']) ?><?= $r['docreq_purpose'] ? ' · ' . esc($r['docreq_purpose']) : '' ?></p>
                    </div>
                    <span class="badge" style="background-color:<?= $s['color'] ?>;"><?= esc($s['label']) ?></span>
                </div>
                <p class="doc-card__note"><?= esc($s['note']) ?></p>
                <div class="doc-card__actions">
                    <?php if ($s['state'] === 'awaiting' && !empty($r['paymongo_checkout_url'])
                        && in_array($r['transac_status'], [DOCREQ_TRANSAC_PENDING, DOCREQ_TRANSAC_FAILED], true)): ?>
                        <a href="<?= esc($r['paymongo_checkout_url']) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-sm">
                            <?= $r['transac_status'] === DOCREQ_TRANSAC_FAILED ? 'Retry payment' : 'Pay' ?> ₱<?= number_format(docreq_fee((int) $r['doc_type']), 2) ?>
                        </a>
                    <?php elseif ($s['state'] === 'ready' && $r['copies_allowed'] !== null): ?>
                        <?php $left = (int) $r['copies_allowed'] + (int) $r['copies_granted'] - (int) $r['used']; ?>
                        <form method="post" action="controller.php?action=print_copy&amp;id=<?= (int) $r['id'] ?>">
                            <?= csrf_input() ?>
                            <button type="submit" class="btn btn-primary btn-sm"
                                    data-confirm="This uses 1 of your <?= $left ?> remaining <?= $left === 1 ? 'copy' : 'copies' ?>. Print it now?">Print a copy</button>
                        </form>
                    <?php elseif ($s['state'] === 'ready'): ?>
                        <a href="download.php?id=<?= (int) $r['id'] ?>" target="_blank" class="btn btn-primary btn-sm">Download</a>
                    <?php endif; ?>
                    <a href="<?= esc($view_url) ?>" class="btn btn-secondary btn-sm">View details</a>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
