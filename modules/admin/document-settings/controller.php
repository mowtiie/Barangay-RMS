<?php
/**
 * =====================================================================
 * DOCUMENT FEE SETTINGS CONTROLLER — modules/admin/document-settings/controller.php
 * =====================================================================
 * One POST action: ?action=save — update document_type.fee_amount for
 * each canonical document. Chairman/Secretary only (document_settings.edit).
 * Every changed fee is written to the Audit Trail via log_activity(),
 * same convention as the Role Permissions controller.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('document_settings.edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/document-settings/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

if ($action !== 'save') {
    http_response_code(400);
    die('Unknown action.');
}

$posted = $_POST['fee'] ?? [];
$staff_id = (int) $_SESSION['user_id'];

$current = [];
foreach ($pdo->query('SELECT id, doctype_name, fee_amount FROM document_type') as $row) {
    $current[(int) $row['id']] = $row;
}

$updates = [];
foreach ($current as $id => $row) {
    if (!isset($posted[$id]) || !is_numeric($posted[$id])) {
        continue;
    }
    $new_fee = round((float) $posted[$id], 2);
    if ($new_fee < 0) {
        continue;
    }
    $old_fee = (float) $row['fee_amount'];
    if (abs($new_fee - $old_fee) < 0.005) {
        continue;
    }
    $updates[$id] = ['name' => $row['doctype_name'], 'old' => $old_fee, 'new' => $new_fee];
}

if (empty($updates)) {
    redirect(BASE_URL . '/modules/admin/document-settings/index.php', 'No changes to save.', 'info');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('UPDATE document_type SET fee_amount = ? WHERE id = ?');
    foreach ($updates as $id => $change) {
        $stmt->execute([$change['new'], $id]);
        log_activity(
            $staff_id,
            sprintf(
                'Document fee changed: %s — ₱%.2f -> ₱%.2f',
                $change['name'],
                $change['old'],
                $change['new']
            )
        );
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('document-settings save failed: ' . $e->getMessage());
    redirect(BASE_URL . '/modules/admin/document-settings/index.php', 'Something went wrong — no changes were saved.', 'error');
}

$n = count($updates);
redirect(
    BASE_URL . '/modules/admin/document-settings/index.php',
    "Saved — {$n} fee" . ($n === 1 ? '' : 's') . ' updated.',
    'success'
);
