<?php
/**
 * Resident document request (MODULE_SPEC 1.1.1), the same document_request table as the staff side
 * with resident_id set. Access: Resident with verification_status = 'Verified', re-checked against the
 * live row rather than trusted from login. A resident's portal account IS their resident_records row,
 * so "the logged-in resident" is WHERE id = $_SESSION['user_id'].
 * Applicant details are shown read-only (the controller copies them from the record); there is no
 * payment-method choice (PayMongo only, or free); documents that cannot be requested online are listed
 * but disabled; the duplicate rule warns before submitting (initDocreqForm() in ui.js; the controller
 * enforces it).
 * Two tabs on one page: ?tab=request (the form) and ?tab=documents (My Documents; ?show=history for
 * revoked or expired ones). With no ?tab, a resident with something to act on (a document ready to
 * print, a request awaiting payment) lands on My Documents; everyone else, and any failed submit,
 * lands on the form. Old #my-requests links are forwarded to ?tab=documents by the script below.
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
// "unseen" flag gets cleared, same "viewing the list marks it read"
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
        $availability[$id] = ['ok' => false, 'fee' => $availability[$id]['fee'], 'message' => 'It needs a check of barangay records by our staff. Please request it at the Barangay Hall.'];
    }
}
// For the inline duplicate-rule warning; the controller re-checks.
$blocking = $is_verified ? docreq_blocking_requests($pdo, $resident_id) : [];

/** A failed re-submit's value for a field (the applicant details are never posted). */
$val = fn (string $key) => $old[$key] ?? '';

$self = 'index.php';
$page_title = ($tab === 'documents' ? 'My Documents' : 'Request a Document') . ' | ' . BARANGAY_NAME;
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
    .docreq-grid { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: var(--spacing-24); align-items: start; }
    .docreq-card { background: var(--color-surface); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); padding: var(--spacing-24); }
    .docreq-card h2 { margin: 0 0 var(--spacing-16); font-size: var(--font-size-large); }
    .docreq-section-title { margin: var(--spacing-24) 0 var(--spacing-4); font-size: var(--font-size-large); }
    .docreq-hint { margin: 0 0 var(--spacing-12); color: var(--color-text-light); font-size: 14px; }
    .docreq-summary-card { position: sticky; top: 80px; border: 2px solid var(--color-primary); }
    .docreq-summary-empty { margin: 0; color: var(--color-text-light); }
    .docreq-summary-list { margin: 0 0 var(--spacing-16); }
    .docreq-summary-list dt { margin-top: var(--spacing-12); font-size: 12px; color: var(--color-text-light); text-transform: uppercase; letter-spacing: .5px; }
    .docreq-summary-list dd { margin: 2px 0 0; font-weight: var(--font-weight-bold); }
    .docreq-summary-list .docreq-fee { font-size: 28px; }
    .docreq-issued { margin: 0 0 var(--spacing-16); padding: var(--spacing-12); border-radius: var(--border-radius-md); background: var(--color-surface-2); display: flex; flex-direction: column; gap: 2px; }
    .docreq-issued small { font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: var(--color-text-light); }
    .docreq-issued span { font-size: 14px; color: var(--color-text-light); }
    .docreq-submit { width: 100%; min-height: 48px; }
    .docreq-summary-empty[hidden], [data-summary][hidden], .docreq-submit[hidden] { display: none; }
    [data-dup-warning][hidden], [data-emergency][hidden] { display: none; }
    .form-row { display: flex; gap: var(--spacing-16); flex-wrap: wrap; }
    .form-row-2col > .form-group { flex: 1; min-width: 200px; }

    /* My Documents */
    .docs-filter { display: flex; gap: var(--spacing-8); margin-bottom: var(--spacing-16); flex-wrap: wrap; }
    .docs-filter a {
        display: inline-flex;
        align-items: center;
        min-height: 44px;
        padding: 0 var(--spacing-16);
        border: 1px solid var(--color-border);
        border-radius: 999px;
        font-size: var(--font-size-small);
        font-weight: var(--font-weight-bold);
        color: var(--color-text-light);
        text-decoration: none;
    }
    .docs-filter a.is-active { background: var(--color-primary); border-color: var(--color-primary); color: #fff; }

    .doc-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 380px), 1fr)); gap: var(--spacing-12); }
    .doc-card { display: flex; flex-direction: column; background: var(--color-surface); border: 1px solid var(--color-border); border-left: 4px solid var(--color-success); border-radius: var(--border-radius-lg); padding: var(--spacing-16); }
    .doc-card--soon, .doc-card--awaiting { border-left-color: var(--color-warning); }
    .doc-card--issued, .doc-card--expired, .doc-card--closed { border-left-color: var(--color-border); }
    .doc-card--revoked { border-left-color: var(--color-danger); }
    .doc-card__head { display: flex; justify-content: space-between; align-items: flex-start; gap: var(--spacing-12); }
    .doc-card__title { margin: 0; font-size: var(--font-size-large); }
    .doc-card__title a { color: var(--color-text); text-decoration: none; }
    .doc-card__title a:hover { text-decoration: underline; }
    .doc-card__purpose { margin: 2px 0 0; font-size: 14px; color: var(--color-text-light); }
    .doc-card__note { margin: var(--spacing-12) 0; font-size: 14px; color: var(--color-text-light); }
    .doc-tag { flex: 0 0 auto; font-size: 12px; font-weight: var(--font-weight-bold); padding: 3px 10px; border-radius: 999px; white-space: nowrap; background: var(--color-surface-2); color: var(--color-text-light); border: 1px solid var(--color-border); }
    .doc-tag--warn { background: var(--alert-warning-bg); color: var(--alert-warning-text); border-color: transparent; }
    .doc-tag--danger { background: var(--alert-error-bg); color: var(--alert-error-text); border-color: transparent; }
    .doc-valid { margin: var(--spacing-12) 0; }
    .doc-valid small { display: block; font-size: 14px; color: var(--color-text-light); }
    .doc-valid strong { font-size: var(--font-size-large); }
    .doc-card__actions { margin-top: auto; display: flex; align-items: center; justify-content: space-between; gap: var(--spacing-8); flex-wrap: wrap; padding-top: var(--spacing-12); border-top: 1px solid var(--color-border); }
    .doc-card__actions form { margin: 0; }
    .doc-card__actions .btn { min-height: 44px; }
    .doc-ref { font-size: 14px; color: var(--color-text-light); font-family: ui-monospace, Consolas, monospace; }

    .docs-empty {
        text-align: center;
        padding: var(--spacing-48) var(--spacing-16);
        background: var(--color-surface);
        border-radius: var(--border-radius-lg);
        box-shadow: var(--shadow-sm);
    }
    .docs-empty h3 { margin: 0 0 var(--spacing-8) 0; }
    .docs-empty p { margin: 0 0 var(--spacing-16); color: var(--color-text-light); }

    @media (max-width: 1099px) {
        .docreq-grid { grid-template-columns: minmax(0, 1fr); }
        .docreq-summary-card { position: static; }
    }
    @media (max-width: 640px) {
        .docreq-card { padding: var(--spacing-16); }
        .doc-card__head { flex-direction: column; gap: var(--spacing-8); }
    }
</style>

<nav class="page-tabs" aria-label="Document Request">
    <a href="<?= $self ?>?tab=request" class="page-tab<?= $tab === 'request' ? ' is-active" aria-current="page' : '' ?>">Request a Document</a>
    <a href="<?= $self ?>?tab=documents" class="page-tab<?= $tab === 'documents' ? ' is-active" aria-current="page' : '' ?>">My Documents</a>
</nav>

<?php if ($message): ?>
    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
<?php endif; ?>

<?php if ($tab === 'request'): ?>

    <div class="page-header">
        <h1>Request a Document</h1>
        <p class="text-muted">Choose a document and why you need it. Pay online and print it right away.</p>
    </div>

    <?php if (!$is_verified): ?>
        <?php $notice_service = 'Document requests'; $notice_verb = 'apply'; require __DIR__ . '/../partials/verification-notice.php'; ?>
    <?php else: ?>
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= esc($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="controller.php" id="docreq-form" class="docreq-grid" data-docreq-form data-required-blur data-required-submit>
            <?= csrf_input() ?>

            <div class="docreq-card">
                <div class="form-group">
                    <label for="doc_type">Document *</label>
                    <select id="doc_type" name="doc_type" class="form-select" required data-req-msg="Choose a document.">
                        <option value="">-- Select a document --</option>
                        <?php foreach ($doc_types as $id => $name): $a = $availability[$id]; ?>
                            <option value="<?= (int) $id ?>"
                                    data-fee="<?= esc(number_format($a['fee'], 2, '.', '')) ?>"
                                    data-validity="<?= (int) docreq_validity_months($id) ?>"
                                    data-name="<?= esc($name) ?>"
                                    <?= $a['ok'] ? '' : 'disabled' ?>
                                    <?= $a['ok'] && (string) $val('doc_type') === (string) $id ? 'selected' : '' ?>>
                                <?= esc($name) ?>  <?= $a['fee'] > 0 ? '₱' . peso_plain($a['fee']) : 'Free' ?><?= $a['ok'] ? '' : ' (not available online)' ?>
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

                <?php // Barangay ID only (printed on the back of the card); shown by initDocreqForm(), required by the controller. ?>
                <div data-emergency hidden>
                    <h3 class="docreq-section-title">Emergency contact</h3>
                    <p class="docreq-hint">Printed on the back of your Barangay ID, so people know who to call.</p>
                    <div class="form-row form-row-2col">
                        <div class="form-group">
                            <label for="emergency_name">Contact person *</label>
                            <input type="text" id="emergency_name" name="emergency_name" class="form-input" maxlength="100" data-req-msg="Enter the contact person's name."
                                   value="<?= esc((string) $val('emergency_name')) ?>" placeholder="e.g. Maria Dela Cruz">
                        </div>
                        <div class="form-group">
                            <label for="emergency_contact">Contact number *</label>
                            <input type="tel" id="emergency_contact" name="emergency_contact" class="form-input" maxlength="11" minlength="11"
                                   inputmode="numeric" pattern="[0-9]{11}" title="11 digits, e.g. 09171234567"
                                   data-req-msg="Enter 11 digits, e.g. 09171234567." data-invalid-msg="Enter 11 digits, e.g. 09171234567."
                                   value="<?= esc((string) $val('emergency_contact')) ?>" placeholder="e.g. 09171234567">
                        </div>
                    </div>
                </div>
            </div>

            <aside class="docreq-card docreq-summary-card" aria-live="polite">
                <h2>Your document</h2>
                <p class="docreq-summary-empty" data-summary-empty>Choose a document to see its fee and how long it stays valid.</p>
                <?php $pob = pob_format($resident['pob_city'], $resident['pob_province']); ?>
                <div data-summary hidden>
                    <dl class="docreq-summary-list">
                        <dt>Document</dt><dd data-summary-name></dd>
                        <dt>Fee</dt><dd class="docreq-fee" data-summary-fee></dd>
                        <dt>Valid for</dt><dd data-summary-validity></dd>
                    </dl>
                    <div class="docreq-issued">
                        <small>Issued to</small>
                        <strong><?= esc(trim($resident['firstname'] . ' ' . ($resident['midname'] ? $resident['midname'] . ' ' : '') . $resident['lastname'])) ?></strong>
                        <?php if ($resident['dob'] || $pob !== ''): ?>
                            <span>Born <?= esc($resident['dob'] ? format_date($resident['dob'], 'F j, Y') : '') ?><?= $pob !== '' ? ' in ' . esc($pob) : '' ?></span>
                        <?php endif; ?>
                        <span>Taken from your verified record.</span>
                    </div>
                </div>
                <script type="application/json" id="docreq-blocking"><?= json_encode($blocking, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                <button type="submit" class="btn btn-primary docreq-submit" data-submit-label hidden>Continue to payment</button>
            </aside>
        </form>
    <?php endif; ?>

<?php else: ?>

    <div class="page-header" id="my-requests">
        <h1>My Documents</h1>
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

        <div class="doc-list">
        <?php foreach ($list as $r): $s = $r['summary']; $view_url = 'view.php?id=' . (int) $r['id']; ?>
            <article class="doc-card doc-card--<?= esc($s['state']) ?><?= $s['tag'] && $s['tag'][1] === 'warn' ? ' doc-card--soon' : '' ?>">
                <div class="doc-card__head">
                    <div>
                        <h2 class="doc-card__title"><a href="<?= esc($view_url) ?>"><?= esc($r['doctype_name'] ?? 'Unknown document') ?></a></h2>
                        <?php if ($r['docreq_purpose']): ?><p class="doc-card__purpose"><?= esc($r['docreq_purpose']) ?></p><?php endif; ?>
                    </div>
                    <?php if ($s['tag']): ?><span class="doc-tag doc-tag--<?= esc($s['tag'][1]) ?>"><?= esc($s['tag'][0]) ?></span><?php endif; ?>
                </div>
                <?php if ($s['until'] !== null): ?>
                    <p class="doc-valid"><small><?= $s['state'] === 'expired' ? 'Expired on' : 'Valid until' ?></small><strong><?= esc($s['until']) ?></strong></p>
                <?php else: ?>
                    <p class="doc-card__note"><?= esc($s['note']) ?></p>
                <?php endif; ?>
                <div class="doc-card__actions">
                    <?php if ($s['state'] === 'awaiting' && !empty($r['paymongo_checkout_url'])
                        && in_array($r['transac_status'], [DOCREQ_TRANSAC_PENDING, DOCREQ_TRANSAC_FAILED], true)): ?>
                        <a href="<?= esc($r['paymongo_checkout_url']) ?>" class="btn btn-primary">
                            <?= $r['transac_status'] === DOCREQ_TRANSAC_FAILED ? 'Retry payment' : 'Continue to payment' ?>
                        </a>
                    <?php elseif ($s['state'] === 'ready' && $r['copies_allowed'] !== null): ?>
                        <form method="post" action="controller.php?action=print_copy&amp;id=<?= (int) $r['id'] ?>">
                            <?= csrf_input() ?>
                            <button type="submit" class="btn btn-primary">Print</button>
                        </form>
                    <?php elseif ($s['state'] === 'ready'): ?>
                        <a href="download.php?id=<?= (int) $r['id'] ?>" target="_blank" class="btn btn-primary">Download</a>
                    <?php else: ?>
                        <a href="<?= esc($view_url) ?>" class="btn btn-secondary">View details</a>
                    <?php endif; ?>
                    <span class="doc-ref"><?= esc($r['ref_code']) ?></span>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
