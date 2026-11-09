<?php
/**
 * The only writer of religions: add, edit (rename / reorder), archive and bulk_archive, all under religions.edit.
 * Renaming also renames the value everywhere it is stored (religion_rename_everywhere()); archiving only stops it being offered, and
 * a record that still has it keeps showing it.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/religions/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('religions.edit');
        handle_add();
        break;
    case 'edit':
        require_permission('religions.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('religions.edit');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('religions.edit');
        bulk_archive_records(
            'religions',
            [],
            static fn (array $r) => 'Archived religion #' . $r['id'],
            'religion',
            BASE_URL . '/modules/admin/religions/index.php',
            undo_permission: 'religions.edit'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/** @return array{0: string[], 1: array} [errors, cleaned data]; $exceptId skips the row being edited in the duplicate check */
function validate_religion_input(array $post, int $exceptId = 0): array
{
    global $pdo;
    $errors = [];
    $d = [];

    $d['label'] = trim(preg_replace('/\s+/', ' ', (string) ($post['label'] ?? '')));
    $sort_raw = trim((string) ($post['sort_order'] ?? ''));

    if ($d['label'] === '') {
        $errors[] = 'Religion is required.';
    } elseif (mb_strlen($d['label']) > 50) {
        $errors[] = 'Religion can be at most 50 characters.';
    } else {
        $dup = $pdo->prepare('SELECT 1 FROM religions WHERE label = ? AND archive IS NULL AND id <> ?');
        $dup->execute([$d['label'], $exceptId]);
        if ($dup->fetchColumn() !== false) {
            $errors[] = 'That religion is already in the list.';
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
function next_religion_order(): int
{
    global $pdo;
    return (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM religions WHERE archive IS NULL')->fetchColumn() + 10;
}

function handle_add(): void
{
    global $pdo;

    [$errors, $d] = validate_religion_input($_POST);
    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/religions/form.php');
    }

    try {
        $pdo->prepare('INSERT INTO religions (label, sort_order, date_added) VALUES (?, ?, NOW())')
            ->execute([$d['label'], $d['sort_order'] ?? next_religion_order()]);
        $new_id = (int) $pdo->lastInsertId();
        log_activity((int) $_SESSION['user_id'], "Added religion #$new_id");
        redirect(BASE_URL . '/modules/admin/religions/index.php', 'Religion added.', 'success');
    } catch (PDOException $e) {
        error_log('Add religion failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/religions/form.php');
    }
}

function handle_edit(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing religion id.');
    }
    $stmt = $pdo->prepare('SELECT id, label FROM religions WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        http_response_code(404);
        die('Religion not found or already archived.');
    }

    [$errors, $d] = validate_religion_input($_POST, $id);
    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/religions/form.php?id=' . $id);
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE religions SET label = ?, sort_order = ?, date_modified = NOW() WHERE id = ?')
            ->execute([$d['label'], $d['sort_order'] ?? next_religion_order(), $id]);
        if ($existing['label'] !== $d['label']) {
            religion_rename_everywhere($pdo, $existing['label'], $d['label']);
        }
        $pdo->commit();
        log_activity((int) $_SESSION['user_id'], "Edited religion #$id");
        redirect(BASE_URL . '/modules/admin/religions/index.php', 'Religion updated.', 'success');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Edit religion failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/religions/form.php?id=' . $id);
    }
}

function handle_archive(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing religion id.');
    }
    $stmt = $pdo->prepare('UPDATE religions SET archive = NOW() WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        die('Religion not found or already archived.');
    }
    log_activity((int) $_SESSION['user_id'], "Archived religion #$id");
    redirect(BASE_URL . '/modules/admin/religions/index.php', 'Religion archived.', 'success');
}
