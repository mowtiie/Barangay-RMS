<?php
/**
 * =====================================================================
 * RESIDENT REGISTRATION  modules/resident/register.php
 * =====================================================================
 * Creates a resident's portal account (name/contact/email/username/
 * password land in resident_records  see the schema comment on that
 * table for why residents aren't in the staff `users` table).
 *
 * PHASE 6B: extends the Phase 2 account-creation form with the
 * verification step MODULE_SPEC.md's Registration section requires
 * before a resident gets full e-services access:
 *   1. A government ID upload (image or PDF).
 *   2. A browser geolocation capture (GPS lat/lng).
 * The account is created with verification_status = 'Pending' and is
 * NOT logged in  modules/admin/resident-verification/ is where an
 * Admin/Secretary reviews the ID + GPS and approves or rejects it.
 * Only a 'Verified' account can log in (modules/resident/login.php).
 *
 * DESIGN CHOICE  GPS is required, no manual-address fallback: MODULE_SPEC.md
 * treats the GPS check as one of the two required verification steps, and
 * a typed address is trivial to fake in a way a device's actual location
 * isn't. So if geolocation is denied/unavailable, submission is blocked
 * with the message the phase spec asked for, both client-side (JS, for
 * immediate feedback) and server-side (the real enforcement  see below).
 *
 * LOGGING NOTE: this does NOT call log_activity() for the registration
 * itself. user_logs.user_id is NOT NULL with a foreign key to the STAFF
 * `users` table (see includes/activity-logger.php's GOTCHA comment) 
 * a brand-new resident_records row has no users.id to attach a log row
 * to, so calling log_activity() here would throw a foreign key
 * violation. Falls back to error_log(), same as the original Phase 2
 * version of this file did.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

$errors = [];
$old = [
    'firstname' => '', 'midname' => '', 'lastname' => '', 'email' => '', 'contact_no' => '',
    'username' => '', 'id_document_type' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
    }

    // ---------------------------------------------------------------
    // SERVER-SIDE VALIDATION
    // The registration form also has client-side JS validation (see
    // the <script> below) so users get instant feedback without a
    // round trip  but client-side checks are trivially bypassed
    // (disable JS, use curl, edit the DOM). Every rule enforced here
    // is enforced AGAIN, independently, on the server, because the
    // server is the only copy of this code we actually control.
    // ---------------------------------------------------------------
    $firstname = trim($_POST['firstname'] ?? '');
    $midname = trim($_POST['midname'] ?? '') ?: null;
    $lastname = trim($_POST['lastname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $contact_no = trim($_POST['contact_no'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';
    $id_document_type = trim($_POST['id_document_type'] ?? '');
    $gps_lat = trim($_POST['gps_lat'] ?? '');
    $gps_lng = trim($_POST['gps_lng'] ?? '');

    $old = compact('firstname', 'midname', 'lastname', 'email', 'contact_no', 'username', 'id_document_type');

    if ($firstname === '' || $lastname === '') {
        $errors[] = 'First and last name are required.';
    }
    if (!is_valid_email($email)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($contact_no === '') {
        $errors[] = 'Contact number is required.';
    }
    if (strlen($username) < 4) {
        $errors[] = 'Username must be at least 4 characters.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($password !== $password_confirm) {
        $errors[] = 'Password and confirmation do not match.';
    }

    // --- Government ID type ------------------------------------------
    if (!in_array($id_document_type, GOV_ID_TYPES, true)) {
        $errors[] = 'Please select a valid government ID type.';
    }

    // --- Government ID upload (required; jpg/png/pdf, MIME-sniffed) --
    $id_document_path = null;
    $id_upload = handle_id_document_upload($_FILES['id_document'] ?? []);
    if (!$id_upload['ok']) {
        $errors[] = $id_upload['error'];
    } else {
        $id_document_path = $id_upload['path'];
    }

    // --- GPS coordinates (required  see DESIGN CHOICE note above) ---
    // SECURITY NOTE: this is presence/range validation only. A client
    // can report ANY coordinates it wants (spoofed geolocation, a
    // modified request)  this check catches "no location was sent" or
    // "garbage was sent," not "the location is genuine." The real
    // screening happens in modules/admin/resident-verification/review.php,
    // where a staff member looks at the map link themselves before
    // approving. Never treat this as an automated residency gatekeeper.
    if ($gps_lat === '' || $gps_lng === '' || !is_numeric($gps_lat) || !is_numeric($gps_lng)) {
        $errors[] = 'Location access is required to verify residency. Please enable location services and click "Verify My Location."';
    } elseif ((float)$gps_lat < -90 || (float)$gps_lat > 90 || (float)$gps_lng < -180 || (float)$gps_lng > 180) {
        $errors[] = 'The location captured looks invalid. Please try "Verify My Location" again.';
    }

    // --- Terms/Privacy consent (required) -----------------------------
    // Not persisted anywhere yet  resident_records has no column for
    // "accepted terms on <date>". Adding one is a schema change (see
    // CLAUDE.md: flag new columns for adviser confirmation), so for now
    // this is enforced at submission time only, same as the CSRF check
    // above. Revisit if the panel wants a stored audit trail of consent.
    if (empty($_POST['accept_terms'])) {
        $errors[] = 'You must agree to the Terms of Service and Privacy Policy to register.';
    }

    // Check the username isn't already taken. This is a courtesy check
    // for a friendly error message  the UNIQUE constraint on
    // resident_records.username (see docs/DATABASE_SCHEMA.sql) is the
    // real backstop, since two people could theoretically submit the
    // same username in the split second between this check and the
    // INSERT below (a race condition). We still catch that below.
    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id FROM resident_records WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $errors[] = 'That username is already taken.';
        }
    }

    // Same courtesy check for email (2026-09)  resident_records.email is
    // now UNIQUE too (scripts/migrate-resident-email-unique.php), since
    // the portal login accepts either username or email and needs each
    // to resolve to exactly one account. Same race-condition caveat as
    // username above; the INSERT's catch block below is the real backstop.
    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id FROM resident_records WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = 'That email is already registered.';
        }
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO resident_records
                    (firstname, midname, lastname, email, contact_no, username, password,
                     id_document_type, id_document_path, gps_lat, gps_lng,
                     verification_status, date_added)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([
                $firstname,
                $midname,
                $lastname,
                $email,
                $contact_no,
                $username,
                hash_password($password), // never store the plaintext $password itself
                $id_document_type,
                $id_document_path,
                (float)$gps_lat,
                (float)$gps_lng,
                VERIFICATION_PENDING,
            ]);

            // See the LOGGING NOTE in this file's top comment for why
            // this is error_log(), not log_activity().
            error_log('New resident registration (pending verification): username=' . $username . ', resident_records.id=' . $pdo->lastInsertId());

            header('Location: register.php?success=1');
            exit;
        } catch (PDOException $e) {
            // Catches the race-condition case above (two simultaneous
            // signups with the same username both pass the SELECT
            // check, then the UNIQUE constraint rejects the second
            // INSERT) plus any other DB-level failure.
            error_log('Resident registration failed: ' . $e->getMessage());
            $errors[] = 'Registration failed. Please try again.';
        }
    }
}

$success = isset($_GET['success']);
$page_title = 'Register  Barangay Balibago Portal';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Create Your Resident Account</h1>
    <p class="text-muted">
        Registration has two steps: creating your account, then verification.
        After you submit, an Admin or Secretary will review your government ID
        and location before your account is activated.
    </p>
</div>

<?php if ($success): ?>
    <div class="alert alert-success">
        Your account has been created and is <strong>pending verification</strong>.
        You'll be notified once approved  please check back and try logging in later.
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul class="mb-0" style="margin-bottom:0;">
            <?php foreach ($errors as $err): ?>
                <li><?= esc($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<style>
    .register-form-wrap {
        max-width: 620px;
        margin: 0 auto;
    }

    .register-card {
        background-color: var(--color-surface);
        border-radius: var(--border-radius-lg);
        box-shadow: var(--shadow-sm);
        padding: var(--spacing-24);
        margin-bottom: var(--spacing-24);
    }

    .register-card-header {
        display: flex;
        align-items: center;
        gap: var(--spacing-12);
        margin-bottom: var(--spacing-24);
    }

    .register-card-number {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background-color: var(--color-primary);
        color: var(--color-white);
        font-weight: var(--font-weight-bold);
        font-size: var(--font-size-base);
        flex-shrink: 0;
    }

    .register-card-header h2 {
        margin: 0;
        font-size: var(--font-size-large);
        color: var(--color-text);
    }

    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: var(--spacing-16);
    }

    .form-row-3 {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr;
        gap: var(--spacing-16);
    }

    @media (max-width: 600px) {
        .form-row,
        .form-row-3 {
            grid-template-columns: 1fr;
        }

        .register-card {
            padding: var(--spacing-16);
        }

        .register-card-number {
            width: 28px;
            height: 28px;
            font-size: 13px;
        }
    }

    .location-callout {
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius-md);
        background-color: var(--color-surface-2);
        padding: var(--spacing-16);
        margin-bottom: var(--spacing-16);
    }

    .location-callout-header {
        display: flex;
        align-items: center;
        gap: var(--spacing-8);
        margin-bottom: var(--spacing-12);
    }

    .location-callout-icon {
        font-size: 20px;
        flex-shrink: 0;
    }

    .location-callout-title {
        margin: 0;
        font-weight: var(--font-weight-bold);
        color: var(--color-text);
        font-size: var(--font-size-base);
    }

    .location-callout-help {
        margin: 0 0 var(--spacing-12) 0;
        font-size: var(--font-size-small);
        color: var(--color-text-light);
    }

    .location-button-group {
        display: flex;
        flex-direction: column;
        gap: var(--spacing-8);
    }

    .location-status-text {
        font-size: var(--font-size-small);
        margin: 0;
    }

    .terms-consent {
        border-top: 1px solid var(--color-border);
        padding-top: var(--spacing-16);
        margin-top: var(--spacing-24);
    }

    .terms-consent label {
        display: flex;
        align-items: flex-start;
        gap: var(--spacing-8);
        font-weight: normal;
    }

    .terms-consent input[type="checkbox"] {
        margin-top: 4px;
        flex-shrink: 0;
    }

    @media (max-width: 480px) {
        .register-card-header {
            gap: var(--spacing-8);
        }

        .register-card-header h2 {
            font-size: 16px;
        }
    }
</style>

<div class="register-form-wrap">
        <form method="post" action="register.php" enctype="multipart/form-data" id="register-form">
            <?= csrf_input() ?>

            <!-- Account Details Card -->
            <div class="register-card">
                <div class="register-card-header">
                    <div class="register-card-number">1</div>
                    <h2>Account Details</h2>
                </div>

                <div class="form-row-3">
                    <div class="form-group">
                        <label for="firstname">First Name *</label>
                        <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($old['firstname']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="midname">Middle Name</label>
                        <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($old['midname'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="lastname">Last Name *</label>
                        <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($old['lastname']) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" class="form-input" value="<?= esc($old['email']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="contact_no">Contact Number *</label>
                    <input type="text" id="contact_no" name="contact_no" class="form-input" value="<?= esc($old['contact_no']) ?>" required>
                    <span class="form-help">e.g. 09171234567  used to text you updates on your requests and reservations.</span>
                </div>

                <div class="form-group">
                    <label for="username">Username *</label>
                    <input type="text" id="username" name="username" class="form-input" value="<?= esc($old['username']) ?>" minlength="4" required>
                    <span class="form-help">At least 4 characters. You can log in with either your username or email.</span>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password *</label>
                        <input type="password" id="password" name="password" class="form-input" minlength="8" required>
                        <span class="form-help">At least 8 characters.</span>
                    </div>
                    <div class="form-group">
                        <label for="password_confirm">Confirm Password *</label>
                        <input type="password" id="password_confirm" name="password_confirm" class="form-input" minlength="8" required>
                        <span class="form-help">Must match the password above.</span>
                    </div>
                </div>
            </div>

            <!-- Identity Verification Card -->
            <div class="register-card">
                <div class="register-card-header">
                    <div class="register-card-number">2</div>
                    <h2>Identity Verification</h2>
                </div>

                <p class="form-help" style="margin-bottom: var(--spacing-16);">
                    Required so we can confirm you're a resident of Barangay Balibago
                    before granting access to e-services.
                </p>

                <div class="form-group">
                    <label for="id_document_type">Government ID Type *</label>
                    <select id="id_document_type" name="id_document_type" class="form-select" required>
                        <option value="">Select an ID type...</option>
                        <?php foreach (GOV_ID_TYPES as $type): ?>
                            <option value="<?= esc($type) ?>" <?= $old['id_document_type'] === $type ? 'selected' : '' ?>>
                                <?= esc($type) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="id_document">Upload a Photo/Scan of Your ID *</label>
                    <input type="file" id="id_document" name="id_document" accept="image/jpeg,image/png,application/pdf" required data-image-preview>
                    <span class="form-help">JPG, PNG, or PDF. Max 5MB.</span>
                </div>

                <!-- Location Verification Callout -->
                <div class="location-callout">
                    <div class="location-callout-header">
                        <div class="location-callout-icon">📍</div>
                        <h3 class="location-callout-title">Location Verification</h3>
                    </div>
                    <p class="location-callout-help">
                        We use your device's location only to confirm you're within
                        Barangay Balibago  this is a one-time check, not continuous tracking.
                    </p>
                    <div class="location-button-group">
                        <button type="button" id="verify-location-btn" class="btn btn-secondary">Verify My Location</button>
                        <p id="location-status" class="location-status-text">Location not yet verified.</p>
                    </div>
                    <input type="hidden" id="gps_lat" name="gps_lat" value="">
                    <input type="hidden" id="gps_lng" name="gps_lng" value="">
                </div>

                <!-- Terms & Consent -->
                <div class="terms-consent">
                    <label>
                        <input type="checkbox" id="accept_terms" name="accept_terms" value="1" required>
                        <span>
                            I have read and agree to the
                            <a href="terms-of-service.php" target="_blank" rel="noopener">Terms of Service</a>
                            and
                            <a href="privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>,
                            including the collection of my ID and location for residency verification.
                        </span>
                    </label>
                </div>

                <div class="form-actions" style="margin-top: var(--spacing-24);">
                    <button type="submit" class="btn btn-primary">Register</button>
                </div>
            </div>
        </form>
</div>

<script>
    (function () {
        var verifyBtn = document.getElementById('verify-location-btn');
        var statusEl = document.getElementById('location-status');
        var latInput = document.getElementById('gps_lat');
        var lngInput = document.getElementById('gps_lng');
        var form = document.getElementById('register-form');
        var REQUIRED_MESSAGE = 'Location access is required to verify residency. Please enable location services.';

        function setStatus(text, ok) {
            statusEl.textContent = text;
            statusEl.style.color = ok ? 'var(--color-success)' : 'var(--color-danger)';
        }

        verifyBtn.addEventListener('click', function () {
            if (!('geolocation' in navigator)) {
                setStatus(REQUIRED_MESSAGE, false);
                return;
            }

            setStatus('Requesting your location...', true);

            navigator.geolocation.getCurrentPosition(
                function (position) {
                    latInput.value = position.coords.latitude;
                    lngInput.value = position.coords.longitude;
                    setStatus(
                        'Location captured (' + position.coords.latitude.toFixed(5) + ', ' + position.coords.longitude.toFixed(5) + ')',
                        true
                    );
                },
                function (error) {
                    latInput.value = '';
                    lngInput.value = '';
                    // Distinguish the actual failure instead of a blanket
                    // "enable location services"  PERMISSION_DENIED (1) is
                    // the only case that's actually about the permission;
                    // POSITION_UNAVAILABLE (2, e.g. indoors/no GPS+Wi-Fi
                    // fix) and TIMEOUT (3) look identical to a user as "it
                    // doesn't work" even though location IS on and allowed.
                    var message = REQUIRED_MESSAGE;
                    if (error && error.code === error.POSITION_UNAVAILABLE) {
                        message = 'Your device could not get a location fix. Move to an area with a clearer GPS/Wi-Fi signal and try "Verify My Location" again.';
                    } else if (error && error.code === error.TIMEOUT) {
                        message = 'Getting your location took too long. Please try "Verify My Location" again.';
                    } else if (error && error.code === error.PERMISSION_DENIED) {
                        message = REQUIRED_MESSAGE;
                    }
                    setStatus(message, false);
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        });

        // Client-side checks ONLY for instant feedback  register.php
        // above re-checks everything independently (passwords AND the
        // GPS fields) and is the actual source of truth. Never trust
        // this alone; a request built without JS at all still has to
        // pass the server-side checks.
        form.addEventListener('submit', function (e) {
            var password = document.getElementById('password').value;
            var confirm = document.getElementById('password_confirm').value;

            if (password !== confirm) {
                e.preventDefault();
                alert('Password and confirmation do not match.');
                return;
            }
            if (password.length < 8) {
                e.preventDefault();
                alert('Password must be at least 8 characters.');
                return;
            }
            if (!latInput.value || !lngInput.value) {
                e.preventDefault();
                setStatus(REQUIRED_MESSAGE, false);
                alert(REQUIRED_MESSAGE + ' Click "Verify My Location" before submitting.');
                return;
            }
            if (!document.getElementById('accept_terms').checked) {
                e.preventDefault();
                alert('You must agree to the Terms of Service and Privacy Policy to register.');
            }
        });
    })();
</script>

<?php require __DIR__ . '/partials/footer.php'; ?>
