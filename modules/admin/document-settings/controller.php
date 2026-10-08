<?php
/**
 * =====================================================================
 * FEES CONTROLLER  modules/admin/document-settings/controller.php
 * =====================================================================
 * One POST action: ?action=save  updates document_type.fee_amount AND
 * (2026-10) document_type.validity_months for each canonical document,
 * AND (Phase 13) the court_reservation_fee barangay_settings row, AND
 * (2026-10, moved from Barangay Settings) docreq_online_copies, all in
 * one transaction. Any invalid value rejects the whole save with a
 * message (it used to be skipped silently). Chairman/Secretary only (document_settings.edit).
 * Every change is written to the Audit Trail via log_activity(), same
 * convention as the Role Permissions controller; the court fee change is
 * logged with the same phrasing modules/admin/barangay-settings/
 * controller.php uses for its own settings, since it genuinely is a
 * barangay_settings change.
 *
 * validity_months here is the CURRENT policy, applied only to documents
 * released from now on  an already-released document's validity is
 * frozen onto its own row at release time (validity_months_at_release,
 * set by handle_advance() in the Document Request controller) and is
 * never affected by a later save here. See includes/document-validity.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php'; // barangay_setting()
require_once __DIR__ . '/../../../includes/document-validity.php'; // DOCREQ_VALIDITY_MIN/MAX_MONTHS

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
    if (!is_numeric($posted[$id]) || (float) $posted[$id] < 0 || (float) $posted[$id] > DOCUMENT_FEE_MAX) {
        $errors[] = $row['doctype_name'] . ': the fee must be between ₱0 and ₱' . number_format(DOCUMENT_FEE_MAX) . '.';
        continue;
    }
    $new_fee = round((float) $posted[$id], 2);
    $old_fee = (float) $row['fee_amount'];
    if (abs($new_fee - $old_fee) < 0.005) {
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
// document (moved here from Barangay Settings, 2026-10)  barangay_settings
// rows, not document_type rows, but saved through this same
// form/transaction. Both are in the catalog's 'Fees' group.
$catalog = barangay_settings_catalog();
$setting_changes = [];

$court_fee_posted = $_POST['court_fee'] ?? null;
if ($court_fee_posted !== null) {
    if (!is_numeric($court_fee_posted) || (float) $court_fee_posted < 0 || (float) $court_fee_posted > DOCUMENT_FEE_MAX) {
        $errors[] = 'Court Reservation: the fee must be between ₱0 and ₱' . number_format(DOCUMENT_FEE_MAX) . '.';
    } else {
        $new_court_fee = round((float) $court_fee_posted, 2);
        $old_court_fee = (float) barangay_setting('court_reservation_fee');
        if (abs($new_court_fee - $old_court_fee) >= 0.005) {
            $setting_changes['court_reservation_fee'] = [
                'value' => number_format($new_court_fee, 2, '.', ''),
                'log'   => sprintf('Court Reservation Fee: "₱%.2f" -> "₱%.2f"', $old_court_fee, $new_court_fee),
            ];
        }
    }
}

$copies_posted = $_POST['docreq_online_copies'] ?? null;
if ($copies_posted !== null) {
    $meta = $catalog['docreq_online_copies'];
    if (!ctype_digit((string) $copies_posted) || (int) $copies_posted < $meta['min'] || (int) $copies_posted > $meta['max']) {
        $errors[] = $meta['label'] . ' must be from ' . $meta['min'] . ' to ' . $meta['max'] . '.';
    } else {
        $old_copies = (int) barangay_setting('docreq_online_copies');
        if ((int) $copies_posted !== $old_copies) {
            $setting_changes['docreq_online_copies'] = [
                'value' => (string) (int) $copies_posted,
                'log'   => $meta['label'] . ': "' . $old_copies . '" -> "' . (int) $copies_posted . '" (applies to documents issued from now on only)',
            ];
        }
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
        $stmt->execute([$change['new'], $id]);
        log_activity(
            $staff_id,
            sprintf(
                'Document fee changed: %s  ₱%.2f -> ₱%.2f',
                $change['name'],
                $change['old'],
                $change['new']
            )
        );
    }

    $stmt = $pdo->prepare('UPDATE document_type SET validity_months = ? WHERE id = ?');
    foreach ($validity_updates as $id => $change) {
        $stmt->execute([$change['new'], $id]);
        log_activity(
            $staff_id,
            sprintf(
                'Document validity changed: %s — %d -> %d month(s) (applies to documents released from now on only)',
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
    redirect($page, 'Something went wrong  no changes were saved.', 'error');
}

$n = count($updates) + count($validity_updates) + count($setting_changes);
redirect(
    $page,
    "Saved  {$n} setting" . ($n === 1 ? '' : 's') . ' updated.',
    'success'
);
