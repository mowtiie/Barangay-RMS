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
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-online.php';

require_resident_login();
require_feature('eservice.document_request');  // System Administrator can switch this e-service off (module 2.8.4)

$stmt = $pdo->prepare(
    'SELECT firstname, midname, lastname, dob, pob_city, pob_province, email, contact_no, verification_status
     FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$resident = $stmt->fetch();

// My Requests (formerly its own tracker.php page  folded into the
// bottom of this one, same reasoning as Court Reservation's My
// Reservations section: booking and status-checking are the same page,
// not a click-through. tracker.php is now just a redirect stub to
// #my-requests for old links/bookmarks; view.php's "Back" link and
// controller.php's post-submit redirects point straight here too.
//
// Phase 18: opening this section is also where the notification bell's
// "unseen" flag gets cleared  same "viewing the list marks it read"
// convention the Announcements bell uses. Before the SELECT below, so
// the freshly-cleared value doesn't need special-casing in the badge
// rendering.
$pdo->prepare('UPDATE document_request SET resident_seen = 1 WHERE resident_id = ? AND resident_seen = 0')
    ->execute([(int) $_SESSION['user_id']]);

$my_req_stmt = $pdo->prepare(
    "SELECT dr.id, dr.ref_code, dr.date_added, dr.date_modified, dr.issued_at, dr.channel, dr.doc_type,
            dr.docreq_purpose, dr.copies_allowed, dr.copies_granted, dr.validity_months_at_release,
            dt.doctype_name, drs.status_name,
            (SELECT COUNT(*) FROM document_copies dc WHERE dc.docreq_id = dr.id) AS used
     FROM document_request dr
     LEFT JOIN document_type dt ON dr.doc_type = dt.id
     LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
     WHERE dr.resident_id = ? AND dr.archive IS NULL
     ORDER BY dr.date_added DESC"
);
$my_req_stmt->execute([(int) $_SESSION['user_id']]);
$my_requests = $my_req_stmt->fetchAll();

/**
 * Resident-facing badge colours  deliberately not the same palette as
 * the staff queue (docreq_status_badge_color() in
 * includes/document-requests.php uses orange for Submitted). From a
 * resident's point of view "just submitted, nothing has happened yet"
 * reads better as neutral gray; orange is reserved for "someone is
 * actively working on it right now" (Evaluation). Per the resident-side
 * spec in docs/ROADMAP.md's Phase 7A task.
 */
function tracker_status_badge_color(?string $status): string
{
    return match ($status) {
        DOCREQ_STATUS_SUBMITTED  => 'var(--color-text-light)',
        DOCREQ_STATUS_EVALUATION => 'var(--color-warning)',
        DOCREQ_STATUS_COMPLETED  => 'var(--color-success)',
        DOCREQ_STATUS_REVOKED    => 'var(--color-danger)',
        DOCREQ_STATUS_AWAITING_PAYMENT => 'var(--color-warning)',
        default                  => 'var(--color-text-light)',
    };
}

/** One line under a My Documents card: what the resident can do with it. */
function my_document_note(array $r): string
{
    if ($r['status_name'] === DOCREQ_STATUS_AWAITING_PAYMENT) {
        return 'Waiting for your payment';
    }
    if ($r['status_name'] !== DOCREQ_STATUS_COMPLETED) {
        return 'Requested ' . format_date($r['date_added'], 'M d, Y');
    }
    $until = docreq_valid_until($r);
    $valid = $until ? 'valid until ' . format_date($until, 'M d, Y') : 'does not expire';
    if (docreq_is_past_validity($until)) {
        $valid = 'expired';
    }
    if ($r['channel'] === DOCREQ_CHANNEL_WALKIN) {
        return 'Issued at the barangay hall · ' . $valid;
    }
    if ($r['copies_allowed'] !== null) {
        $left = max(0, (int) $r['copies_allowed'] + (int) $r['copies_granted'] - (int) $r['used']);
        return $left . ' ' . ($left === 1 ? 'copy' : 'copies') . ' left to print · ' . $valid;
    }
    return 'Issued ' . format_date(docreq_issued_on($r), 'M d, Y') . ' · ' . $valid;
}

// Shouldn't happen (the session itself came from this row), but a
// staff member could have archived the resident record after login 
// treat a missing/archived row the same as "not verified" below rather
// than crashing on null array access.
$is_verified = $resident && $resident['verification_status'] === VERIFICATION_VERIFIED;

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];

$doc_types = [];
foreach ($pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id') as $row) {
    $doc_types[(int) $row['id']] = $row['doctype_name'];
}
$availability = [];
foreach ($doc_types as $id => $name) {
    $availability[$id] = docreq_online_availability($id);
}
$copy_limit = docreq_online_copy_limit();
// For the inline duplicate-rule warning; the controller re-checks.
$blocking = $is_verified ? docreq_blocking_requests($pdo, (int) $_SESSION['user_id']) : [];

/** A failed re-submit's value for a field (the applicant details are never posted). */
$val = fn (string $key) => $old[$key] ?? '';

$page_title = 'Document Request  Barangay Balibago Portal';
$active = 'document_request';
require __DIR__ . '/../portal/partials/header.php';
?>

<div class="page-header">
    <h1>Document Request</h1>
    <p class="text-muted">Get a Barangay Clearance, Certificate of Indigency, Certificate of Residency, or Barangay ID online. It's issued right away (free documents) or as soon as your online payment goes through, and you print it yourself.</p>
    <p class="text-muted mt-8">Already have one? <a href="#my-requests">Print it from My Documents below &darr;</a></p>
</div>

<?php if (!$is_verified): ?>
    <?php $notice_service = 'Document requests'; $notice_verb = 'apply'; require __DIR__ . '/../partials/verification-notice.php'; ?>
<?php else: ?>

    <style>
        .docreq-form-container {
            background: var(--color-surface);
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-sm);
            padding: var(--spacing-24);
            max-width: 760px;
            margin: 0 auto;
        }

        .docreq-form-section {
            margin-bottom: var(--spacing-32);
        }

        .docreq-form-section:last-of-type {
            margin-bottom: 0;
        }

        .docreq-form-section h3 {
            font-size: var(--font-size-large);
            margin: 0 0 var(--spacing-8) 0;
            color: var(--color-text);
        }

        .docreq-form-section > p {
            margin-top: 0;
            margin-bottom: var(--spacing-16);
        }

        .docreq-details { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: var(--spacing-12) var(--spacing-24); margin: 0; padding: var(--spacing-16); border-radius: var(--border-radius-md); background: var(--color-surface-2); }
        .docreq-details dt { font-size: var(--font-size-small); color: var(--color-text-light); text-transform: uppercase; }
        .docreq-details dd { margin: 2px 0 0; font-weight: var(--font-weight-medium); }
        .docreq-summary { margin: 0 0 var(--spacing-16); color: var(--color-text-light); }
        .docreq-summary strong { color: var(--color-text); }
        [data-dup-warning][hidden] { display: none; }

        .form-row {
            display: flex;
            gap: var(--spacing-16);
            flex-wrap: wrap;
        }

        .form-row-3col > .form-group {
            flex: 1;
            min-width: 160px;
        }

        .form-row-2col > .form-group {
            flex: 1;
            min-width: 160px;
        }

        @media (max-width: 640px) {
            .docreq-form-container {
                padding: var(--spacing-16);
            }

            .form-row {
                flex-direction: column;
            }

            .form-row > .form-group {
                flex: 1 !important;
                min-width: 100% !important;
            }
        }
    </style>

    <div class="docreq-form-container">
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

            <div class="docreq-form-section">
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
                                <?= esc($doc_types[$id]) ?>: <?= esc($a['message']) ?><br>
                            <?php endforeach; ?>
                        </small>
                    <?php endif; ?>
                </div>
            </div>

            <div class="docreq-form-section">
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

            <div class="docreq-form-section">
                <h3>3. Your details</h3>
                <p class="text-muted">The document is issued to you, with the details on your verified record. Something wrong? Visit the barangay hall to update it.</p>
                <dl class="docreq-details">
                    <div><dt>Name</dt><dd><?= esc(trim($resident['firstname'] . ' ' . ($resident['midname'] ? $resident['midname'] . ' ' : '') . $resident['lastname'])) ?></dd></div>
                    <div><dt>Date of birth</dt><dd><?= $resident['dob'] ? esc(format_date($resident['dob'], 'F j, Y')) : '' ?></dd></div>
                    <div><dt>Place of birth</dt><dd><?= esc(pob_format($resident['pob_city'], $resident['pob_province'])) ?></dd></div>
                </dl>
            </div>

            <p class="docreq-summary" data-summary>
                Each document includes <strong><?= $copy_limit ?> printable <?= $copy_limit === 1 ? 'copy' : 'copies' ?></strong>.
            </p>
            <script type="application/json" id="docreq-blocking"><?= json_encode($blocking, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary" data-submit-label data-copies="<?= $copy_limit ?>">Get Document</button>
                <a href="<?= esc(resident_landing_url()) ?>" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>

<?php endif; ?>

<style>
    .request-card {
        background: var(--color-surface);
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius-lg);
        padding: var(--spacing-16);
        margin-bottom: var(--spacing-12);
        transition: all 0.2s ease;
        cursor: pointer;
        text-decoration: none;
        color: inherit;
        display: block;
    }

    .request-card:hover {
        box-shadow: var(--shadow-sm);
        border-color: var(--color-primary-light);
    }

    .request-card.status--submitted {
        border-left: 4px solid var(--color-text-light);
    }

    .request-card.status--evaluation {
        border-left: 4px solid var(--color-warning);
    }

    .request-card.status--completed {
        border-left: 4px solid var(--color-success);
    }

    .request-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: var(--spacing-12);
        gap: var(--spacing-16);
    }

    .request-header-left {
        flex: 1;
        min-width: 0;
    }

    .request-ref-code {
        font-size: var(--font-size-large);
        font-weight: 600;
        color: var(--color-text);
        margin-bottom: var(--spacing-4);
    }

    .request-type {
        font-size: var(--font-size-small);
        color: var(--color-text-light);
        margin-top: 2px;
    }

    .request-status-badge {
        flex-shrink: 0;
        padding: var(--spacing-8) var(--spacing-12);
        border-radius: var(--border-radius-sm);
        font-size: var(--font-size-small);
        font-weight: 600;
        color: #fff;
    }

    .request-meta {
        font-size: var(--font-size-small);
        color: var(--color-text-light);
        margin-top: var(--spacing-12);
        padding-top: var(--spacing-12);
        border-top: 1px solid var(--color-border);
    }

    /* Empty state styling */
    .request-empty-state {
        text-align: center;
        padding: var(--spacing-48) var(--spacing-16);
        background: var(--color-surface);
        border-radius: var(--border-radius-lg);
        box-shadow: var(--shadow-sm);
    }

    .request-empty-state-icon {
        font-size: 48px;
        margin-bottom: var(--spacing-16);
    }

    .request-empty-state h3 {
        margin: 0 0 var(--spacing-8) 0;
        font-size: var(--font-size-large);
        color: var(--color-text);
    }

    .request-empty-state p {
        margin: 0;
        color: var(--color-text-light);
    }

    /* Responsive: on narrow screens, wrap the header vertically */
    @media (max-width: 640px) {
        .request-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .request-status-badge {
            align-self: flex-start;
            margin-top: var(--spacing-8);
        }
    }
</style>

<div class="page-header reveal-on-scroll" id="my-requests" style="margin-top:var(--spacing-32); padding-top:var(--spacing-32); border-top:1px solid var(--color-border);">
    <h2>My Documents</h2>
    <p class="text-muted">Every document you've requested online or been issued at the barangay hall. Open one to print its copies.</p>
</div>

<?php if (empty($my_requests)): ?>
    <div class="request-empty-state">
        <div class="request-empty-state-icon">📋</div>
        <h3>No documents yet</h3>
        <p>Request your first document using the form above.</p>
    </div>
<?php else: ?>
    <div>
        <?php foreach ($my_requests as $r): ?>
            <?php $view_url = 'view.php?id=' . (int) $r['id']; ?>
            <a href="<?= esc($view_url) ?>" class="request-card status--<?= str_replace(' ', '-', strtolower($r['status_name'] ?? 'submitted')) ?>">
                <div class="request-header">
                    <div class="request-header-left">
                        <div class="request-ref-code"><?= esc($r['ref_code']) ?></div>
                        <div class="request-type"><?= esc($r['doctype_name'] ?? 'Unknown') ?><?= $r['docreq_purpose'] ? ' · ' . esc($r['docreq_purpose']) : '' ?></div>
                    </div>
                    <span class="request-status-badge" style="background-color:<?= tracker_status_badge_color($r['status_name']) ?>;">
                        <?= esc(docreq_status_label($r['status_name'])) ?>
                    </span>
                </div>

                <div class="request-meta">
                    <?= esc(my_document_note($r)) ?>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
