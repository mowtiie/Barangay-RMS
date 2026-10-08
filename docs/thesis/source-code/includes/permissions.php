<?php

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/permissions-catalog.php';

const ADMIN_FIXED_PERMISSIONS = [
    'system_users',
    'backup_restore',
    'role_permissions',
    'audit_trail',
];

function permission_exists(string $key): bool
{
    static $set = null;
    if ($set === null) {
        $set = array_flip(permission_all_keys());
    }
    return isset($set[$key]);
}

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
        $stmt = $pdo->prepare(
            'SELECT rp.permission_key
               FROM role_permissions rp
               JOIN user_access ua ON rp.user_access = ua.id
              WHERE ua.access_name = ? AND rp.can_access = 1'
        );
        $stmt->execute([$role]);
        $keys = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {

        error_log('permissions_for_role(): ' . $e->getMessage());
        $keys = [];
    }

    return $cache[$role] = $keys;
}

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

function has_any_permission(array $keys, ?string $role = null): bool
{
    foreach ($keys as $k) {
        if (has_permission($k, $role)) {
            return true;
        }
    }
    return false;
}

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

function session_permission_snapshot(?string $role): array
{

    return permissions_for_role($role, true);
}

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
