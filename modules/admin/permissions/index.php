<?php
/**
 * =====================================================================
 * ROLE PERMISSIONS — modules/admin/permissions/index.php
 * =====================================================================
 * Module 2.8.4. The System Administrator toggles, per staff role, which
 * module/action each may perform — plus on/off switches for the three
 * resident e-services.
 *
 * System Administrator ONLY, and deliberately on require_role() (NOT
 * require_permission()) so this screen can never be granted away or
 * revoked. The Administrator's own access is fixed in code
 * (includes/permissions.php ADMIN_FIXED_PERMISSIONS) and has no column
 * here.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN]);

// Columns of the matrix — the editable staff roles.
$editable_roles = [ROLE_CHAIRMAN, ROLE_SECRETARY, ROLE_BHW];

// role name -> user_access.id
$role_id = [];
foreach ($pdo->query('SELECT id, access_name FROM user_access') as $r) {
    $role_id[$r['access_name']] = (int) $r['id'];
}

// Current grants: $grants[roleName][permission_key] = bool
$grants = [];
$flags = [];
$migrated = true;
try {
    $q = $pdo->query(
        'SELECT ua.access_name, rp.permission_key, rp.can_access
           FROM role_permissions rp
           JOIN user_access ua ON rp.user_access = ua.id'
    );
    foreach ($q as $row) {
        $grants[$row['access_name']][$row['permission_key']] = (bool) (int) $row['can_access'];
    }
    foreach ($pdo->query('SELECT flag_key, enabled FROM feature_flags') as $row) {
        $flags[$row['flag_key']] = (bool) (int) $row['enabled'];
    }
} catch (PDOException $e) {
    $migrated = false;
}

$modules = permission_modules();
$flag_catalog = feature_flag_catalog();

// Group modules for display: Records / Services / Revenue / Reports
$groups = [];
foreach ($modules as $mod => $meta) {
    $groups[$meta['group']][$mod] = $meta;
}

$message = get_message();

/** Is $key granted to $roleName right now? (unknown => false, fail closed) */
function granted(array $grants, string $roleName, string $key): bool
{
    return $grants[$roleName][$key] ?? false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Role Permissions — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .perm-table { width: 100%; border-collapse: collapse; font-size: var(--font-size-small); }
        .perm-table th, .perm-table td { padding: 8px 12px; border-bottom: 1px solid var(--color-border); text-align: left; }
        .perm-table thead th { position: sticky; top: 0; z-index: 1; background: var(--color-surface); color: var(--color-text); text-transform: none; letter-spacing: 0; border-bottom: 2px solid var(--color-border); }
        .perm-table th.role-col, .perm-table td.role-col { text-align: center; width: 130px; }
        .perm-table tr.group-row td { background: var(--color-surface-3); font-weight: var(--font-weight-bold); text-transform: uppercase; letter-spacing: .04em; font-size: 11px; color: var(--color-text-light); }
        .perm-table tr.module-row td { background: var(--color-surface-2); font-weight: var(--font-weight-bold); }
        .perm-table td.action-label { padding-left: 28px; color: var(--color-text); }
        .perm-table input[type=checkbox] { width: 17px; height: 17px; cursor: pointer; }
        .perm-actions { display: flex; gap: var(--spacing-16); align-items: center; margin: var(--spacing-24) 0; flex-wrap: wrap; }
        .perm-note { color: var(--color-text-light); font-size: var(--font-size-small); }
        .flag-list { display: grid; gap: 10px; margin-top: var(--spacing-8); }
        .flag-list label { display: flex; align-items: center; gap: 10px; }
    </style>
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span><span></span><span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('role_permissions'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Role Permissions</h1>
                    <p class="text-muted">
                        Choose what the Barangay Chairman, Secretary, and Health Worker can each do.
                        Changes take effect for signed-in staff within a minute.
                    </p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php if (!$migrated): ?>
                    <div class="alert alert-error">
                        The permissions tables don't exist yet. Run
                        <code>php scripts/migrate-permissions.php --apply</code> from the project
                        root, then reload this page.
                    </div>
                <?php else: ?>

                <p class="perm-note">
                    The <strong>System Administrator</strong> is not shown — that role is limited in code
                    to System Users, Backup &amp; Restore, this page, and the Audit Trail, and cannot be
                    changed here. The Audit Trail stays Administrator + Chairman.
                </p>

                <form method="post" action="controller.php?action=save">
                    <?= csrf_input() ?>

                    <div class="table-container">
                        <table class="perm-table">
                            <thead>
                                <tr>
                                    <th>Module / action</th>
                                    <?php foreach ($editable_roles as $role): ?>
                                        <th class="role-col"><?= esc($role) ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($groups as $groupName => $groupModules): ?>
                                    <tr class="group-row"><td colspan="<?= 1 + count($editable_roles) ?>"><?= esc($groupName) ?></td></tr>
                                    <?php foreach ($groupModules as $mod => $meta): ?>
                                        <tr class="module-row"><td colspan="<?= 1 + count($editable_roles) ?>"><?= esc($meta['label']) ?></td></tr>
                                        <?php foreach ($meta['actions'] as $action => $actionLabel): ?>
                                            <?php $key = $mod . '.' . $action; ?>
                                            <tr>
                                                <td class="action-label"><?= esc($actionLabel) ?></td>
                                                <?php foreach ($editable_roles as $role): ?>
                                                    <td class="role-col">
                                                        <input type="checkbox" name="perm[<?= $role_id[$role] ?>][<?= esc($key) ?>]" value="1"<?= granted($grants, $role, $key) ? ' checked' : '' ?> aria-label="<?= esc($role . ' — ' . $key) ?>">
                                                    </td>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="card" style="margin-top:var(--spacing-24);">
                        <div class="card-header"><h2>Resident e-services</h2></div>
                        <div class="card-body">
                            <p class="perm-note">Turn a public service off and residents see "temporarily unavailable" instead of the form.</p>
                            <div class="flag-list">
                                <?php foreach ($flag_catalog as $flagKey => $flagLabel): ?>
                                    <label>
                                        <input type="checkbox" name="flag[<?= esc($flagKey) ?>]" value="1"
                                               <?= ($flags[$flagKey] ?? true) ? 'checked' : '' ?>>
                                        <?= esc($flagLabel) ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="perm-actions">
                        <button type="submit" class="btn btn-primary">Save changes</button>
                        <span class="perm-note">or</span>
                    </div>
                </form>

                <form method="post" action="controller.php?action=reset">
                    <?= csrf_input() ?>
                    <button type="submit" class="btn btn-secondary"
                            data-confirm="Reset every role back to the default permissions and switch all e-services on? This overwrites all the choices above.">
                        Reset to defaults
                    </button>
                </form>

                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
