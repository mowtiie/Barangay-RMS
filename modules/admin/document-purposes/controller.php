<?php
/**
 * =====================================================================
 * DOCUMENT PURPOSES CONTROLLER  modules/admin/document-purposes/controller.php
 * =====================================================================
 * The ONLY file in this module that writes to the database. Same shape
 * as the Resident Records reference controller (modules/admin/residents/
 * controller.php  read its top comment for the why): POST-only,
 * CSRF-checked first, permission-checked per action, dispatched by
 * ?action=, every successful write logged with log_activity().
 *
 * Actions:
 *   add           new purpose for a document
 *   edit          rename / reorder (the document itself is fixed, see _form.php)
 *   archive       soft-delete one (archive = NOW())
 *   bulk_archive  the list toolbar's Archive button
 *
 * Archiving never touches requests: each keeps its purpose_id and its
 * docreq_purpose label snapshot (docs/plans/DOCREQ_REVISION_PLAN.md §8). An
 * archived purpose just stops being offered on new requests.
 *
 * Every action uses document_settings.edit (see index.php's header for
 * why this module has one permission, not four).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/document-purposes/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('document_settings.edit');
        handle_add();
        break;
    case 'edit':
        require_permission('document_settings.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('document_settings.edit');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('document_settings.edit');
        bulk_archive_records(
            'document_purpose',
            [],
            static fn (array $r) => 'Archived document purpose #' . $r['id'],
            'purpose',
            BASE_URL . '/modules/admin/document-purposes/index.php'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/**
 * Shared by add + edit. $docTypeId is the purpose's document: posted on
 * add, the existing row's on edit (it can't change). $exceptId skips the
 * row being edited in the duplicate check.
 *
 * @return array{0: string[], 1: array}  [errors, cleaned data]
 */
function validate_purpose_input(array $post, int $docTypeId, int $exceptId = 0): array
{
    global $pdo;
    $errors = [];
    $d = [];

    $d['label'] = trim(preg_replace('/\s+/', ' ', (string) ($post['label'] ?? '')));
    $sort_raw = trim((string) ($post['sort_order'] ?? ''));

    if ($d['label'] === '') {
        $errors[] = 'Purpose is required.';
    } elseif (mb_strlen($d['label']) > 100) {
        $errors[] = 'Purpose can be at most 100 characters.';
    } elseif (strcasecmp($d['label'], 'Other') === 0) {
        $errors[] = '"Other" is already offered for every document, so it can\'t be added as a purpose.';
    }

    $stmt = $pdo->prepare('SELECT 1 FROM document_type WHERE id = ?');
    $stmt->execute([$docTypeId]);
    if ($docTypeId <= 0 || $stmt->fetchColumn() === false) {
        $errors[] = 'Please choose a document.';
    } elseif ($d['label'] !== '') {
        // Same wording twice for one document would just confuse the dropdown.
        // (utf8mb4_general_ci compares case-insensitively.)
        $dup = $pdo->prepare(
            'SELECT 1 FROM document_purpose WHERE doc_type = ? AND label = ? AND archive IS NULL AND id <> ?'
        );
        $dup->execute([$docTypeId, $d['label'], $exceptId]);
        if ($dup->fetchColumn() !== false) {
            $errors[] = 'This document already has that purpose.';
        }
    }

    if ($sort_raw === '') {
        $d['sort_order'] = null; // filled in by the caller: end of the list
    } elseif (!ctype_digit($sort_raw) || (int) $sort_raw > 9999) {
        $errors[] = 'Order must be a whole number from 0 to 9999.';
    } else {
        $d['sort_order'] = (int) $sort_raw;
    }

    return [$errors, $d];
}

/** Next free position at the end of a document's list (steps of 10, like the seed). */
function next_sort_order(int $docTypeId): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM document_purpose WHERE doc_type = ? AND archive IS NULL');
    $stmt->execute([$docTypeId]);
    return (int) $stmt->fetchColumn() + 10;
}

function handle_add(): void
{
    global $pdo;

    $doc_type = (int) ($_POST['doc_type'] ?? 0);
    [$errors, $d] = validate_purpose_input($_POST, $doc_type);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/document-purposes/form.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO document_purpose (doc_type, label, sort_order, date_added) VALUES (?, ?, ?, NOW())'
        );
        $stmt->execute([$doc_type, $d['label'], $d['sort_order'] ?? next_sort_order($doc_type)]);
        $new_id = (int) $pdo->lastInsertId();

        log_activity((int) $_SESSION['user_id'], "Added document purpose #$new_id");

        redirect(BASE_URL . '/modules/admin/document-purposes/index.php?doc=' . $doc_type, 'Purpose added.', 'success');
    } catch (PDOException $e) {
        error_log('Add document purpose failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/document-purposes/form.php');
    }
}

function handle_edit(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing purpose id.');
    }

    $stmt = $pdo->prepare('SELECT doc_type FROM document_purpose WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        http_response_code(404);
        die('Purpose not found or already archived.');
    }
    $doc_type = (int) $existing['doc_type'];

    [$errors, $d] = validate_purpose_input($_POST, $doc_type, $id);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/document-purposes/form.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE document_purpose SET label = ?, sort_order = ?, date_modified = NOW() WHERE id = ?'
        );
        $stmt->execute([$d['label'], $d['sort_order'] ?? next_sort_order($doc_type), $id]);

        log_activity((int) $_SESSION['user_id'], "Edited document purpose #$id");

        redirect(BASE_URL . '/modules/admin/document-purposes/index.php?doc=' . $doc_type, 'Purpose updated.', 'success');
    } catch (PDOException $e) {
        error_log('Edit document purpose failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/document-purposes/form.php?id=' . $id);
    }
}

function handle_archive(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing purpose id.');
    }

    $stmt = $pdo->prepare('SELECT id FROM document_purpose WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        http_response_code(404);
        die('Purpose not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE document_purpose SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity((int) $_SESSION['user_id'], "Archived document purpose #$id");

    redirect(BASE_URL . '/modules/admin/document-purposes/index.php', 'Purpose archived.', 'success');
}
