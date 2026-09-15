<?php
/**
 * =====================================================================
 * MY PROFILE (resident side) — modules/resident/profile/index.php
 * =====================================================================
 * Phase 17. Two sections: read-only account info, and the Notification
 * Preferences form (POSTs to controller.php).
 *
 * Info is READ-ONLY deliberately — these are the same fields verified
 * against the resident's uploaded government ID during registration
 * (see MODULE_SPEC.md's Registration section); letting a resident
 * silently edit their own name/DOB/etc. here would undermine that
 * verification without a re-review step. If self-service edits are
 * wanted later, that's a new, separate change-request flow (through
 * staff review, like Document Request/Survey already are), not a plain
 * form on this page.
 *
 * $notify_* below are resident_records.notify_document_requests /
 * notify_court_reservations / notify_announcements (Phase 17 migration
 * — scripts/migrate-notification-preferences.php) — each gates one of
 * the app's three SMS triggers via includes/sms-helper.php's
 * resident_wants_sms() / the notify_announcements filter in
 * send_sms_broadcast_to_residents(). All default to 1 (opted in).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_resident_login();

$stmt = $pdo->prepare(
    'SELECT firstname, midname, lastname, email, username, contact_no, dob, gender,
            civil_status, sitio, house_no, verification_status, date_added,
            notify_document_requests, notify_court_reservations, notify_announcements
     FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$resident = $stmt->fetch();

if (!$resident) {
    // Session pointed at a row that's gone (archived mid-session) —
    // require_resident_login()'s own revalidation will catch this on
    // the next page load; a blunt message here is a safe fallback.
    http_response_code(404);
    die('We could not load your profile. Please log in again.');
}

$message = get_message();

$page_title = 'My Profile — Barangay Balibago Portal';
$active = 'profile';
require __DIR__ . '/../portal/partials/header.php';
?>

<div class="page-header">
    <h1>My Profile</h1>
    <p class="text-muted">Your account info and notification preferences.</p>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
<?php endif; ?>

<!-- ===================================================================
     PLACEHOLDER MARKUP — frontend-ui redesigns everything below this
     line. Every PHP variable it needs is already defined above:
       $resident  assoc array: firstname, midname, lastname, email,
                  username, contact_no, dob, gender, civil_status,
                  sitio, house_no, verification_status, date_added,
                  notify_document_requests, notify_court_reservations,
                  notify_announcements (each 0 or 1)
     Notification form: POST to controller.php, csrf_input(), checkbox
     names notify_document_requests / notify_court_reservations /
     notify_announcements (checked = matches $resident's current value).
     =================================================================== -->

<style>
    .profile-info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: var(--spacing-24) var(--spacing-32);
        margin-bottom: var(--spacing-32);
    }

    .profile-info-item {
        display: flex;
        flex-direction: column;
    }

    .profile-info-label {
        font-size: var(--font-size-small);
        text-transform: uppercase;
        color: var(--color-text-light);
        font-weight: var(--font-weight-bold);
        margin-bottom: var(--spacing-8);
        letter-spacing: 0.3px;
    }

    .profile-info-value {
        font-size: var(--font-size-base);
        color: var(--color-text);
        font-weight: var(--font-weight-normal);
        word-break: break-word;
    }

    .prefs-group {
        display: flex;
        flex-direction: column;
        gap: var(--spacing-16);
    }

    .toggle-wrapper {
        display: flex;
        align-items: center;
        gap: var(--spacing-16);
        padding: var(--spacing-12) var(--spacing-16);
        background-color: var(--color-surface-2);
        border-radius: var(--border-radius-md);
        border: 1px solid var(--color-border);
        transition: background-color 0.2s ease, border-color 0.2s ease;
    }

    .toggle-wrapper:has(input:checked) {
        background-color: var(--alert-success-bg);
        border-color: var(--color-success);
    }

    .toggle-switch {
        position: relative;
        display: inline-flex;
        align-items: center;
        width: 48px;
        height: 28px;
        flex-shrink: 0;
    }

    .toggle-switch input[type="checkbox"] {
        position: absolute;
        width: 100%;
        height: 100%;
        opacity: 0;
        cursor: pointer;
        margin: 0;
        padding: 0;
        border: none;
        background: none;
    }

    /* pointer-events: none on both — without it these paint ON TOP of
       the checkbox (pseudo-elements stack above a same-position real
       child with no explicit z-index) and silently swallow clicks
       aimed at the knob/track, since a mouse click there never reaches
       the actual <input> underneath. */
    .toggle-switch::before {
        content: '';
        position: absolute;
        width: 100%;
        height: 100%;
        background-color: var(--color-border);
        border-radius: 14px;
        transition: background-color 0.3s ease;
        pointer-events: none;
    }

    .toggle-switch::after {
        content: '';
        position: absolute;
        width: 24px;
        height: 24px;
        background-color: var(--color-white);
        border-radius: 50%;
        left: 2px;
        transition: left 0.3s ease;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.15);
        pointer-events: none;
    }

    /* The checkbox is a CHILD of .toggle-switch, not a preceding sibling
       — "input:checked + .toggle-switch" can never match (a parent isn't
       a sibling of its own child). :has() targets the same element these
       ::before/::after pseudo-elements actually belong to. */
    .toggle-switch:has(input[type="checkbox"]:checked)::before {
        background-color: var(--color-success);
    }

    .toggle-switch:has(input[type="checkbox"]:checked)::after {
        left: calc(100% - 26px);
    }

    .toggle-switch:has(input[type="checkbox"]:focus-visible)::before {
        outline: 2px solid var(--color-primary-light);
        outline-offset: 2px;
    }

    .toggle-label {
        flex: 1;
        cursor: pointer;
    }

    .toggle-label strong {
        display: block;
        color: var(--color-text);
        font-weight: var(--font-weight-bold);
        margin-bottom: 2px;
    }

    .toggle-label small {
        display: block;
        color: var(--color-text-light);
        font-size: var(--font-size-small);
    }
</style>

<div class="section">
    <h2>Account Info</h2>
    <div class="profile-info-grid">
        <div class="profile-info-item">
            <div class="profile-info-label">Name</div>
            <div class="profile-info-value"><?= esc(trim($resident['firstname'] . ' ' . $resident['midname'] . ' ' . $resident['lastname'])) ?></div>
        </div>
        <div class="profile-info-item">
            <div class="profile-info-label">Username</div>
            <div class="profile-info-value"><?= esc($resident['username'] ?? '—') ?></div>
        </div>
        <div class="profile-info-item">
            <div class="profile-info-label">Email</div>
            <div class="profile-info-value"><?= esc($resident['email'] ?? '—') ?></div>
        </div>
        <div class="profile-info-item">
            <div class="profile-info-label">Contact Number</div>
            <div class="profile-info-value"><?= esc($resident['contact_no'] ?? '—') ?></div>
        </div>
        <div class="profile-info-item">
            <div class="profile-info-label">Verification Status</div>
            <div class="profile-info-value"><?= esc($resident['verification_status'] ?? '—') ?></div>
        </div>
    </div>
</div>

<div class="section">
    <h2>Notification Preferences</h2>
    <p class="text-muted" style="margin-bottom: var(--spacing-24);">Choose which updates you'd like to receive via SMS.</p>
    <form method="post" action="controller.php">
        <?= csrf_input() ?>
        <div class="prefs-group">
            <div class="toggle-wrapper">
                <div class="toggle-switch">
                    <input type="checkbox" name="notify_document_requests" value="1" <?= $resident['notify_document_requests'] ? 'checked' : '' ?>>
                </div>
                <label class="toggle-label">
                    <strong>Document Requests</strong>
                    <small>Get updates on your document request status</small>
                </label>
            </div>
            <div class="toggle-wrapper">
                <div class="toggle-switch">
                    <input type="checkbox" name="notify_court_reservations" value="1" <?= $resident['notify_court_reservations'] ? 'checked' : '' ?>>
                </div>
                <label class="toggle-label">
                    <strong>Court Reservations</strong>
                    <small>Be notified when your reservation is approved or rejected</small>
                </label>
            </div>
            <div class="toggle-wrapper">
                <div class="toggle-switch">
                    <input type="checkbox" name="notify_announcements" value="1" <?= $resident['notify_announcements'] ? 'checked' : '' ?>>
                </div>
                <label class="toggle-label">
                    <strong>Announcements</strong>
                    <small>Receive notifications about important barangay announcements</small>
                </label>
            </div>
        </div>
        <div class="form-actions" style="margin-top: var(--spacing-32);">
            <button type="submit" class="btn btn-primary">Save Preferences</button>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
