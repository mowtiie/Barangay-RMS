<?php
/**
 * All writes for survey rounds (includes/survey-rounds.php), by ?action=: open and close
 * (survey_rounds.manage; close also the Head BHW), mark and unmark (survey_rounds.mark), household ranges (Head BHW only). Each
 * case re-checks its permission after CSRF.
 * Marks can only change while the round is Open, and only for households that count (an active member,
 * not archived). Audit rows carry round and household counts and ids only, no names.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey-rounds.php';
require_once __DIR__ . '/../../../includes/field-work.php';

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
        require_permission('survey_rounds.view');
        if (!has_permission('survey_rounds.manage')) {
            require_head_bhw($pdo);
        }
        handle_close();
        break;
    case 'range_add':
        require_permission('survey_rounds.view');
        require_head_bhw($pdo);
        handle_range_add();
        break;
    case 'range_delete':
        require_permission('survey_rounds.view');
        require_head_bhw($pdo);
        handle_range_delete();
        break;
    case 'fw_save':
        require_permission('survey_rounds.view');
        handle_fieldwork_save();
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
        redirect($index, 'A round is already scheduled. Close it before scheduling another.', 'error');
    }

    $pdo->prepare('INSERT INTO survey_rounds (name, start_date, target_end_date, status, created_by, date_added) VALUES (?, ?, ?, ?, ?, NOW())')
        ->execute([$name, $start, $end, SURVEY_ROUND_OPEN, (int) $_SESSION['user_id']]);
    $id = (int) $pdo->lastInsertId();

    log_activity((int) $_SESSION['user_id'], "Scheduled census round #$id: $name");
    redirect(round_page($id), 'Round scheduled. Mark each household as it is counted.', 'success');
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
        log_activity((int) $_SESSION['user_id'], ($mark ? 'Marked ' : 'Unmarked ') . $changed . ' household(s) counted in round #' . $id);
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
    log_activity((int) $_SESSION['user_id'], "Closed census round #$id (" . $t['surveyed'] . ' of ' . $t['households'] . ' households counted)');
    redirect(round_page($id), 'Round closed. The totals are now fixed.', 'success');
}

function fieldwork_page(int $round_id, int $household_id = 0): string
{
    return BASE_URL . '/modules/admin/survey-rounds/fieldwork.php?id=' . $round_id . ($household_id > 0 ? '&household=' . $household_id : '');
}

/**
 * One household visit: facilities (households.edit), member changes as Pending roster submissions
 * (survey_review.intake) and, if asked, the surveyed mark (survey_rounds.mark). Each part is checked
 * on its own, so a role that lacks one still saves the others.
 */
function handle_fieldwork_save(): void
{
    global $pdo;

    $round = survey_round_find($pdo, (int) ($_GET['id'] ?? 0));
    if (!$round) {
        http_response_code(404);
        die('Round not found.');
    }
    $round_id = (int) $round['id'];
    $household_id = (int) ($_POST['household_id'] ?? 0);
    $visit = fieldwork_page($round_id, $household_id);

    if ($round['status'] !== SURVEY_ROUND_OPEN) {
        redirect(fieldwork_page($round_id), 'This round is closed, so it can no longer be changed.', 'error');
    }
    $household = fieldwork_household($pdo, $household_id);
    if (!$household) {
        redirect(fieldwork_page($round_id), 'That household is not part of this round.', 'error');
    }

    $can_facilities = has_permission('households.edit');
    $can_members = has_permission('survey_review.intake');
    $mark = !empty($_POST['mark']) && has_permission('survey_rounds.mark');

    $errors = [];
    $facilities = null;
    if ($can_facilities) {
        $facilities = [
            'toilet_type'      => household_facility_value($_POST['toilet_type'] ?? '', HOUSEHOLD_TOILET_TYPES, 'toilet type', $errors),
            'water_source'     => household_facility_value($_POST['water_source'] ?? '', HOUSEHOLD_WATER_SOURCES, 'water source', $errors),
            'garbage_disposal' => household_facility_value($_POST['garbage_disposal'] ?? '', HOUSEHOLD_GARBAGE_DISPOSALS, 'garbage disposal', $errors),
        ];
    }

    // Facilities changed by someone else while this form was open: merge by field, stop on a real clash.
    $old_for_form = $_POST;
    $fac_merged = false;
    if ($facilities !== null) {
        $base_fac = isset($_POST['base_fac']) && is_string($_POST['base_fac']) ? json_decode($_POST['base_fac'], true) : null;
        $current_fac = array_intersect_key($household, FIELDWORK_FACILITY_COLUMNS);
        if (is_array($base_fac) && $base_fac != $current_fac) {
            [$facilities, $fac_conflicts] = fieldwork_merge_facilities($base_fac, $current_fac, $facilities);
            $old_for_form = array_merge($_POST, array_map(static fn ($v) => $v ?? '', $facilities));
            $fac_merged = true;
            if ($fac_conflicts) {
                $errors[] = 'Nothing was saved. Someone else changed the toilet, water or garbage of this household while you were filling it in, and you chose different answers:';
                foreach ($fac_conflicts as $c) {
                    $errors[] = $c['label'] . ': saved answer is ' . ($c['saved'] ?? 'not recorded') . ', you chose ' . ($c['mine'] ?? 'not recorded') . '.';
                }
                $errors[] = 'The boxes now show your choice for those lines. Check them, then save again.';
            }
        }
    }

    $members = fieldwork_members($pdo, $household_id);
    $changes = [];
    if ($can_members) {
        [$member_errors, $changes] = fieldwork_member_changes($members, (array) ($_POST['m'] ?? []));
        $errors = array_merge($errors, $member_errors);
    }

    if ($errors) {
        flash_form_errors($errors, $old_for_form);
        redirect($visit);
    }

    $staff_id = (int) $_SESSION['user_id'];
    $notes = [];

    try {
        if ($facilities !== null) {
            // A blank choice never erases a fact already on file.
            $merged = [];
            $changed = false;
            foreach ($facilities as $col => $value) {
                $merged[$col] = $value ?? $household[$col];
                $changed = $changed || ($value !== null && $value !== $household[$col]);
            }
            if ($changed) {
                $pdo->prepare('UPDATE households SET toilet_type = ?, water_source = ?, garbage_disposal = ?, facilities_updated_at = NOW(), date_modified = NOW() WHERE id = ?')
                    ->execute([$merged['toilet_type'], $merged['water_source'], $merged['garbage_disposal'], $household_id]);
                log_activity($staff_id, "Field work: updated facilities of household #$household_id");
                $notes[] = $fac_merged ? 'facilities saved and combined with the changes someone else had just made' : 'facilities saved';
            }
        }

        $sent = 0;
        $skipped = [];
        $by_id = [];
        foreach ($members as $m) {
            $by_id[(int) $m['id']] = $m;
        }
        $ins = $pdo->prepare(
            'INSERT INTO survey_submissions (resident_id, submitted_via, submitted_data, verification_status, date_added)
             VALUES (NULL, ?, ?, ?, NOW())'
        );
        foreach ($changes as $rid => $diff) {
            $m = $by_id[$rid];
            $data = [
                'firstname' => $m['firstname'], 'midname' => $m['midname'], 'lastname' => $m['lastname'],
                'dob' => $m['dob'], 'gender' => $m['gender'],
            ] + $diff + ['_household_id' => $household_id, '_reported_by' => FIELDWORK_REPORTED_BY];

            if (find_pending_survey_duplicate($pdo, $data)) {
                $skipped[] = trim($m['firstname'] . ' ' . $m['lastname']);
                continue;
            }
            $ins->execute([SURVEY_VIA_BHW, json_encode($data, JSON_UNESCAPED_UNICODE), VERIFICATION_PENDING]);
            $sent++;
            log_activity($staff_id, 'Field work: proposed a change for resident #' . $rid . ' (census submission #' . $pdo->lastInsertId() . ')');
        }
        if ($sent > 0) {
            $notes[] = $sent . ' member change' . ($sent === 1 ? '' : 's') . ' sent to the Secretary for review';
        }
        if ($skipped) {
            $notes[] = 'not sent because a change is already waiting: ' . implode(', ', $skipped);
        }

        if ($mark) {
            $stmt = $pdo->prepare('INSERT IGNORE INTO survey_round_households (round_id, household_id, surveyed_by, surveyed_at) VALUES (?, ?, ?, NOW())');
            $stmt->execute([$round_id, $household_id, $staff_id]);
            if ($stmt->rowCount() > 0) {
                log_activity($staff_id, "Marked 1 household(s) counted in round #$round_id");
            }
            $notes[] = 'household ' . $household['household_number'] . ' marked counted';
        }
    } catch (PDOException $e) {
        error_log('Field work save failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect($visit);
    }

    $text = $notes ? ucfirst(implode('; ', $notes)) . '.' : 'Nothing needed saving.';
    if ($mark) {
        $mine_only = array_filter(round_coverage($pdo, $round_id), static fn ($r) => (int) $r['user_id'] === $staff_id) ? $staff_id : null;
        $next = fieldwork_next_pending($pdo, $round_id, $household_id, (string) ($_POST['sitio'] ?? ''), $mine_only);
        redirect(fieldwork_page($round_id, $next ?? 0), $text . ($next ? ' Here is the next household.' : ' No households are left to visit.'), 'success');
    }
    redirect($visit, $text, $notes ? 'success' : 'info');
}

function assign_page(int $round_id): string
{
    return BASE_URL . '/modules/admin/survey-rounds/assign.php?id=' . $round_id;
}

/** Give a staff member a range of household numbers (optionally within one sitio) in an open round. */
function handle_range_add(): void
{
    global $pdo;

    $round = survey_round_find($pdo, (int) ($_GET['id'] ?? 0));
    if (!$round) {
        http_response_code(404);
        die('Round not found.');
    }
    $id = (int) $round['id'];
    if ($round['status'] !== SURVEY_ROUND_OPEN) {
        redirect(assign_page($id), 'This round is closed, so its households can no longer be given out.', 'error');
    }

    $user_id = (int) ($_POST['user_id'] ?? 0);
    if (!isset(assignable_staff($pdo)[$user_id])) {
        flash_form_errors(['Please choose who will cover these households.'], $_POST);
        redirect(assign_page($id));
    }
    [$sitio, $sitio_error] = sitio_resolve($pdo, $_POST['sitio'] ?? '', null);
    $from_raw = trim((string) ($_POST['number_from'] ?? ''));
    $to_raw = trim((string) ($_POST['number_to'] ?? ''));
    if (!ctype_digit($from_raw) || !ctype_digit($to_raw)) {
        $problem = 'Household numbers must be whole numbers from 1 to 999999.';
    } else {
        $problem = $sitio_error ?? range_error(round_ranges($pdo, $id), $sitio, (int) $from_raw, (int) $to_raw);
    }
    if ($problem) {
        flash_form_errors([$problem], $_POST);
        redirect(assign_page($id));
    }

    $pdo->prepare('INSERT INTO survey_round_ranges (round_id, user_id, sitio, number_from, number_to, created_by) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$id, $user_id, $sitio, (int) $from_raw, (int) $to_raw, (int) $_SESSION['user_id']]);
    log_activity((int) $_SESSION['user_id'], 'Gave out household range #' . (int) $pdo->lastInsertId() . " in round #$id");
    redirect(assign_page($id), 'Households given out.', 'success');
}

function handle_range_delete(): void
{
    global $pdo;

    $round = survey_round_find($pdo, (int) ($_GET['id'] ?? 0));
    if (!$round || $round['status'] !== SURVEY_ROUND_OPEN) {
        redirect(BASE_URL . '/modules/admin/survey-rounds/index.php', 'That round is closed or could not be found.', 'error');
    }
    $id = (int) $round['id'];
    $range_id = (int) ($_POST['range_id'] ?? 0);
    $stmt = $pdo->prepare('DELETE FROM survey_round_ranges WHERE id = ? AND round_id = ?');
    $stmt->execute([$range_id, $id]);
    if ($stmt->rowCount() > 0) {
        log_activity((int) $_SESSION['user_id'], "Removed household range #$range_id from round #$id");
    }
    redirect(assign_page($id), $stmt->rowCount() > 0 ? 'Range removed.' : 'That range could not be found.', $stmt->rowCount() > 0 ? 'success' : 'info');
}
