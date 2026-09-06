<?php
/**
 * =====================================================================
 * ACTIVITY LOGGER — includes/activity-logger.php
 * =====================================================================
 * Writes one row to user_logs — the system's audit log. Staff view it
 * through the Audit Trail report (modules/admin/reports/audit-trail.php,
 * System Administrator + Barangay Chairman only). The separate Utilities
 * "Activity Logs" viewer was removed in the 2026-09 revision (it read
 * the same table) — see docs/MODULE_SPEC.md; the write side here is
 * unchanged.
 *
 * Call log_activity() EVERY TIME a staff user:
 *   - Adds, edits, or archives a record (resident, official, household,
 *     blotter, document request, revenue transaction, etc.)
 *   - Logs in or out
 *   - Approves/releases a document request or court reservation
 *   - Creates or restores a backup
 *
 * Every module in this codebase should call THIS function instead of
 * inserting into user_logs directly, so the logging behavior (and any
 * future changes to it, e.g. adding an IP column) lives in exactly one
 * place. See CLAUDE.md "Database conventions".
 *
 * GOTCHA: user_logs.user_id is NOT NULL with a foreign key to the STAFF
 * `users` table (docs/DATABASE_SCHEMA.sql). Only actions performed by a
 * logged-in staff member (Admin/Chairman/Secretary/BHW) can be logged
 * here. Residents don't have a row in `users` — see the schema note on
 * resident_records.username/password — so resident-initiated actions
 * (e.g. self-registration in modules/resident/register.php) CANNOT call
 * this function; calling it with a resident_records.id would violate
 * the foreign key and throw. Resident-side code falls back to PHP's
 * error_log() until/unless the adviser wants a parallel log table for
 * resident-initiated activity.
 *
 * @param int $user_id staff user's id (users.id) who performed the action
 * @param string $description human-readable summary, e.g. "Added resident: Juan Dela Cruz (#42)"
 * @param PDO|null $db_override pass a specific PDO instance in tests; normal
 *        callers can omit this and the global $pdo (from config/db.php) is used
 * @return bool true if the log row was written, false if logging itself failed
 *         (a logging failure must never crash or block the action being logged)
 */
function log_activity(int $user_id, string $description, ?PDO $db_override = null): bool {
    global $pdo;
    $db = $db_override ?? $pdo;

    if (!$db) {
        return false;
    }

    try {
        $stmt = $db->prepare('INSERT INTO user_logs (user_id, description, log_date) VALUES (?, ?, NOW())');
        return $stmt->execute([$user_id, $description]);
    } catch (PDOException $e) {
        error_log('Activity logging failed: ' . $e->getMessage());
        return false;
    }
}
