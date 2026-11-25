<?php
/**
 * A person met during field work who is not on file: their record and website account are created together, at once
 * (user decision 2026-11, so no Secretary review of that record first). Further census details are then edited from their
 * member card in Field Work, which sends changes to the Secretary as usual. A child needs a parent or guardian's consent.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/field-work.php';
require_once __DIR__ . '/../../../includes/input-validation.php';
require_once __DIR__ . '/../../../includes/resident-registration.php';

require_permission('census_account.register');

$round = survey_round_find($pdo, (int) ($_GET['id'] ?? $_POST['id'] ?? 0));
if (!$round || $round['status'] !== SURVEY_ROUND_OPEN) {
    redirect('index.php', 'That round is not open.', 'error');
}
$round_id = (int) $round['id'];
$household_id = (int) ($_GET['household'] ?? $_POST['household'] ?? 0);
$household = fieldwork_household($pdo, $household_id);
if (!$household) {
    redirect('fieldwork.php?id=' . $round_id, 'That household is not part of this round.', 'error');
}
$back = 'fieldwork.php?id=' . $round_id . '&household=' . $household_id;
$lookup = '../survey-review/bhw-intake.php';

$slip = null;
if (isset($_GET['done']) && isset($_SESSION['census_new_slip'])) {
    $slip = $_SESSION['census_new_slip'];
    unset($_SESSION['census_new_slip']);
}

$old = ['firstname' => '', 'midname' => '', 'lastname' => '', 'dob' => '', 'gender' => '', 'email' => '', 'contact_no' => '',
        'username' => '', 'id_document_type' => '', 'id_document_other' => '', 'guardian' => ''];
$errors = [];

if (!$slip && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
    }

    foreach (array_keys($old) as $k) {
        $old[$k] = trim($_POST[$k] ?? '');
    }
    $firstname = $old['firstname'];
    $midname = $old['midname'] ?: null;
    $lastname = $old['lastname'];
    $dob = $old['dob'];
    $email = $old['email'];
    $contact_no = $old['contact_no'];
    $username = $old['username'];
    $id_document_type = $old['id_document_type'];
    $guardian = $old['guardian'];

    foreach ([
        input_name_error('First name', $firstname),
        input_name_error('Middle name', $midname, false),
        input_name_error('Last name', $lastname),
        input_dob_error($dob),
        input_email_error($email),
        input_username_error($username),
    ] as $problem) {
        if ($problem !== null) {
            $errors[] = $problem;
        }
    }
    if (!in_array($old['gender'], GENDERS, true)) {
        $errors[] = 'Please select the gender.';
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
        if ($old['id_document_other'] === '') {
            $errors[] = 'Please specify the type of ID you checked.';
        } elseif (mb_strlen($old['id_document_other']) > 40 || !preg_match('/^[\p{L}\p{N} .\/,\'()-]+$/u', $old['id_document_other'])) {
            $errors[] = 'The ID type can be up to 40 characters: letters, numbers and basic punctuation only.';
        } else {
            $id_document_type = 'Other: ' . $old['id_document_other'];
        }
    }

    $age = input_dob_error($dob) === null ? fieldwork_age($dob) : null;
    $is_minor = $age !== null && $age < 18;
    if (empty($_POST['id_checked'])) {
        $errors[] = $is_minor ? 'Confirm that you checked an original ID of the child or of the guardian.' : "Confirm that you checked the resident's original ID.";
    }
    if (empty($_POST['consent_shown'])) {
        $errors[] = $is_minor
            ? 'Confirm that the parent or guardian read and agreed to the Terms of Service and Privacy Policy for the child.'
            : 'Confirm that the resident read and agreed to the Terms of Service and Privacy Policy.';
    }
    if ($is_minor) {
        if ($guardian === '' || mb_strlen($guardian) > 100 || !preg_match('/^[\p{L} .\'-]+$/u', $guardian)) {
            $errors[] = "Enter the parent or guardian's full name (letters only, up to 100 characters).";
        }
    } else {
        $guardian = '';
    }

    if (!$errors) {
        $same = $pdo->prepare("SELECT 1 FROM resident_records WHERE household_id = ? AND firstname = ? AND lastname = ? AND archive IS NULL LIMIT 1");
        $same->execute([$household_id, $firstname, $lastname]);
        if ($same->fetchColumn()) {
            $errors[] = 'Someone with this name is already in the household. Go back and pick them from the list.';
        }
    }

    if (!$errors) {
        $temp = walkin_temp_password();
        $created = walkin_register_create($pdo, [
            'firstname' => $firstname, 'midname' => $midname, 'lastname' => $lastname,
            'email' => $email, 'contact_no' => $contact_no, 'username' => $username,
            'id_document_type' => $id_document_type, 'temp_password' => $temp, 'staff_id' => (int) $_SESSION['user_id'],
            'guardian' => $guardian, 'context' => "during field work, round #$round_id",
            'new_record' => ['dob' => $dob, 'gender' => $old['gender'], 'household_id' => $household_id, 'sitio' => (string) $household['sitio']],
        ]);
        if ($created['ok']) {
            $_SESSION['census_new_slip'] = ['name' => trim($firstname . ' ' . ($midname ?? '') . ' ' . $lastname), 'username' => $username, 'email' => $email, 'password' => $temp];
            redirect('new-member.php?id=' . $round_id . '&household=' . $household_id . '&done=1');
        }
        $errors[] = $created['error'];
    }
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Add Person and Account | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .acct-slip { max-width: 520px; }
        .acct-slip dd { font-size: var(--font-size-large); }
        .acct-password { font-family: monospace; font-size: 1.5rem; letter-spacing: 0.08em; }
        .nm-section { grid-column: 1 / -1; margin: var(--spacing-8) 0 0; padding-top: var(--spacing-12); border-top: 1px solid var(--color-border); font-size: var(--font-size-large); }
        .nm-section:first-of-type { margin-top: 0; padding-top: 0; border-top: 0; }
        .confirm-block { grid-column: 1 / -1; border: 1px solid var(--color-border); border-radius: var(--border-radius-md); padding: var(--spacing-12) var(--spacing-16); margin: 0; }
        .confirm-block legend { padding: 0 var(--spacing-8); font-weight: var(--font-weight-bold); }
        .check-row { display: flex; align-items: flex-start; gap: var(--spacing-12); padding: var(--spacing-8) 0; cursor: pointer; }
        .check-row input { flex: 0 0 auto; width: 20px; height: 20px; margin: 0; }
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
            <?php render_admin_sidebar('survey_rounds'); ?>

            <div class="main-content">
                <a href="<?= esc($slip ? $back : $lookup) ?>" class="back-link no-print">&larr; <?= $slip ? 'Back to the household' : 'Back to the household list' ?></a>
                <div class="page-header">
                    <h1>Add person and create account</h1>
                    <p class="text-muted">Household <?= esc($household['household_number']) ?>, <?= esc($household['sitio'] ?: 'No sitio') ?>. They are added to the records at once.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <?php if ($slip): ?>
                    <div class="card acct-slip">
                        <div class="card-header"><h2>Account created for <?= esc($slip['name']) ?></h2></div>
                        <div class="card-body">
                            <p>Give this to the resident now. The password is shown only this once and is not stored anywhere readable.</p>
                            <dl>
                                <div class="detail-row"><dt>Website</dt><dd><?= esc((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . BASE_URL) ?></dd></div>
                                <div class="detail-row"><dt>Username</dt><dd><?= esc($slip['username']) ?></dd></div>
                                <div class="detail-row"><dt>Temporary password</dt><dd class="acct-password"><?= esc($slip['password']) ?></dd></div>
                            </dl>
                            <p class="text-muted">At first login they enter a code we email to <?= esc($slip['email']) ?>, then must replace this password. Set their role in the family and other details from their card in Field Work.</p>
                            <div class="no-print" style="display:flex; gap:var(--spacing-8); flex-wrap:wrap;">
                                <button type="button" class="btn btn-secondary" onclick="window.print()">Print slip</button>
                                <a href="new-member.php?id=<?= $round_id ?>&amp;household=<?= $household_id ?>" class="btn btn-secondary">Add another person</a>
                                <a href="<?= esc($back) ?>" class="btn btn-primary">Back to the household</a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php if ($errors): ?>
                        <div class="alert alert-error"><ul style="margin-bottom:0;">
                            <?php foreach ($errors as $err): ?><li><?= esc($err) ?></li><?php endforeach; ?>
                        </ul></div>
                    <?php endif; ?>

                    <form method="post" action="new-member.php" class="form-grid" data-warn-unsaved data-required-blur autocomplete="off">
                        <?= csrf_input() ?>
                        <input type="hidden" name="id" value="<?= $round_id ?>">
                        <input type="hidden" name="household" value="<?= $household_id ?>">

                        <h2 class="nm-section">Who they are</h2>
                        <div class="form-group">
                            <label for="firstname">First name *</label>
                            <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($old['firstname']) ?>" required maxlength="50" autofocus>
                        </div>
                        <div class="form-group">
                            <label for="midname">Middle name</label>
                            <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($old['midname']) ?>" maxlength="50">
                        </div>
                        <div class="form-group">
                            <label for="lastname">Last name *</label>
                            <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($old['lastname']) ?>" required maxlength="50">
                        </div>
                        <div class="form-group">
                            <label for="dob">Date of birth *</label>
                            <input type="date" id="dob" name="dob" class="form-input" value="<?= esc($old['dob']) ?>" max="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="gender">Gender *</label>
                            <select id="gender" name="gender" class="form-select" required>
                                <option value="">-- Select --</option>
                                <?php foreach (GENDERS as $g): ?>
                                    <option value="<?= esc($g) ?>" <?= $old['gender'] === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <h2 class="nm-section">Contact and login</h2>
                        <div class="form-group">
                            <label for="contact_no">Contact number *</label>
                            <input type="tel" id="contact_no" name="contact_no" class="form-input" value="<?= esc($old['contact_no']) ?>" inputmode="tel" placeholder="09171234567" maxlength="11" pattern="09[0-9]{9}" data-phone-input="mobile" required>
                        </div>
                        <div class="form-group">
                            <label for="email">Email *</label>
                            <input type="email" id="email" name="email" class="form-input" value="<?= esc($old['email']) ?>" required>
                            <span class="form-help">Read it back. Their login code is sent here, and one email can belong to one account only.</span>
                        </div>
                        <div class="form-group">
                            <label for="username">Username *</label>
                            <input type="text" id="username" name="username" class="form-input" value="<?= esc($old['username']) ?>" minlength="4" maxlength="30" pattern="[A-Za-z0-9._\-]{4,30}" autocapitalize="none" spellcheck="false" required>
                            <span class="form-help">4 to 30 letters, numbers, dot, hyphen or underscore.</span>
                        </div>
                        <h2 class="nm-section">ID and consent</h2>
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
                        <div class="form-group" id="guardian-group" hidden>
                            <label for="guardian">Parent or guardian's full name *</label>
                            <input type="text" id="guardian" name="guardian" class="form-input" maxlength="100" value="<?= esc($old['guardian']) ?>">
                            <span class="form-help">Under 18: this person agrees for the child, and their ID can be shown instead.</span>
                        </div>

                        <fieldset class="confirm-block">
                            <legend>Confirm before creating</legend>
                            <label class="check-row"><input type="checkbox" name="id_checked" value="1" <?= !empty($_POST['id_checked']) ? 'checked' : '' ?>><span>I checked an original ID of the resident (or of the guardian for a child).</span></label>
                            <label class="check-row"><input type="checkbox" name="consent_shown" value="1" <?= !empty($_POST['consent_shown']) ? 'checked' : '' ?>><span>The resident (or the guardian for a child) read and agreed to the Terms of Service and Privacy Policy.</span></label>
                        </fieldset>

                        <div class="form-actions" style="grid-column:1 / -1;">
                            <button type="submit" class="btn btn-primary" id="member-submit" disabled>Add person and create account</button>
                            <a href="<?= esc($lookup) ?>" class="btn btn-secondary">Cancel</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        (function () {
            var type = document.getElementById('id_document_type');
            if (!type) { return; }
            var form = type.form;
            var group = document.getElementById('id-other-group');
            var other = document.getElementById('id_document_other');
            var gGroup = document.getElementById('guardian-group');
            var guardian = document.getElementById('guardian');
            var dob = document.getElementById('dob');
            var submit = document.getElementById('member-submit');
            function isMinor() {
                if (!dob.value) { return false; }
                var d = new Date(dob.value), t = new Date();
                var age = t.getFullYear() - d.getFullYear() - ((t.getMonth() < d.getMonth() || (t.getMonth() === d.getMonth() && t.getDate() < d.getDate())) ? 1 : 0);
                return age < 18;
            }
            function toggle() {
                var o = type.value === 'Other';
                group.hidden = !o;
                other.required = o;
                var m = isMinor();
                gGroup.hidden = !m;
                guardian.required = m;
                submit.disabled = !(form.checkValidity() && form.id_checked.checked && form.consent_shown.checked);
            }
            form.addEventListener('input', toggle);
            form.addEventListener('change', toggle);
            toggle();
        })();
    </script>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
