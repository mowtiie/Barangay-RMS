<?php
/**
 * The only writer of rejection reasons: add, edit (rename / reorder), archive and bulk_archive, all under rejection_reasons.edit.
 * A rejected registration stores the wording it was rejected with, so renaming or archiving a reason only changes what is
 * offered next.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/rejection-reasons/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('rejection_reasons.edit');
        handle_add();
        break;
    case 'edit':
        require_permission('rejection_reasons.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('rejection_reasons.edit');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('rejection_reasons.edit');
        bulk_archive_records(
            'rejection_reasons',
            [],
            static fn (array $r) => 'Archived rejection reason #' . $r['id'],
            'reason',
            BASE_URL . '/modules/admin/rejection-reasons/index.php',
            undo_permission: 'rejection_reasons.edit'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/** @return array{0: string[], 1: array} [errors, cleaned data]; $exceptId skips the row being edited in the duplicate check */
function validate_reason_input(array $post, int $exceptId = 0): array
{
    global $pdo;
    $errors = [];
    $d = [];

    $d['label'] = trim(preg_replace('/\s+/', ' ', (string) ($post['label'] ?? '')));
    $sort_raw = trim((string) ($post['sort_order'] ?? ''));

    if ($d['label'] === '') {
        $errors[] = 'Reason is required.';
    } elseif (mb_strlen($d['label']) > 200) {
        $errors[] = 'Reason can be at most 200 characters.';
    } else {
        $dup = $pdo->prepare('SELECT 1 FROM rejection_reasons WHERE label = ? AND archive IS NULL AND id <> ?');
        $dup->execute([$d['label'], $exceptId]);
        if ($dup->fetchColumn() !== false) {
            $errors[] = 'That reason is already in the list.';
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
function next_reason_order(): int
{
    global $pdo;
    return (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM rejection_reasons WHERE archive IS NULL')->fetchColumn() + 10;
}

function handle_add(): void
{
    global $pdo;

    [$errors, $d] = validate_reason_input($_POST);
    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/rejection-reasons/form.php');
    }

    try {
        $pdo->prepare('INSERT INTO rejection_reasons (label, sort_order, date_added) VALUES (?, ?, NOW())')
            ->execute([$d['label'], $d['sort_order'] ?? next_reason_order()]);
        $new_id = (int) $pdo->lastInsertId();
        log_activity((int) $_SESSION['user_id'], "Added rejection reason #$new_id");
        redirect(BASE_URL . '/modules/admin/rejection-reasons/index.php', 'Reason added.', 'success');
    } catch (PDOException $e) {
        error_log('Add rejection reason failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/rejection-reasons/form.php');
    }
}

function handle_edit(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing reason id.');
    }
    $stmt = $pdo->prepare('SELECT id FROM rejection_reasons WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        http_response_code(404);
        die('Reason not found or already archived.');
    }

    [$errors, $d] = validate_reason_input($_POST, $id);
    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/rejection-reasons/form.php?id=' . $id);
    }

    try {
        $pdo->prepare('UPDATE rejection_reasons SET label = ?, sort_order = ?, date_modified = NOW() WHERE id = ?')
            ->execute([$d['label'], $d['sort_order'] ?? next_reason_order(), $id]);
        log_activity((int) $_SESSION['user_id'], "Edited rejection reason #$id");
        redirect(BASE_URL . '/modules/admin/rejection-reasons/index.php', 'Reason updated.', 'success');
    } catch (PDOException $e) {
        error_log('Edit rejection reason failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/rejection-reasons/form.php?id=' . $id);
    }
}

function handle_archive(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing reason id.');
    }
    $stmt = $pdo->prepare('UPDATE rejection_reasons SET archive = NOW() WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        die('Reason not found or already archived.');
    }
    log_activity((int) $_SESSION['user_id'], "Archived rejection reason #$id");
    redirect(BASE_URL . '/modules/admin/rejection-reasons/index.php', 'Reason archived.', 'success');
}
