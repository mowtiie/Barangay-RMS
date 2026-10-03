<?php
/**
 * =====================================================================
 * DATA RETENTION PERIODS CONTROLLER  modules/admin/data-retention/controller.php
 * =====================================================================
 * POST actions (all CSRF-checked, all require data_retention.edit):
 *   save     validate the posted periods against each rule's min/max
 *              (retention_rule_catalog()). If any period is SHORTENED,
 *              nothing is saved yet: the change is parked in the session
 *              and index.php?confirm=1 shows a preview of how many
 *              existing records the next daily run would erase because
 *              of it. Lengthening only (or no change) saves straight away.
 *   confirm  save the parked change (re-validated), one Audit Trail row
 *              per changed period.
 *   cancel   drop the parked change.
 *
 * Shortening applies to EXISTING records too (decided 2026-10): the job
 * always compares a record's age against the current period, so there's
 * no per-record "rule version" to track. That's exactly why the preview
 * + confirm step exists. Lengthening can't bring back anything already
 * deleted  the page says so.
 *
 * Values live in barangay_settings as retention_days_<rule> (same table
 * as 2.8.5 Barangay Settings, no schema change).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
// includes/data-retention.php is already loaded by init.php (via role-guard.php).

require_permission('data_retention.edit');

const DATA_RETENTION_PAGE = BASE_URL . '/modules/admin/data-retention/index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . DATA_RETENTION_PAGE);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$staff_id = (int) $_SESSION['user_id'];
$catalog = retention_rule_catalog();

switch ($_GET['action'] ?? '') {
    case 'save':
        handle_save($catalog);
        break;
    case 'confirm':
        handle_confirm($catalog, $staff_id);
        break;
    case 'cancel':
        unset($_SESSION['retention_pending']);
        redirect(DATA_RETENTION_PAGE, 'Change cancelled — nothing was saved.', 'warning');
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/**
 * Validates posted periods. Returns [errors, new values for every rule].
 *
 * @return array{0: string[], 1: array<string,int>}
 */
function retention_validate(array $catalog, array $posted): array
{
    $errors = [];
    $values = [];
    foreach ($catalog as $key => $meta) {
        $raw = trim((string) ($posted[$key] ?? ''));
        if ($raw === '' || !ctype_digit($raw)) {
            $errors[] = $meta['label'] . ' must be a whole number of days.';
            continue;
        }
        $n = (int) $raw;
        if ($n < $meta['min_days'] || $n > $meta['max_days']) {
            $errors[] = "{$meta['label']} must be between {$meta['min_days']} and {$meta['max_days']} days.";
            continue;
        }
        $values[$key] = $n;
    }
    return [$errors, $values];
}

/** Rules whose posted value differs from the current one: key => [old, new]. */
function retention_changes(array $values): array
{
    $changes = [];
    foreach ($values as $key => $new) {
        $old = retention_days($key);
        if ($old !== $new) {
            $changes[$key] = [$old, $new];
        }
    }
    return $changes;
}

function handle_save(array $catalog): void
{
    [$errors, $values] = retention_validate($catalog, $_POST['days'] ?? []);
    if ($errors) {
        redirect(DATA_RETENTION_PAGE, implode(' ', $errors), 'error');
    }

    $changes = retention_changes($values);
    if (!$changes) {
        redirect(DATA_RETENTION_PAGE, 'No changes to save.', 'warning');
    }

    $shortened = array_filter($changes, fn (array $c): bool => $c[1] < $c[0]);
    if (!$shortened) {
        retention_save($catalog, $changes, (int) $_SESSION['user_id']);
    }

    // At least one period shortened: park it and show the preview.
    $_SESSION['retention_pending'] = ['values' => $values, 'at' => time()];
    header('Location: ' . DATA_RETENTION_PAGE . '?confirm=1');
    exit;
}

function handle_confirm(array $catalog, int $staff_id): void
{
    $pending = $_SESSION['retention_pending'] ?? null;
    unset($_SESSION['retention_pending']);

    // A stale preview (left open, or the periods changed since) is
    // re-shown fresh instead of saved blind.
    if (!$pending || (time() - (int) $pending['at']) > 900) {
        redirect(DATA_RETENTION_PAGE, 'That preview expired — please review the change again.', 'error');
    }

    [$errors, $values] = retention_validate($catalog, $pending['values']);
    if ($errors) {
        redirect(DATA_RETENTION_PAGE, implode(' ', $errors), 'error');
    }

    $changes = retention_changes($values);
    if (!$changes) {
        redirect(DATA_RETENTION_PAGE, 'No changes to save.', 'warning');
    }
    retention_save($catalog, $changes, $staff_id);
}

/** Upserts the changed periods + one Audit Trail row each, in one transaction. Redirects. */
function retention_save(array $catalog, array $changes, int $staff_id): void
{
    global $pdo;
    try {
        $pdo->beginTransaction();
        $upsert = $pdo->prepare(
            'INSERT INTO barangay_settings (setting_key, setting_value, date_modified, modified_by)
             VALUES (?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), date_modified = NOW(), modified_by = VALUES(modified_by)'
        );
        foreach ($changes as $key => [$old, $new]) {
            $upsert->execute([retention_setting_key($key), (string) $new, $staff_id]);
            if (!log_activity($staff_id, "Data retention period changed: {$catalog[$key]['label']}: {$old} -> {$new} days", $pdo)) {
                throw new RuntimeException('audit log write failed');
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('data-retention save failed: ' . $e->getMessage());
        redirect(DATA_RETENTION_PAGE, 'Something went wrong — no changes were saved.', 'error');
    }

    $n = count($changes);
    redirect(DATA_RETENTION_PAGE, "Saved — {$n} retention period" . ($n === 1 ? '' : 's') . ' updated. The published Privacy Policy and Terms now show the new period' . ($n === 1 ? '' : 's') . '.', 'success');
}
