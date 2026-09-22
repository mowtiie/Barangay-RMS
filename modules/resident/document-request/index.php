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
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

require_resident_login();
require_feature('eservice.document_request');  // System Administrator can switch this e-service off (module 2.8.4)

$stmt = $pdo->prepare(
    'SELECT firstname, midname, lastname, dob, pob, email, contact_no, verification_status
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
    "SELECT dr.id, dr.ref_code, dr.date_added, dt.doctype_name, drs.status_name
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
        default                  => 'var(--color-text-light)',
    };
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
$payment_types = [];
foreach ($pdo->query('SELECT id, type_name FROM payment_type ORDER BY id') as $row) {
    $payment_types[(int) $row['id']] = $row['type_name'];
}

/** current value for a field: a failed re-submit wins, then the resident record. */
$val = function (string $key, string $residentKey = null) use ($old, $resident) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    return $resident[$residentKey ?? $key] ?? '';
};

$page_title = 'Document Request  Barangay Balibago Portal';
$active = 'document_request';
require __DIR__ . '/../portal/partials/header.php';
?>

<div class="page-header">
    <h1>Document Request</h1>
    <p class="text-muted">Apply online for a Barangay Clearance, Certificate of Indigency, Certificate of Residency, or Barangay ID.</p>
    <p class="text-muted mt-8">Already submitted one? <a href="#my-requests">Track your requests below &darr;</a></p>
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

        <form method="post" action="controller.php" id="docreq-form">
            <?= csrf_input() ?>

            <div class="docreq-form-section">
                <h3>Your details</h3>
                <p class="text-muted">Pre-filled from your resident profile  fix anything that's out of date.</p>

                <div class="form-row form-row-3col">
                    <div class="form-group">
                        <label for="firstname">First name *</label>
                        <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($val('firstname')) ?>" required maxlength="50">
                    </div>
                    <div class="form-group">
                        <label for="midname">Middle name</label>
                        <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($val('midname')) ?>" maxlength="50">
                    </div>
                    <div class="form-group">
                        <label for="lastname">Last name *</label>
                        <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($val('lastname')) ?>" required maxlength="50">
                    </div>
                </div>

                <div class="form-row form-row-2col">
                    <div class="form-group" style="flex:1; min-width:160px;">
                        <label for="dob">Date of birth</label>
                        <input type="date" id="dob" name="dob" class="form-input" value="<?= esc(substr((string) $val('dob'), 0, 10)) ?>">
                    </div>
                    <div class="form-group" style="flex:1.5; min-width:160px;">
                        <label for="pob">Place of birth</label>
                        <input type="text" id="pob" name="pob" class="form-input" value="<?= esc($val('pob')) ?>">
                    </div>
                </div>

                <div class="form-row form-row-2col">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" class="form-input" value="<?= esc($val('email')) ?>" maxlength="50">
                    </div>
                    <div class="form-group">
                        <label for="contactno">Contact number</label>
                        <input type="text" id="contactno" name="contactno" class="form-input" value="<?= esc($val('contactno', 'contact_no')) ?>" maxlength="50">
                    </div>
                </div>
            </div>

            <div class="docreq-form-section">
                <h3>Request</h3>

                <div class="form-group">
                    <label for="doc_type">Document *</label>
                    <select id="doc_type" name="doc_type" class="form-select" required>
                        <option value="">-- Select a document --</option>
                        <?php foreach ($doc_types as $id => $name): ?>
                            <option value="<?= (int) $id ?>" <?= (string) $val('doc_type') === (string) $id ? 'selected' : '' ?>>
                                <?= esc($name) ?>  ₱<?= number_format(docreq_fee((int) $id), 2) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="docreq_purpose">Purpose *</label>
                    <textarea id="docreq_purpose" name="docreq_purpose" class="form-input" rows="4" required placeholder="e.g. employment requirement, school enrollment, ID application, proof of residency"><?= esc($val('docreq_purpose')) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="payment_type">Payment method *</label>
                    <select id="payment_type" name="payment_type" class="form-select" required>
                        <option value="">-- Select how you'll pay --</option>
                        <?php foreach ($payment_types as $id => $name): ?>
                            <option value="<?= (int) $id ?>" <?= (string) $val('payment_type') === (string) $id ? 'selected' : '' ?>>
                                <?= esc($name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Choose <strong>PayMongo (Test Mode)</strong> to pay online now  you'll be taken to a secure checkout page right after submitting, and staff start processing once payment clears. For E-Wallet or Bank Transfer, staff confirm your payment when the document is released.</small>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Submit Request</button>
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
    <h2>My Requests</h2>
    <p class="text-muted">Every request you've submitted, from Submitted through Completed.</p>
</div>

<?php if (empty($my_requests)): ?>
    <div class="request-empty-state">
        <div class="request-empty-state-icon">📋</div>
        <h3>No requests yet</h3>
        <p>Submit your first document request using the form above.</p>
    </div>
<?php else: ?>
    <div>
        <?php foreach ($my_requests as $r): ?>
            <?php $view_url = 'view.php?id=' . (int) $r['id']; ?>
            <a href="<?= esc($view_url) ?>" class="request-card status--<?= str_replace(' ', '-', strtolower($r['status_name'] ?? 'submitted')) ?>">
                <div class="request-header">
                    <div class="request-header-left">
                        <div class="request-ref-code"><?= esc($r['ref_code']) ?></div>
                        <div class="request-type"><?= esc($r['doctype_name'] ?? 'Unknown') ?></div>
                    </div>
                    <span class="request-status-badge" style="background-color:<?= tracker_status_badge_color($r['status_name']) ?>;">
                        <?= esc($r['status_name'] ?? 'Unknown') ?>
                    </span>
                </div>

                <div class="request-meta">
                    Requested <?= esc(format_date($r['date_added'], 'M d, Y')) ?>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
