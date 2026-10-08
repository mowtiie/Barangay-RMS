<?php

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/input-validation.php';
require_once __DIR__ . '/../../../includes/census-fields.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/residents/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('residents.add');
        handle_add();
        break;
    case 'edit':
        require_permission('residents.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('residents.archive');
        handle_archive();
        break;
    case 'revoke_devices':
        require_permission('residents.edit');
        handle_revoke_devices();
        break;
    case 'set_status':
        require_permission('residents.weed');
        handle_set_status();
        break;
    case 'bulk_archive':
        require_permission('residents.archive');
        bulk_archive_records(
            'resident_records',
            [],
            static fn (array $r) => 'Archived resident #' . $r['id'],
            'resident',
            BASE_URL . '/modules/admin/residents/index.php'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function validate_resident_input(array $post): array {
    global $pdo;
    $errors = [];
    $data = [];

    $data['firstname'] = trim($post['firstname'] ?? '');
    $data['midname'] = trim($post['midname'] ?? '') ?: null;
    $data['lastname'] = trim($post['lastname'] ?? '');
    $data['dob'] = trim($post['dob'] ?? '') ?: null;
    $data['gender'] = trim($post['gender'] ?? '') ?: null;
    $data['civil_status'] = trim($post['civil_status'] ?? '') ?: null;
    $data['religion'] = trim($post['religion'] ?? '') ?: null;
    $data['nationality'] = trim($post['nationality'] ?? '') ?: null;
    [$pob_errors, $data['pob_city'], $data['pob_province']] = pob_validate($post);
    $errors = array_merge($errors, $pob_errors);
    $data['email'] = trim($post['email'] ?? '') ?: null;
    $data['contact_no'] = trim($post['contact_no'] ?? '') ?: null;
    $data['national_id_no'] = trim($post['national_id_no'] ?? '') ?: null;
    $data['sitio'] = trim($post['sitio'] ?? '') ?: null;
    $data['vaccination_status'] = ($post['vaccination_status'] ?? '') !== '' ? (int)$post['vaccination_status'] : null;
    $data['occupation'] = trim($post['occupation'] ?? '') ?: null;
    $data['house_no'] = trim($post['house_no'] ?? '') ?: null;
    $data['voter_status'] = trim($post['voter_status'] ?? '') ?: null;
    $data['precinct_no'] = trim($post['precinct_no'] ?? '') ?: null;
    $data['household_id'] = ($post['household_id'] ?? '') !== '' ? (int)$post['household_id'] : null;

    foreach ([
        input_name_error('First name', $data['firstname']),
        input_name_error('Middle name', $data['midname'], false),
        input_name_error('Last name', $data['lastname']),
        input_email_error($data['email'], false),
        input_dob_error($data['dob'], false),
        input_id_number_error($data['national_id_no']),
        input_text_error('Religion', $data['religion']),
        input_text_error('Nationality', $data['nationality']),
        input_text_error('Sitio', $data['sitio']),
        input_text_error('House number', $data['house_no']),
        input_text_error('Precinct number', $data['precinct_no']),
        input_text_error('Occupation', $data['occupation'], INPUT_OCCUPATION_MAX),
    ] as $problem) {
        if ($problem !== null) {
            $errors[] = $problem;
        }
    }
    [$contact_error, $contact] = input_contact_check($data['contact_no']);
    if ($contact_error !== null) {
        $errors[] = $contact_error;
    } else {
        $data['contact_no'] = $contact;
    }
    if ($data['vaccination_status'] !== null && ($data['vaccination_status'] < 0 || $data['vaccination_status'] > 3)) {
        $errors[] = 'Please choose a vaccination status from the list.';
    }
    if ($data['household_id'] !== null) {
        $stmt = $pdo->prepare('SELECT id FROM households WHERE id = ? AND archive IS NULL');
        $stmt->execute([$data['household_id']]);
        if (!$stmt->fetch()) {
            $errors[] = 'Selected household does not exist.';
        }
    }

    [$census_errors, $census] = census_extra_validate($post);
    $errors = array_merge($errors, $census_errors);
    $data = array_merge($data, $census);

    return [$errors, $data];
}

function handle_add(): void {
    global $pdo;

    [$errors, $data] = validate_resident_input($_POST);

    $image_path = null;
    if (!empty($_FILES['image']['name'])) {

        $upload = handle_image_upload($_FILES['image'], 'resident-ids', ['image/jpeg', 'image/png']);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $image_path = $upload['path'];
        }
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/residents/form.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO resident_records
                (household_id, firstname, midname, lastname, dob, gender, civil_status, religion,
                 nationality, pob_city, pob_province, email, contact_no, national_id_no, sitio, vaccination_status,
                 occupation, house_no, image, voter_status, precinct_no,
                 employment_status, educational_attainment, is_pwd, is_solo_parent, is_ofw, is_osy, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['household_id'], $data['firstname'], $data['midname'], $data['lastname'],
            $data['dob'], $data['gender'], $data['civil_status'], $data['religion'],
            $data['nationality'], $data['pob_city'], $data['pob_province'], $data['email'], $data['contact_no'],
            $data['national_id_no'], $data['sitio'], $data['vaccination_status'],
            $data['occupation'], $data['house_no'], $image_path, $data['voter_status'], $data['precinct_no'],
            $data['employment_status'], $data['educational_attainment'],
            $data['is_pwd'], $data['is_solo_parent'], $data['is_ofw'], $data['is_osy'],
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            "Added resident #$new_id"
        );

        redirect(BASE_URL . '/modules/admin/residents/index.php', 'Resident added successfully.', 'success');
    } catch (PDOException $e) {

        error_log('Add resident failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/residents/form.php');
    }
}

function handle_edit(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing resident id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Resident not found or already archived.');
    }

    [$errors, $data] = validate_resident_input($_POST);

    $image_path = $existing['image'];
    if (!empty($_FILES['image']['name'])) {
        $upload = handle_image_upload($_FILES['image'], 'resident-ids', ['image/jpeg', 'image/png']);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $image_path = $upload['path'];

        }
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/residents/form.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE resident_records SET
                household_id = ?, firstname = ?, midname = ?, lastname = ?, dob = ?, gender = ?,
                civil_status = ?, religion = ?, nationality = ?, pob_city = ?, pob_province = ?, email = ?, contact_no = ?,
                national_id_no = ?, sitio = ?, vaccination_status = ?, occupation = ?, house_no = ?,
                image = ?, voter_status = ?, precinct_no = ?,
                employment_status = ?, educational_attainment = ?, is_pwd = ?, is_solo_parent = ?, is_ofw = ?, is_osy = ?,
                date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $data['household_id'], $data['firstname'], $data['midname'], $data['lastname'],
            $data['dob'], $data['gender'], $data['civil_status'], $data['religion'],
            $data['nationality'], $data['pob_city'], $data['pob_province'], $data['email'], $data['contact_no'],
            $data['national_id_no'], $data['sitio'], $data['vaccination_status'],
            $data['occupation'], $data['house_no'], $image_path, $data['voter_status'], $data['precinct_no'],
            $data['employment_status'], $data['educational_attainment'],
            $data['is_pwd'], $data['is_solo_parent'], $data['is_ofw'], $data['is_osy'],
            $id,
        ]);

        log_activity(
            (int)$_SESSION['user_id'],
            "Edited resident #$id"
        );

        if ($existing['username'] !== null) {
            $email_changed = strcasecmp((string) $existing['email'], (string) $data['email']) !== 0;
            $changed = array_keys(array_filter([
                'email address' => $email_changed,
                'mobile number' => (string) $existing['contact_no'] !== (string) $data['contact_no'],
            ]));
            if ($changed) {
                otp_login_details_changed($pdo, 'resident', $id, $existing['email'], $email_changed, $changed, 'barangay staff');
                log_activity(
                    (int)$_SESSION['user_id'],
                    'Changed portal login details (' . implode(', ', $changed) . ") of resident #$id; remembered devices signed out"
                );
            }
        }

        redirect(BASE_URL . '/modules/admin/residents/index.php', 'Resident updated successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Edit resident failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/residents/form.php?id=' . $id);
    }
}

function handle_revoke_devices(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT id FROM resident_records WHERE id = ? AND username IS NOT NULL AND archive IS NULL');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        http_response_code(404);
        die('Resident portal account not found.');
    }

    $n = trusted_devices_revoke_all($pdo, 'resident', $id);
    log_activity((int)$_SESSION['user_id'], "Signed out {$n} remembered device(s) of resident #$id");
    redirect(BASE_URL . '/modules/admin/residents/index.php', "Signed out {$n} remembered device" . ($n === 1 ? '' : 's') . '.', 'success');
}

function handle_archive(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing resident id.');
    }

    $stmt = $pdo->prepare('SELECT firstname, lastname FROM resident_records WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $resident = $stmt->fetch();

    if (!$resident) {
        http_response_code(404);
        die('Resident not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE resident_records SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        "Archived resident #$id"
    );

    redirect(BASE_URL . '/modules/admin/residents/index.php', 'Resident archived.', 'success');
}

function handle_set_status(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing resident id.');
    }

    $stmt = $pdo->prepare('SELECT id, firstname, lastname, dob, residency_status FROM resident_records WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $resident = $stmt->fetch();

    if (!$resident) {
        http_response_code(404);
        die('Resident not found or already archived.');
    }

    $new_status = trim($_POST['new_status'] ?? '');
    $valid = ['Active', 'Deceased', 'Moved Out'];
    if (!in_array($new_status, $valid, true)) {
        flash_form_errors(['Please choose a valid residency status.'], $_POST);
        redirect(BASE_URL . '/modules/admin/residents/status.php?id=' . $id);
    }

    $remarks = trim($_POST['status_remarks'] ?? '') ?: null;

    $date_of_death  = null;
    $place_of_death = null;
    $cause_of_death = null;
    $moved_out_date = null;
    $moved_out_to   = null;

    $errors = [];

    if ($new_status === 'Deceased') {
        $date_of_death = trim($_POST['date_of_death'] ?? '');
        $errors = array_merge($errors, validate_past_date($date_of_death, 'Date of death', $resident['dob']));
        $place_of_death = trim($_POST['place_of_death'] ?? '') ?: null;
        $cause_of_death = trim($_POST['cause_of_death'] ?? '') ?: null;
    } elseif ($new_status === 'Moved Out') {
        $moved_out_date = trim($_POST['moved_out_date'] ?? '');
        $errors = array_merge($errors, validate_past_date($moved_out_date, 'Date moved out', $resident['dob']));
        $moved_out_to = trim($_POST['moved_out_to'] ?? '') ?: null;
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/residents/status.php?id=' . $id);
    }

    $date_of_death  = $date_of_death  ?: null;
    $moved_out_date = $moved_out_date ?: null;

    try {
        $stmt = $pdo->prepare(
            'UPDATE resident_records SET
                residency_status = ?, date_of_death = ?, place_of_death = ?, cause_of_death = ?,
                moved_out_date = ?, moved_out_to = ?, status_remarks = ?,
                status_updated_by = ?, status_updated_at = NOW(), date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $new_status, $date_of_death, $place_of_death, $cause_of_death,
            $moved_out_date, $moved_out_to, $remarks,
            (int)$_SESSION['user_id'], $id,
        ]);

        if ($new_status === 'Active') {
            $log = "Restored resident #$id to Active";
        } elseif ($new_status === 'Deceased') {
            $log = "Marked resident #$id as Deceased  date of death " . $date_of_death;
        } else {
            $log = "Marked resident #$id as Moved Out  date " . $moved_out_date;
        }
        log_activity((int)$_SESSION['user_id'], $log);

        redirect(BASE_URL . '/modules/admin/residents/index.php', 'Residency status updated.', 'success');
    } catch (PDOException $e) {
        error_log('Set resident status failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/residents/status.php?id=' . $id);
    }
}

function validate_past_date(string $value, string $label, ?string $dob): array {
    if ($value === '') {
        return ["$label is required."];
    }
    $d = DateTime::createFromFormat('Y-m-d', $value);
    if (!$d || $d->format('Y-m-d') !== $value) {
        return ["$label is not a valid date."];
    }
    if ($d > new DateTime()) {
        return ["$label cannot be in the future."];
    }
    if ($dob) {
        $birth = DateTime::createFromFormat('Y-m-d', $dob);
        if ($birth && $d < $birth) {
            return ["$label cannot be before the resident's date of birth."];
        }
    }
    return [];
}
