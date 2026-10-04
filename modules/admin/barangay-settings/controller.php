<?php
/**
 * =====================================================================
 * BARANGAY SETTINGS CONTROLLER  modules/admin/barangay-settings/controller.php
 * =====================================================================
 * One POST action: ?action=save. Validates each posted value against
 * its catalog type (barangay_settings_catalog()), upserts changed keys,
 * and writes one Audit Trail row per change  same convention as the
 * Role Permissions and Document Fee Settings controllers.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php';

require_permission('barangay_settings.edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/barangay-settings/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

if (($_GET['action'] ?? '') !== 'save') {
    http_response_code(400);
    die('Unknown action.');
}

// Same group filter as index.php (kept in sync with its twin there)  the
// 'Fees' group (court reservation fee, Phase 13) is saved by the Fees
// page's own controller, not this one, so it must never end up in this
// loop's "every catalog key is required" validation below.
const BARANGAY_SETTINGS_PAGE_GROUPS = ['Contact Info', 'Document Signatory', 'Document Requests', 'Court Reservation'];
$catalog = array_filter(
    barangay_settings_catalog(),
    fn (array $meta): bool => in_array($meta['group'], BARANGAY_SETTINGS_PAGE_GROUPS, true)
);
$posted = $_POST['setting'] ?? [];
$staff_id = (int) $_SESSION['user_id'];

$errors = [];
$new_values = [];
foreach ($catalog as $key => $meta) {
    $value = trim((string) ($posted[$key] ?? ''));
    if ($value === '') {
        // 'required' => false lets an optional setting stay blank.
        if (!($meta['required'] ?? true)) {
            $new_values[$key] = '';
            continue;
        }
        $errors[] = $meta['label'] . ' is required.';
        continue;
    }
    if ($meta['type'] === 'email' && !is_valid_email($value)) {
        $errors[] = $meta['label'] . ' must be a valid email address.';
        continue;
    }
    if ($meta['type'] === 'time' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
        $errors[] = $meta['label'] . ' must be a valid time.';
        continue;
    }
    if ($meta['type'] === 'number' && isset($meta['min'], $meta['max'])
        && (!ctype_digit($value) || (int) $value < $meta['min'] || (int) $value > $meta['max'])) {
        $errors[] = $meta['label'] . ' must be a whole number from ' . $meta['min'] . ' to ' . $meta['max'] . '.';
        continue;
    }
    if (mb_strlen($value) > 200) {
        $errors[] = $meta['label'] . ' must be at most 200 characters.';
        continue;
    }
    $new_values[$key] = $value;
}

if (isset($new_values['court_hour_open'], $new_values['court_hour_close'])
    && $new_values['court_hour_open'] >= $new_values['court_hour_close']) {
    $errors[] = 'Court opening time must be earlier than the closing time.';
}

if (!empty($errors)) {
    redirect(BASE_URL . '/modules/admin/barangay-settings/index.php', implode(' ', $errors), 'error');
}

$current = [];
foreach ($pdo->query('SELECT setting_key, setting_value FROM barangay_settings') as $row) {
    $current[$row['setting_key']] = $row['setting_value'];
}

$changes = [];
try {
    $pdo->beginTransaction();

    $upsert = $pdo->prepare(
        'INSERT INTO barangay_settings (setting_key, setting_value, date_modified, modified_by)
         VALUES (?, ?, NOW(), ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), date_modified = NOW(), modified_by = VALUES(modified_by)'
    );

    foreach ($new_values as $key => $value) {
        $old = $current[$key] ?? $catalog[$key]['default'];
        if ($old === $value) {
            continue;
        }
        $upsert->execute([$key, $value, $staff_id]);
        $changes[] = $catalog[$key]['label'] . ': "' . $old . '" -> "' . $value . '"';
    }

    foreach ($changes as $c) {
        log_activity($staff_id, 'Barangay setting changed: ' . $c);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('barangay-settings save failed: ' . $e->getMessage());
    redirect(BASE_URL . '/modules/admin/barangay-settings/index.php', 'Something went wrong  no changes were saved.', 'error');
}

$n = count($changes);
redirect(
    BASE_URL . '/modules/admin/barangay-settings/index.php',
    $n === 0 ? 'No changes to save.' : "Saved  {$n} setting" . ($n === 1 ? '' : 's') . ' updated.',
    $n === 0 ? 'info' : 'success'
);
