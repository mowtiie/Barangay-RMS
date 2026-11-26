<?php
/**
 * Registers a resident who comes to the Barangay Hall for a portal account (DEFENSE_FEEDBACK_PLAN.md G7). The Secretary checks
 * the original ID in person, so the account is created Verified with a temporary password, shown once on a slip to hand over.
 * The resident must choose their own password at first login (modules/resident/first-login.php).
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/input-validation.php';
require_once __DIR__ . '/../../../includes/resident-registration.php';

require_permission('resident_walkin.register');

$errors = [];
$candidates = [];
$link_to = '';
$old = ['firstname' => '', 'midname' => '', 'lastname' => '', 'email' => '', 'contact_no' => '', 'username' => '', 'id_document_type' => '', 'id_document_other' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
    }

    $firstname = trim($_POST['firstname'] ?? '');
    $midname = trim($_POST['midname'] ?? '') ?: null;
    $lastname = trim($_POST['lastname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $contact_no = trim($_POST['contact_no'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $id_document_type = trim($_POST['id_document_type'] ?? '');
    $id_document_other = trim($_POST['id_document_other'] ?? '');
    $old = compact('firstname', 'midname', 'lastname', 'email', 'contact_no', 'username', 'id_document_type', 'id_document_other');

    foreach ([
        input_name_error('First name', $firstname),
        input_name_error('Middle name', $midname, false),
        input_name_error('Last name', $lastname),
        input_email_error($email),
        input_username_error($username),
    ] as $problem) {
        if ($problem !== null) {
            $errors[] = $problem;
        }
    }
    [$contact_error, $contact_normalized] = input_contact_check($contact_no, true);
    if ($contact_error !== null || !preg_match('/^09\d{9}$/', (string) $contact_normalized)) {
        $errors[] = 'Contact number must be an 11-digit mobile number starting with 09, for example 09171234567.';
    } else {
        $contact_no = $contact_normalized;
    }

    if (!in_array($id_document_type, GOV_ID_TYPES, true)) {
        $errors[] = 'Please select the type of ID you checked.';
    } elseif ($id_document_type === 'Other') {
        if ($id_document_other === '') {
            $errors[] = 'Please specify the type of ID you checked.';
        } elseif (mb_strlen($id_document_other) > 40 || !preg_match('/^[\p{L}\p{N} .\/,\'()-]+$/u', $id_document_other)) {
            $errors[] = 'The ID type can be up to 40 characters: letters, numbers and basic punctuation only.';
        } else {
            $id_document_type = 'Other: ' . $id_document_other;
        }
    }
    if (empty($_POST['id_checked'])) {
        $errors[] = 'Confirm that you checked the resident\'s original ID.';
    }
    if (empty($_POST['consent_shown'])) {
        $errors[] = 'Confirm that the resident read and agreed to the Terms of Service and Privacy Policy.';
    }

    $candidates = [];
    $link_to = trim($_POST['link_to'] ?? '');
    if (!$errors) {
        $candidates = walkin_candidates($pdo, $firstname, $lastname);
        $candidate_ids = array_map('intval', array_column($candidates, 'id'));
        if ($candidates && $link_to === '') {
            $errors[] = 'This name is already in the census. Choose the matching record below, or "None of these".';
        } elseif ($link_to !== '' && $link_to !== 'new' && !in_array((int) $link_to, $candidate_ids, true)) {
            $errors[] = 'That record is no longer available. Choose again.';
        }
    }
    if (!$errors) {
        $temp = walkin_temp_password();
        $created = walkin_register_create($pdo, [
            'firstname' => $firstname, 'midname' => $midname, 'lastname' => $lastname, 'email' => $email,
            'contact_no' => $contact_no, 'username' => $username, 'id_document_type' => $id_document_type,
            'temp_password' => $temp, 'staff_id' => (int) $_SESSION['user_id'],
            'link_id' => ctype_digit($link_to) ? (int) $link_to : 0,
        ]);
        if ($created['ok']) {
            $_SESSION['walkin_slip'] = [
                'name' => trim($firstname . ' ' . ($midname ?? '') . ' ' . $lastname),
                'username' => $username, 'email' => $email, 'password' => $temp, 'at' => time(),
            ];
            redirect('index.php?done=1');
        }
        $errors[] = $created['error'];
    }
}

$slip = null;
if (isset($_GET['done']) && isset($_SESSION['walkin_slip'])) {
    $slip = $_SESSION['walkin_slip'];
    unset($_SESSION['walkin_slip']);
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Register a Resident | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .walkin-slip { max-width: 520px; }
        .walkin-slip dd { font-size: var(--font-size-large); }
        .confirm-block { grid-column: 1 / -1; border: 1px solid var(--color-border); border-radius: var(--border-radius-md); padding: var(--spacing-12) var(--spacing-16); margin: 0; }
        .confirm-block legend { padding: 0 var(--spacing-8); font-weight: var(--font-weight-bold); }
        .check-row { display: flex; align-items: flex-start; gap: var(--spacing-12); padding: var(--spacing-8) 0; cursor: pointer; }
        .check-row input { flex: 0 0 auto; width: 20px; height: 20px; margin: 0; }
        .walkin-password { font-family: monospace; font-size: 1.5rem; letter-spacing: 0.08em; }
        @media print {
            .navbar, .sidebar, .no-print, .alert { display: none !important; }
            .admin-layout, .main-content { display: block; margin: 0; padding: 0; }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('resident_walkin'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Register a Resident in Person</h1>
                    <p class="text-muted">A resident who wants a website account, registered in person. It is active right away.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <?php if ($slip): ?>
                    <div class="card walkin-slip">
                        <div class="card-header"><h2>Account created for <?= esc($slip['name']) ?></h2></div>
                        <div class="card-body">
                            <p>Give this to the resident now. The password is shown only this once and is not stored anywhere readable.</p>
                            <dl>
                                <div class="detail-row"><dt>Website</dt><dd><?= esc((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . BASE_URL) ?></dd></div>
                                <div class="detail-row"><dt>Username</dt><dd><?= esc($slip['username']) ?></dd></div>
                                <div class="detail-row"><dt>Temporary password</dt><dd class="walkin-password"><?= esc($slip['password']) ?></dd></div>
                            </dl>
                            <p class="text-muted">At first login they enter a code we email to <?= esc($slip['email']) ?>, then must replace this password.</p>
                            <div class="no-print" style="display:flex; gap:var(--spacing-8); flex-wrap:wrap;">
                                <button type="button" class="btn btn-secondary" onclick="window.print()">Print slip</button>
                                <a href="index.php" class="btn btn-primary">Register another resident</a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php if ($errors): ?>
                        <div class="alert alert-error"><ul style="margin-bottom:0;">
                            <?php foreach ($errors as $err): ?><li><?= esc($err) ?></li><?php endforeach; ?>
                        </ul></div>
                    <?php endif; ?>

                    <form method="post" action="index.php" class="form-grid" data-warn-unsaved data-required-blur autocomplete="off">
                        <?= csrf_input() ?>
                        <div class="form-group">
                            <label for="firstname">First name *</label>
                            <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($old['firstname']) ?>" required autofocus>
                        </div>
                        <div class="form-group">
                            <label for="midname">Middle name</label>
                            <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($old['midname'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="lastname">Last name *</label>
                            <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($old['lastname']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="email">Email *</label>
                            <input type="email" id="email" name="email" class="form-input" value="<?= esc($old['email']) ?>" required>
                            <span class="form-help">Read it back to the resident. Their login code is sent here.</span>
                        </div>
                        <div class="form-group">
                            <label for="contact_no">Contact number *</label>
                            <input type="tel" id="contact_no" name="contact_no" class="form-input" value="<?= esc($old['contact_no']) ?>" inputmode="tel" placeholder="09171234567" maxlength="11" pattern="09[0-9]{9}" data-phone-input="mobile" required>
                        </div>
                        <div class="form-group">
                            <label for="username">Username *</label>
                            <input type="text" id="username" name="username" class="form-input" value="<?= esc($old['username']) ?>" minlength="4" maxlength="30" pattern="[A-Za-z0-9._\-]{4,30}" autocapitalize="none" spellcheck="false" required>
                            <span class="form-help">4 to 30 letters, numbers, dot, hyphen or underscore. The resident picks it.</span>
                        </div>
                        <div class="form-group">
                            <label for="id_document_type">ID you checked *</label>
                            <select id="id_document_type" name="id_document_type" class="form-select" required>
                                <option value="">Select an ID type...</option>
                                <?php foreach (GOV_ID_TYPES as $type): ?>
                                    <option value="<?= esc($type) ?>" <?= $old['id_document_type'] === $type ? 'selected' : '' ?>><?= esc($type) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group" id="id-other-group" hidden>
                            <label for="id_document_other">Specify the ID type *</label>
                            <input type="text" id="id_document_other" name="id_document_other" class="form-input" maxlength="40" value="<?= esc($old['id_document_other']) ?>">
                        </div>

                        <?php if ($candidates): ?>
                            <fieldset class="confirm-block">
                                <legend>Already in the census?</legend>
                                <p class="text-muted" style="margin:0;">A record with this name has no portal account yet. Attach the account to the right one so the resident is not entered twice.</p>
                                <?php foreach ($candidates as $c): ?>
                                    <label class="check-row"><input type="radio" name="link_to" value="<?= (int) $c['id'] ?>" <?= $link_to === (string) $c['id'] ? 'checked' : '' ?>><span><?= esc(trim($c['firstname'] . ' ' . ($c['midname'] ?? '') . ' ' . $c['lastname'])) ?>, born <?= esc($c['dob'] ? format_date($c['dob'], 'M d, Y') : 'date not recorded') ?><?= !empty($c['sitio']) ? ', ' . esc($c['sitio']) : '' ?></span></label>
                                <?php endforeach; ?>
                                <label class="check-row"><input type="radio" name="link_to" value="new" <?= $link_to === 'new' ? 'checked' : '' ?>><span>None of these. Create a new record.</span></label>
                            </fieldset>
                        <?php endif; ?>

                        <fieldset class="confirm-block">
                            <legend>Confirm before creating</legend>
                            <label class="check-row"><input type="checkbox" name="id_checked" value="1" <?= !empty($_POST['id_checked']) ? 'checked' : '' ?>><span>I checked the resident's original ID and it matches them.</span></label>
                            <label class="check-row"><input type="checkbox" name="consent_shown" value="1" <?= !empty($_POST['consent_shown']) ? 'checked' : '' ?>><span>The resident read and agreed to the Terms of Service and Privacy Policy.</span></label>
                        </fieldset>

                        <div class="form-actions" style="grid-column:1 / -1;">
                            <button type="submit" class="btn btn-primary" id="walkin-submit" disabled>Create account</button>
                            <a href="../resident-verification/index.php" class="btn btn-secondary">Cancel</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        (function () {
            var type = document.getElementById('id_document_type');
            var group = document.getElementById('id-other-group');
            var other = document.getElementById('id_document_other');
            if (!type) { return; }
            function toggle() { var o = type.value === 'Other'; group.hidden = !o; other.required = o; }
            type.addEventListener('change', toggle);
            toggle();
            var form = type.form;
            var submit = document.getElementById('walkin-submit');
            function ready() { submit.disabled = !(form.checkValidity() && form.id_checked.checked && form.consent_shown.checked && (!form.link_to || form.link_to.value)); }
            form.addEventListener('input', ready);
            form.addEventListener('change', ready);
            ready();
        })();
    </script>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
