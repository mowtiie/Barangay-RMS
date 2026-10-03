<?php
/**
 * =====================================================================
 * SYSTEM ACTOR  includes/system-actor.php
 * =====================================================================
 * The "System (automatic)" account that unattended jobs (the daily
 * data-retention cleanup in includes/data-retention.php, and scheduled
 * backups in includes/backup-helper.php) attribute their Audit Trail
 * entries to.
 *
 * WHY AN ACCOUNT AT ALL: user_logs.user_id is NOT NULL with a foreign
 * key to `users`, so every Audit Trail row needs some account behind it.
 * Before this, scheduled backups borrowed the first System Administrator
 * (or whoever's login triggered them)  which reads in the Audit Trail as
 * if that PERSON did it. An auditor looking at "admin: Data retention:
 * deleted ..." would reasonably ask that admin why they deleted records.
 * A dedicated account makes "nobody clicked this, a schedule did" explicit.
 *
 * HOW IT'S KEPT HARMLESS: it's an ordinary `users` row (no schema change,
 * no new role) created lazily on first use, and it is created ARCHIVED:
 *   - logins only match archive IS NULL (includes/auth-helpers.php), so it
 *     can never log in  and its password is a random hash nobody knows;
 *   - System Users (2.8.1) only lists archive IS NULL and has no
 *     un-archive action, so it can't be edited or reactivated from the UI;
 *   - every "active staff" query (notifications, create-admin.php's
 *     "an Administrator already exists" check, find_backup_actor_user_id())
 *     already filters archive IS NULL, so it never counts as staff.
 * The Audit Trail joins users without an archive filter, so its entries
 * still show the username `system`.
 *
 * The role is System Administrator purely because user_access is NOT
 * NULL; the role grants nothing to an account that can't log in.
 * Flag for the adviser: one non-person row in the staff accounts table.
 * =====================================================================
 */

const SYSTEM_ACTOR_USERNAME = 'system';

/**
 * Returns the System account's users.id, creating it on first call.
 * Returns null (and error_logs why) if it can't  e.g. a REAL, active
 * staff account already took the username `system`; callers then fall
 * back to their previous attribution rather than borrowing that person.
 */
function system_actor_user_id(PDO $pdo): ?int
{
    static $cache = [];
    $key = spl_object_id($pdo);
    if (isset($cache[$key])) {
        return $cache[$key];
    }

    try {
        $stmt = $pdo->prepare('SELECT id, archive FROM users WHERE username = ?');
        $stmt->execute([SYSTEM_ACTOR_USERNAME]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            if ($row['archive'] === null) {
                error_log("System actor: an ACTIVE account already uses the username '" . SYSTEM_ACTOR_USERNAME . "'  refusing to attribute automatic actions to it.");
                return null;
            }
            return $cache[$key] = (int) $row['id'];
        }

        $role = $pdo->prepare('SELECT id FROM user_access WHERE access_name = ?');
        $role->execute([ROLE_ADMIN]);
        $role_id = $role->fetchColumn();
        if ($role_id === false) {
            error_log('System actor: user_access has no System Administrator row; cannot create the System account.');
            return null;
        }

        $ins = $pdo->prepare(
            'INSERT INTO users (fname, lname, username, password, user_access, date_added, archive)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $ins->execute([
            'System',
            '(automatic)',
            SYSTEM_ACTOR_USERNAME,
            password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), // never shown, never stored elsewhere
            (int) $role_id,
        ]);
        return $cache[$key] = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('System actor lookup/creation failed: ' . $e->getMessage());
        return null;
    }
}
