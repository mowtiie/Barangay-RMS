<?php
/**
 * One POST action, ?action=save, in one transaction: document_type.fee_amount and validity_months for
 * each canonical document, plus the barangay_settings rows court_reservation_fee. Any invalid value rejects the whole save. document_settings.edit
 * (Chairman/Secretary). Every change goes to the Audit Trail; the court fee uses the same phrasing as
 * the Barangay Settings controller since it is a barangay_settings change.
 * validity_months is the CURRENT policy and applies only to documents released from now on: a released
 * document's validity is frozen on its own row at release (validity_months_at_release) and never
 * changes (includes/document-validity.php).
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php'; // barangay_setting()
require_once __DIR__ . '/../../../includes/court-reservations.php'; // court_reservation_fee_centavos()
require_once __DIR__ . '/../../../includes/document-validity.php'; // DOCREQ_VALIDITY_MIN/MAX_MONTHS
require_once __DIR__ . '/../../../includes/document-walkin.php'; // docreq_walkin_copy_fee_centavos()

require_permission('document_settings.fees');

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

$page = BASE_URL . '/modules/admin/document-settings/index.php';
$posted = $_POST['fee'] ?? [];
// Validity comes from a preset dropdown (docreq_validity_presets()), or
// "custom" plus a month count (2026-10 UX pass).
$posted_preset = $_POST['validity_preset'] ?? [];
$posted_custom = $_POST['validity_custom'] ?? [];
$staff_id = (int) $_SESSION['user_id'];
$errors = [];

$current = [];
foreach ($pdo->query('SELECT id, doctype_name, fee_amount, validity_months FROM document_type') as $row) {
    $current[(int) $row['id']] = $row;
}

// Upper limit so a typo (an extra zero, a pasted number) can't become the published fee.
const DOCUMENT_FEE_MAX = 10000;

$updates = [];
foreach ($current as $id => $row) {
    if (!isset($posted[$id])) {
        continue;
    }
    $new_fee = money_parse((string) $posted[$id]);
    if ($new_fee === null || $new_fee > DOCUMENT_FEE_MAX * 100) {
        $errors[] = $row['doctype_name'] . ': the fee must be between ₱0 and ₱' . number_format(DOCUMENT_FEE_MAX) . ' with at most two decimals.';
        continue;
    }
    $old_fee = money_to_centavos($row['fee_amount']);
    if ($new_fee === $old_fee) {
        continue;
    }
    $updates[$id] = ['name' => $row['doctype_name'], 'old' => $old_fee, 'new' => $new_fee];
}

$validity_updates = [];
foreach ($current as $id => $row) {
    if (!isset($posted_preset[$id])) {
        continue;
    }
    $raw = (string) $posted_preset[$id] === 'custom' ? trim((string) ($posted_custom[$id] ?? '')) : (string) $posted_preset[$id];
    if (!ctype_digit($raw) || (int) $raw < DOCREQ_VALIDITY_MIN_MONTHS || (int) $raw > DOCREQ_VALIDITY_MAX_MONTHS) {
        $errors[] = $row['doctype_name'] . ': validity must be a whole number of months, up to ' . DOCREQ_VALIDITY_MAX_MONTHS . '.';
        continue;
    }
    $new_months = (int) $raw;
    $old_months = (int) $row['validity_months'];
    if ($new_months === $old_months) {
        continue;
    }
    $validity_updates[$id] = ['name' => $row['doctype_name'], 'old' => $old_months, 'new' => $new_months];
}

// Court reservation fee (Phase 13) and printable copies per online
// document (moved here from Barangay Settings, 2026-10), barangay_settings
// rows, not document_type rows, but saved through this same
// form/transaction. Both are in the catalog's 'Fees' group.
$catalog = barangay_settings_catalog();
$setting_changes = [];

$court_fee_posted = $_POST['court_fee'] ?? null;
if ($court_fee_posted !== null) {
    $new_court_fee = money_parse((string) $court_fee_posted);
    if ($new_court_fee === null || $new_court_fee > DOCUMENT_FEE_MAX * 100) {
        $errors[] = 'Court Reservation: the fee must be between ₱0 and ₱' . number_format(DOCUMENT_FEE_MAX) . ' with at most two decimals.';
    } else {
        $old_court_fee = court_reservation_fee_centavos();
        if ($new_court_fee !== $old_court_fee) {
            $setting_changes['court_reservation_fee'] = [
                'value' => money_string($new_court_fee),
                'log'   => sprintf('Court Reservation Fee: from "%s" to "%s"', peso($old_court_fee / 100), peso($new_court_fee / 100)),
            ];
        }
    }
}

$blotter_fee_posted = $_POST['blotter_fee'] ?? null;
if ($blotter_fee_posted !== null) {
    $new_blotter_fee = money_parse((string) $blotter_fee_posted);
    if ($new_blotter_fee === null || $new_blotter_fee > DOCUMENT_FEE_MAX * 100) {
        $errors[] = 'Blotter: the fee must be between ₱0 and ₱' . number_format(DOCUMENT_FEE_MAX) . ' with at most two decimals.';
    } elseif ($new_blotter_fee !== blotter_fee_centavos()) {
        $setting_changes['blotter_fee'] = [
            'value' => money_string($new_blotter_fee),
            'log'   => sprintf('Blotter Fee: from "%s" to "%s"', peso(blotter_fee_centavos() / 100), peso($new_blotter_fee / 100)),
        ];
    }
}

$walkin_fee_posted = $_POST['walkin_copy_fee'] ?? null;
if ($walkin_fee_posted !== null) {
    $new_walkin_fee = money_parse((string) $walkin_fee_posted);
    if ($new_walkin_fee === null || $new_walkin_fee > DOCUMENT_FEE_MAX * 100) {
        $errors[] = 'Walk-in: the fee per copy must be between ₱0 and ₱' . number_format(DOCUMENT_FEE_MAX) . ' with at most two decimals.';
    } elseif ($new_walkin_fee !== docreq_walkin_copy_fee_centavos()) {
        $setting_changes['walkin_copy_fee'] = [
            'value' => money_string($new_walkin_fee),
            'log'   => sprintf('Walk-in Fee per Copy: from "%s" to "%s"', peso(docreq_walkin_copy_fee_centavos() / 100), peso($new_walkin_fee / 100)),
        ];
    }
}

if ($errors) {
    redirect($page, 'Nothing was saved. ' . implode(' ', $errors), 'error');
}

if (empty($updates) && empty($validity_updates) && empty($setting_changes)) {
    redirect($page, 'No changes to save.', 'info');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('UPDATE document_type SET fee_amount = ? WHERE id = ?');
    foreach ($updates as $id => $change) {
        $stmt->execute([money_string($change['new']), $id]);
        log_activity(
            $staff_id,
            sprintf(
                'Document fee changed: %s  %s -> %s',
                $change['name'],
                peso($change['old'] / 100),
                peso($change['new'] / 100)
            )
        );
    }

    $stmt = $pdo->prepare('UPDATE document_type SET validity_months = ? WHERE id = ?');
    foreach ($validity_updates as $id => $change) {
        $stmt->execute([$change['new'], $id]);
        log_activity(
            $staff_id,
            sprintf(
                'Document validity changed: %s, %d -> %d month(s) (applies to documents released from now on only)',
                $change['name'],
                $change['old'],
                $change['new']
            )
        );
    }

    $upsert = $pdo->prepare(
        'INSERT INTO barangay_settings (setting_key, setting_value, date_modified, modified_by)
         VALUES (?, ?, NOW(), ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), date_modified = NOW(), modified_by = VALUES(modified_by)'
    );
    foreach ($setting_changes as $key => $change) {
        $upsert->execute([$key, $change['value'], $staff_id]);
        log_activity($staff_id, 'Barangay setting changed: ' . $change['log']);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('document-settings (Fees) save failed: ' . $e->getMessage());
    redirect($page, 'Something went wrong. No changes were saved.', 'error');
}

$n = count($updates) + count($validity_updates) + count($setting_changes);
redirect(
    $page,
    "Saved  {$n} setting" . ($n === 1 ? '' : 's') . ' updated.',
    'success'
);
