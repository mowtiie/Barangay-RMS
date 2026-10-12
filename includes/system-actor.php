<?php
/**
 * The "System (automatic)" account that unattended jobs (daily data retention, scheduled backups)
 * attribute their Audit Trail rows to. user_logs.user_id is NOT NULL with an FK to users, so every row
 * needs an account, and borrowing an administrator would read as if that person did it.
 * It is an ordinary users row, created lazily and ARCHIVED, which keeps it harmless: logins only match
 * archive IS NULL (and its password is a random unknown hash), Staff Accounts lists only archive IS NULL
 * and has no un-archive, and every active-staff query filters archive IS NULL. The Audit Trail joins
 * users without an archive filter, so entries still show the username `system`.
 * Its role is System Administrator only because user_access is NOT NULL. Flag for the adviser: one
 * non-person row in the staff accounts table.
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
