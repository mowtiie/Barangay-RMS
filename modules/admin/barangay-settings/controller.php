<?php
/**
 * =====================================================================
 * BARANGAY SETTINGS CONTROLLER  modules/admin/barangay-settings/controller.php
 * =====================================================================
 * One POST action: ?action=save. Validates each posted value against
 * its catalog type (barangay_settings_catalog()), upserts changed keys,
 * and writes one Audit Trail row per change  same convention as the
 * Role Permissions and Document Fee Settings controllers.
 *
 * Two permissions (2026-10 revamp), each checked for its own part:
 *   - barangay_settings.edit       contact info, court rules, letterhead seals
 *   - barangay_settings.signature  the Punong Barangay name + signature
 *     (versioned, includes/document-signatory.php: a change makes a new
 *     current signatory; issued documents keep theirs)
 * A part the user can't change is ignored even if posted.
 *
 * Any invalid value saves nothing: the typed values are flashed back
 * (flash_form_errors(), errors keyed by field) so the page can re-show
 * them with the field marked. Uploaded files are validated BEFORE the
 * transaction and only then written; a file stored for a save that then
 * fails is left orphaned on disk (harmless: random name, deny-all folder).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php';
require_once __DIR__ . '/../../../includes/document-signatory.php';

require_any_permission(['barangay_settings.edit', 'barangay_settings.signature']);
$can_edit = has_permission('barangay_settings.edit');
$can_sign = has_permission('barangay_settings.signature');

$page = BASE_URL . '/modules/admin/barangay-settings/index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $page);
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
// 'Fees' group (court reservation fee, printable copies) is saved by the
// Fees & Validity page's own controller, not this one, so it must never
// end up in this loop's "every catalog key is required" validation below.
const BARANGAY_SETTINGS_PAGE_GROUPS = ['Contact Info', 'Letterhead', 'Court Reservation', 'CBMR'];
$catalog = $can_edit ? array_filter(
    barangay_settings_catalog(),
    fn (array $meta): bool => in_array($meta['group'], BARANGAY_SETTINGS_PAGE_GROUPS, true)
) : [];
$posted = $_POST['setting'] ?? [];
$posted_custom = $_POST['setting_custom'] ?? [];
$staff_id = (int) $_SESSION['user_id'];

$errors = [];
$new_values = [];
foreach ($catalog as $key => $meta) {
    if ($meta['type'] === 'image') {
        continue; // uploaded below
    }
    $value = trim((string) ($posted[$key] ?? ''));
    if (isset($meta['presets']) && $value === 'custom') {
        $value = trim((string) ($posted_custom[$key] ?? ''));
    }
    if ($value === '') {
        // 'required' => false lets an optional setting stay blank.
        if (!($meta['required'] ?? true)) {
            $new_values[$key] = '';
            continue;
        }
        $errors[$key] = $meta['label'] . ' is required.';
        continue;
    }
    if ($meta['type'] === 'email' && !is_valid_email($value)) {
        $errors[$key] = 'Enter a valid email address.';
        continue;
    }
    if ($meta['type'] === 'time' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
        $errors[$key] = 'Enter a valid time.';
        continue;
    }
    if ($meta['type'] === 'number' && isset($meta['min'], $meta['max'])
        && (!ctype_digit($value) || (int) $value < $meta['min'] || (int) $value > $meta['max'])) {
        $errors[$key] = 'Must be a whole number from ' . $meta['min'] . ' to ' . $meta['max'] . (isset($meta['unit']) ? ' ' . $meta['unit'] : '') . '.';
        continue;
    }
    if (mb_strlen($value) > 200) {
        $errors[$key] = 'Must be at most 200 characters.';
        continue;
    }
    $new_values[$key] = $value;
}

if (isset($new_values['court_hour_open'], $new_values['court_hour_close'])
    && $new_values['court_hour_open'] >= $new_values['court_hour_close']) {
    $errors['court_hour_close'] = 'Closing time must be later than the opening time.';
}

// Letterhead seals: a new file replaces, "Remove" clears. Old files stay.
$image_changes = [];
foreach ($catalog as $key => $meta) {
    if ($meta['type'] !== 'image') {
        continue;
    }
    $file_error = $_FILES['image']['error'][$key] ?? UPLOAD_ERR_NO_FILE;
    if ($file_error !== UPLOAD_ERR_NO_FILE) {
        $upload = handle_document_image_upload([
            'name'     => $_FILES['image']['name'][$key],
            'type'     => $_FILES['image']['type'][$key],
            'tmp_name' => $_FILES['image']['tmp_name'][$key],
            'error'    => $file_error,
            'size'     => $_FILES['image']['size'][$key],
        ]);
        if (!$upload['ok']) {
            $errors[$key] = $upload['error'];
        } else {
            $image_changes[$key] = ['value' => $upload['path'], 'log' => $meta['label'] . ' replaced'];
        }
    } elseif (!empty($_POST['remove_image'][$key]) && barangay_setting($key) !== '') {
        $image_changes[$key] = ['value' => '', 'log' => $meta['label'] . ' removed'];
    }
}

// Signatory: a change to the name or the signature makes a new current row.
$signatory_change = null;
if ($can_sign && isset($_POST['signatory_name'])) {
    $current = current_signatory($pdo);
    $name = trim(preg_replace('/\s+/', ' ', (string) $_POST['signatory_name']));
    $path = $current['signature_path'];
    $what = [];

    if (mb_strlen($name) > 150) {
        $errors['signatory_name'] = 'Must be at most 150 characters.';
    } elseif ($name !== $current['signatory_name']) {
        $what[] = 'name changed'; // no names in the log (audit-log convention: action + record #id)
    }

    if (isset($_FILES['signature']) && $_FILES['signature']['error'] !== UPLOAD_ERR_NO_FILE) {
        $upload = handle_document_image_upload($_FILES['signature']);
        if (!$upload['ok']) {
            $errors['signature'] = $upload['error'];
        } else {
            $path = $upload['path'];
            $what[] = 'signature image ' . ($current['signature_path'] ? 'replaced' : 'added');
        }
    } elseif (!empty($_POST['remove_signature']) && $current['signature_path']) {
        $path = null;
        $what[] = 'signature image removed';
    }

    if ($what) {
        $signatory_change = ['name' => $name, 'path' => $path, 'log' => implode(', ', $what)];
    }
}

if ($errors) {
    flash_form_errors($errors, [
        'setting'        => $posted,
        'setting_custom' => $posted_custom,
        'signatory_name' => $_POST['signatory_name'] ?? null,
    ]);
    redirect($page);
}

$current_values = [];
foreach ($pdo->query('SELECT setting_key, setting_value FROM barangay_settings') as $row) {
    $current_values[$row['setting_key']] = $row['setting_value'];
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
        $old = $current_values[$key] ?? $catalog[$key]['default'];
        if ($old === $value) {
            continue;
        }
        $upsert->execute([$key, $value, $staff_id]);
        $changes[] = $catalog[$key]['label'] . ': "' . $old . '" -> "' . $value . '"';
    }
    foreach ($image_changes as $key => $change) {
        $upsert->execute([$key, $change['value'], $staff_id]);
        $changes[] = $change['log'];
    }

    foreach ($changes as $c) {
        log_activity($staff_id, 'Barangay setting changed: ' . $c);
    }

    if ($signatory_change !== null) {
        $new_id = set_current_signatory($pdo, $signatory_change['name'], $signatory_change['path'], $staff_id);
        log_activity($staff_id, "Document signatory changed (#{$new_id}): {$signatory_change['log']} (applies to documents issued from now on only)");
        $changes[] = 'signatory';
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('barangay-settings save failed: ' . $e->getMessage());
    redirect($page, 'Something went wrong  no changes were saved.', 'error');
}

$n = count($changes);
redirect(
    $page,
    $n === 0 ? 'No changes to save.' : "Saved  {$n} setting" . ($n === 1 ? '' : 's') . ' updated.',
    $n === 0 ? 'info' : 'success'
);
