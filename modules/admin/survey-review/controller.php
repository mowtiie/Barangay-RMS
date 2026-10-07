<?php
/**
 * =====================================================================
 * SURVEY REVIEW CONTROLLER  modules/admin/survey-review/controller.php
 * =====================================================================
 * Every write for this module goes through here, dispatched by
 * ?action= the way every other module in this codebase does (see
 * modules/admin/residents/controller.php's reference comment):
 *   verify   approve a Pending submission, merge into resident_records
 *             (INSERT a new row, or UPDATE the matched one  reviewer's
 *             explicit choice, never guessed)
 *   reject   decline it; resident_records is never touched
 *   intake   BHW (or Admin) submitting a survey ON BEHALF of a
 *             resident visited in person (submitted_via='BHW-Assisted')
 *
 * The 'decide' action (verify/reject) is POST-only and reachable by
 * Admin/Secretary ONLY  CLAUDE.md: "Barangay Secretary ... Verifies
 * and finalizes resident data that BHWs collect." A BHW must not be
 * able to approve their own intake straight into resident_records.
 * 'intake' is BHW/Admin only  see its own role check below.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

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
        // which is the Secretary's job to finalize  NOT the BHW who
        // collected it. Distinct 'decide' vs 'intake' permission keys.
        require_permission('survey_review.decide');
        handle_decide();
        break;
    case 'intake':
        require_permission('survey_review.intake');
        handle_intake();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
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
        redirect('index.php', 'Survey submission not found.', 'error');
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
            log_activity($staff_id, "Rejected survey submission #$id  reason: $reason");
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
    $match = $merge_mode === 'existing' ? find_matching_resident($pdo, $data) : null;
    if ($merge_mode === 'existing' && !$match) {
        redirect('review.php?id=' . $id, 'No matching resident record could be found  choose "genuinely new resident" instead.', 'error');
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
            $set = implode(', ', array_map(fn ($f) => "$f = ?", $fields));
            $update = $pdo->prepare("UPDATE resident_records SET $set, date_modified = NOW() WHERE id = ?");
            $update->execute([...array_map(fn ($f) => $data[$f] ?? null, $fields), $target_id]);
        } else {
            $cols = implode(', ', $fields);
            $placeholders = implode(', ', array_fill(0, count($fields), '?'));
            // No household_id/username/password/image/vaccination_status
            // here  the survey doesn't collect them, so a brand-new row
            // from it is an offline-style census record with no portal
            // login, same shape as a BHW/Secretary-encoded resident
            // added directly through Resident Records.
            $insert = $pdo->prepare("INSERT INTO resident_records ($cols, date_added) VALUES ($placeholders, NOW())");
            $insert->execute(array_map(fn ($f) => $data[$f] ?? null, $fields));
            $target_id = (int) $pdo->lastInsertId();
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
            // our SELECT above and this UPDATE  roll back the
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
        error_log('Survey verify/merge failed: ' . $e->getMessage());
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
    log_activity($staff_id, "Verified survey submission #$id  $verb");
    redirect('index.php', "Submission verified and $verb.", 'success');
}

/**
 * BHW (or Admin, per CLAUDE.md's "System Administrator: ... all
 * modules") encoding a survey on behalf of a resident visited in
 * person  MODULE_SPEC.md 1.1.3's "seniors / non-tech residents can
 * still be surveyed in person by a BHW." By default only the BHW holds
 * survey_review.intake (Secretary already has direct Resident Records
 * CRUD); the System Administrator can change that in the 2.8.4 matrix.
 */
function handle_intake(): void
{
    global $pdo;

    // Defense in depth  the 'intake' case already gated this, but a
    // direct call shouldn't bypass the permission (module 2.8.4).
    require_permission('survey_review.intake');

    [$errors, $data] = validate_survey_input($_POST);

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

    try {
        $match = find_matching_resident($pdo, $data);

        $stmt = $pdo->prepare(
            'INSERT INTO survey_submissions
                (resident_id, submitted_via, submitted_data, duplicate_flag, verification_status, date_added)
             VALUES (NULL, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            SURVEY_VIA_BHW,
            json_encode($data, JSON_UNESCAPED_UNICODE),
            $match ? 1 : 0,
            VERIFICATION_PENDING,
        ]);

        $new_id = (int) $pdo->lastInsertId();
        $full_name = trim($data['firstname'] . ' ' . $data['lastname']);

        // Unlike the resident-facing controller, this IS a staff-
        // initiated action (BHW/Admin have a real users.id)  log it
        // normally.
        log_activity(
            (int) $_SESSION['user_id'],
            "BHW intake: submitted survey #$new_id" . ($match ? '  possible duplicate flagged' : '') . (isset($data['_photo']) ? ' (with ID photo)' : '')
        );

        redirect('index.php', "Survey recorded for $full_name. It will still go through the same review as an online submission.", 'success');
    } catch (PDOException $e) {
        survey_photo_delete($data['_photo'] ?? null);
        error_log('BHW survey intake failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect('bhw-intake.php');
    }
}
