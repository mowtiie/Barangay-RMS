<?php
/**
 * =====================================================================
 * CBMR CONTROLLER  modules/admin/cbmr/controller.php
 * =====================================================================
 * All writes for the quarterly CBMR (includes/cbmr.php), dispatched by
 * ?action=:
 *
 *   create   start a draft for a quarter that has begun        cbmr.edit
 *   save     keep the typed totals, still a draft              cbmr.edit
 *   submit   check every total is entered, freeze the counted  cbmr.submit
 *            figures next to them, lock the report
 *   reopen   a submitted report goes back to Draft; a reason   cbmr.reopen
 *            is required and logged
 *
 * Each case re-checks its own permission (CSRF first). Every write logs to
 * the Audit Trail with the quarter and report id only: the report holds
 * totals, never anyone's name or health condition.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/cbmr.php';

require_login();

$index = BASE_URL . '/modules/admin/cbmr/index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $index);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

switch ($_GET['action'] ?? '') {
    case 'create':
        require_permission('cbmr.edit');
        handle_create();
        break;
    case 'save':
        require_permission('cbmr.edit');
        handle_save(false);
        break;
    case 'submit':
        require_permission('cbmr.submit');
        handle_save(true);
        break;
    case 'reopen':
        require_permission('cbmr.reopen');
        handle_reopen();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/** The report in ?id=, or a 404. */
function cbmr_find_report(): array
{
    global $pdo;
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM cbmr_reports WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $report = $stmt->fetch();
    if (!$report) {
        http_response_code(404);
        die('Report not found.');
    }
    return $report;
}

function handle_create(): void
{
    global $pdo, $index;

    $year = (int) ($_POST['year'] ?? 0);
    $quarter = (int) ($_POST['quarter'] ?? 0);
    $this_year = (int) date('Y');

    if ($quarter < 1 || $quarter > 4 || $year < $this_year - 5 || $year > $this_year) {
        redirect($index, 'Please choose a valid quarter.', 'error');
    }
    if (!cbmr_period_started($year, $quarter)) {
        redirect($index, 'That quarter has not started yet. A report can be started from its first day.', 'error');
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO cbmr_reports (report_year, report_quarter, status, created_by, date_added) VALUES (?, ?, ?, ?, NOW())');
        $stmt->execute([$year, $quarter, CBMR_STATUS_DRAFT, (int) $_SESSION['user_id']]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {   // the unique quarter key: someone already started it
            redirect($index, 'A report for ' . cbmr_quarter_label($year, $quarter) . ' already exists.', 'error');
        }
        error_log('Create CBMR failed: ' . $e->getMessage());
        redirect($index, 'Something went wrong while starting the report. Please try again.', 'error');
    }

    $id = (int) $pdo->lastInsertId();
    log_activity((int) $_SESSION['user_id'], "Started CBMR #$id for " . cbmr_quarter_label($year, $quarter));
    redirect(BASE_URL . '/modules/admin/cbmr/form.php?id=' . $id, 'Report started. Enter the totals and save as you go.', 'success');
}

/** Save the typed totals; with $submit, also lock the report if every total is entered. */
function handle_save(bool $submit): void
{
    global $pdo;

    $report = cbmr_find_report();
    $id = (int) $report['id'];
    $form = BASE_URL . '/modules/admin/cbmr/form.php?id=' . $id;
    $label = cbmr_quarter_label((int) $report['report_year'], (int) $report['report_quarter']);

    if ($report['status'] !== CBMR_STATUS_DRAFT) {
        redirect(BASE_URL . '/modules/admin/cbmr/view.php?id=' . $id, 'This report is already submitted. Reopen it to change it.', 'error');
    }

    // Keep whatever valid totals were typed even when something else is wrong,
    // so a failed submit never loses the BHW's work.
    [$format_errors, $typed] = cbmr_validate_typed($_POST, false);
    if ($format_errors) {
        flash_form_errors($format_errors, $_POST);
        redirect($form);
    }

    $json = json_encode($typed);
    $pdo->prepare("UPDATE cbmr_reports SET typed_data = ?, date_modified = NOW() WHERE id = ? AND status = ?")
        ->execute([$json, $id, CBMR_STATUS_DRAFT]);

    if (!$submit) {
        log_activity((int) $_SESSION['user_id'], "Saved CBMR #$id draft ($label)");
        redirect($form, 'Draft saved.', 'success');
    }

    [$missing] = cbmr_validate_typed($_POST, true);
    if ($missing) {
        flash_form_errors(array_merge(['Your totals were saved, but the report cannot be submitted yet:'], $missing), $_POST);
        redirect($form);
    }

    $frozen = json_encode(['as_of' => date('Y-m-d'), 'derived' => cbmr_derived($pdo)]);
    $late = date('Y-m-d') > cbmr_due_date((int) $report['report_year'], (int) $report['report_quarter']) ? 1 : 0;

    $stmt = $pdo->prepare(
        "UPDATE cbmr_reports
         SET status = ?, frozen_data = ?, submitted_by = ?, submitted_at = NOW(), was_late = ?, date_modified = NOW()
         WHERE id = ? AND status = ?"
    );
    $stmt->execute([CBMR_STATUS_SUBMITTED, $frozen, (int) $_SESSION['user_id'], $late, $id, CBMR_STATUS_DRAFT]);

    if ($stmt->rowCount() === 0) {
        redirect($form, 'Someone else submitted this report in the meantime.', 'error');
    }

    log_activity((int) $_SESSION['user_id'], "Submitted CBMR #$id ($label)" . ($late ? ', late' : ''));
    redirect(BASE_URL . '/modules/admin/cbmr/view.php?id=' . $id, 'Report submitted and locked.', 'success');
}

function handle_reopen(): void
{
    global $pdo;

    $report = cbmr_find_report();
    $id = (int) $report['id'];
    $view = BASE_URL . '/modules/admin/cbmr/view.php?id=' . $id;
    $label = cbmr_quarter_label((int) $report['report_year'], (int) $report['report_quarter']);

    $reason = trim((string) ($_POST['reason'] ?? ''));
    if (mb_strlen($reason) < 5 || mb_strlen($reason) > 200) {
        redirect($view, 'Please give a reason for reopening, between 5 and 200 characters.', 'error');
    }

    $stmt = $pdo->prepare(
        "UPDATE cbmr_reports
         SET status = ?, frozen_data = NULL, submitted_by = NULL, submitted_at = NULL, was_late = 0, date_modified = NOW()
         WHERE id = ? AND status = ?"
    );
    $stmt->execute([CBMR_STATUS_DRAFT, $id, CBMR_STATUS_SUBMITTED]);

    if ($stmt->rowCount() === 0) {
        redirect($view, 'This report is not submitted, so there is nothing to reopen.', 'error');
    }

    log_activity((int) $_SESSION['user_id'], "Reopened CBMR #$id ($label)  reason: $reason");
    redirect(BASE_URL . '/modules/admin/cbmr/form.php?id=' . $id, 'Report reopened. Correct it, then submit again.', 'success');
}
