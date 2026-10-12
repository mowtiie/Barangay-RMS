<?php
/**
 * Actions: assign (Head BHW only) sets the Health Worker of a sitio; head (Chairman only, sitio_bhw.head)
 * chooses the Head BHW. The Secretary can do neither (Chairman's instruction, 2026-10-12).
 */

require_once __DIR__ . '/../../../includes/init.php';

require_login();

$index = BASE_URL . '/modules/admin/sitio-bhw/index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $index);
    exit;
}
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

require_permission('sitio_bhw.view');

switch ($_GET['action'] ?? '') {
    case 'head':
        require_permission('sitio_bhw.head');
        handle_head();
        break;
    case 'assign':
        if (!is_head_bhw($pdo, (int) $_SESSION['user_id'])) {
            http_response_code(403);
            die('Only the Head BHW can assign Health Workers to sitios.');
        }
        handle_assign();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function handle_head(): void
{
    global $pdo, $index;
    $raw = trim((string) ($_POST['head_user_id'] ?? ''));
    $head_id = null;
    if ($raw !== '') {
        $head_id = (int) $raw;
        if (!isset(sitio_bhw_choices($pdo)[$head_id])) {
            redirect($index, 'Please choose a Health Worker from the list.', 'error');
        }
    }
    try {
        $pdo->beginTransaction();
        $pdo->exec('UPDATE users SET is_head_bhw = 0 WHERE is_head_bhw = 1');
        if ($head_id !== null) {
            $pdo->prepare('UPDATE users SET is_head_bhw = 1, date_modified = NOW() WHERE id = ?')->execute([$head_id]);
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Set Head BHW failed: ' . $e->getMessage());
        redirect($index, 'Something went wrong while saving. Please try again.', 'error');
    }
    log_activity((int) $_SESSION['user_id'], $head_id === null ? 'Cleared the Head BHW' : "Made user #$head_id the Head BHW");
    redirect($index, $head_id === null ? 'There is no Head BHW now.' : 'Head BHW set.', 'success');
}

function handle_assign(): void
{
    global $pdo, $index;
    $stmt = $pdo->prepare('SELECT id FROM sitios WHERE id = ? AND archive IS NULL');
    $stmt->execute([(int) ($_GET['id'] ?? 0)]);
    $sitio_id = $stmt->fetchColumn();
    if (!$sitio_id) {
        redirect($index, 'That sitio could not be found.', 'error');
    }

    $raw = trim((string) ($_POST['bhw_user_id'] ?? ''));
    $bhw_id = null;
    if ($raw !== '') {
        $bhw_id = (int) $raw;
        if (!isset(sitio_bhw_choices($pdo)[$bhw_id])) {
            redirect($index, 'Please choose a Health Worker from the list.', 'error');
        }
    }

    try {
        $pdo->prepare('UPDATE sitios SET bhw_user_id = ?, date_modified = NOW() WHERE id = ?')->execute([$bhw_id, $sitio_id]);
    } catch (PDOException $e) {
        error_log('Assign sitio BHW failed: ' . $e->getMessage());
        redirect($index, 'Something went wrong while saving. Please try again.', 'error');
    }

    log_activity((int) $_SESSION['user_id'], $bhw_id === null ? "Cleared the Health Worker of sitio #$sitio_id" : "Assigned user #$bhw_id to sitio #$sitio_id");
    redirect($index, $bhw_id === null ? 'Health Worker removed from the sitio.' : 'Health Worker assigned.', 'success');
}
