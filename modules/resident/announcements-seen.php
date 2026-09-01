<?php
/**
 * =====================================================================
 * MARK ANNOUNCEMENTS SEEN — modules/resident/announcements-seen.php
 * =====================================================================
 * Tiny JSON endpoint the notification bell POSTs to when a resident
 * opens it (see assets/js/ui.js). Sets resident_records
 * .last_seen_announcements = NOW() so the unread badge clears (Phase
 * 9A). POST-only, CSRF-checked, resident session required.
 *
 * announcements.php calls the same UPDATE when a resident opens the full
 * list — either path marks everything posted so far as seen.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST only']);
    exit;
}

if (!IS_LOGGED_IN || ($_SESSION['user_access'] ?? null) !== ROLE_RESIDENT) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Not signed in as a resident']);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid token']);
    exit;
}

try {
    $stmt = $pdo->prepare('UPDATE resident_records SET last_seen_announcements = NOW() WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    echo json_encode(['ok' => true]);
} catch (PDOException $e) {
    error_log('announcements-seen update failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Server error']);
}
