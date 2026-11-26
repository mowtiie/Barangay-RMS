<?php
/**
 * Two POST actions: save (the checkbox matrix and the e-service flags) and reset
 * (permission_default_grants() and all flags on). System Administrator only, via require_role (never
 * require_permission): this screen governs the permission system and must not be part of it. Every
 * grant or revoke is written to user_logs.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/permissions/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

/** The roles the matrix can edit, the Administrator is never one of them. */
const EDITABLE_ROLES = [ROLE_CHAIRMAN, ROLE_SECRETARY, ROLE_BHW];

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'save':
        handle_save();
        break;
    case 'reset':
        handle_reset();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/** role name => user_access.id, for the editable roles. */
function editable_role_ids(PDO $pdo): array
{
    $out = [];
    $stmt = $pdo->query('SELECT id, access_name FROM user_access');
    foreach ($stmt as $r) {
        if (in_array($r['access_name'], EDITABLE_ROLES, true)) {
            $out[$r['access_name']] = (int) $r['id'];
        }
    }
    return $out;
}

/** Current grants keyed [access_id][permission_key] => 0|1. */
function current_grants(PDO $pdo): array
{
    $ids = editable_role_ids($pdo);
    $out = [];
    foreach (permission_grants_with_defaults($pdo) as $role => $keys) {
        foreach ($keys as $key => $granted) {
            if (isset($ids[$role])) {
                $out[$ids[$role]][$key] = (int) $granted;
            }
        }
    }
    return $out;
}

function handle_save(): void
{
    global $pdo;

    $role_ids   = editable_role_ids($pdo);          // name => id
    $all_keys   = permission_all_keys();            // catalog keys
    $posted     = $_POST['perm'] ?? [];             // [id][key] => "1"
    $posted_flags = $_POST['flag'] ?? [];           // [flag_key] => "1"

    $current = current_grants($pdo);
    $flag_catalog = feature_flag_catalog();
    $flags_now = [];
    foreach ($pdo->query('SELECT flag_key, enabled FROM feature_flags') as $row) {
        $flags_now[$row['flag_key']] = (int) $row['enabled'];
    }

    $staff_id = (int) $_SESSION['user_id'];
    $changes = [];   // human-readable, for the audit log

    $key_labels = [];
    foreach (permission_modules() as $mod => $meta) {
        foreach ($meta['actions'] as $action => $action_label) {
            $key_labels[$mod . '.' . $action] = $meta['label'] . ', ' . $action_label;
        }
    }

    try {
        $pdo->beginTransaction();

        $upsert = $pdo->prepare(
            'INSERT INTO role_permissions (user_access, permission_key, can_access, date_modified, modified_by)
             VALUES (?, ?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE can_access = VALUES(can_access), date_modified = NOW(), modified_by = VALUES(modified_by)'
        );

        foreach ($role_ids as $roleName => $roleId) {
            foreach ($all_keys as $key) {
                $want = isset($posted[$roleId][$key]) ? 1 : 0;
                $have = $current[$roleId][$key] ?? 0;
                if ($want === $have) {
                    continue;
                }
                $upsert->execute([$roleId, $key, $want, $staff_id]);
                $changes[] = ($want ? 'Granted ' : 'Revoked ') . $roleName . ': ' . ($key_labels[$key] ?? $key);
            }
        }

        $flag_upd = $pdo->prepare(
            'INSERT INTO feature_flags (flag_key, enabled, date_modified, modified_by)
             VALUES (?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), date_modified = NOW(), modified_by = VALUES(modified_by)'
        );
        foreach (array_keys($flag_catalog) as $flagKey) {
            $want = isset($posted_flags[$flagKey]) ? 1 : 0;
            $have = $flags_now[$flagKey] ?? 1;
            if ($want === $have) {
                continue;
            }
            $flag_upd->execute([$flagKey, $want, $staff_id]);
            $changes[] = 'Turned ' . ($want ? 'on' : 'off') . ' the ' . $flag_catalog[$flagKey] . ' e-service';
        }

        // Audit trail, one row per change (this IS the point of the module).
        foreach ($changes as $c) {
            log_activity($staff_id, 'Role permissions: ' . $c);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('permissions save failed: ' . $e->getMessage());
        redirect(BASE_URL . '/modules/admin/permissions/index.php', 'Something went wrong. No changes were saved.', 'error');
    }

    $n = count($changes);
    redirect(
        BASE_URL . '/modules/admin/permissions/index.php',
        $n === 0 ? 'No changes to save.' : "Saved {$n} permission change" . ($n === 1 ? '' : 's') . '.',
        $n === 0 ? 'info' : 'success'
    );
}

function handle_reset(): void
{
    global $pdo;

    $role_ids  = editable_role_ids($pdo);
    $defaults  = permission_default_grants();       // role name => [granted keys]
    $all_keys  = permission_all_keys();
    $current   = current_grants($pdo);
    $staff_id  = (int) $_SESSION['user_id'];
    $changed   = 0;

    try {
        $pdo->beginTransaction();

        $upsert = $pdo->prepare(
            'INSERT INTO role_permissions (user_access, permission_key, can_access, date_modified, modified_by)
             VALUES (?, ?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE can_access = VALUES(can_access), date_modified = NOW(), modified_by = VALUES(modified_by)'
        );

        foreach ($role_ids as $roleName => $roleId) {
            $granted = array_flip($defaults[$roleName] ?? []);
            foreach ($all_keys as $key) {
                $want = isset($granted[$key]) ? 1 : 0;
                if (($current[$roleId][$key] ?? 0) !== $want) {
                    $changed++;
                }
                $upsert->execute([$roleId, $key, $want, $staff_id]);
            }
        }

        $flag_upd = $pdo->prepare(
            'INSERT INTO feature_flags (flag_key, enabled, date_modified, modified_by)
             VALUES (?, 1, NOW(), ?)
             ON DUPLICATE KEY UPDATE enabled = 1, date_modified = NOW(), modified_by = VALUES(modified_by)'
        );
        foreach (array_keys(feature_flag_catalog()) as $flagKey) {
            $flag_upd->execute([$flagKey, $staff_id]);
        }

        log_activity($staff_id, "Role permissions reset to defaults ({$changed} change" . ($changed === 1 ? '' : 's') . ')');

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('permissions reset failed: ' . $e->getMessage());
        redirect(BASE_URL . '/modules/admin/permissions/index.php', 'Something went wrong. Nothing was reset.', 'error');
    }

    redirect(BASE_URL . '/modules/admin/permissions/index.php', 'Reset to default permissions.', 'success');
}
