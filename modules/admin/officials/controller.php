<?php

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/input-validation.php';
require_once __DIR__ . '/../../../includes/official-terms.php';
require_once __DIR__ . '/../../../includes/census-fields.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/officials/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('officials.add');
        handle_add();
        break;
    case 'edit':
        require_permission('officials.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('officials.archive');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('officials.archive');
        bulk_archive_records(
            'officials_staffs',
            ['position'],
            static fn (array $r) => 'Archived barangay employee #' . $r['id'] . ', Position: ' . $r['position'],
            'barangay employee',
            BASE_URL . '/modules/admin/officials/index.php',
            undo_permission: 'officials.archive'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function validate_official_input(array $post, ?string $current_sitio = null, int $exclude_id = 0): array {
    global $pdo;
    [$post, $errors] = census_resolve_other_choices($post);
    $data = [];

    $data['firstname'] = trim($post['firstname'] ?? '');
    $data['midname'] = trim($post['midname'] ?? '') ?: null;
    $data['lastname'] = trim($post['lastname'] ?? '');
    $data['position'] = official_position_from_post($post);
    $data['status'] = ($post['status'] ?? '') !== '' ? (int)$post['status'] : null;
    $data['start_term'] = ($post['start_term'] ?? '') !== '' ? (int)$post['start_term'] : null;
    $data['end_term'] = ($post['end_term'] ?? '') !== '' ? (int)$post['end_term'] : null;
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
    [$data['sitio'], $sitio_error] = sitio_resolve($pdo, $post['sitio'] ?? '', $current_sitio);
    if ($sitio_error) {
        $errors[] = $sitio_error;
    }
    $data['house_no'] = trim($post['house_no'] ?? '') ?: null;
    $data['vaccination_status'] = ($post['vaccination_status'] ?? '') !== '' ? (int)$post['vaccination_status'] : null;
    $data['occupation'] = trim($post['occupation'] ?? '') ?: null;
    $data['voter_status'] = trim($post['voter_status'] ?? '') ?: null;
    $data['precinct_no'] = trim($post['precinct_no'] ?? '') ?: null;

    foreach ([
        input_name_error('First name', $data['firstname']),
        input_name_error('Middle name', $data['midname'], false),
        input_name_error('Last name', $data['lastname']),
        input_id_number_error($data['national_id_no']),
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
    foreach (['start_term' => 'Start of term', 'end_term' => 'End of term'] as $k => $label) {
        if ($data[$k] !== null && ($data[$k] < 1950 || $data[$k] > 2100)) {
            $errors[] = $label . ' must be a year between 1950 and 2100.';
        }
    }
    if ($data['start_term'] !== null && $data['end_term'] !== null && $data['end_term'] < $data['start_term']) {
        $errors[] = 'End of term cannot be before the start of term.';
    } elseif ($data['start_term'] !== null && $data['end_term'] !== null) {
        $max_years = official_term_max_years($data['position']);
        if ($data['end_term'] - $data['start_term'] > $max_years) {
            $errors[] = 'A term for this position cannot be longer than ' . $max_years . ' years.';
        }
    }
    if ($data['position'] === '') {
        $errors[] = 'Position is required.';
    } elseif (mb_strlen($data['position']) > 50) {
        $errors[] = 'Position must be at most 50 characters.';
    }
    if ($data['status'] === null || !in_array($data['status'], [0, 1], true)) {
        $errors[] = 'Status is required.';
    }
    foreach ([
        input_email_error($data['email'], false),
        input_text_error('Religion', $data['religion']),
        input_text_error('Nationality', $data['nationality']),
        input_text_error('House number', $data['house_no'], 12),
        input_text_error('Precinct number', $data['precinct_no']),
        input_text_error('Occupation', $data['occupation'], INPUT_OCCUPATION_MAX),
    ] as $problem) {
        if ($problem !== null) {
            $errors[] = $problem;
        }
    }
    if ($data['position'] !== '' && $data['status'] === 1) {
        $errors = array_merge($errors, official_holder_errors($pdo, $data, $exclude_id));
    }
    if ($data['dob'] !== null) {
        $d = DateTime::createFromFormat('Y-m-d', $data['dob']);
        if (!$d || $d->format('Y-m-d') !== $data['dob']) {
            $errors[] = 'Date of birth is not a valid date.';
        } elseif ($d > new DateTime()) {
            $errors[] = 'Date of birth cannot be in the future.';
        } elseif ($d > new DateTime('-18 years')) {
            $errors[] = 'A barangay employee must be at least 18 years old.';
        } elseif ($d < new DateTime('1900-01-01')) {
            $errors[] = 'Date of birth must be on or after 1900-01-01.';
        }
    }

    return [$errors, $data];
}

function official_holder_errors(PDO $pdo, array $data, int $exclude_id): array {
    $errors = [];
    $stmt = $pdo->prepare(
        'SELECT 1 FROM officials_staffs
         WHERE archive IS NULL AND status = 1 AND id <> ? AND firstname = ? AND lastname = ? AND position = ? LIMIT 1'
    );
    $stmt->execute([$exclude_id, $data['firstname'], $data['lastname'], $data['position']]);
    if ($stmt->fetchColumn()) {
        $errors[] = 'This person is already an active ' . $data['position'] . '.';
    }
    if (official_is_single_seat($data['position'])) {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM officials_staffs WHERE archive IS NULL AND status = 1 AND id <> ? AND LOWER(position) = LOWER(?) LIMIT 1'
        );
        $stmt->execute([$exclude_id, $data['position']]);
        if ($stmt->fetchColumn()) {
            $errors[] = 'There is already an active ' . $data['position'] . '. Mark that record Inactive first.';
        }
    }
    return $errors;
}

function remove_official_photo(?string $path): void {
    if ($path && str_starts_with($path, 'official-pics/') && !str_contains($path, '..')) {
        @unlink(dirname(__DIR__, 3) . '/uploads/' . $path);
    }
}

function handle_add(): void {
    global $pdo;

    [$errors, $data] = validate_official_input($_POST);

    $image_path = null;
    if (!empty($_FILES['image']['name'])) {
        $upload = handle_image_upload($_FILES['image'], 'official-pics', ['image/jpeg', 'image/png']);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $image_path = $upload['path'];
        }
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/officials/form.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO officials_staffs
                (firstname, midname, lastname, position, status, start_term, end_term, dob, gender,
                 civil_status, religion, nationality, pob_city, pob_province, email, contact_no, national_id_no, sitio,
                 house_no, vaccination_status, occupation, image, voter_status, precinct_no, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['firstname'], $data['midname'], $data['lastname'], $data['position'], $data['status'],
            $data['start_term'], $data['end_term'], $data['dob'], $data['gender'],
            $data['civil_status'], $data['religion'], $data['nationality'], $data['pob_city'], $data['pob_province'],
            $data['email'], $data['contact_no'], $data['national_id_no'], $data['sitio'],
            $data['house_no'], $data['vaccination_status'], $data['occupation'], $image_path,
            $data['voter_status'], $data['precinct_no'],
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            "Added barangay employee record #$new_id, Position: " . $data['position']
        );

        redirect(BASE_URL . '/modules/admin/officials/index.php', 'Barangay employee added successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Add barangay employee failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/officials/form.php');
    }
}

function handle_edit(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing barangay employee id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM officials_staffs WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Barangay employee not found or already archived.');
    }

    [$errors, $data] = validate_official_input($_POST, $existing['sitio'] ?? null, $id);

    $image_path = $existing['image'];
    if (!empty($_FILES['image']['name'])) {
        $upload = handle_image_upload($_FILES['image'], 'official-pics', ['image/jpeg', 'image/png']);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $image_path = $upload['path'];
        }
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/officials/form.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE officials_staffs SET
                firstname = ?, midname = ?, lastname = ?, position = ?, status = ?, start_term = ?,
                end_term = ?, dob = ?, gender = ?, civil_status = ?, religion = ?, nationality = ?,
                pob_city = ?, pob_province = ?, email = ?, contact_no = ?, national_id_no = ?, sitio = ?, house_no = ?,
                vaccination_status = ?, occupation = ?, image = ?, voter_status = ?, precinct_no = ?,
                date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $data['firstname'], $data['midname'], $data['lastname'], $data['position'], $data['status'],
            $data['start_term'], $data['end_term'], $data['dob'], $data['gender'],
            $data['civil_status'], $data['religion'], $data['nationality'], $data['pob_city'], $data['pob_province'],
            $data['email'], $data['contact_no'], $data['national_id_no'], $data['sitio'],
            $data['house_no'], $data['vaccination_status'], $data['occupation'], $image_path,
            $data['voter_status'], $data['precinct_no'], $id,
        ]);

        if ($image_path !== $existing['image']) {
            remove_official_photo($existing['image']);
        }

        log_activity(
            (int)$_SESSION['user_id'],
            "Edited barangay employee record #$id, Position: " . $data['position']
        );

        redirect(BASE_URL . '/modules/admin/officials/index.php', 'Barangay employee updated successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Edit barangay employee failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/officials/form.php?id=' . $id);
    }
}

function handle_archive(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing barangay employee id.');
    }

    $stmt = $pdo->prepare('SELECT position FROM officials_staffs WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $official = $stmt->fetch();

    if (!$official) {
        http_response_code(404);
        die('Barangay employee not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE officials_staffs SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        "Archived barangay employee record #$id, Position: " . $official['position']
    );

    redirect(BASE_URL . '/modules/admin/officials/index.php', 'Barangay employee archived.', 'success');
}
