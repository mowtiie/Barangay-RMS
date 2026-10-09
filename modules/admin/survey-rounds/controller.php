<?php
/**
 * =====================================================================
 * SURVEY ROUNDS CONTROLLER  modules/admin/survey-rounds/controller.php
 * =====================================================================
 * All writes for survey rounds (includes/survey-rounds.php), dispatched by
 * ?action=:
 *
 *   open    start a round (one at a time)                    survey_rounds.manage
 *   mark    mark the ticked households surveyed              survey_rounds.mark
 *   unmark  take the mark off (a mistake)                    survey_rounds.mark
 *   close   freeze the totals and close the round            survey_rounds.manage
 *
 * Each case re-checks its own permission after CSRF. Marks can only be
 * made or removed while the round is Open, and only for households that
 * count (an active member and not archived). Audit Trail rows carry round
 * and household COUNTS and ids only: no resident names.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey-rounds.php';

require_login();

$index = BASE_URL . '/modules/admin/survey-rounds/index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $index);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

switch ($_GET['action'] ?? '') {
    case 'open':
        require_permission('survey_rounds.manage');
        handle_open();
        break;
    case 'mark':
        require_permission('survey_rounds.mark');
        handle_mark(true);
        break;
    case 'unmark':
        require_permission('survey_rounds.mark');
        handle_mark(false);
        break;
    case 'close':
        require_permission('survey_rounds.manage');
        handle_close();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function round_page(int $id, string $query = ''): string
{
    return BASE_URL . '/modules/admin/survey-rounds/round.php?id=' . $id . $query;
}

function handle_open(): void
{
    global $pdo, $index;

    $name = trim((string) ($_POST['name'] ?? ''));
    $start = trim((string) ($_POST['start_date'] ?? ''));
    $end = trim((string) ($_POST['target_end_date'] ?? ''));

    if (($problem = survey_round_validate($name, $start, $end)) !== null) {
        redirect($index, $problem, 'error');
    }
    if (survey_round_open($pdo)) {
        redirect($index, 'A round is already open. Close it before opening another.', 'error');
    }

    $pdo->prepare('INSERT INTO survey_rounds (name, start_date, target_end_date, status, created_by, date_added) VALUES (?, ?, ?, ?, ?, NOW())')
        ->execute([$name, $start, $end, SURVEY_ROUND_OPEN, (int) $_SESSION['user_id']]);
    $id = (int) $pdo->lastInsertId();

    log_activity((int) $_SESSION['user_id'], "Opened survey round #$id: $name");
    redirect(round_page($id), 'Round opened. Mark each household as it is surveyed.', 'success');
}

function handle_mark(bool $mark): void
{
    global $pdo;

    $round = survey_round_find($pdo, (int) ($_GET['id'] ?? 0));
    if (!$round) {
        http_response_code(404);
        die('Round not found.');
    }
    $id = (int) $round['id'];
    $back = round_page($id, '&' . http_build_query(array_filter([
        'sitio'  => (string) ($_POST['f_sitio'] ?? ''),
        'status' => (string) ($_POST['f_status'] ?? ''),
    ], static fn ($v) => $v !== '')));

    if ($round['status'] !== SURVEY_ROUND_OPEN) {
        redirect($back, 'This round is closed, so its coverage can no longer change.', 'error');
    }

    $ids = array_values(array_unique(array_filter(
        array_map('intval', (array) ($_POST['ids'] ?? [])),
        static fn ($n) => $n > 0
    )));
    if (!$ids) {
        redirect($back, 'Tick at least one household first.', 'error');
    }

    // Only households that count in a round can be marked.
    $valid = array_values(array_intersect($ids, survey_round_universe_ids($pdo)));
    $changed = 0;

    if ($mark) {
        $ins = $pdo->prepare('INSERT IGNORE INTO survey_round_households (round_id, household_id, surveyed_by, surveyed_at) VALUES (?, ?, ?, NOW())');
        foreach ($valid as $hid) {
            $ins->execute([$id, $hid, (int) $_SESSION['user_id']]);
            $changed += $ins->rowCount();
        }
    } else {
        $del = $pdo->prepare('DELETE FROM survey_round_households WHERE round_id = ? AND household_id = ?');
        foreach ($ids as $hid) {
            $del->execute([$id, $hid]);
            $changed += $del->rowCount();
        }
    }

    if ($changed > 0) {
        log_activity((int) $_SESSION['user_id'], ($mark ? 'Marked ' : 'Unmarked ') . $changed . ' household(s) surveyed in round #' . $id);
    }
    $skipped = count($ids) - $changed;
    $text = ($mark ? 'Marked ' : 'Unmarked ') . $changed . ' household' . ($changed === 1 ? '' : 's') . '.'
        . ($skipped > 0 ? ' ' . $skipped . ($mark ? ' were already marked or are not part of the round.' : ' had no mark.') : '');
    redirect($back, $text, $changed > 0 ? 'success' : 'info');
}

function handle_close(): void
{
    global $pdo;

    $round = survey_round_find($pdo, (int) ($_GET['id'] ?? 0));
    if (!$round) {
        http_response_code(404);
        die('Round not found.');
    }
    $id = (int) $round['id'];

    // Freeze the aggregates, then close, guarded on still being Open so two
    // people closing at once cannot both win.
    $snapshot = survey_round_snapshot($pdo, $id);
    $stmt = $pdo->prepare(
        "UPDATE survey_rounds SET status = ?, frozen_data = ?, closed_by = ?, closed_at = NOW(), date_modified = NOW()
         WHERE id = ? AND status = ?"
    );
    $stmt->execute([SURVEY_ROUND_CLOSED, json_encode($snapshot), (int) $_SESSION['user_id'], $id, SURVEY_ROUND_OPEN]);

    if ($stmt->rowCount() === 0) {
        redirect(round_page($id), 'This round is already closed.', 'error');
    }

    $t = $snapshot['total'];
    log_activity((int) $_SESSION['user_id'], "Closed survey round #$id (" . $t['surveyed'] . ' of ' . $t['households'] . ' households surveyed)');
    redirect(round_page($id), 'Round closed. The totals are now fixed.', 'success');
}
