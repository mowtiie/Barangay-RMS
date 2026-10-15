<?php
/**
 * Creates a resident's portal account in resident_records (residents are not in the staff `users`
 * table). The account starts verification_status = 'Pending' and is NOT logged in; staff approve or
 * reject in modules/admin/resident-verification/, and only a 'Verified' account can log in.
 * Verification needs a government ID upload and a browser GPS capture. GPS is required with no
 * manual-address fallback (a typed address is trivial to fake); if geolocation is denied, the submit
 * is blocked client-side for feedback and server-side as the real enforcement.
 * No log_activity() for registration: user_logs.user_id is NOT NULL with an FK to staff `users`, so a
 * brand-new resident has no id to attach; it uses error_log().
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/input-validation.php'; // shared name / contact / length rules (2026-10)
require_once __DIR__ . '/../../includes/barangay-settings.php'; // the policy partials' contact block
require_once __DIR__ . '/../../includes/location-check.php';     // boundary check + map (2026-10)

// "I Do Not Agree" in the consent modal links here. A plain GET that
// only sets a flash message  nothing is saved  then leaves the page.
if (isset($_GET['declined'])) {
    redirect(
        BASE_URL . '/modules/resident/index.php',
        'Registration needs your agreement to the Terms of Service and Privacy Policy. You can still transact in person at the Barangay Hall.',
        'warning'
    );
}

$errors = [];
$old = [
    'firstname' => '', 'midname' => '', 'lastname' => '', 'email' => '', 'contact_no' => '',
    'username' => '', 'id_document_type' => '', 'id_document_other' => '',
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
    $id_document_other = trim($_POST['id_document_other'] ?? '');
    $gps_lat = trim($_POST['gps_lat'] ?? '');
    $gps_lng = trim($_POST['gps_lng'] ?? '');
    $gps_accuracy = trim($_POST['gps_accuracy'] ?? '');

    $old = compact('firstname', 'midname', 'lastname', 'email', 'contact_no', 'username', 'id_document_type', 'id_document_other');

    // Shared rules (includes/input-validation.php): name characters and the
    // database's length limits, email length, a Philippine contact number.
    foreach ([
        input_name_error('First name', $firstname),
        input_name_error('Middle name', $midname, false),
        input_name_error('Last name', $lastname),
    ] as $problem) {
        if ($problem !== null) {
            $errors[] = $problem;
        }
    }
    if ($email_problem = input_email_error($email)) {
        $errors[] = $email_problem;
    } elseif (otp_enabled() && !otp_register_email_confirmed($email)) {
        // 2026-10 (docs/plans/OTP_PLAN.md): the "Confirm your email" code must
        // have been entered for THIS address in this session. The
        // disabled Register button is only UX; this is the real check.
        $errors[] = 'Please confirm your email address with the code we send you before registering.';
    }
    [$contact_error, $contact_normalized] = input_contact_check($contact_no, true);
    if ($contact_error !== null) {
        $errors[] = $contact_error;
    } else {
        $contact_no = $contact_normalized; // 09XXXXXXXXX, so SMS reaches it
    }
    if (strlen($username) < 4) {
        $errors[] = 'Username must be at least 4 characters.';
    } elseif (strlen($username) > 30 || !preg_match('/^[A-Za-z0-9._-]+$/', $username)) {
        $errors[] = 'Username can be up to 30 characters: letters, digits, periods, hyphens and underscores only.';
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
    } elseif ($id_document_type === 'Other') {
        if ($id_document_other === '') {
            $errors[] = 'Please specify the type of ID you are uploading.';
        } elseif (mb_strlen($id_document_other) > 40 || !preg_match('/^[\p{L}\p{N} .\/,\'()-]+$/u', $id_document_other)) {
            $errors[] = 'The ID type can be up to 40 characters: letters, numbers and basic punctuation only.';
        } else {
            $id_document_type = 'Other: ' . $id_document_other;
        }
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
    // where a staff member looks at the map themselves before
    // approving. Never treat this as an automated residency gatekeeper.
    if ($gps_lat === '' || $gps_lng === '' || !is_numeric($gps_lat) || !is_numeric($gps_lng)) {
        $errors[] = 'Location access is required to verify residency. Please enable location services and click "Verify My Location."';
    } elseif ((float)$gps_lat < -90 || (float)$gps_lat > 90 || (float)$gps_lng < -180 || (float)$gps_lng > 180) {
        $errors[] = 'The location captured looks invalid. Please try "Verify My Location" again.';
    } elseif (!is_numeric($gps_accuracy) || (float)$gps_accuracy <= 0) {
        $errors[] = 'Your device did not report how accurate the location is. Please try "Verify My Location" again.';
    } elseif ((float)$gps_accuracy > GPS_MAX_ACCURACY_M) {
        // 2026-10: a fix this rough (typically a laptop on Wi-Fi) can be
        // kilometres off, so it tells staff nothing. Mirrors the JS check.
        $errors[] = 'Your location is only accurate to about ' . number_format((float)$gps_accuracy) . ' m. Please use a phone with GPS turned on, go near a window or outdoors, and try "Verify My Location" again.';
    }

    // --- Terms/Privacy consent (required) -----------------------------
    // REVISION (2026-10, per adviser): the single "I have read and agree"
    // checkbox was replaced by a read-before-you-register modal (see the
    // markup + script below): Terms of Service, then Privacy Policy, each
    // with its own "I Agree" that only enables once the resident has
    // scrolled to the end of that document. Each "I Agree" sets one of
    // these two hidden fields. The scroll-to-end rule is client-side UX
    // (no server can prove a document was read); THIS check is what
    // guarantees both explicit acceptances are present on every account.
    //
    // Not persisted anywhere yet  resident_records has no column for
    // "accepted terms on <date>". Adding one is a schema change (see
    // CLAUDE.md: flag new columns for adviser confirmation), so for now
    // this is enforced at submission time only, same as the CSRF check
    // above. Revisit if the panel wants a stored audit trail of consent.
    if (empty($_POST['accepted_terms']) || empty($_POST['accepted_privacy'])) {
        $errors[] = 'You must read and accept both the Terms of Service and the Privacy Policy to register.';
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
    // now UNIQUE too (scripts/migrations/migrate-resident-email-unique.php), since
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
                     id_document_type, id_document_path, gps_lat, gps_lng, gps_accuracy_m, gps_in_boundary,
                     verification_status, email_verified_at, consent_version, consent_at, date_added)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, IF(? = 1, NOW(), NULL), ?, NOW(), NOW())'
            );
            $stmt->execute([
                $firstname,
                $midname,
                $lastname,
                $email,
                $contact_no,
                $username,
                hash_password($password), // never store the plaintext $password itself
                $id_document_type, // 'Other: <specified>' when Other was picked (fits the VARCHAR(50))
                $id_document_path,
                (float)$gps_lat,
                (float)$gps_lng,
                (int) round((float)$gps_accuracy),
                // Stored for the staff queue; screening only, outside is still allowed.
                location_in_boundary((float)$gps_lat, (float)$gps_lng),
                VERIFICATION_PENDING,
                otp_enabled() ? 1 : 0, // email_verified_at: confirmed by code above (NULL when OTP is switched off)
                POLICY_VERSION,        // both agreements are required above, so this registration agreed to this version
            ]);
            $new_resident_id = (int) $pdo->lastInsertId();
            unset($_SESSION['otp_register_email']);
            log_resident_activity($new_resident_id, 'Registered and agreed to the Terms of Service and Privacy Policy (version ' . POLICY_VERSION . ')');

            // See the LOGGING NOTE in this file's top comment for why
            // this is error_log(), not log_activity().
            error_log('New resident registration (pending verification): username=' . $username . ', resident_records.id=' . $new_resident_id);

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

// "Confirm your email" box (docs/plans/OTP_PLAN.md). Already confirmed in this
// session (a submit that came back with another error) = keep it confirmed.
$otp_on = otp_enabled();
$email_confirmed = $otp_on && $old['email'] !== '' && otp_register_email_confirmed($old['email']);

// Already accepted both on this attempt (a POST that came back with a
// validation error, e.g. username taken)  re-render as accepted instead
// of making the resident read both documents again.
$consent_given = !empty($_POST['accepted_terms']) && !empty($_POST['accepted_privacy']);

// Open the consent modal automatically on arrival  but not over the
// "account created" message, and not when it's already been given.
// Otherwise the form stays locked until the resident clicks the
// "Read & Accept" button in the consent bar.
$consent_autoopen = !$consent_given && !$success;

$page_title = 'Register | Barangay Balibago, Lian, Batangas';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Create Your Resident Account</h1>
    <p class="text-muted">
        Registration has two steps: creating your account, then verification.
        After you submit, the Chairman or Secretary will review your government ID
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
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius-lg);
        box-shadow: var(--shadow-md);
        padding: var(--spacing-24);
        margin-bottom: var(--spacing-24);
    }

    .register-card-header {
        display: flex;
        align-items: center;
        gap: var(--spacing-12);
        margin-bottom: var(--spacing-24);
        padding-bottom: var(--spacing-16);
        border-bottom: 2px solid var(--color-primary);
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

    .location-map {
        height: 280px;
        margin-top: var(--spacing-12);
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius-md);
        z-index: 0;   /* keep Leaflet's panes under the site's modals */
    }

    .location-map-help {
        margin-top: var(--spacing-8);
        color: var(--color-text-light);
    }

    .location-confirm {
        display: flex;
        align-items: flex-start;
        gap: var(--spacing-8);
        margin-top: var(--spacing-8);
        font-weight: var(--font-weight-bold);
    }

    .location-confirm input {
        margin-top: 3px;
    }

    /* Consent bar  sits ABOVE the form (outside it) because the form is
       `inert` until consent is given, and this bar's button is how the
       resident reopens the modal. Two states, toggled by the script:
       locked (.consent-bar) and accepted (.consent-bar.is-accepted). */
    .consent-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--spacing-16);
        border: 1px solid var(--color-border);
        border-left: 4px solid var(--color-primary);
        border-radius: var(--border-radius-md);
        background-color: var(--color-surface);
        padding: var(--spacing-12) var(--spacing-16);
        margin-bottom: var(--spacing-16);
    }

    .consent-bar.is-accepted {
        border-left-color: var(--color-success);
    }

    .consent-bar-text {
        margin: 0;
        flex: 1 1 auto;
        min-width: 0;
        font-size: var(--font-size-small);
        color: var(--color-text);
    }

    .consent-bar .btn {
        flex: 0 0 auto;
        white-space: nowrap;
    }

    .consent-done {
        display: block;
        color: var(--color-success);
    }

    .consent-detail {
        display: block;
        margin-top: 2px;
        color: var(--color-text-light);
    }

    .consent-bar [data-consent-state] {
        display: none;
    }

    .consent-bar:not(.is-accepted) [data-consent-state="locked"],
    .consent-bar.is-accepted [data-consent-state="accepted"] {
        display: block;
    }

    @media (max-width: 480px) {
        .consent-bar {
            flex-direction: column;
            align-items: stretch;
        }

        .consent-bar .btn {
            width: 100%;
        }
    }

    /* The floating chatbot button shares the overlay's z-index and comes
       later in the DOM, so it would sit on top of the consent modal. */
    body:has(#consent-modal:not([hidden])) #chatbot {
        display: none;
    }

    .register-steps {
        list-style: none;
        display: flex;
        flex-wrap: wrap;
        gap: var(--spacing-8);
        margin: 0 0 var(--spacing-24);
        padding: var(--spacing-12) var(--spacing-16);
        background-color: var(--color-surface);
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius-lg);
        font-size: var(--font-size-small);
        color: var(--color-text-light);
    }

    .register-steps li {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 12px;
        border-radius: 999px;
        background-color: var(--color-surface-2);
    }

    .register-steps li::before {
        content: '\25CB';
    }

    .register-steps li.is-done {
        color: var(--color-success);
        font-weight: var(--font-weight-bold);
    }

    .register-steps li.is-done::before {
        content: '\2713';
    }

    .register-section {
        padding-top: var(--spacing-16);
        margin-top: var(--spacing-16);
        border-top: 1px solid var(--color-border);
    }

    .register-section:first-of-type {
        padding-top: 0;
        margin-top: 0;
        border-top: 0;
    }

    .register-mismatch {
        color: var(--color-danger);
    }

    .register-section-title {
        margin: 0 0 var(--spacing-12);
        font-size: var(--font-size-small);
        font-weight: var(--font-weight-bold);
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: var(--color-text-light);
    }

    .register-actions {
        margin-top: var(--spacing-24);
        padding-top: var(--spacing-16);
        border-top: 1px solid var(--color-border);
    }

    .register-actions .btn {
        width: 100%;
    }

    /* While locked, the form is inert (not focusable/clickable)  dim it
       so that reads visually too, not just as "nothing happens". */
    #register-form[inert] {
        opacity: 0.5;
        filter: grayscale(0.3);
        user-select: none;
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
        <div class="consent-bar<?= $consent_given ? ' is-accepted' : '' ?>" id="consent-bar">
            <p class="consent-bar-text">
                <span data-consent-state="locked">
                    Before registering, please read and accept the
                    <strong>Terms of Service</strong> and <strong>Privacy Policy</strong>.
                </span>
                <span data-consent-state="accepted">
                    <strong class="consent-done">&#10003; You agreed to the Terms of Service and Privacy Policy.</strong>
                    <span class="consent-detail">This includes collecting your ID and location to verify that you live here.</span>
                </span>
            </p>
            <button type="button" class="btn btn-secondary btn-sm" id="consent-open">
                <span data-consent-state="locked">Read &amp; Accept</span>
                <span data-consent-state="accepted">Review again</span>
            </button>
        </div>

        <noscript>
            <div class="alert alert-warning">
                Registration needs JavaScript (for the location check and the
                Terms/Privacy agreement). Please enable it, or register in person
                at the Barangay Hall.
            </div>
        </noscript>

        <ol class="register-steps" id="register-steps" aria-label="What you need before you can register">
            <li data-step="consent"<?= $consent_given ? ' class="is-done"' : '' ?>>Accept the Terms and Privacy Policy</li>
            <?php if ($otp_on): ?><li data-step="email"<?= $email_confirmed ? ' class="is-done"' : '' ?>>Confirm your email</li><?php endif; ?>
            <li data-step="location">Verify your location</li>
        </ol>

        <form method="post" action="register.php" enctype="multipart/form-data" id="register-form"<?= $consent_given ? '' : ' inert' ?>>
            <?= csrf_input() ?>
            <input type="hidden" id="accepted_terms" name="accepted_terms" value="<?= $consent_given ? '1' : '' ?>">
            <input type="hidden" id="accepted_privacy" name="accepted_privacy" value="<?= $consent_given ? '1' : '' ?>">

            <!-- Account Details Card -->
            <div class="register-card">
                <div class="register-card-header">
                    <div class="register-card-number">1</div>
                    <h2>Account Details</h2>
                </div>

                <section class="register-section" aria-labelledby="rs-email">
                <h3 class="register-section-title" id="rs-email">Your email</h3>
                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" class="form-input" value="<?= esc($old['email']) ?>" required>
                    <?php if ($otp_on): ?>
                        <!-- Confirm your email (docs/plans/OTP_PLAN.md): a code is emailed, and
                             Register stays disabled until it's entered. register.php
                             re-checks on submit; this box is only the UX. -->
                        <div class="email-confirm" id="email-confirm">
                            <button type="button" class="btn btn-secondary" id="email-confirm-send">Send code</button>
                            <input type="text" id="email-confirm-code" class="form-input otp-input" inputmode="numeric"
                                   autocomplete="one-time-code" maxlength="6" placeholder="6-digit code" aria-label="6-digit code" hidden>
                        </div>
                        <p class="email-confirm-status<?= $email_confirmed ? ' is-ok' : '' ?>" id="email-confirm-status" aria-live="polite">
                            <?= $email_confirmed ? '&#10003; Email confirmed.' : 'Confirm your email to continue: we\'ll send you a 6-digit code.' ?>
                        </p>
                    <?php endif; ?>
                </div>
                </section>

                <section class="register-section" aria-labelledby="rs-name">
                <h3 class="register-section-title" id="rs-name">Your name</h3>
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
                </section>

                <section class="register-section" aria-labelledby="rs-login">
                <h3 class="register-section-title" id="rs-login">Contact and login</h3>
                <div class="form-group">
                    <label for="contact_no">Contact Number *</label>
                    <input type="tel" id="contact_no" name="contact_no" class="form-input" value="<?= esc($old['contact_no']) ?>" inputmode="tel" autocomplete="tel" maxlength="20" pattern="[0-9+ \(\)\.\-]{7,20}" title="Numbers only, for example 09171234567" data-phone-input required>
                    <span class="form-help">Numbers only, for example 09171234567. We text you updates about your requests and reservations.</span>
                </div>

                <div class="form-group">
                    <label for="username">Username *</label>
                    <input type="text" id="username" name="username" class="form-input" value="<?= esc($old['username']) ?>" minlength="4" maxlength="30" pattern="[A-Za-z0-9._\-]{4,30}" autocomplete="username" autocapitalize="none" spellcheck="false" title="4 to 30 letters, numbers, dots, hyphens or underscores, no spaces" required>
                    <span class="form-help">4 to 30 characters: letters, numbers, dot (.), hyphen (-) or underscore (_), no spaces. You can log in with this or your email.</span>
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
                        <span class="form-help register-mismatch" id="password-match-help" role="status" aria-live="polite"></span>
                    </div>
                </div>
                </section>
            </div>

            <!-- Identity Verification Card -->
            <div class="register-card">
                <div class="register-card-header">
                    <div class="register-card-number">2</div>
                    <h2>Your ID and Location</h2>
                </div>

                <p class="form-help" style="margin-bottom: var(--spacing-16);">
                    Why we ask: so barangay staff can confirm that you really live in <?= esc(BARANGAY_NAME) ?> before you can use the e-services.
                    Only the staff who review registrations can see your ID and location. See the
                    <a href="privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a> for how long we keep them.
                </p>

                <section class="register-section" aria-labelledby="rs-id">
                <h3 class="register-section-title" id="rs-id">Valid government ID</h3>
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

                <div class="form-group" id="id-other-group" hidden>
                    <label for="id_document_other">Specify the ID type *</label>
                    <input type="text" id="id_document_other" name="id_document_other" class="form-input" maxlength="40" value="<?= esc($old['id_document_other']) ?>" placeholder="e.g. Pag-IBIG ID">
                </div>

                <div class="form-group">
                    <label for="id_document">Upload a Photo/Scan of Your ID *</label>
                    <input type="file" id="id_document" name="id_document" accept="image/jpeg,image/png,application/pdf" required data-image-preview>
                    <span class="form-help">JPG, PNG, or PDF. Max 5MB.</span>
                </div>
                </section>

                <section class="register-section" aria-labelledby="rs-loc">
                <h3 class="register-section-title" id="rs-loc">Your location</h3>
                <!-- Location Verification Callout -->
                <div class="location-callout">
                    <div class="location-callout-header">
                        <div class="location-callout-icon">📍</div>
                        <h3 class="location-callout-title">Location Verification</h3>
                    </div>
                    <p class="location-callout-help">
                        We read your device's location once, so staff can see where you registered from. It is not continuous tracking.
                        You can register even if you are outside <?= esc(BARANGAY_NAME) ?> (for example, working in another city); staff review it together with your ID.
                    </p>
                    <div class="location-button-group">
                        <button type="button" id="verify-location-btn" class="btn btn-secondary">Verify My Location</button>
                        <p id="location-status" class="location-status-text">Location not yet verified.</p>
                    </div>
                    <div id="location-preview" hidden>
                        <div id="location-map" class="location-map" data-location-map
                             data-boundary-url="<?= esc(BASE_URL . LOCATION_BOUNDARY_URL_PATH) ?>"></div>
                        <p class="location-status-text location-map-help">
                            The blue dot is where your device says you are; the shaded circle is how accurate that is.
                            The green dashed line is the <?= esc(BARANGAY_NAME) ?> boundary.
                        </p>
                        <label class="location-confirm">
                            <input type="checkbox" id="location-confirm">
                            Yes, the blue dot is where I am right now. (If not, click "Try again".)
                        </label>
                    </div>
                    <input type="hidden" id="gps_lat" name="gps_lat" value="">
                    <input type="hidden" id="gps_lng" name="gps_lng" value="">
                    <input type="hidden" id="gps_accuracy" name="gps_accuracy" value="">
                    <?= location_map_assets() ?>
                </div>
                </section>

                <div class="register-actions">
                    <button type="submit" class="btn btn-primary" id="register-submit" disabled>Register</button>
                </div>
            </div>
        </form>
</div>

<!--
    Consent modal  Terms of Service (step 1), then Privacy Policy (step 2).
    Rendered `hidden`; the script below opens it on arrival (when
    $consent_autoopen) or from the consent bar's button. Each step's
    "I Agree" stays disabled until that document is scrolled to its end.
    Esc / backdrop click do NOT close it on first read  the only ways out
    are agreeing or "I Do Not Agree" (leaves the page). Once both are
    accepted, reopening it via "Review again" can be closed freely.
-->
<div class="modal-overlay" id="consent-modal" hidden data-autoopen="<?= $consent_autoopen ? '1' : '0' ?>">
    <div class="modal modal--document" role="dialog" aria-modal="true" aria-labelledby="consent-title">
        <div class="modal-document-header">
            <p class="modal-document-step" id="consent-step">Step 1 of 2</p>
            <h2 class="modal-title" id="consent-title">Terms of Service</h2>
            <p class="form-help">
                Please read the whole document. You'll be asked to accept the
                Terms of Service, then the Privacy Policy, before you can register.
            </p>
        </div>

        <div class="modal-document-body" data-consent-doc="terms" data-title="Terms of Service" tabindex="0" aria-label="Terms of Service text">
            <?php require __DIR__ . '/partials/terms-content.php'; ?>
        </div>
        <div class="modal-document-body" data-consent-doc="privacy" data-title="Privacy Policy" tabindex="0" aria-label="Privacy Policy text" hidden>
            <?php require __DIR__ . '/partials/privacy-content.php'; ?>
        </div>

        <div class="modal-document-footer">
            <p class="modal-document-hint" id="consent-hint" aria-live="polite">Scroll to the end to continue.</p>
            <div class="modal-actions">
                <a href="register.php?declined=1" class="btn btn-secondary">I Do Not Agree</a>
                <button type="button" class="btn btn-secondary" id="consent-back" hidden>&larr; Back</button>
                <button type="button" class="btn btn-primary" id="consent-agree" disabled>I Agree</button>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var idType = document.getElementById('id_document_type');
        var idOtherGroup = document.getElementById('id-other-group');
        var idOther = document.getElementById('id_document_other');
        function toggleIdOther() {
            var isOther = idType.value === 'Other';
            idOtherGroup.hidden = !isOther;
            idOther.required = isOther;
        }
        idType.addEventListener('change', toggleIdOther);
        toggleIdOther();
    })();

    (function () {
        var verifyBtn = document.getElementById('verify-location-btn');
        var statusEl = document.getElementById('location-status');
        var latInput = document.getElementById('gps_lat');
        var lngInput = document.getElementById('gps_lng');
        var accInput = document.getElementById('gps_accuracy');
        var preview = document.getElementById('location-preview');
        var mapEl = document.getElementById('location-map');
        var confirmBox = document.getElementById('location-confirm');
        var form = document.getElementById('register-form');
        var stepsEl = document.getElementById('register-steps');
        var REQUIRED_MESSAGE = 'We could not read your location. Allow location for this website (tap the padlock or settings icon next to the web address, set Location to Allow), turn on Location/GPS in your phone settings, then press "Verify My Location" again.';
        var MAX_ACCURACY_M = <?= (int) GPS_MAX_ACCURACY_M ?>;
        var registerBtn = document.getElementById('register-submit');
        var emailOk = <?= (!$otp_on || $email_confirmed) ? 'true' : 'false' ?>;

        // Register stays disabled until everything the server requires is in place; register.php re-checks all of it.
        function updateSubmit() {
            var pw = document.getElementById('password').value;
            var pwConfirm = document.getElementById('password_confirm').value;
            var passwordsMatch = pw === pwConfirm;
            document.getElementById('password-match-help').textContent = pwConfirm !== '' && !passwordsMatch ? 'Passwords do not match.' : '';
            var consent = document.getElementById('accepted_terms').value === '1' && document.getElementById('accepted_privacy').value === '1';
            var located = latInput.value !== '' && lngInput.value !== '' && confirmBox.checked;
            registerBtn.disabled = !(consent && emailOk && located && passwordsMatch && form.checkValidity());
        }

        // The checklist above the form mirrors what register.php requires; the server still re-checks every item.
        function refreshSteps() {
            if (!stepsEl) { return; }
            var done = {
                consent: document.getElementById('accepted_terms').value === '1' && document.getElementById('accepted_privacy').value === '1',
                email: emailOk,
                location: latInput.value !== '' && confirmBox.checked
            };
            Array.prototype.forEach.call(stepsEl.querySelectorAll('li'), function (li) {
                li.classList.toggle('is-done', !!done[li.dataset.step]);
            });
            updateSubmit();
        }

        function setStatus(text, ok) {
            statusEl.textContent = text;
            statusEl.style.color = ok ? 'var(--color-success)' : 'var(--color-danger)';
        }

        function clearLocation() {
            latInput.value = '';
            lngInput.value = '';
            accInput.value = '';
            confirmBox.checked = false;
            preview.hidden = true;
            refreshSteps();
        }

        verifyBtn.addEventListener('click', function () {
            if (!('geolocation' in navigator)) {
                setStatus('This browser cannot share its location. Try another browser (Chrome or Safari) or a phone, or register in person at the Barangay Hall.', false);
                return;
            }

            setStatus('Requesting your location...', true);
            clearLocation();

            navigator.geolocation.getCurrentPosition(
                function (position) {
                    var c = position.coords;
                    var acc = Math.round(c.accuracy);
                    verifyBtn.textContent = 'Try again';
                    if (!(acc > 0) || acc > MAX_ACCURACY_M) {
                        // Same limit as the server (includes/location-check.php).
                        setStatus(
                            'Your location is only accurate to about ' + acc.toLocaleString() + ' m, which is too rough to confirm your home. ' +
                            'Please use a phone with GPS turned on, go near a window or outdoors, and click "Try again".',
                            false
                        );
                        return;
                    }
                    latInput.value = c.latitude;
                    lngInput.value = c.longitude;
                    accInput.value = acc;
                    setStatus('Location captured, accurate to about ' + acc.toLocaleString() + ' m. Please check the map below.', true);
                    preview.hidden = false;
                    refreshSteps();
                    if (window.LocationMap) {
                        window.LocationMap.show(mapEl, c.latitude, c.longitude, acc);
                    }
                },
                function (error) {
                    clearLocation();
                    // Distinguish the actual failure instead of a blanket
                    // "enable location services"  PERMISSION_DENIED (1) is
                    // the only case that's actually about the permission;
                    // POSITION_UNAVAILABLE (2, e.g. indoors/no GPS+Wi-Fi
                    // fix) and TIMEOUT (3) look identical to a user as "it
                    // doesn't work" even though location IS on and allowed.
                    var message = REQUIRED_MESSAGE;
                    if (error && error.code === error.POSITION_UNAVAILABLE) {
                        message = 'Your device could not get a location fix. Move near a window or outdoors, make sure Location/GPS is on, and press "Verify My Location" again.';
                    } else if (error && error.code === error.TIMEOUT) {
                        message = 'Getting your location took too long. Please try "Verify My Location" again.';
                    } else if (error && error.code === error.PERMISSION_DENIED) {
                        message = REQUIRED_MESSAGE;
                    }
                    setStatus(message + ' Still stuck? Register in person at the Barangay Hall.', false);
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        });

        // "Confirm your email" (docs/plans/OTP_PLAN.md): Send code -> enter it
        // (auto-checks at 6 digits) -> Register unlocks. Changing the
        // email afterwards locks it again. modules/resident/otp.php does
        // the work; register.php re-checks the confirmation on submit.
        var emailBox = document.getElementById('email-confirm');
        if (emailBox) {
            var emailInput = document.getElementById('email');
            var sendBtn = document.getElementById('email-confirm-send');
            var codeInput = document.getElementById('email-confirm-code');
            var confirmStatus = document.getElementById('email-confirm-status');
            var csrf = form.querySelector('input[name="csrf_token"]').value;
            var endpoint = '<?= esc(BASE_URL) ?>/modules/resident/otp.php';
            var confirmedEmail = <?= $email_confirmed ? json_encode(mb_strtolower($old['email'])) : 'null' ?>;
            var timer = null;

            var setConfirmStatus = function (text, cls) {
                confirmStatus.textContent = text;
                confirmStatus.className = 'email-confirm-status' + (cls ? ' ' + cls : '');
            };
            var setConfirmed = function (yes) {
                emailOk = yes;
                sendBtn.hidden = yes;
                if (yes) {
                    codeInput.hidden = true;
                }
                refreshSteps();
            };
            var post = function (fields) {
                var body = new FormData();
                body.append('csrf_token', csrf);
                Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
                return fetch(endpoint, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); });
            };
            var countdown = function (seconds) {
                clearInterval(timer);
                var left = seconds || 0;
                var tick = function () {
                    if (left > 0) {
                        sendBtn.disabled = true;
                        sendBtn.textContent = 'Resend code (' + left + 's)';
                        left -= 1;
                    } else {
                        clearInterval(timer);
                        sendBtn.disabled = false;
                        sendBtn.textContent = codeInput.hidden ? 'Send code' : 'Resend code';
                    }
                };
                tick();
                timer = setInterval(tick, 1000);
            };

            if (confirmedEmail) {
                setConfirmed(true);
            }

            emailInput.addEventListener('input', function () {
                if (confirmedEmail !== null && emailInput.value.trim().toLowerCase() !== confirmedEmail) {
                    confirmedEmail = null;
                    setConfirmed(false);
                    codeInput.value = '';
                    setConfirmStatus('You changed your email. Confirm the new address to continue.', '');
                }
            });

            sendBtn.addEventListener('click', function () {
                if (!emailInput.checkValidity() || emailInput.value.trim() === '') {
                    setConfirmStatus('Enter a valid email address first.', 'is-error');
                    emailInput.focus();
                    return;
                }
                sendBtn.disabled = true;
                post({ action: 'register_send', email: emailInput.value.trim() })
                    .then(function (data) {
                        if (data.ok) {
                            codeInput.hidden = false;
                            codeInput.value = '';
                            codeInput.focus();
                            setConfirmStatus(data.message, '');
                        } else {
                            setConfirmStatus(data.error, 'is-error');
                        }
                        countdown(data.resend_in || 0);
                    })
                    .catch(function () {
                        setConfirmStatus('Something went wrong. Please check your connection and try again.', 'is-error');
                        countdown(0);
                    });
            });

            codeInput.addEventListener('input', function () {
                var digits = codeInput.value.replace(/\D/g, '').slice(0, 6);
                if (codeInput.value !== digits) {
                    codeInput.value = digits;
                }
                if (digits.length !== 6) {
                    return;
                }
                var email = emailInput.value.trim();
                codeInput.disabled = true;
                post({ action: 'register_verify', email: email, code: digits })
                    .then(function (data) {
                        codeInput.disabled = false;
                        if (data.ok) {
                            confirmedEmail = email.toLowerCase();
                            clearInterval(timer);
                            setConfirmed(true);
                            setConfirmStatus('✓ Email confirmed.', 'is-ok');
                            ['firstname', 'lastname', 'contact_no', 'username'].map(function (id) { return document.getElementById(id); })
                                .filter(function (el) { return el && el.value === ''; }).slice(0, 1)
                                .forEach(function (el) { el.focus(); });
                        } else {
                            setConfirmStatus(data.error, 'is-error');
                            codeInput.select();
                            if (data.expired) {
                                countdown(0);
                            }
                        }
                    })
                    .catch(function () {
                        codeInput.disabled = false;
                        setConfirmStatus('Something went wrong. Please check your connection and try again.', 'is-error');
                    });
            });
        }

        // Client-side checks ONLY for instant feedback  register.php
        // above re-checks everything independently (passwords AND the
        // GPS fields) and is the actual source of truth. Never trust
        // this alone; a request built without JS at all still has to
        // pass the server-side checks.
        confirmBox.addEventListener('change', refreshSteps);
        form.addEventListener('input', updateSubmit);
        form.addEventListener('change', updateSubmit);
        document.addEventListener('register:consent', refreshSteps);
        refreshSteps();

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
                var NOT_YET = 'Please verify your location first: press "Verify My Location" and choose Allow when your browser asks.';
                setStatus(NOT_YET, false);
                alert(NOT_YET);
                return;
            }
            if (!confirmBox.checked) {
                e.preventDefault();
                alert('Please check the map and confirm that the blue dot is at or near your home, or click "Try again".');
                confirmBox.focus();
                return;
            }
            // Normally unreachable (the form is inert until both are
            // accepted), but cheap to keep as a belt-and-braces check.
            if (document.getElementById('accepted_terms').value !== '1' ||
                document.getElementById('accepted_privacy').value !== '1') {
                e.preventDefault();
                alert('You must read and accept both the Terms of Service and the Privacy Policy to register.');
            }
        });
    })();

    // Consent modal (see the markup comment above #consent-modal). Like
    // everything else in this file's JS, this is UX only  register.php's
    // POST handler independently requires both accepted_* fields.
    (function () {
        var modal = document.getElementById('consent-modal');
        var form = document.getElementById('register-form');
        var bar = document.getElementById('consent-bar');
        var openBtn = document.getElementById('consent-open');
        var stepEl = document.getElementById('consent-step');
        var titleEl = document.getElementById('consent-title');
        var hintEl = document.getElementById('consent-hint');
        var agreeBtn = document.getElementById('consent-agree');
        var backBtn = document.getElementById('consent-back');
        var docs = [
            { el: modal.querySelector('[data-consent-doc="terms"]'), input: document.getElementById('accepted_terms') },
            { el: modal.querySelector('[data-consent-doc="privacy"]'), input: document.getElementById('accepted_privacy') }
        ];
        // Already-accepted documents count as read (re-render after a
        // validation error, or "Review again")  no forced re-scroll.
        docs.forEach(function (d) { d.read = d.input.value === '1'; });

        var step = 0;
        var returnFocus = null;

        function allAccepted() {
            return docs.every(function (d) { return d.input.value === '1'; });
        }

        // 24px of slack: sub-pixel rounding and zoom levels mean
        // scrollTop rarely lands exactly on the last pixel. Also true
        // straight away when the text fits without scrolling at all.
        function reachedEnd(el) {
            return el.scrollHeight - el.scrollTop - el.clientHeight <= 24;
        }

        function refresh() {
            var d = docs[step];
            if (!d.read && reachedEnd(d.el)) {
                d.read = true;
            }
            agreeBtn.disabled = !d.read;
            hintEl.textContent = !d.read
                ? 'Scroll to the end of the document to continue.'
                : (step === 0
                    ? 'Click "I Agree" to continue to the Privacy Policy.'
                    : 'Click "I Agree" to finish and fill in the registration form.');
        }

        function showStep(i) {
            step = i;
            docs.forEach(function (d, j) { d.el.hidden = j !== i; });
            stepEl.textContent = 'Step ' + (i + 1) + ' of 2';
            titleEl.textContent = docs[i].el.getAttribute('data-title');
            backBtn.hidden = i === 0;
            agreeBtn.textContent = i === 0 ? 'I Agree and Continue' : 'I Agree';
            docs[i].el.scrollTop = 0;
            refresh();
            docs[i].el.focus();
        }

        function openModal() {
            returnFocus = document.activeElement;
            modal.hidden = false;
            document.body.style.overflow = 'hidden';
            showStep(0);
        }

        function closeModal(focusTarget) {
            modal.hidden = true;
            document.body.style.overflow = '';
            var target = focusTarget || returnFocus;
            if (target && target.focus) { target.focus(); }
        }

        function unlockForm() {
            form.inert = false;
            form.removeAttribute('inert');
            bar.classList.add('is-accepted');
            document.dispatchEvent(new Event('register:consent'));
        }

        docs.forEach(function (d, j) {
            d.el.addEventListener('scroll', function () {
                if (j === step) { refresh(); }
            }, { passive: true });
        });
        window.addEventListener('resize', function () {
            if (!modal.hidden) { refresh(); }
        });

        agreeBtn.addEventListener('click', function () {
            docs[step].input.value = '1';
            if (step === 0) {
                showStep(1);
                return;
            }
            unlockForm();
            closeModal(document.getElementById('firstname'));
        });

        backBtn.addEventListener('click', function () { showStep(0); });
        openBtn.addEventListener('click', openModal);

        // First read: no Esc / backdrop escape hatch  agreeing or "I Do
        // Not Agree" are the only ways out. Once both are accepted (i.e.
        // "Review again"), both close it as usual.
        modal.addEventListener('click', function (e) {
            if (e.target === modal && allAccepted()) { closeModal(); }
        });

        document.addEventListener('keydown', function (e) {
            if (modal.hidden) { return; }
            if (e.key === 'Escape') {
                if (allAccepted()) { closeModal(); }
                return;
            }
            // Keep Tab focus inside the dialog.
            if (e.key === 'Tab') {
                var focusables = Array.prototype.filter.call(
                    modal.querySelectorAll('a[href], button:not([disabled]), [tabindex="0"]'),
                    function (el) { return !el.hidden && el.offsetParent !== null; }
                );
                if (!focusables.length) { return; }
                var first = focusables[0];
                var last = focusables[focusables.length - 1];
                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        });

        if (modal.getAttribute('data-autoopen') === '1') {
            openModal();
        }
    })();
</script>

<?php require __DIR__ . '/partials/footer.php'; ?>
