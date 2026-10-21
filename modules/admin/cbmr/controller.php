<?php
/**
 * All writes for the quarterly CBMR (includes/cbmr.php), by ?action=: create (cbmr.edit), save
 * (cbmr.edit), submit (cbmr.submit: needs every total entered, freezes the counted figures, locks the
 * report) and reopen (cbmr.reopen: back to Draft, a reason is required and logged). Each case
 * re-checks its own permission after CSRF.
 * Audit rows carry the quarter and report id only: the report holds totals, never a name or a health
 * condition.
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

    // Someone else saved this draft after the form was opened? Merge line by line; stop on a real clash.
    $merge_note = '';
    $base = isset($_POST['base_json']) && is_string($_POST['base_json']) ? json_decode($_POST['base_json'], true) : null;
    $saved_now = json_decode((string) $report['typed_data'], true) ?: [];
    if (is_array($base) && $base != $saved_now) {
        [$typed, $conflicts] = cbmr_merge_typed($base, $saved_now, $typed);
        $saver = cbmr_last_saver($pdo, $id);
        $who = $saver ? $saver['name'] . ' at ' . format_date($saver['when'], 'M j, g:i A') : 'someone else';
        if ($conflicts) {
            $errors = ['Nothing was saved. ' . ucfirst($who) . ' saved this draft while you were editing it, and you both typed different numbers for:'];
            foreach ($conflicts as $c) {
                $errors[] = '"' . $c['label'] . '": saved total is ' . ($c['saved'] ?? 'empty') . ', you typed ' . ($c['mine'] ?? 'empty') . '.';
            }
            $errors[] = 'The boxes below show your number for those lines and the saved numbers for everything else. Check them, then press Save draft again.';
            flash_form_errors($errors, ['typed' => $typed]);
            redirect($form);
        }
        $merge_note = ' Your changes were combined with those saved by ' . $who . '.';
    }

    $json = json_encode($typed);
    $pdo->prepare("UPDATE cbmr_reports SET typed_data = ?, date_modified = NOW() WHERE id = ? AND status = ?")
        ->execute([$json, $id, CBMR_STATUS_DRAFT]);

    if (!$submit) {
        log_activity((int) $_SESSION['user_id'], "Saved CBMR #$id draft ($label)");
        redirect($form, 'Draft saved.' . $merge_note, 'success');
    }

    [$missing] = cbmr_validate_typed(['typed' => $typed], true);
    if ($missing) {
        flash_form_errors(array_merge(['Your totals were saved, but the report cannot be submitted yet:'], $missing), ['typed' => $typed]);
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
    redirect(BASE_URL . '/modules/admin/cbmr/view.php?id=' . $id, 'Report submitted and locked.' . $merge_note, 'success');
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

    log_activity((int) $_SESSION['user_id'], "Reopened CBMR #$id ($label), reason: $reason");
    redirect(BASE_URL . '/modules/admin/cbmr/form.php?id=' . $id, 'Report reopened. Correct it, then submit again.', 'success');
}
