<?php
/**
 * The only writer of civil statuses: add, edit (rename / reorder), archive and bulk_archive, all under civil_statuses.edit.
 * Renaming also renames the value everywhere it is stored (renamed_status_everywhere()); archiving only stops it being offered, and
 * a record that still has it keeps showing it.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/civil-statuses/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('civil_statuses.edit');
        handle_add();
        break;
    case 'edit':
        require_permission('civil_statuses.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('civil_statuses.edit');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('civil_statuses.edit');
        bulk_archive_records(
            'civil_statuses',
            [],
            static fn (array $r) => 'Archived civil status #' . $r['id'],
            'civil status',
            BASE_URL . '/modules/admin/civil-statuses/index.php',
            undo_permission: 'civil_statuses.edit'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/** @return array{0: string[], 1: array} [errors, cleaned data]; $exceptId skips the row being edited in the duplicate check */
function validate_status_input(array $post, int $exceptId = 0): array
{
    global $pdo;
    $errors = [];
    $d = [];

    $d['label'] = trim(preg_replace('/\s+/', ' ', (string) ($post['label'] ?? '')));
    $sort_raw = trim((string) ($post['sort_order'] ?? ''));

    if ($d['label'] === '') {
        $errors[] = 'Civil status is required.';
    } elseif (mb_strlen($d['label']) > 20) {
        $errors[] = 'Civil status can be at most 20 characters.';
    } else {
        $dup = $pdo->prepare('SELECT 1 FROM civil_statuses WHERE label = ? AND archive IS NULL AND id <> ?');
        $dup->execute([$d['label'], $exceptId]);
        if ($dup->fetchColumn() !== false) {
            $errors[] = 'That civil status is already in the list.';
        }
    }

    if ($sort_raw === '') {
        $d['sort_order'] = null; // end of the list, filled in by the caller
    } elseif (!ctype_digit($sort_raw) || (int) $sort_raw > 9999) {
        $errors[] = 'Order must be a whole number from 0 to 9999.';
    } else {
        $d['sort_order'] = (int) $sort_raw;
    }

    return [$errors, $d];
}

/** Next free position at the end of the list (steps of 10, like the seed). */
function next_status_order(): int
{
    global $pdo;
    return (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM civil_statuses WHERE archive IS NULL')->fetchColumn() + 10;
}

function handle_add(): void
{
    global $pdo;

    [$errors, $d] = validate_status_input($_POST);
    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/civil-statuses/form.php');
    }

    try {
        $pdo->prepare('INSERT INTO civil_statuses (label, sort_order, date_added) VALUES (?, ?, NOW())')
            ->execute([$d['label'], $d['sort_order'] ?? next_status_order()]);
        $new_id = (int) $pdo->lastInsertId();
        log_activity((int) $_SESSION['user_id'], "Added civil status #$new_id");
        redirect(BASE_URL . '/modules/admin/civil-statuses/index.php', 'Civil status added.', 'success');
    } catch (PDOException $e) {
        error_log('Add civil status failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/civil-statuses/form.php');
    }
}

function handle_edit(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing civil status id.');
    }
    $stmt = $pdo->prepare('SELECT id, label FROM civil_statuses WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        http_response_code(404);
        die('Civil status not found or already archived.');
    }

    [$errors, $d] = validate_status_input($_POST, $id);
    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/civil-statuses/form.php?id=' . $id);
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE civil_statuses SET label = ?, sort_order = ?, date_modified = NOW() WHERE id = ?')
            ->execute([$d['label'], $d['sort_order'] ?? next_status_order(), $id]);
        if ($existing['label'] !== $d['label']) {
            civil_status_rename_everywhere($pdo, $existing['label'], $d['label']);
        }
        $pdo->commit();
        log_activity((int) $_SESSION['user_id'], "Edited civil status #$id");
        redirect(BASE_URL . '/modules/admin/civil-statuses/index.php', 'Civil status updated.', 'success');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Edit civil status failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/civil-statuses/form.php?id=' . $id);
    }
}

function handle_archive(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing civil status id.');
    }
    $stmt = $pdo->prepare('UPDATE civil_statuses SET archive = NOW() WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        die('Civil status not found or already archived.');
    }
    log_activity((int) $_SESSION['user_id'], "Archived civil status #$id");
    redirect(BASE_URL . '/modules/admin/civil-statuses/index.php', 'Civil status archived.', 'success');
}
