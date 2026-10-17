<?php
require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/undo.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(admin_landing_url());
}
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$u = $_SESSION['undo'] ?? null;
unset($_SESSION['undo']);

if (!$u || !hash_equals((string) $u['token'], (string) ($_POST['undo_token'] ?? '')) || $u['expires'] < time()) {
    redirect(admin_landing_url(), 'It is too late to undo that.', 'error');
}

require_permission($u['permission']);

$table = $u['table'];
if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $table) || !$u['ids']) {
    redirect($u['url'], 'Nothing to undo.', 'error');
}

try {
    $ph = implode(',', array_fill(0, count($u['ids']), '?'));
    $stmt = $pdo->prepare("UPDATE $table SET archive = NULL WHERE id IN ($ph) AND archive IS NOT NULL");
    $stmt->execute($u['ids']);
    $n = $stmt->rowCount();
} catch (PDOException $e) {
    error_log("Undo archive ($table) failed: " . $e->getMessage());
    redirect($u['url'], 'Could not undo that. A record with the same details may have been added since.', 'error');
}

log_activity((int) $_SESSION['user_id'], 'Undid the archive of ' . $n . ' ' . $u['noun'] . ($n === 1 ? '' : 's') . ' (' . $table . ')');
redirect($u['url'], $n . ' ' . $u['noun'] . ($n === 1 ? '' : 's') . ' restored.', 'success');
