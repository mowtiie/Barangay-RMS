<?php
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
