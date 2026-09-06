<?php
/**
 * =====================================================================
 * HOUSEHOLDS CONTROLLER — modules/admin/households/controller.php
 * =====================================================================
 * Same pattern as Residents/Officials: all writes dispatch via ?action=
 * add/edit/archive. Much simpler form (just 3 fields).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/households/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('households.add');
        handle_add();
        break;
    case 'edit':
        require_permission('households.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('households.archive');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('households.archive');
        bulk_archive_records(
            'households',
            ['household_number'],
            static fn (array $r) => 'Archived household: ' . $r['household_number'] . ' (#' . $r['id'] . ')',
            'household',
            BASE_URL . '/modules/admin/households/index.php'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function validate_household_input(array $post): array {
    $errors = [];
    $data = [];

    $data['household_number'] = trim($post['household_number'] ?? '');
    $data['address'] = trim($post['address'] ?? '') ?: null;
    $data['sitio'] = trim($post['sitio'] ?? '') ?: null;

    if ($data['household_number'] === '') {
        $errors[] = 'Household number is required.';
    }

    return [$errors, $data];
}

function handle_add(): void {
    global $pdo;

    [$errors, $data] = validate_household_input($_POST);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/households/create.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO households (household_number, address, sitio, date_added)
             VALUES (?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['household_number'],
            $data['address'],
            $data['sitio'],
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            'Added household: ' . $data['household_number'] . " (#$new_id)"
        );

        redirect(BASE_URL . '/modules/admin/households/index.php', 'Household added successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Add household failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/households/create.php');
    }
}

function handle_edit(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing household id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM households WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Household not found or already archived.');
    }

    [$errors, $data] = validate_household_input($_POST);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/households/edit.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE households SET household_number = ?, address = ?, sitio = ?, date_modified = NOW() WHERE id = ?'
        );
        $stmt->execute([
            $data['household_number'],
            $data['address'],
            $data['sitio'],
            $id,
        ]);

        log_activity(
            (int)$_SESSION['user_id'],
            'Edited household: ' . $data['household_number'] . " (#$id)"
        );

        redirect(BASE_URL . '/modules/admin/households/index.php', 'Household updated successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Edit household failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/households/edit.php?id=' . $id);
    }
}

function handle_archive(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing household id.');
    }

    $stmt = $pdo->prepare('SELECT household_number FROM households WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $household = $stmt->fetch();

    if (!$household) {
        http_response_code(404);
        die('Household not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE households SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        'Archived household: ' . $household['household_number'] . " (#$id)"
    );

    redirect(BASE_URL . '/modules/admin/households/index.php', 'Household archived.', 'success');
}
