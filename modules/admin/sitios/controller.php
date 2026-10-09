<?php
/**
 * All writes for the sitio list, by ?action=: add, rename, archive (hide) and restore. Every action needs
 * barangay_settings.edit. Renaming moves every household, resident and official to the new name in one
 * transaction; a sitio that active households or residents still use cannot be hidden.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_login();

$index = BASE_URL . '/modules/admin/sitios/index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $index);
    exit;
}
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

require_permission('barangay_settings.edit');

function sitio_find(int $id): ?array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM sitios WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

switch ($_GET['action'] ?? '') {
    case 'add':
        handle_sitio_add();
        break;
    case 'rename':
        handle_sitio_rename();
        break;
    case 'archive':
        handle_sitio_archive();
        break;
    case 'restore':
        handle_sitio_restore();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function handle_sitio_add(): void
{
    global $pdo, $index;
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($problem = sitio_name_error($name)) {
        flash_form_errors([$problem], ['name' => $name]);
        redirect($index);
    }
    try {
        $pdo->prepare('INSERT INTO sitios (name) VALUES (?)')->execute([$name]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            flash_form_errors(['That sitio is already in the list (it may be hidden: use Show again).'], ['name' => $name]);
            redirect($index);
        }
        error_log('Add sitio failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], ['name' => $name]);
        redirect($index);
    }
    $id = (int) $pdo->lastInsertId();
    log_activity((int) $_SESSION['user_id'], "Added sitio #$id");
    redirect($index, 'Sitio added.', 'success');
}

function handle_sitio_rename(): void
{
    global $pdo, $index;
    $row = sitio_find((int) ($_GET['id'] ?? 0));
    if (!$row || $row['archive'] !== null) {
        redirect($index, 'That sitio could not be found.', 'error');
    }
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($problem = sitio_name_error($name)) {
        flash_form_errors([$problem]);
        redirect($index);
    }
    if ($name === $row['name']) {
        redirect($index, 'The name is unchanged.', 'info');
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE sitios SET name = ?, date_modified = NOW() WHERE id = ?')->execute([$name, $row['id']]);
        $moved = 0;
        foreach (['households', 'resident_records', 'officials_staffs'] as $table) {
            $stmt = $pdo->prepare("UPDATE `$table` SET sitio = ? WHERE sitio = ?");
            $stmt->execute([$name, $row['name']]);
            $moved += $stmt->rowCount();
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getCode() === '23000') {
            flash_form_errors(['Another sitio already has that name.']);
            redirect($index);
        }
        error_log('Rename sitio failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.']);
        redirect($index);
    }
    log_activity((int) $_SESSION['user_id'], 'Renamed sitio #' . (int) $row['id'] . " ($moved record(s) updated)");
    redirect($index, 'Sitio renamed.' . ($moved > 0 ? ' ' . $moved . ' record' . ($moved === 1 ? '' : 's') . ' updated.' : ''), 'success');
}

function handle_sitio_archive(): void
{
    global $pdo, $index;
    $row = sitio_find((int) ($_GET['id'] ?? 0));
    if (!$row || $row['archive'] !== null) {
        redirect($index, 'That sitio could not be found.', 'error');
    }
    $use = $pdo->prepare(
        "SELECT (SELECT COUNT(*) FROM households WHERE sitio = ? AND archive IS NULL)
              + (SELECT COUNT(*) FROM resident_records WHERE sitio = ? AND archive IS NULL AND residency_status = 'Active')"
    );
    $use->execute([$row['name'], $row['name']]);
    if ((int) $use->fetchColumn() > 0) {
        redirect($index, 'Households or residents still use this sitio. Move them to another sitio first.', 'error');
    }
    $pdo->prepare('UPDATE sitios SET archive = NOW(), date_modified = NOW() WHERE id = ?')->execute([$row['id']]);
    log_activity((int) $_SESSION['user_id'], 'Hid sitio #' . (int) $row['id']);
    redirect($index, 'Sitio hidden from the drop-downs.', 'success');
}

function handle_sitio_restore(): void
{
    global $pdo, $index;
    $row = sitio_find((int) ($_GET['id'] ?? 0));
    if (!$row || $row['archive'] === null) {
        redirect($index, 'That sitio could not be found.', 'error');
    }
    $pdo->prepare('UPDATE sitios SET archive = NULL, date_modified = NOW() WHERE id = ?')->execute([$row['id']]);
    log_activity((int) $_SESSION['user_id'], 'Restored sitio #' . (int) $row['id']);
    redirect($index, 'Sitio is in the list again.', 'success');
}
