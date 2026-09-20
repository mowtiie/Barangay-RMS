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
$defaults = permission_default_grants();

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

                <div class="perm-toolbar">
                    <div class="perm-search">
                        <svg class="perm-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                        <input type="text" id="permFilter" class="perm-search-input" placeholder="Filter modules…" aria-label="Filter modules by name">
                    </div>
                    <form method="post" action="controller.php?action=reset" class="perm-reset-form">
                        <?= csrf_input() ?>
                        <button type="submit" class="btn btn-danger"
                                data-confirm="Reset every role back to the default permissions and switch all e-services on? This overwrites all the choices above.">
                            Reset to defaults
                        </button>
                    </form>
                </div>

                <form method="post" action="controller.php?action=save">
                    <?= csrf_input() ?>

                    <div class="perm-matrix-wrap">
                        <div class="table-container">
                            <table class="perm-table">
                                <thead>
                                    <tr>
                                        <th class="perm-col-label">Module / action</th>
                                        <?php foreach ($editable_roles as $role): ?>
                                            <th class="role-col">
                                                <div class="perm-role-head">
                                                    <span><?= esc($role) ?></span>
                                                </div>
                                            </th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($groups as $groupName => $groupModules): ?>
                                        <?php $groupSlug = strtolower(str_replace(' ', '_', $groupName)); ?>
                                        <tr class="group-row" data-group-row>
                                            <td colspan="<?= 1 + count($editable_roles) ?>">
                                                <button type="button" class="perm-group-toggle" aria-expanded="true" data-group="<?= esc($groupSlug) ?>">
                                                    <svg class="perm-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
                                                    <span><?= esc($groupName) ?></span>
                                                </button>
                                            </td>
                                        </tr>
                                        <?php foreach ($groupModules as $mod => $meta): ?>
                                            <tr class="module-row" data-module-row data-group="<?= esc($groupSlug) ?>" data-module="<?= esc($mod) ?>">
                                                <td colspan="<?= 1 + count($editable_roles) ?>">
                                                    <div class="perm-module-head">
                                                        <?= nav_icon($mod) ?>
                                                        <span><?= esc($meta['label']) ?></span>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php foreach ($meta['actions'] as $action => $actionLabel): ?>
                                                <?php $key = $mod . '.' . $action; ?>
                                                <tr class="perm-action-row" data-module-row data-group="<?= esc($groupSlug) ?>" data-module="<?= esc($mod) ?>" data-search="<?= esc(strtolower($meta['label'] . ' ' . $actionLabel)) ?>">
                                                    <td class="action-label perm-col-label">
                                                        <?= esc($actionLabel) ?>
                                                    </td>
                                                    <?php foreach ($editable_roles as $role): ?>
                                                        <td class="role-col" data-label="<?= esc($role) ?>">
                                                            <label class="switch perm-switch">
                                                                <input type="checkbox" name="perm[<?= $role_id[$role] ?>][<?= esc($key) ?>]" value="1"<?= granted($grants, $role, $key) ? ' checked' : '' ?> data-initial="<?= granted($grants, $role, $key) ? '1' : '0' ?>" data-default="<?= in_array($key, $defaults[$role] ?? [], true) ? '1' : '0' ?>" aria-label="<?= esc($role . ' — ' . $key) ?>">
                                                                <span class="switch__track"><span class="switch__thumb"></span></span>
                                                            </label>
                                                        </td>
                                                    <?php endforeach; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                    <tr class="perm-empty" hidden>
                                        <td colspan="<?= 1 + count($editable_roles) ?>">No modules match your filter.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card" style="margin-top:var(--spacing-24);">
                        <div class="card-header"><h2>Resident e-services</h2></div>
                        <div class="card-body">
                            <p class="perm-note">Turn a public service off and residents see "temporarily unavailable" instead of the form.</p>
                            <div class="perm-flag-grid">
                                <?php foreach ($flag_catalog as $flagKey => $flagLabel): ?>
                                    <?php
                                    $flagIcons = [
                                        'eservice.document_request' => 'document_requests',
                                        'eservice.court_reservation' => 'court_reservations',
                                        'eservice.survey' => 'survey_review',
                                    ];
                                    $isEnabled = ($flags[$flagKey] ?? true);
                                    ?>
                                    <div class="perm-flag-card<?= $isEnabled ? ' is-on' : '' ?>">
                                        <?= nav_icon($flagIcons[$flagKey] ?? '') ?>
                                        <span class="perm-flag-card__label"><?= esc($flagLabel) ?></span>
                                        <label class="switch">
                                            <input type="checkbox" name="flag[<?= esc($flagKey) ?>]" value="1"<?= $isEnabled ? ' checked' : '' ?> data-initial="<?= $isEnabled ? '1' : '0' ?>">
                                            <span class="switch__track"><span class="switch__thumb"></span></span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="perm-savebar" data-perm-savebar hidden>
                        <span class="perm-savebar__count" data-perm-savebar-count>0 unsaved changes</span>
                        <div class="perm-savebar__actions">
                            <button type="button" class="btn btn-secondary" data-perm-discard>Discard changes</button>
                            <button type="submit" class="btn btn-primary">Save changes</button>
                        </div>
                    </div>
                </form>

                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <script src="<?= esc(BASE_URL) ?>/assets/js/permissions.js"></script>
</body>
</html>
