<?php
/**
 * Creates a resident's portal account in resident_records (residents are not in the staff `users`
 * table). The account starts verification_status = 'Pending' and is NOT logged in; staff approve or
 * reject in modules/admin/resident-verification/, and only a 'Verified' account can log in.
 * Verification is a government ID upload that staff compare by eye. There is no location check
 * (removed 2026-11, docs/plans/DEFENSE_FEEDBACK_PLAN.md A4).
 * No log_activity() for registration: user_logs.user_id is NOT NULL with an FK to staff `users`, so a
 * brand-new resident has no id to attach; it uses error_log().
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/input-validation.php'; // shared name / contact / length rules (2026-10)
require_once __DIR__ . '/../../includes/barangay-settings.php'; // the policy partials' contact block

if (isset($_GET['restart'])) {
    register_pending_clear();
    header('Location: register.php');
    exit;
}

// "I Do Not Agree" in the consent modal links here. A plain GET that
// only sets a flash message, nothing is saved, then leaves the page.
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

    if (register_is_throttled()) {
        error_log('Registration throttled: ip=' . login_client_ip());
        http_response_code(429);
        die('Too many registration attempts from this connection. Please try again in an hour, or register at the Barangay Hall.');
    }
    record_register_attempt();

    // ---------------------------------------------------------------
    // SERVER-SIDE VALIDATION
    // The registration form also has client-side JS validation (see
    // the <script> below) so users get instant feedback without a
    // round trip, but client-side checks are trivially bypassed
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
    }
    [$contact_error, $contact_normalized] = input_contact_check($contact_no, true);
    if ($contact_error !== null && $contact_no === '') {
        $errors[] = $contact_error;
    } elseif ($contact_error !== null || !preg_match('/^09\d{9}$/', (string) $contact_normalized)) {
        $errors[] = 'Contact number must be an 11-digit mobile number starting with 09, for example 09171234567.';
    } else {
        $contact_no = $contact_normalized; // 09XXXXXXXXX, so SMS reaches it
    }
    if ($username_problem = input_username_error($username)) {
        $errors[] = $username_problem;
    }
    if ($password_problem = input_password_error($password, $username)) {
        $errors[] = $password_problem;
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
    $screening = null;
    register_pending_sweep();
    $id_upload = handle_id_document_upload($_FILES['id_document'] ?? [], otp_enabled() ? REGISTER_PENDING_DIR : 'id-verification');
    if (!$id_upload['ok']) {
        $errors[] = $id_upload['error'];
    } else {
        $id_document_path = $id_upload['path'];
        if (id_screening_enabled()) {
            $screening = screen_id_document(dirname(__DIR__, 2) . '/uploads/' . $id_document_path, [
                'firstname' => $firstname, 'lastname' => $lastname, 'id_document_type' => $id_document_type,
            ], $pdo);
            if ($screening['refuse'] && id_screening_blocks()) {
                $errors[] = $screening['message'];
            }
        }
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
    // Not persisted anywhere yet, resident_records has no column for
    // "accepted terms on <date>". Adding one is a schema change (see
    // CLAUDE.md: flag new columns for adviser confirmation), so for now
    // this is enforced at submission time only, same as the CSRF check
    // above. Revisit if the panel wants a stored audit trail of consent.
    if (empty($_POST['accepted_terms']) || empty($_POST['accepted_privacy'])) {
        $errors[] = 'You must read and accept both the Terms of Service and the Privacy Policy to register.';
    }

    // Check the username isn't already taken. This is a courtesy check
    // for a friendly error message, the UNIQUE constraint on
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

    // Same courtesy check for email (2026-09), resident_records.email is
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
        $details = [
            'firstname' => $firstname, 'midname' => $midname, 'lastname' => $lastname, 'email' => $email,
            'contact_no' => $contact_no, 'username' => $username,
            'pw_hash' => hash_password($password), // never keep the plaintext $password itself
            'id_document_type' => $id_document_type, // 'Other: <specified>' when Other was picked (fits the VARCHAR(50))
            'id_document_path' => $id_document_path,
            'id_screening' => $screening,
        ];
        if (otp_enabled()) {
            register_pending_store($details);
            $sent = register_pending_send_code($pdo);
            if (!$sent['ok']) {
                $_SESSION['reg_pending']['notice'] = $sent['error'] . ' Press "Resend code" to try again.';
            }
            header('Location: register-confirm.php');
            exit;
        }
        $created = register_create($pdo, $details, false);
        if ($created['ok']) {
            header('Location: register.php?success=1');
            exit;
        }
        $errors[] = $created['error'];
    }

    if (!empty($errors) && $id_document_path !== null) {
        @unlink(dirname(__DIR__, 2) . '/uploads/' . $id_document_path);
    }
}

$success = isset($_GET['success']);

// Already accepted both on this attempt (a POST that came back with a
// validation error, e.g. username taken), re-render as accepted instead
// of making the resident read both documents again.
$consent_given = !empty($_POST['accepted_terms']) && !empty($_POST['accepted_privacy']);

$page_title = 'Create account | Barangay Balibago, Lian, Batangas';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Create your account</h1>
    <p class="text-muted">
        <?= otp_enabled() ? 'After you submit, we email you a code to confirm your address. Then' : 'After you submit,' ?> the Chairman or Secretary reviews your government ID before your account is activated.
    </p>
</div>

<?php if ($success): ?>
    <div class="alert alert-success">
        <?= otp_enabled() ? 'Your email is confirmed. ' : '' ?>Your account has been created and is <strong>pending verification</strong>.
        You'll be notified once approved. Please check back and try logging in later.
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

    /* Consent bar, sits ABOVE the form (outside it) because the form is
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

    .register-need {
        margin-bottom: var(--spacing-16);
        padding: var(--spacing-16) var(--spacing-24);
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius-lg, 12px);
        background: var(--color-surface);
    }

    .register-need h2 {
        margin: 0 0 var(--spacing-8);
        font-size: var(--font-size-large);
    }

    .register-need ul {
        margin: 0;
        padding-left: var(--spacing-24);
        line-height: 1.7;
    }

    .register-actions {
        margin-top: var(--spacing-24);
        padding-top: var(--spacing-16);
        border-top: 1px solid var(--color-border);
    }

    .register-actions .btn {
        width: 100%;
    }

    /* While locked, the form is inert (not focusable/clickable), dim it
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
        <?php if (!$success): ?>
        <section class="register-need" aria-labelledby="register-need-title">
            <h2 id="register-need-title">What you need</h2>
            <ul>
                <li>An email address you can open (we send a code to it)</li>
                <li>A mobile number</li>
                <li>A photo or scan of one government ID</li>
                <li>About 3 minutes</li>
            </ul>
        </section>
        <?php endif; ?>

        <div class="consent-bar<?= $consent_given ? ' is-accepted' : '' ?>" id="consent-bar">
            <p class="consent-bar-text">
                <span data-consent-state="locked">
                    Before you create an account, read and accept the
                    <strong>Terms of Service</strong> and <strong>Privacy Policy</strong>.
                </span>
                <span data-consent-state="accepted">
                    <strong class="consent-done">&#10003; You agreed to the Terms of Service and Privacy Policy.</strong>
                </span>
            </p>
            <button type="button" class="btn btn-secondary btn-sm" id="consent-open">
                <span data-consent-state="locked">Read and accept</span>
                <span data-consent-state="accepted">Review again</span>
            </button>
        </div>

        <noscript>
            <div class="alert alert-warning">
                Registration needs JavaScript (for the
                Terms/Privacy agreement). Please enable it, or register in person
                at the Barangay Hall.
            </div>
        </noscript>

        <form method="post" action="register.php" enctype="multipart/form-data" id="register-form" data-warn-unsaved data-required-blur<?= $consent_given ? '' : ' inert' ?>>
            <?= csrf_input() ?>
            <input type="hidden" id="accepted_terms" name="accepted_terms" value="<?= $consent_given ? '1' : '' ?>">
            <input type="hidden" id="accepted_privacy" name="accepted_privacy" value="<?= $consent_given ? '1' : '' ?>">

            <!-- Account Details Card -->
            <div class="register-card">
                <div class="register-card-header">
                    <div class="register-card-number">1</div>
                    <h2>Account details</h2>
                </div>

                <section class="register-section">
                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" class="form-input" value="<?= esc($old['email']) ?>" required>
                </div>
                </section>

                <section class="register-section">
                <div class="form-row-3">
                    <div class="form-group">
                        <label for="firstname">First name *</label>
                        <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($old['firstname']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="midname">Middle name</label>
                        <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($old['midname'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="lastname">Last name *</label>
                        <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($old['lastname']) ?>" required>
                    </div>
                </div>
                </section>

                <section class="register-section">
                <div class="form-group">
                    <label for="contact_no">Contact number *</label>
                    <input type="tel" id="contact_no" name="contact_no" class="form-input" value="<?= esc($old['contact_no']) ?>" inputmode="tel" autocomplete="tel" placeholder="09171234567" maxlength="11" pattern="09[0-9]{9}" title="An 11-digit mobile number starting with 09, for example 09171234567" data-phone-input="mobile" required>
                    <span class="form-help">Numbers only, for example 09171234567. We text you updates about your requests and reservations.</span>
                </div>

                <div class="form-group">
                    <label for="username">Username *</label>
                    <input type="text" id="username" name="username" class="form-input" value="<?= esc($old['username']) ?>" minlength="4" maxlength="30" pattern="[A-Za-z0-9._\-]{4,30}" autocomplete="username" autocapitalize="none" spellcheck="false" title="4 to 30 letters, numbers, dots, hyphens or underscores, no spaces" required>
                    <span class="form-help">4 to 30 characters: letters, numbers, dot (.), hyphen (-) or underscore (_), no spaces.</span>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password *</label>
                        <input type="password" id="password" name="password" class="form-input" autocomplete="new-password" required>                    </div>
                    <div class="form-group">
                        <label for="password_confirm">Confirm password *</label>
                        <input type="password" id="password_confirm" name="password_confirm" class="form-input" autocomplete="new-password" required>
                    </div>
                </div>
                </section>
            </div>

            <!-- Identity Verification Card -->
            <div class="register-card">
                <div class="register-card-header">
                    <div class="register-card-number">2</div>
                    <h2>Your ID</h2>
                </div>

                <section class="register-section">
                <div class="form-group">
                    <label for="id_document_type">Government ID type *</label>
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
                    <label for="id_document">Upload a photo or scan of your ID *</label>
                    <input type="file" id="id_document" name="id_document" accept="image/jpeg,image/png,application/pdf" required data-image-preview>
                    <span class="form-help">JPG, PNG, or PDF. Max 5MB.</span>
                </div>
                </section>

                <div class="register-actions">
                    <button type="submit" class="btn btn-primary" id="register-submit" disabled>Create account</button>
                </div>
            </div>
        </form>
</div>

<!--
    Consent modal, Terms of Service (step 1), then Privacy Policy (step 2).
    Rendered `hidden`; the script below opens it from the consent bar's button. Each step's
    "I Agree" stays disabled until that document is scrolled to its end.
    Esc / backdrop click do NOT close it on first read, the only ways out
    are agreeing or "I Do Not Agree" (leaves the page). Once both are
    accepted, reopening it via "Review again" can be closed freely.
-->
<div class="modal-overlay" id="consent-modal" hidden>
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
                <a href="register.php?declined=1" class="btn btn-secondary">I do not agree</a>
                <button type="button" class="btn btn-secondary" id="consent-back" hidden>&larr; Back</button>
                <button type="button" class="btn btn-primary" id="consent-agree" disabled>I agree</button>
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
        var form = document.getElementById('register-form');
        var registerBtn = document.getElementById('register-submit');

        // Register stays disabled until everything the server requires is in place; register.php re-checks all of it.
        function updateSubmit() {
            var pw = document.getElementById('password').value;
            var pwConfirm = document.getElementById('password_confirm').value;
            var passwordsMatch = pw === pwConfirm;
            var consent = document.getElementById('accepted_terms').value === '1' && document.getElementById('accepted_privacy').value === '1';
            registerBtn.disabled = !(consent && passwordsMatch && form.checkValidity());
        }

        // Client-side checks ONLY for instant feedback, register.php
        // above re-checks everything independently (passwords, ID and
        // consent) and is the actual source of truth. Never trust
        // this alone; a request built without JS at all still has to
        // pass the server-side checks.
        form.addEventListener('input', updateSubmit);
        form.addEventListener('change', updateSubmit);
        document.addEventListener('register:consent', updateSubmit);
        updateSubmit();

        form.addEventListener('submit', function (e) {
            var password = document.getElementById('password').value;
            var confirm = document.getElementById('password_confirm').value;

            if (password !== confirm) {
                e.preventDefault();
                alert('Password and confirmation do not match.');
                return;
            }
            if (password.length < <?= INPUT_PASSWORD_MIN ?>) {
                e.preventDefault();
                alert('Password must be at least <?= INPUT_PASSWORD_MIN ?> characters.');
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
    // everything else in this file's JS, this is UX only, register.php's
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
        // validation error, or "Review again"), no forced re-scroll.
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
                    ? 'Click "I agree" to continue to the Privacy Policy.'
                    : 'Click "I agree" to finish and fill in the form.');
        }

        function showStep(i) {
            step = i;
            docs.forEach(function (d, j) { d.el.hidden = j !== i; });
            stepEl.textContent = 'Step ' + (i + 1) + ' of 2';
            titleEl.textContent = docs[i].el.getAttribute('data-title');
            backBtn.hidden = i === 0;
            agreeBtn.textContent = i === 0 ? 'I agree and continue' : 'I agree';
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

        // First read: no Esc / backdrop escape hatch, agreeing or "I Do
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

    })();
</script>

<?php require __DIR__ . '/partials/footer.php'; ?>
