<?php
/**
 * =====================================================================
 * MY PROFILE (resident side)  modules/resident/profile/index.php
 * =====================================================================
 * Phase 17. Two sections: read-only account info, and the Notification
 * Preferences form (POSTs to controller.php).
 *
 * Info is READ-ONLY deliberately  these are the same fields verified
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
 *  scripts/migrations/migrate-notification-preferences.php)  each gates one of
 * the app's three SMS triggers via includes/sms-helper.php's
 * resident_wants_sms() / the notify_announcements filter in
 * send_sms_broadcast_to_residents(). All default to 1 (opted in).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/sms-helper.php';
require_once __DIR__ . '/../../../includes/account-recovery.php'; // change password / email (2026-10)

require_resident_login();

$stmt = $pdo->prepare(
    'SELECT firstname, midname, lastname, email, username, contact_no, dob, gender,
            civil_status, religion, nationality, pob_city, pob_province, national_id_no, sitio, house_no,
            occupation, voter_status, precinct_no, vaccination_status, image,
            verification_status, residency_status, date_added,
            notify_document_requests, notify_court_reservations, notify_announcements, notify_announcements_email
     FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$resident = $stmt->fetch();

if (!$resident) {
    // Session pointed at a row that's gone (archived mid-session) 
    // require_resident_login()'s own revalidation will catch this on
    // the next page load; a blunt message here is a safe fallback.
    http_response_code(404);
    die('We could not load your profile. Please log in again.');
}

// vaccination_status is a plain INT with no lookup table in the schema
// (see modules/admin/residents/_form.php's comment  same placeholder
// mapping reused here for display, confirm the real category set with
// the adviser before defense).
$vaccination_labels = ['0' => 'Not Vaccinated', '1' => 'Partially Vaccinated', '2' => 'Fully Vaccinated', '3' => 'Fully Vaccinated + Booster'];
$resident['vaccination_status_label'] = $vaccination_labels[(string) $resident['vaccination_status']] ?? null;

$message = get_message();

$page_title = 'My Profile | ' . BARANGAY_NAME;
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
     PLACEHOLDER MARKUP  frontend-ui redesigns everything below this
     line. Every PHP variable it needs is already defined above:
       $resident  assoc array  ALL of these should be shown somewhere
                  in the Account Info section (2026-09 revision: show
                  every available field, not a curated subset):
                    firstname, midname, lastname (name)
                    username, email, contact_no
                    dob, gender, civil_status, religion, nationality, pob_city, pob_province
                    national_id_no, sitio, house_no
                    occupation, voter_status, precinct_no
                    vaccination_status_label (pre-decoded display string,
                      or null if never set  use vaccination_status_label,
                      NOT the raw vaccination_status int)
                    verification_status, residency_status
                    date_added ("Member since")
                    notify_document_requests, notify_court_reservations,
                    notify_announcements (each 0 or 1  Notification
                    Preferences section, not Account Info)
                  Several of these are commonly blank for a given
                  resident (religion, nationality, national_id_no,
                  occupation, voter_status, precinct_no, house_no) 
                  render a sensible placeholder (e.g. "" or "Not
                  provided") rather than an empty value or omitting the
                  field, so the layout doesn't jump around per-resident.
     Notification form: POST to controller.php, csrf_input(), checkbox
     names notify_document_requests / notify_court_reservations /
     notify_announcements (checked = matches $resident's current value).
     =================================================================== -->

<style>
    .profile-info-section {
        margin-bottom: var(--spacing-32);
    }

    .profile-info-section-title {
        font-size: var(--font-size-small);
        font-weight: var(--font-weight-bold);
        color: var(--color-text-light);
        text-transform: uppercase;
        letter-spacing: 0.3px;
        margin-bottom: var(--spacing-16);
        padding-bottom: var(--spacing-8);
        border-bottom: 1px solid var(--color-border);
    }

    .profile-info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: var(--spacing-24) var(--spacing-32);
        margin-bottom: var(--spacing-24);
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

    .profile-info-placeholder {
        font-size: var(--font-size-base);
        color: var(--color-text-light);
        font-weight: var(--font-weight-normal);
        font-style: italic;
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

    /* pointer-events: none on both  without it these paint ON TOP of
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
        "input:checked + .toggle-switch" can never match (a parent isn't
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

    <?php
    // Set through Resident Records by staff (modules/admin/residents/),
    // same as an official's photo  read-only here for the same reason
    // every other field on this page is: a resident self-editing their
    // own record would bypass staff verification. Reuses .profile-photo
    // from components.css (introduced for the staff profile page,
    // modules/admin/profile/index.php) so both profile pages match.
    ?>
    <?php if (!empty($resident['image'])): ?>
        <img class="profile-photo" src="<?= esc(BASE_URL . '/uploads/' . $resident['image']) ?>" alt="">
    <?php else: ?>
        <div class="profile-photo" aria-hidden="true"></div>
    <?php endif; ?>

    <!-- Identity & Account -->
    <div class="profile-info-section">
        <div class="profile-info-section-title">Identity & Account</div>
        <div class="profile-info-grid">
            <div class="profile-info-item">
                <div class="profile-info-label">Full Name</div>
                <div class="profile-info-value"><?= esc(trim($resident['firstname'] . ' ' . $resident['midname'] . ' ' . $resident['lastname'])) ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Username</div>
                <div class="profile-info-value"><?= esc($resident['username'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Email</div>
                <div class="profile-info-value"><?= esc($resident['email'] ?? '') ?></div>
            </div>
        </div>
    </div>

    <!-- Contact Information -->
    <div class="profile-info-section">
        <div class="profile-info-section-title">Contact Information</div>
        <div class="profile-info-grid">
            <div class="profile-info-item">
                <div class="profile-info-label">Phone Number</div>
                <div class="profile-info-value"><?= esc($resident['contact_no'] ?? '') ?></div>
            </div>
        </div>
    </div>

    <!-- Personal Information -->
    <div class="profile-info-section">
        <div class="profile-info-section-title">Personal Information</div>
        <div class="profile-info-grid">
            <div class="profile-info-item">
                <div class="profile-info-label">Date of Birth</div>
                <div class="profile-info-value"><?= $resident['dob'] ? esc(format_date($resident['dob'], 'M d, Y')) : '' ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Gender</div>
                <div class="profile-info-value"><?= esc($resident['gender'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Civil Status</div>
                <div class="profile-info-value"><?= esc($resident['civil_status'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Religion</div>
                <div class="profile-info-value"><?= esc($resident['religion'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Nationality</div>
                <div class="profile-info-value"><?= esc($resident['nationality'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Place of Birth</div>
                <div class="profile-info-value"><?= esc(pob_format($resident['pob_city'] ?? null, $resident['pob_province'] ?? null)) ?></div>
            </div>
        </div>
    </div>

    <!-- Identification & Health -->
    <div class="profile-info-section">
        <div class="profile-info-section-title">Identification & Health</div>
        <div class="profile-info-grid">
            <div class="profile-info-item">
                <div class="profile-info-label">National ID Number</div>
                <div class="profile-info-value"><?= esc($resident['national_id_no'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Vaccination Status</div>
                <div class="profile-info-value"><?= esc($resident['vaccination_status_label'] ?? '') ?></div>
            </div>
        </div>
    </div>

    <!-- Residency & Civic -->
    <div class="profile-info-section">
        <div class="profile-info-section-title">Residency & Civic Information</div>
        <div class="profile-info-grid">
            <div class="profile-info-item">
                <div class="profile-info-label">Sitio</div>
                <div class="profile-info-value"><?= esc($resident['sitio'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">House Number</div>
                <div class="profile-info-value"><?= esc($resident['house_no'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Residency Status</div>
                <div class="profile-info-value"><?= esc($resident['residency_status'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Occupation</div>
                <div class="profile-info-value"><?= esc($resident['occupation'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Voter Status</div>
                <div class="profile-info-value"><?= esc($resident['voter_status'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Precinct Number</div>
                <div class="profile-info-value"><?= esc($resident['precinct_no'] ?? '') ?></div>
            </div>
        </div>
    </div>

    <!-- Account Status & History -->
    <div class="profile-info-section">
        <div class="profile-info-section-title">Account Status & History</div>
        <div class="profile-info-grid">
            <div class="profile-info-item">
                <div class="profile-info-label">Verification Status</div>
                <div class="profile-info-value"><?= esc($resident['verification_status'] ?? '') ?></div>
            </div>
            <div class="profile-info-item">
                <div class="profile-info-label">Member Since</div>
                <div class="profile-info-value"><?= $resident['date_added'] ? esc(format_date($resident['date_added'], 'M d, Y')) : '' ?></div>
            </div>
        </div>
    </div>

</div>

<div class="section">
    <h2>Notification Preferences</h2>
    <p class="text-muted" style="margin-bottom: var(--spacing-24);">Choose how you'd like to be notified. Announcements and updates always appear on this portal.</p>
    <?php if (!sms_enabled()): ?>
        <p class="text-muted" style="margin-bottom: var(--spacing-24);">SMS notifications are currently turned off by the barangay. Your choices below are saved and apply once they're back on.</p>
    <?php endif; ?>
    <form method="post" action="controller.php">
        <?= csrf_input() ?>
        <div class="prefs-group">
            <div class="toggle-wrapper">
                <div class="toggle-switch">
                    <input type="checkbox" name="notify_document_requests" value="1" <?= $resident['notify_document_requests'] ? 'checked' : '' ?>>
                </div>
                <label class="toggle-label">
                    <strong>Document Requests (SMS)</strong>
                    <small>Text me about my document requests</small>
                </label>
            </div>
            <div class="toggle-wrapper">
                <div class="toggle-switch">
                    <input type="checkbox" name="notify_court_reservations" value="1" <?= $resident['notify_court_reservations'] ? 'checked' : '' ?>>
                </div>
                <label class="toggle-label">
                    <strong>Court Reservations (SMS)</strong>
                    <small>Text me when my reservation is changed or cancelled</small>
                </label>
            </div>
            <div class="toggle-wrapper">
                <div class="toggle-switch">
                    <input type="checkbox" name="notify_announcements_email" value="1" <?= $resident['notify_announcements_email'] ? 'checked' : '' ?>>
                </div>
                <label class="toggle-label">
                    <strong>Announcements (Email)</strong>
                    <small>Email me announcements the barangay chooses to send out</small>
                </label>
            </div>
            <div class="toggle-wrapper">
                <div class="toggle-switch">
                    <input type="checkbox" name="notify_announcements" value="1" <?= $resident['notify_announcements'] ? 'checked' : '' ?>>
                </div>
                <label class="toggle-label">
                    <strong>Announcements (SMS)</strong>
                    <small>Text me urgent announcements only</small>
                </label>
            </div>
        </div>
        <div class="form-actions" style="margin-top: var(--spacing-32);">
            <button type="submit" class="btn btn-primary">Save Preferences</button>
        </div>
    </form>
</div>

<?php
// Sign-in details (2026-10): change password / change email. Posts to
// account.php; logic in includes/account-recovery.php. A half-finished
// email change shows its code box instead of the first form.
$email_pending = recovery_email_pending((int) $_SESSION['user_id']);
?>
<style>
    .signin-fold { border: 1px solid var(--color-border); border-radius: var(--border-radius-md); background: var(--color-surface); margin-bottom: var(--spacing-12); }
    .signin-fold > summary { cursor: pointer; padding: var(--spacing-12) var(--spacing-16); font-weight: var(--font-weight-bold); }
    .signin-fold[open] > summary { border-bottom: 1px solid var(--color-border); }
    .signin-fold-body { padding: var(--spacing-16); max-width: 460px; }
</style>
<div class="section" id="sign-in-details">
    <h2>Sign-in Details</h2>
    <p class="text-muted" style="margin-bottom: var(--spacing-16);">
        Your email address is <strong><?= esc($resident['email'] ?? '') ?></strong>. We use it for login codes and payment acknowledgements.
        Changing your password or email signs out your remembered devices and sends a security notice to your old email address.
    </p>

    <details class="signin-fold" id="change-password">
        <summary>Change password</summary>
        <div class="signin-fold-body">
            <form method="post" action="account.php" autocomplete="off">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="change_password">
                <div class="form-group">
                    <label for="current_password">Current password</label>
                    <input type="password" id="current_password" name="current_password" class="form-input" autocomplete="current-password" required>
                </div>
                <div class="form-group">
                    <label for="new_password">New password</label>
                    <input type="password" id="new_password" name="new_password" class="form-input" minlength="8" autocomplete="new-password" required>
                    <span class="form-help">At least 8 characters.</span>
                </div>
                <div class="form-group">
                    <label for="new_password_confirm">Confirm new password</label>
                    <input type="password" id="new_password_confirm" name="new_password_confirm" class="form-input" minlength="8" autocomplete="new-password" required>
                </div>
                <button type="submit" class="btn btn-primary">Change password</button>
            </form>
        </div>
    </details>

    <details class="signin-fold" id="change-email" <?= $email_pending ? 'open' : '' ?>>
        <summary>Change email address</summary>
        <div class="signin-fold-body">
            <?php if ($email_pending): ?>
                <p>We emailed a 6-digit code to <strong><?= esc(otp_mask_email($email_pending['email'])) ?></strong>. Enter it to confirm the change. It expires in <?= OTP_TTL_MINUTES ?> minutes.</p>
                <form method="post" action="account.php" autocomplete="off">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="email_verify">
                    <div class="form-group">
                        <label for="email_code">6-digit code</label>
                        <input type="text" id="email_code" name="code" class="form-input otp-input" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Confirm new email</button>
                </form>
                <form method="post" action="account.php" style="margin-top: var(--spacing-12);">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="email_cancel">
                    <button type="submit" class="btn-link">Cancel this change</button>
                </form>
            <?php else: ?>
                <form method="post" action="account.php" autocomplete="off">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="email_send">
                    <div class="form-group">
                        <label for="new_email">New email address</label>
                        <input type="email" id="new_email" name="new_email" class="form-input" maxlength="100" autocomplete="email" required>
                        <span class="form-help">We'll send a code to this address. Your email only changes once you enter it.</span>
                    </div>
                    <div class="form-group">
                        <label for="email_current_password">Current password</label>
                        <input type="password" id="email_current_password" name="current_password" class="form-input" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Send code</button>
                </form>
            <?php endif; ?>
        </div>
    </details>
    <script>
        // Open the form a redirect points at (#change-password / #change-email).
        (function () {
            var target = location.hash ? document.querySelector(location.hash) : null;
            if (target && target.tagName === 'DETAILS') { target.open = true; target.scrollIntoView(); }
        })();
    </script>
</div>

<?php render_trusted_devices_section($pdo, 'resident', (int) $_SESSION['user_id'], 'controller.php'); ?>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
