<?php
/**
 * The read side of the data-driven RBAC (module 2.8.4): "may this role do X?" against the
 * role_permissions table, with a fixed hardcoded answer for the System Administrator. Pure lookup and
 * caching.
 * The gates (require_permission() and friends) live in includes/role-guard.php. Load order matters:
 * constants -> db -> ... -> permissions.php -> role-guard.php. Catalog and defaults:
 * includes/permissions-catalog.php.
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/permissions-catalog.php';

/**
 * The System Administrator's access is FIXED here in code, it has no
 * row in `role_permissions` and no column in the 2.8.4 matrix. This is
 * the mechanism that enforces the 2026-09 adviser rule ("the
 * Administrator is an IT role, not a super-user"): the Admin literally
 * cannot grant itself Resident Records etc., because there is nowhere
 * to write that grant.
 *
 * These four are also the permission keys that stay on require_role()
 * (not require_permission()) at their call sites, see
 * permissions-catalog.php's header note.
 */
const ADMIN_FIXED_PERMISSIONS = [
    'system_users',       // 2.8.1, (require_role([ROLE_ADMIN]))
    'backup_restore',     // 2.8.3, (require_role([ROLE_ADMIN]))
    'role_permissions',   // 2.8.4, (require_role([ROLE_ADMIN]))
    'audit_trail',        // 2.7    (require_role([ROLE_ADMIN, ROLE_CHAIRMAN]))
];

/**
 * Is $key a real permission key defined in the catalog?
 */
function permission_exists(string $key): bool
{
    static $set = null;
    if ($set === null) {
        $set = array_flip(permission_all_keys());
    }
    return isset($set[$key]);
}

/**
 * Stored grants merged with the catalog defaults, as [role name][key] => bool for the editable roles (or just
 * $only_role). A (role, key) pair with NO stored row takes its default from permission_default_grants(), so a fresh
 * import or a module added by a code update works without running migrate-permissions.php. A stored row, on or off,
 * always wins, which is how an Administrator's matrix edits and the one-time tightening scripts stay in force.
 * Throws PDOException when role_permissions does not exist.
 *
 * @return array<string, array<string, bool>>
 */
function permission_grants_with_defaults(PDO $pdo, ?string $only_role = null): array
{
    $sql = 'SELECT ua.access_name, rp.permission_key, rp.can_access
              FROM role_permissions rp
              JOIN user_access ua ON rp.user_access = ua.id';
    $params = [];
    if ($only_role !== null) {
        $sql .= ' WHERE ua.access_name = ?';
        $params[] = $only_role;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $stored = [];
    foreach ($stmt as $row) {
        $stored[$row['access_name']][$row['permission_key']] = (bool) (int) $row['can_access'];
    }

    $out = [];
    foreach (permission_default_grants() as $role => $keys) {
        if ($only_role !== null && $role !== $only_role) {
            continue;
        }
        $out[$role] = $stored[$role] ?? [];
        foreach ($keys as $key) {
            if (!isset($out[$role][$key])) {
                $out[$role][$key] = true;
            }
        }
    }
    return $out;
}

/**
 * Every editable permission key currently granted to $role (a ROLE_*
 * name). Cached per request. Hits the DB once per distinct role.
 *
 *   - System Administrator -> the fixed set above (never the DB)
 *   - Resident             -> [] (not a staff role)
 *   - Chairman/Secretary/BHW -> stored role_permissions rows, plus the catalog default for any key with no row
 *
 * Returns [] (fail-closed) if the role_permissions table doesn't exist
 * yet (the schema was not imported). Phase A
 * ships this file but leaves every require_role() in place, so a missing
 * table changes nothing until Phase B.
 *
 * @return string[]
 */
function permissions_for_role(?string $role, bool $fresh = false): array
{
    static $cache = [];

    if ($role === null || $role === '') {
        return [];
    }
    if ($fresh) {
        unset($cache[$role]);
    }
    if (array_key_exists($role, $cache)) {
        return $cache[$role];
    }
    if ($role === ROLE_ADMIN) {
        return $cache[$role] = ADMIN_FIXED_PERMISSIONS;
    }
    if ($role === ROLE_RESIDENT) {
        return $cache[$role] = [];
    }

    global $pdo;
    try {
        $keys = array_keys(array_filter(permission_grants_with_defaults($pdo, $role)[$role] ?? []));
    } catch (PDOException $e) {
        // Table not created yet (pre-migration), fail closed.
        error_log('permissions_for_role(): ' . $e->getMessage());
        $keys = [];
    }

    return $cache[$role] = $keys;
}

/**
 * May the current session (or an explicitly named $role) do $key?
 *
 * With no $role, reads $_SESSION['permissions'] (populated at login by
 * create_session() and refreshed by revalidate_staff_session()), so the
 * hot path is a single in_array on an array already in memory, no
 * query per guard call. Falls back to a live lookup when the cache is
 * absent (a hand-built session in a script or test).
 */
function has_permission(string $key, ?string $role = null): bool
{
    if ($role === null) {
        $role = $_SESSION['user_access'] ?? null;
        if ($role === null) {
            return false;
        }
        if ($role === ROLE_ADMIN) {
            return in_array($key, ADMIN_FIXED_PERMISSIONS, true);
        }
        if (isset($_SESSION['permissions']) && is_array($_SESSION['permissions'])) {
            return in_array($key, $_SESSION['permissions'], true);
        }
    }
    return in_array($key, permissions_for_role($role), true);
}

/**
 * True if the current session (or $role) holds ANY of $keys. Handy for a
 * menu page that should open when the user can reach at least one of the
 * things it links to, e.g. Reports is visible if any report_*.view is
 * granted.
 */
function has_any_permission(array $keys, ?string $role = null): bool
{
    foreach ($keys as $k) {
        if (has_permission($k, $role)) {
            return true;
        }
    }
    return false;
}

/** The operational-report view keys (Reports menu = any of these). */
const REPORT_VIEW_KEYS = [
    'report_population.view',
    'report_gender.view',
    'report_voter.view',
    'report_senior.view',
    'report_blotter.view',
    'report_deceased.view',
    'report_vaccination.view',
    'report_employment.view',
];

/**
 * The permission-key list to stash in $_SESSION['permissions'] for a
 * role. Called by create_session() (login) and revalidate_staff_session()
 * (the 60s H3 refresh), so an Admin's matrix edit reaches a logged-in
 * Chairman within the minute, same as a role change already does.
 *
 * @return string[]
 */
function session_permission_snapshot(?string $role): array
{
    // $fresh = true: re-query even if this request already looked the
    // role up, so a refresh right after the 2.8.4 controller writes new
    // grants reflects them.
    return permissions_for_role($role, true);
}

// ---------------------------------------------------------------------
// Feature flags, resident-facing e-services the Admin can switch off
// ---------------------------------------------------------------------

/**
 * Is a resident e-service currently enabled? Unknown / not-yet-migrated
 * flags default to ON (true), so the portal keeps working before
 * scripts/migrations/migrate-permissions.php runs. Cached per request.
 */
function feature_enabled(string $flag): bool
{
    static $flags = null;

    if ($flags === null) {
        $flags = [];
        global $pdo;
        try {
            foreach ($pdo->query('SELECT flag_key, enabled FROM feature_flags') as $row) {
                $flags[$row['flag_key']] = (bool) (int) $row['enabled'];
            }
        } catch (PDOException $e) {
            error_log('feature_enabled(): ' . $e->getMessage());
            $flags = [];
        }
    }

    return $flags[$flag] ?? true;
}
