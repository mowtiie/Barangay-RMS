<?php
/**
 * Writes user_logs, the audit log behind the Audit Trail report. Modules call log_activity() instead
 * of inserting into user_logs.
 * user_logs has user_id (staff) and resident_id (resident), at most one set: log_activity() for staff
 * (including the archived `system` account), log_resident_activity() for a resident.
 * Never pass a resident_records.id to log_activity(): it would point at an unrelated staff account or
 * fail the FK.
 * A logging failure returns false and must never block the action being logged.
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
