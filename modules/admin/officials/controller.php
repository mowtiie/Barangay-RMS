<?php
/**
 * =====================================================================
 * OFFICIALS/STAFF CONTROLLER — modules/admin/officials/controller.php
 * =====================================================================
 * Same pattern as Resident Records controller: all database writes for
 * this module go through this one file, dispatched by ?action=add/edit/
 * archive. See residents/controller.php for detailed explanation of
 * why this pattern exists.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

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
            ['firstname', 'lastname', 'position'],
            static fn (array $r) => 'Archived official: ' . $r['firstname'] . ' ' . $r['lastname']
                . ', Position: ' . $r['position'] . ' (#' . $r['id'] . ')',
            'official',
            BASE_URL . '/modules/admin/officials/index.php'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function validate_official_input(array $post): array {
    global $pdo;
    $errors = [];
    $data = [];

    $data['firstname'] = trim($post['firstname'] ?? '');
    $data['midname'] = trim($post['midname'] ?? '') ?: null;
    $data['lastname'] = trim($post['lastname'] ?? '');
    $data['position'] = trim($post['position'] ?? '');
    $data['status'] = ($post['status'] ?? '') !== '' ? (int)$post['status'] : null;
    $data['start_term'] = ($post['start_term'] ?? '') !== '' ? (int)$post['start_term'] : null;
    $data['end_term'] = ($post['end_term'] ?? '') !== '' ? (int)$post['end_term'] : null;
    $data['dob'] = trim($post['dob'] ?? '') ?: null;
    $data['gender'] = trim($post['gender'] ?? '') ?: null;
    $data['civil_status'] = trim($post['civil_status'] ?? '') ?: null;
    $data['religion'] = trim($post['religion'] ?? '') ?: null;
    $data['nationality'] = trim($post['nationality'] ?? '') ?: null;
    $data['pob'] = trim($post['pob'] ?? '') ?: null;
    $data['email'] = trim($post['email'] ?? '') ?: null;
    $data['contact_no'] = trim($post['contact_no'] ?? '') ?: null;
    $data['national_id_no'] = trim($post['national_id_no'] ?? '') ?: null;
    $data['sitio'] = trim($post['sitio'] ?? '') ?: null;
    $data['house_no'] = trim($post['house_no'] ?? '') ?: null;
    $data['vaccination_status'] = ($post['vaccination_status'] ?? '') !== '' ? (int)$post['vaccination_status'] : null;
    $data['occupation'] = trim($post['occupation'] ?? '') ?: null;
    $data['voter_status'] = trim($post['voter_status'] ?? '') ?: null;
    $data['precinct_no'] = trim($post['precinct_no'] ?? '') ?: null;

    if ($data['firstname'] === '') {
        $errors[] = 'First name is required.';
    }
    if ($data['lastname'] === '') {
        $errors[] = 'Last name is required.';
    }
    if ($data['position'] === '') {
        $errors[] = 'Position is required.';
    }
    if ($data['email'] !== null && !is_valid_email($data['email'])) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($data['dob'] !== null) {
        $d = DateTime::createFromFormat('Y-m-d', $data['dob']);
        if (!$d || $d->format('Y-m-d') !== $data['dob']) {
            $errors[] = 'Date of birth is not a valid date.';
        } elseif ($d > new DateTime()) {
            $errors[] = 'Date of birth cannot be in the future.';
        }
    }

    return [$errors, $data];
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
        redirect(BASE_URL . '/modules/admin/officials/create.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO officials_staffs
                (firstname, midname, lastname, position, status, start_term, end_term, dob, gender,
                 civil_status, religion, nationality, pob, email, contact_no, national_id_no, sitio,
                 house_no, vaccination_status, occupation, image, voter_status, precinct_no, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['firstname'], $data['midname'], $data['lastname'], $data['position'], $data['status'],
            $data['start_term'], $data['end_term'], $data['dob'], $data['gender'],
            $data['civil_status'], $data['religion'], $data['nationality'], $data['pob'],
            $data['email'], $data['contact_no'], $data['national_id_no'], $data['sitio'],
            $data['house_no'], $data['vaccination_status'], $data['occupation'], $image_path,
            $data['voter_status'], $data['precinct_no'],
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            'Added official: ' . $data['firstname'] . ' ' . $data['lastname'] . ', Position: ' . $data['position'] . " (#$new_id)"
        );

        redirect(BASE_URL . '/modules/admin/officials/index.php', 'Official/Staff added successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Add official failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/officials/create.php');
    }
}

function handle_edit(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing official id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM officials_staffs WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Official/Staff not found or already archived.');
    }

    [$errors, $data] = validate_official_input($_POST);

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
        redirect(BASE_URL . '/modules/admin/officials/edit.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE officials_staffs SET
                firstname = ?, midname = ?, lastname = ?, position = ?, status = ?, start_term = ?,
                end_term = ?, dob = ?, gender = ?, civil_status = ?, religion = ?, nationality = ?,
                pob = ?, email = ?, contact_no = ?, national_id_no = ?, sitio = ?, house_no = ?,
                vaccination_status = ?, occupation = ?, image = ?, voter_status = ?, precinct_no = ?,
                date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $data['firstname'], $data['midname'], $data['lastname'], $data['position'], $data['status'],
            $data['start_term'], $data['end_term'], $data['dob'], $data['gender'],
            $data['civil_status'], $data['religion'], $data['nationality'], $data['pob'],
            $data['email'], $data['contact_no'], $data['national_id_no'], $data['sitio'],
            $data['house_no'], $data['vaccination_status'], $data['occupation'], $image_path,
            $data['voter_status'], $data['precinct_no'], $id,
        ]);

        log_activity(
            (int)$_SESSION['user_id'],
            'Edited official: ' . $data['firstname'] . ' ' . $data['lastname'] . ', Position: ' . $data['position'] . " (#$id)"
        );

        redirect(BASE_URL . '/modules/admin/officials/index.php', 'Official/Staff updated successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Edit official failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/officials/edit.php?id=' . $id);
    }
}

function handle_archive(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing official id.');
    }

    $stmt = $pdo->prepare('SELECT firstname, lastname, position FROM officials_staffs WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $official = $stmt->fetch();

    if (!$official) {
        http_response_code(404);
        die('Official/Staff not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE officials_staffs SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        'Archived official: ' . $official['firstname'] . ' ' . $official['lastname'] . ', Position: ' . $official['position'] . " (#$id)"
    );

    redirect(BASE_URL . '/modules/admin/officials/index.php', 'Official/Staff archived.', 'success');
}
