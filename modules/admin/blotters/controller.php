<?php

require_once __DIR__ . '/../../../includes/init.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/blotters/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('blotters.add');
        handle_add();
        break;
    case 'edit':
        require_permission('blotters.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('blotters.archive');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('blotters.archive');
        bulk_archive_records(
            'blotters',
            ['blotter_title'],
            static fn (array $r) => 'Archived blotter: ' . $r['blotter_title'] . ' (#' . $r['id'] . ')',
            'blotter',
            BASE_URL . '/modules/admin/blotters/index.php',
            undo_permission: 'blotters.archive'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/**
 * [fee_amount, fee_paid_at] to store. A ticked box keeps the amount and date already collected, or records the
 * current blotter fee as collected now; an unticked box clears them. A fee of 0 records nothing.
 */
function blotter_fee_values(array $data, ?array $existing): array
{
    if (!$data['fee_paid']) {
        return [null, null];
    }
    if ($existing !== null && ($existing['fee_amount'] ?? null) !== null) {
        return [$existing['fee_amount'], $existing['fee_paid_at']];
    }
    $fee = blotter_fee_centavos();
    return $fee > 0 ? [money_string($fee), date('Y-m-d H:i:s')] : [null, null];
}

function validate_blotter_input(array $post): array {
    global $pdo;
    $errors = [];
    $data = [];

    $data['blotter_owner_firstname'] = trim($post['blotter_owner_firstname'] ?? '');
    $data['blotter_owner_midname'] = trim($post['blotter_owner_midname'] ?? '') ?: null;
    $data['blotter_owner_lastname'] = trim($post['blotter_owner_lastname'] ?? '') ?: null;
    $data['blotter_to_firstname'] = trim($post['blotter_to_firstname'] ?? '');
    $data['blotter_to_midname'] = trim($post['blotter_to_midname'] ?? '') ?: null;
    $data['blotter_to_lastname'] = trim($post['blotter_to_lastname'] ?? '') ?: null;
    [$reason_errors, $data['reason_id'], $data['blotter_title']] = blotter_reason_validate($pdo, $post);
    $errors = array_merge($errors, $reason_errors);
    $data['blotter_desc'] = trim($post['blotter_desc'] ?? '');
    $data['status'] = trim($post['status'] ?? '');
    $data['date_filed'] = trim($post['date_filed'] ?? '');
    $data['fee_paid'] = !empty($post['fee_paid']);

    if ($data['blotter_owner_firstname'] === '') {
        $errors[] = 'Complainant first name is required.';
    }

    if ($data['blotter_to_firstname'] === '') {
        $errors[] = 'Complainee first name is required.';
    }

    if ($data['blotter_desc'] === '') {
        $errors[] = 'Case description is required.';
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

    [$errors, $data] = validate_blotter_input($_POST);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/blotters/form.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO blotters (
                blotter_owner_firstname, blotter_owner_midname, blotter_owner_lastname,
                blotter_to_firstname, blotter_to_midname, blotter_to_lastname,
                blotter_title, reason_id, blotter_desc, status, date_filed, fee_amount, fee_paid_at, date_added
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['blotter_owner_firstname'],
            $data['blotter_owner_midname'],
            $data['blotter_owner_lastname'],
            $data['blotter_to_firstname'],
            $data['blotter_to_midname'],
            $data['blotter_to_lastname'],
            $data['blotter_title'],
            $data['reason_id'],
            $data['blotter_desc'],
            $data['status'],
            $data['date_filed'],
            ...blotter_fee_values($data, null),
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            'Added blotter: ' . $data['blotter_title'] . " (#$new_id)"
        );
        if ($data['fee_paid'] && blotter_fee_values($data, null)[0] !== null) {
            log_activity((int)$_SESSION['user_id'], "Blotter fee collected (#$new_id)");
        }

        redirect(BASE_URL . '/modules/admin/blotters/index.php', 'Blotter added successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Add blotter failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/blotters/form.php');
    }
}

function handle_edit(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing blotter id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM blotters WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Blotter not found or already archived.');
    }

    [$errors, $data] = validate_blotter_input($_POST);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/blotters/form.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE blotters SET
                blotter_owner_firstname = ?, blotter_owner_midname = ?, blotter_owner_lastname = ?,
                blotter_to_firstname = ?, blotter_to_midname = ?, blotter_to_lastname = ?,
                blotter_title = ?, reason_id = ?, blotter_desc = ?, status = ?, date_filed = ?, fee_amount = ?, fee_paid_at = ?, date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $data['blotter_owner_firstname'],
            $data['blotter_owner_midname'],
            $data['blotter_owner_lastname'],
            $data['blotter_to_firstname'],
            $data['blotter_to_midname'],
            $data['blotter_to_lastname'],
            $data['blotter_title'],
            $data['reason_id'],
            $data['blotter_desc'],
            $data['status'],
            $data['date_filed'],
            ...blotter_fee_values($data, $existing),
            $id,
        ]);

        log_activity(
            (int)$_SESSION['user_id'],
            'Edited blotter: ' . $data['blotter_title'] . " (#$id)"
        );
        $was_paid = ($existing['fee_amount'] ?? null) !== null;
        $is_paid = blotter_fee_values($data, $existing)[0] !== null;
        if ($is_paid !== $was_paid) {
            log_activity((int)$_SESSION['user_id'], $is_paid ? "Blotter fee collected (#$id)" : "Blotter fee marked as not collected (#$id)");
        }

        redirect(BASE_URL . '/modules/admin/blotters/index.php', 'Blotter updated successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Edit blotter failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/blotters/form.php?id=' . $id);
    }
}

function handle_archive(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing blotter id.');
    }

    $stmt = $pdo->prepare('SELECT blotter_title FROM blotters WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $blotter = $stmt->fetch();

    if (!$blotter) {
        http_response_code(404);
        die('Blotter not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE blotters SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        'Archived blotter: ' . $blotter['blotter_title'] . " (#$id)"
    );

    redirect(BASE_URL . '/modules/admin/blotters/index.php', 'Blotter archived.', 'success');
}
