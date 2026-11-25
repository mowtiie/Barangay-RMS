<?php
/**
 * All writes for the survey review, by ?action=: decide (verify or reject), bulk_verify, intake and the three decisions on a
 * possible duplicate held in survey_duplicates (dup_release, dup_merge, dup_reject; each first moves the entry into the review
 * queue, then merges or rejects it through handle_decide()).
 * - verify merges a Pending submission into resident_records: INSERT a new row or UPDATE the matched
 *   one, the reviewer's explicit choice, never guessed. reject never touches resident_records.
 * - intake is a BHW submitting ON BEHALF of a resident visited in person (submitted_via
 *   'BHW-Assisted').
 * - decide needs survey_review.decide (the Secretary): a BHW must not approve their own intake
 *   straight into resident_records. intake needs survey_review.intake.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';
require_once __DIR__ . '/../../../includes/field-work.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/survey-review/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'decide':
        // Verifying/rejecting a survey merges data into resident_records,
        // which is the Secretary's job to finalize, NOT the BHW who
        // collected it. Distinct 'decide' vs 'intake' permission keys.
        require_permission('survey_review.decide');
        handle_decide();
        break;
    case 'bulk_verify':
        // Same permission as a single decision: it writes to resident_records.
        require_permission('survey_review.decide');
        handle_bulk_verify();
        break;
    case 'dup_release':
    case 'dup_merge':
    case 'dup_reject':
        require_permission('survey_review.decide');
        handle_duplicate(substr($action, 4));
        break;
    case 'approve_visit':
        require_permission('survey_review.decide');
        handle_approve_visit();
        break;
    case 'intake':
        require_permission('survey_review.intake');
        handle_intake();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/**
 * A decision on a waiting possible duplicate. All three first move the entry into the normal review queue
 * (survey_release_duplicate(): Pending, original date, the temporary row closed). "release" stops there; "merge" then
 * verifies it into the matching resident and "reject" rejects it with the reason, both through handle_decide().
 */
function handle_duplicate(string $how): void
{
    global $pdo;

    $dup_id = (int) ($_POST['id'] ?? 0);
    $staff_id = (int) $_SESSION['user_id'];
    $back = 'duplicate.php?id=' . $dup_id;

    $stmt = $pdo->prepare("SELECT submitted_data FROM survey_duplicates WHERE id = ? AND status = 'Waiting'");
    $stmt->execute([$dup_id]);
    $row = $stmt->fetch();
    if (!$row) {
        redirect('duplicates.php', 'This entry was already decided.', 'error');
    }
    $data = json_decode((string) $row['submitted_data'], true) ?: [];

    if ($how === 'reject' && trim((string) ($_POST['reason'] ?? '')) === '') {
        redirect($back, 'Please provide a reason for rejecting this entry.', 'error');
    }
    if ($how === 'merge' && !find_matching_resident($pdo, $data)) {
        redirect($back, 'No matching resident record could be found. Send it to the review queue instead.', 'error');
    }

    $resolution = match ($how) {
        'merge'  => 'Merged into an existing resident',
        'reject' => 'Rejected as a duplicate',
        default  => 'Not a duplicate',
    };

    try {
        $pdo->beginTransaction();
        $new_id = survey_release_duplicate($pdo, $dup_id, $staff_id, $resolution);
        if ($new_id === null) {
            $pdo->rollBack();
            redirect('duplicates.php', 'This entry was already decided by someone else.', 'error');
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Possible duplicate decision failed: ' . $e->getMessage());
        redirect($back, 'Something went wrong. Please try again.', 'error');
    }

    log_activity($staff_id, "Possible duplicate #$dup_id: $resolution (census submission #$new_id)");

    if ($how === 'release') {
        redirect('review.php?id=' . $new_id, 'Moved to the review queue. Decide it here like any other entry.', 'success');
    }

    $_POST['id'] = $new_id;
    $_POST['decision'] = $how === 'merge' ? 'verify' : 'reject';
    $_POST['merge_mode'] = 'existing';
    handle_decide();
}
function handle_decide(): void
{
    global $pdo;

    $id = (int) ($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? '';

    if ($id <= 0 || !in_array($decision, ['verify', 'reject'], true)) {
        redirect('index.php', 'Invalid request.', 'error');
    }

    // Re-fetch and re-check status (not just trust the hidden id field)
    //  protects against two reviewers opening the same submission and
    // both submitting a decision, same guard resident-verification's
    // controller uses: only the first UPDATE below actually matches a
    // Pending row.
    $stmt = $pdo->prepare('SELECT * FROM survey_submissions WHERE id = ?');
    $stmt->execute([$id]);
    $submission = $stmt->fetch();

    if (!$submission) {
        redirect('index.php', 'Census submission not found.', 'error');
    }
    if ($submission['verification_status'] !== VERIFICATION_PENDING) {
        redirect('index.php', 'This submission was already decided.', 'error');
    }

    $data = json_decode($submission['submitted_data'], true) ?: [];
    $staff_id = (int) $_SESSION['user_id'];

    if ($decision === 'reject') {
        $reason = trim($_POST['reason'] ?? '');
        if ($reason === '') {
            redirect('review.php?id=' . $id, 'Please provide a reason for rejecting this submission.', 'error');
        }

        // The reason is also kept on the submission (submitted_data._review_note,
        // like _photo, so no schema change): an online submitter sees it on
        // their Survey page so they know what to correct.
        $update = $pdo->prepare(
            "UPDATE survey_submissions
             SET verification_status = 'Rejected', verified_by = ?, verified_date = NOW(),
                 submitted_data = JSON_SET(JSON_REMOVE(submitted_data, '$._photo'), '$._review_note', ?)
             WHERE id = ? AND verification_status = 'Pending'"
        );
        $update->execute([$staff_id, mb_substr($reason, 0, 500), $id]);

        if ($update->rowCount() > 0) {
            survey_photo_delete($data['_photo'] ?? null); // a rejected submission's photo is never used
            log_activity($staff_id, "Rejected census submission #$id, reason: $reason");
            survey_notify_submitter($pdo, $submission, 'Your census submission was not approved. Reason: ' . $reason . ' Open the Census page to correct it and submit again.');
            redirect('index.php', 'Submission rejected.', 'success');
        }
        redirect('index.php', 'This submission was already decided by someone else.', 'error');
    }

    // --- decision === 'verify' -----------------------------------------
    $merge_mode = $_POST['merge_mode'] ?? '';
    if (!in_array($merge_mode, ['new', 'existing'], true)) {
        redirect('review.php?id=' . $id, 'Please choose whether this is a new resident or an update to an existing one.', 'error');
    }

    // The candidate is RE-DERIVED here, never trusted from a posted id 
    // a reviewer choosing "existing" can only ever land on whatever
    // find_matching_resident() independently finds for THIS submission's
    // own data, exactly what review.php showed them.
    $own = survey_own_resident($pdo, $submission, $data);
    if ($own && $merge_mode === 'new') {
        redirect('review.php?id=' . $id, 'This resident already has a record. Their census updates it; it cannot be added as a new resident.', 'error');
    }
    $match = $merge_mode === 'existing' ? ($own ?? find_matching_resident($pdo, $data)) : null;
    if ($merge_mode === 'existing' && !$match) {
        redirect('review.php?id=' . $id, 'No matching resident record could be found. Choose "genuinely new resident" instead.', 'error');
    }

    // One Head per household: refuse before anything is written.
    if (($head_error = survey_head_conflict($pdo, $data, $match)) !== null) {
        redirect('review.php?id=' . $id, $head_error, 'error');
    }

    $fields = array_keys(survey_field_labels());

    // ID photo (2026-10): only used when the reviewer ticked that they
    // checked it. Copied into uploads/resident-ids/ BEFORE the transaction
    // (a file can't roll back); the copy is removed again if the merge fails.
    $survey_photo = $data['_photo'] ?? null;
    $new_photo = null;
    if ($survey_photo && !empty($_POST['use_photo'])) {
        $new_photo = survey_photo_promote($survey_photo);
        if ($new_photo === null) {
            redirect('review.php?id=' . $id, 'The submitted photo could not be copied. Untick "use this photo" to continue without it.', 'error');
        }
    }

    try {
        $pdo->beginTransaction();

        if ($merge_mode === 'existing') {
            $target_id = (int) $match['id'];
            // survey_update_fields(): an old pending survey without the census extras must not blank them on the record.
            $upd_fields = survey_update_fields($data);
            $set = implode(', ', array_map(fn ($f) => "$f = ?", $upd_fields));
            $update = $pdo->prepare("UPDATE resident_records SET $set, date_modified = NOW() WHERE id = ?");
            $update->execute([...array_map(fn ($f) => survey_save_value($data, $f), $upd_fields), $target_id]);
        } else {
            $cols = implode(', ', $fields);
            $placeholders = implode(', ', array_fill(0, count($fields), '?'));
            // No household_id/username/password/image/vaccination_status
            // here, the survey doesn't collect them, so a brand-new row
            // from it is an offline-style census record with no portal
            // login, same shape as a BHW/Secretary-encoded resident
            // added directly through Resident Records.
            $insert = $pdo->prepare("INSERT INTO resident_records ($cols, date_added) VALUES ($placeholders, NOW())");
            $insert->execute(array_map(fn ($f) => survey_save_value($data, $f), $fields));
            $target_id = (int) $pdo->lastInsertId();
        }

        // Household the BHW pinned at intake (2026-10). Re-validated here:
        // it must still exist and be active.
        $household_id = (int) ($data['_household_id'] ?? 0);
        if ($household_id > 0) {
            $hh = $pdo->prepare('SELECT 1 FROM households WHERE id = ? AND archive IS NULL');
            $hh->execute([$household_id]);
            if ($hh->fetchColumn()) {
                $pdo->prepare('UPDATE resident_records SET household_id = ?, date_modified = NOW() WHERE id = ?')
                    ->execute([$household_id, $target_id]);
            }
        }

        if ($new_photo !== null) {
            // The old photo file (if any) is left on disk, same as editing
            // a photo in Resident Records: older Barangay IDs still point at it.
            $pdo->prepare('UPDATE resident_records SET image = ?, date_modified = NOW() WHERE id = ?')
                ->execute([$new_photo, $target_id]);
        }

        $update = $pdo->prepare(
            "UPDATE survey_submissions
             SET resident_id = ?, verification_status = 'Verified', verified_by = ?, verified_date = NOW(),
                 submitted_data = JSON_REMOVE(submitted_data, '$._photo')
             WHERE id = ? AND verification_status = 'Pending'"
        );
        $update->execute([$target_id, $staff_id, $id]);

        if ($update->rowCount() === 0) {
            // Someone else decided this submission in the moment between
            // our SELECT above and this UPDATE, roll back the
            // resident_records write too, it would otherwise leave an
            // orphaned insert/update with nothing pointing at it.
            $pdo->rollBack();
            if ($new_photo !== null) {
                @unlink(dirname(__DIR__, 3) . '/uploads/' . $new_photo);
            }
            redirect('index.php', 'This submission was already decided by someone else.', 'error');
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($new_photo !== null) {
            @unlink(dirname(__DIR__, 3) . '/uploads/' . $new_photo);
        }
        error_log('Census verify/merge failed: ' . $e->getMessage());
        redirect('review.php?id=' . $id, 'Something went wrong while merging this submission. Please try again.', 'error');
    }

    // Used or not, the unreviewed original is no longer needed.
    survey_photo_delete($survey_photo);

    $verb = $merge_mode === 'existing' ? "updated resident #$target_id" : "added as new resident #$target_id";
    if ($new_photo !== null) {
        $verb .= ', ID photo approved';
    } elseif ($survey_photo) {
        $verb .= ', submitted photo not used';
    }
    log_activity($staff_id, "Verified census submission #$id  $verb");
    survey_notify_submitter($pdo, $submission, 'Your census submission was approved and added to the barangay records.');
    redirect('index.php', "Submission verified and $verb.", 'success');
}

/**
 * Verify several CLEAN submissions at once (2026-10), as new residents.
 * "Clean" is re-derived here for every selected row, never trusted from
 * the page: still Pending, no duplicate flag, nothing in resident_records
 * matches it, the required fields are present, and no ID photo is
 * attached (a photo needs a person to look at it and tick "use as ID
 * photo", which a bulk action can't do). Anything else is skipped and
 * stays in the queue for a normal Review, so a bulk click can never merge
 * into an existing record or approve an unseen photo.
 */
function handle_bulk_verify(): void
{
    global $pdo;

    $ids = array_values(array_unique(array_filter(
        array_map('intval', (array) ($_POST['ids'] ?? [])),
        static fn ($n) => $n > 0
    )));
    if (!$ids) {
        redirect('index.php', 'Nothing was selected.', 'error');
    }

    $staff_id = (int) $_SESSION['user_id'];
    $fields = array_keys(survey_field_labels());
    $cols = implode(', ', $fields);
    $placeholders = implode(', ', array_fill(0, count($fields), '?'));

    $verified = 0;
    $skipped = ['flagged' => 0, 'household' => 0, 'photo' => 0, 'incomplete' => 0, 'decided' => 0];

    $stmt = $pdo->prepare('SELECT * FROM survey_submissions WHERE id = ?');
    $insert = $pdo->prepare("INSERT INTO resident_records ($cols, date_added) VALUES ($placeholders, NOW())");
    $hh = $pdo->prepare('SELECT 1 FROM households WHERE id = ? AND archive IS NULL');
    $set_household = $pdo->prepare('UPDATE resident_records SET household_id = ? WHERE id = ?');
    $upd = $pdo->prepare(
        "UPDATE survey_submissions
         SET resident_id = ?, verification_status = 'Verified', verified_by = ?, verified_date = NOW()
         WHERE id = ? AND verification_status = 'Pending'"
    );

    foreach ($ids as $id) {
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || $row['verification_status'] !== VERIFICATION_PENDING) {
            $skipped['decided']++;
            continue;
        }

        $data = json_decode($row['submitted_data'], true) ?: [];
        if (survey_is_roster($data)) {
            $skipped['household']++; // reported by someone else (household report): a person looks at it first
            continue;
        }
        if (survey_own_resident($pdo, $row, $data) || find_matching_resident($pdo, $data) || find_similar_residents($pdo, $data, null, false, 1) || survey_head_conflict($pdo, $data) !== null) {
            $skipped['flagged']++; // a second Head for the household needs a person to look at it too
            continue;
        }
        if (!empty($data['_photo'])) {
            $skipped['photo']++;
            continue;
        }
        if (empty($data['firstname']) || empty($data['lastname']) || empty($data['dob'])) {
            $skipped['incomplete']++;
            continue;
        }

        try {
            $pdo->beginTransaction();

            $insert->execute(array_map(fn ($f) => survey_save_value($data, $f), $fields));
            $target_id = (int) $pdo->lastInsertId();

            $household_id = (int) ($data['_household_id'] ?? 0);
            if ($household_id > 0) {
                $hh->execute([$household_id]);
                if ($hh->fetchColumn()) {
                    $set_household->execute([$household_id, $target_id]);
                }
            }

            $upd->execute([$target_id, $staff_id, $id]);
            if ($upd->rowCount() === 0) { // decided by someone else in the meantime
                $pdo->rollBack();
                $skipped['decided']++;
                continue;
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Bulk census verify #$id failed: " . $e->getMessage());
            $skipped['incomplete']++;
            continue;
        }

        log_activity($staff_id, "Verified census submission #$id, added as new resident #$target_id (bulk)");
        survey_notify_submitter($pdo, $row, 'Your census submission was approved and added to the barangay records.');
        $verified++;
    }

    $notes = [];
    foreach (['flagged' => 'possible duplicates', 'household' => 'reported by a household member', 'photo' => 'with an ID photo', 'incomplete' => 'incomplete or failed', 'decided' => 'already decided'] as $key => $label) {
        if ($skipped[$key] > 0) {
            $notes[] = "{$skipped[$key]} {$label}";
        }
    }
    $message = "Verified $verified submission" . ($verified === 1 ? '' : 's') . ' as new residents.'
        . ($notes ? ' Left in the queue for a normal review: ' . implode(', ', $notes) . '.' : '');
    redirect('index.php', $message, $verified > 0 ? 'success' : 'error');
}

/**
 * BHW (or Admin, per CLAUDE.md's "System Administrator: ... all
 * modules") encoding a survey on behalf of a resident visited in
 * person, MODULE_SPEC.md 1.1.3's "seniors / non-tech residents can
 * still be surveyed in person by a BHW." By default only the BHW holds
 * survey_review.intake (Secretary already has direct Resident Records
 * CRUD); the System Administrator can change that in the 2.8.4 matrix.
 */
function handle_intake(): void
{
    global $pdo;

    // Defense in depth, the 'intake' case already gated this, but a
    // direct call shouldn't bypass the permission (module 2.8.4).
    require_permission('survey_review.intake');

    // The BHW collects the roster in the field, so these are asked for here (the role only when the person is put in a household).
    $require = ['pob', 'education', 'employment'];
    if ((int) ($_POST['household_id'] ?? 0) > 0) {
        $require[] = 'role';
    }
    [$errors, $data] = validate_survey_input($_POST, null, true, $require);

    // Already waiting in the queue (online or another BHW entry)? Don't add a second copy.
    if (empty($errors)) {
        $waiting = find_pending_survey_duplicate($pdo, $data);
        if ($waiting) {
            $errors[] = 'A census for this person (same name and date of birth) is already waiting for review since '
                . format_date($waiting['date_added'], 'M j, Y') . '. Ask the Secretary to review or reject it first.';
        }
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect('bhw-intake.php');
    }

    // Optional ID photo taken at the visit (2026-10): unreviewed until the
    // Secretary decides, same as an online one (includes/survey.php).
    $photo = survey_photo_store($_FILES['photo'] ?? []);
    if (!$photo['ok']) {
        flash_form_errors([$photo['error'] . ' Choose the photo again, or leave it out.'], $_POST);
        redirect('bhw-intake.php');
    }
    if ($photo['path']) {
        $data['_photo'] = $photo['path'];
    }

    // Optional household (2026-10): kept in the submission's JSON as
    // _household_id and applied to the resident when the Secretary verifies
    // it (handle_decide). Only a real, active household is accepted, and
    // only from someone who may see the household list.
    $household_id = (int) ($_POST['household_id'] ?? 0);
    if ($household_id > 0 && has_permission('households.view')) {
        $h = $pdo->prepare('SELECT 1 FROM households WHERE id = ? AND archive IS NULL');
        $h->execute([$household_id]);
        if ($h->fetchColumn()) {
            $data['_household_id'] = $household_id;
        } else {
            survey_photo_delete($data['_photo'] ?? null);
            flash_form_errors(['That household could not be found. Pick one from the list.'], $_POST);
            redirect('bhw-intake.php');
        }
    } else {
        $household_id = 0;
    }

    // One Head per household: say so now, while the BHW is still at the door.
    if (($head_error = survey_head_conflict($pdo, $data)) !== null) {
        survey_photo_delete($data['_photo'] ?? null);
        flash_form_errors([$head_error], $_POST);
        redirect('bhw-intake.php');
    }

    try {
        $match = find_matching_resident($pdo, $data);
        $similar = find_similar_residents($pdo, $data, null, false, 1);

        $stored = survey_store_submission($pdo, $data, SURVEY_VIA_BHW, null);
        $dup_flag = $stored['table'] === 'duplicates';
        $new_id = $stored['id'];
        $full_name = trim($data['firstname'] . ' ' . $data['lastname']);

        // Unlike the resident-facing controller, this IS a staff-
        // initiated action (BHW/Admin have a real users.id), log it
        // normally.
        log_activity(
            (int) $_SESSION['user_id'],
            'BHW intake: submitted census ' . ($dup_flag ? 'possible duplicate #' : '#') . $new_id . ($dup_flag ? ' (held for the Secretary)' : '') . (isset($data['_photo']) ? ' (with ID photo)' : '')
        );

        // "Save and add another member": keep the household / sitio / house
        // number for the next one; a plain save ends the household.
        if (($_POST['then'] ?? '') === 'another') {
            $prev = $_SESSION['intake_ctx'] ?? null;
            $same_household = $prev && (int) ($prev['household_id'] ?? 0) === $household_id;
            $_SESSION['intake_ctx'] = [
                'household_id' => $household_id > 0 ? $household_id : '',
                'sitio'        => $data['sitio'] ?? '',
                'house_no'     => $data['house_no'] ?? '',
                'added'        => ($same_household ? (int) $prev['added'] : 0) + 1,
                'last'         => $full_name,
                'fw_round'     => (int) ($prev['fw_round'] ?? 0),
            ];
            redirect('bhw-intake.php?form=1', "Saved $full_name. Add the next member below." . ($similar || $match ? ' Note: someone similar is already on file, so the Secretary will compare them.' : ''), 'success');
        }
        $back_round = (int) ($_SESSION['intake_ctx']['fw_round'] ?? 0);
        unset($_SESSION['intake_ctx']);
        if ($back_round > 0 && $household_id > 0) {
            redirect(BASE_URL . '/modules/admin/survey-rounds/fieldwork.php?id=' . $back_round . '&household=' . $household_id, "Saved $full_name. It goes to the Secretary for review.", 'success');
        }

        redirect('index.php', "Census recorded for $full_name. It will still go through the same review as an online submission." . ($similar || $match ? ' Note: someone similar is already on file, so the Secretary will compare them.' : ''), 'success');
    } catch (PDOException $e) {
        survey_photo_delete($data['_photo'] ?? null);
        error_log('BHW census intake failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect('bhw-intake.php');
    }
}

/**
 * Approve the changes a BHW proposed during one household's visit (includes/field-work.php). Only
 * the safe ones go through, re-checked here for each: the person is found, still in the household,
 * and no second Head results. Anything else stays Pending for a normal Review. Changes that demote
 * a Head are applied first so a swap of heads in one visit works.
 */
function handle_approve_visit(): void
{
    global $pdo;

    $household_id = (int) ($_POST['household_id'] ?? 0);
    $round_id = (int) ($_POST['round_id'] ?? 0);
    $back = $round_id > 0 && $household_id > 0
        ? BASE_URL . '/modules/admin/survey-rounds/fieldwork.php?id=' . $round_id . '&household=' . $household_id
        : 'index.php';
    if ($household_id <= 0) {
        redirect('index.php', 'Invalid request.', 'error');
    }

    $staff_id = (int) $_SESSION['user_id'];
    $approved = 0;
    $left = 0;

    for ($pass = 0; $pass < 2; $pass++) {
        foreach (fieldwork_pending_changes($pdo, $household_id) as $c) {
            $becomes_head = ($c['data']['position_in_family'] ?? '') === 'Head';
            if ($pass === 0 && $becomes_head) {
                continue;
            }
            if (!$c['safe']) {
                continue;
            }
            $fields = survey_update_fields($c['data']);
            $set = implode(', ', array_map(static fn ($f) => "$f = ?", $fields));
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE resident_records SET $set, date_modified = NOW() WHERE id = ?")
                    ->execute([...array_map(static fn ($f) => survey_save_value($c['data'], $f), $fields), (int) $c['match']['id']]);
                $done = $pdo->prepare(
                    "UPDATE survey_submissions SET resident_id = ?, verification_status = 'Verified', verified_by = ?, verified_date = NOW()
                     WHERE id = ? AND verification_status = 'Pending'"
                );
                $done->execute([(int) $c['match']['id'], $staff_id, $c['id']]);
                if ($done->rowCount() === 0) {
                    $pdo->rollBack();
                    continue;
                }
                $pdo->commit();
                $approved++;
                log_activity($staff_id, 'Verified census submission #' . $c['id'] . ' from a field work visit, updated resident #' . (int) $c['match']['id']);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Approve visit changes failed: ' . $e->getMessage());
            }
        }
    }
    foreach (fieldwork_pending_changes($pdo, $household_id) as $c) {
        $left++;
    }

    $text = $approved . ' change' . ($approved === 1 ? '' : 's') . ' approved.'
        . ($left > 0 ? ' ' . $left . ' could not be approved in bulk and are still in Census Review for a closer look.' : '');
    redirect($back, $text, $approved > 0 ? 'success' : 'info');
}
