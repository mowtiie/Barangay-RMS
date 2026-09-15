<?php
/**
 * =====================================================================
 * FEES CONTROLLER — modules/admin/document-settings/controller.php
 * =====================================================================
 * One POST action: ?action=save — updates document_type.fee_amount for
 * each canonical document AND (Phase 13) the court_reservation_fee
 * barangay_settings row, in one transaction. Chairman/Secretary only
 * (document_settings.edit). Every changed fee is written to the Audit
 * Trail via log_activity(), same convention as the Role Permissions
 * controller; the court fee change is logged with the same phrasing
 * modules/admin/barangay-settings/controller.php uses for its own
 * settings, since it genuinely is a barangay_settings change.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php'; // barangay_setting()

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

// Court reservation fee (Phase 13) — a barangay_settings row, not a
// document_type row, but saved through this same form/transaction. See
// includes/barangay-settings.php's 'Fees' catalog group.
$court_fee_change = null;
$court_fee_posted = $_POST['court_fee'] ?? null;
if ($court_fee_posted !== null && is_numeric($court_fee_posted)) {
    $new_court_fee = round((float) $court_fee_posted, 2);
    $old_court_fee = (float) barangay_setting('court_reservation_fee');
    if ($new_court_fee >= 0 && abs($new_court_fee - $old_court_fee) >= 0.005) {
        $court_fee_change = ['old' => $old_court_fee, 'new' => $new_court_fee];
    }
}

if (empty($updates) && $court_fee_change === null) {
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

    if ($court_fee_change !== null) {
        $upsert = $pdo->prepare(
            'INSERT INTO barangay_settings (setting_key, setting_value, date_modified, modified_by)
             VALUES (?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), date_modified = NOW(), modified_by = VALUES(modified_by)'
        );
        $upsert->execute(['court_reservation_fee', number_format($court_fee_change['new'], 2, '.', ''), $staff_id]);
        log_activity(
            $staff_id,
            sprintf(
                'Barangay setting changed: Court Reservation Fee: "₱%.2f" -> "₱%.2f"',
                $court_fee_change['old'],
                $court_fee_change['new']
            )
        );
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('document-settings (Fees) save failed: ' . $e->getMessage());
    redirect(BASE_URL . '/modules/admin/document-settings/index.php', 'Something went wrong — no changes were saved.', 'error');
}

$n = count($updates) + ($court_fee_change !== null ? 1 : 0);
redirect(
    BASE_URL . '/modules/admin/document-settings/index.php',
    "Saved — {$n} fee" . ($n === 1 ? '' : 's') . ' updated.',
    'success'
);
