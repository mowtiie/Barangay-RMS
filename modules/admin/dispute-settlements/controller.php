<?php

require_once __DIR__ . '/../../../includes/init.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/dispute-settlements/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('dispute_settlements.add');
        handle_add();
        break;
    case 'edit':
        require_permission('dispute_settlements.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('dispute_settlements.archive');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('dispute_settlements.archive');
        bulk_archive_records(
            'dispute_settlements',
            ['dispute_title'],
            static fn (array $r) => 'Archived dispute settlement (#' . $r['id'] . ')',
            'dispute settlement',
            BASE_URL . '/modules/admin/dispute-settlements/index.php',
            undo_permission: 'dispute_settlements.archive'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function validate_dispute_input(array $post): array {
    $errors = [];
    $data = [];

    $data['complainant_firstname'] = trim($post['complainant_firstname'] ?? '');
    $data['complainant_midname'] = trim($post['complainant_midname'] ?? '') ?: null;
    $data['complainant_lastname'] = trim($post['complainant_lastname'] ?? '') ?: null;
    $data['complainee_firstname'] = trim($post['complainee_firstname'] ?? '');
    $data['complainee_midname'] = trim($post['complainee_midname'] ?? '') ?: null;
    $data['complainee_lastname'] = trim($post['complainee_lastname'] ?? '') ?: null;
    $data['dispute_title'] = trim($post['dispute_title'] ?? '');
    $data['dispute_desc'] = trim($post['dispute_desc'] ?? '');
    $data['status'] = trim($post['status'] ?? '');
    $data['date_filed'] = trim($post['date_filed'] ?? '');

    if ($data['complainant_firstname'] === '') {
        $errors[] = 'Complainant first name is required.';
    }

    if ($data['complainee_firstname'] === '') {
        $errors[] = 'Complainee first name is required.';
    }

    if ($data['dispute_title'] === '') {
        $errors[] = 'Title is required.';
    }

    if ($data['dispute_desc'] === '') {
        $errors[] = 'Description is required.';
    }

    if ($data['status'] === '' || !in_array($data['status'], ['Scheduled', 'Active', 'Settled'], true)) {
        $errors[] = 'Invalid status selected.';
    }

    if ($data['date_filed'] === '') {
        $errors[] = 'Date filed is required.';
    }

    return [$errors, $data];
}

function handle_add(): void {
    global $pdo;

    [$errors, $data] = validate_dispute_input($_POST);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/dispute-settlements/form.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO dispute_settlements (
                complainant_firstname, complainant_midname, complainant_lastname,
                complainee_firstname, complainee_midname, complainee_lastname,
                dispute_title, dispute_desc, status, date_filed, date_added
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['complainant_firstname'],
            $data['complainant_midname'],
            $data['complainant_lastname'],
            $data['complainee_firstname'],
            $data['complainee_midname'],
            $data['complainee_lastname'],
            $data['dispute_title'],
            $data['dispute_desc'],
            $data['status'],
            $data['date_filed'],
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            "Added dispute settlement record #$new_id"
        );

        redirect(BASE_URL . '/modules/admin/dispute-settlements/index.php', 'Dispute settlement added successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Add dispute settlement failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/dispute-settlements/form.php');
    }
}

function handle_edit(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing dispute settlement id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM dispute_settlements WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Dispute settlement not found or already archived.');
    }

    [$errors, $data] = validate_dispute_input($_POST);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/dispute-settlements/form.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE dispute_settlements SET
                complainant_firstname = ?, complainant_midname = ?, complainant_lastname = ?,
                complainee_firstname = ?, complainee_midname = ?, complainee_lastname = ?,
                dispute_title = ?, dispute_desc = ?, status = ?, date_filed = ?, date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $data['complainant_firstname'],
            $data['complainant_midname'],
            $data['complainant_lastname'],
            $data['complainee_firstname'],
            $data['complainee_midname'],
            $data['complainee_lastname'],
            $data['dispute_title'],
            $data['dispute_desc'],
            $data['status'],
            $data['date_filed'],
            $id,
        ]);

        log_activity(
            (int)$_SESSION['user_id'],
            "Edited dispute settlement record #$id"
        );

        redirect(BASE_URL . '/modules/admin/dispute-settlements/index.php', 'Dispute settlement updated successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Edit dispute settlement failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/dispute-settlements/form.php?id=' . $id);
    }
}

function handle_archive(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing dispute settlement id.');
    }

    $stmt = $pdo->prepare('SELECT id FROM dispute_settlements WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $dispute = $stmt->fetch();

    if (!$dispute) {
        http_response_code(404);
        die('Dispute settlement not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE dispute_settlements SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        "Archived dispute settlement record #$id"
    );

    redirect(BASE_URL . '/modules/admin/dispute-settlements/index.php', 'Dispute settlement archived.', 'success');
}
