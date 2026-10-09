<?php
/**
 * =====================================================================
 * ACTIVITY LOGGER  includes/activity-logger.php
 * =====================================================================
 * Writes one row to user_logs  the system's audit log. Staff view it
 * through the Audit Trail report (modules/admin/reports/audit-trail.php,
 * System Administrator + Barangay Chairman only). The separate Utilities
 * "Activity Logs" viewer was removed in the 2026-09 revision (it read
 * the same table)  see docs/MODULE_SPEC.md; the write side here is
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
 * TWO ACTORS (2026-10, docs/plans/DOCREQ_REVISION_PLAN.md §10): user_logs
 * has a user_id (FK -> the STAFF `users` table) and a resident_id (FK ->
 * resident_records), at most one set per row.
 *   - log_activity()           staff, including the archived `system`
 *                              account (includes/system-actor.php)
 *   - log_resident_activity()  a resident acting in the portal
 * Never pass a resident_records.id to log_activity(): it would point at
 * whatever staff account happens to share that id, or fail the FK.
 * Resident-side modules that still use error_log() (registration, court
 * reservations, survey) can move to log_resident_activity() later; the
 * 2026-10 revision only switches document requests.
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

/**
 * Same as log_activity(), for an action a RESIDENT performed in the
 * portal (2026-10, docs/plans/DOCREQ_REVISION_PLAN.md §10). Writes the same
 * user_logs table with resident_id set and user_id NULL; the Audit Trail
 * report shows the actor as "Resident #id". Same message rule as staff
 * rows: action + record #id, no names or other personal data.
 *
 * @param int $resident_id resident_records.id of the resident who acted
 * @param string $description e.g. "Submitted document request ABC123 (#41)"
 * @param PDO|null $db_override see log_activity()
 * @return bool true if written; a logging failure never blocks the action
 */
function log_resident_activity(int $resident_id, string $description, ?PDO $db_override = null): bool {
    global $pdo;
    $db = $db_override ?? $pdo;

    if (!$db) {
        return false;
    }

    try {
        $stmt = $db->prepare('INSERT INTO user_logs (resident_id, description, log_date) VALUES (?, ?, NOW())');
        return $stmt->execute([$resident_id, $description]);
    } catch (PDOException $e) {
        error_log('Resident activity logging failed: ' . $e->getMessage());
        return false;
    }
}
