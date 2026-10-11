<?php
/**
 * The resident side's only writer to survey_submissions and survey_duplicates. Validates, runs the duplicate/fraud check
 * (includes/survey.php), stores the raw answers as JSON (a possible duplicate waits in survey_duplicates) and stops: resident_records is NOT touched
 * here (modules/admin/survey-review/ merges after human review). One pending online survey per
 * resident: a resubmit replaces it.
 * No log_activity(): user_logs.user_id is NOT NULL with an FK to staff `users`, and a resident has no
 * row there. error_log() instead; the survey is logged for real when staff verify or reject it.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_resident_login();
require_feature('eservice.survey');  // System Administrator can switch this e-service off (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/resident/survey/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$own = $pdo->prepare('SELECT sitio FROM resident_records WHERE id = ?');
$own->execute([(int) $_SESSION['user_id']]);
[$errors, $data] = validate_survey_input($_POST, $own->fetchColumn() ?: null);

// Someone else's survey for this same person is already waiting (e.g. a BHW
// encoded them): refuse a second copy. The resident's own pending survey is
// not a duplicate; resubmitting updates it (below).
if (empty($errors)) {
    $waiting = find_pending_survey_duplicate($pdo, $data, (int) $_SESSION['user_id']);
    if ($waiting) {
        $errors[] = 'A census for this person was already submitted on ' . format_date($waiting['date_added'], 'M j, Y')
            . ' and is waiting for review. You don\'t need to submit another one.';
    }
}

if (!empty($errors)) {
    flash_form_errors($errors, $_POST);
    redirect(BASE_URL . '/modules/resident/survey/index.php');
}

// Optional ID photo (2026-10): stored unreviewed, path kept in the
// submission's JSON; a reviewer decides whether it's used (includes/survey.php).
$photo = survey_photo_store($_FILES['photo'] ?? []);
if (!$photo['ok']) {
    flash_form_errors([$photo['error'] . ' Choose the photo again, or leave it out.'], $_POST);
    redirect(BASE_URL . '/modules/resident/survey/index.php');
}
if ($photo['path']) {
    $data['_photo'] = $photo['path'];
}

try {
    $resident_id = (int) $_SESSION['user_id'];

    // One pending online census per resident: if they already have one waiting (in the review queue or held as a possible
    // duplicate), this submission REPLACES its answers instead of adding a second entry for staff to sort out. It keeps its
    // original date. Editing can also move it between the queue and the duplicates table, when the new answers do or no longer
    // look like a duplicate.
    $pdo->beginTransaction();
    $in_queue = $pdo->prepare(
        "SELECT id, submitted_data, date_added FROM survey_submissions
         WHERE submitted_by_resident_id = ? AND submitted_via = ? AND verification_status = ?
         ORDER BY id DESC LIMIT 1 FOR UPDATE"
    );
    $in_queue->execute([$resident_id, SURVEY_VIA_ONLINE, VERIFICATION_PENDING]);
    $queued = $in_queue->fetch() ?: null;

    $held_stmt = $pdo->prepare(
        "SELECT id, submitted_data, date_added FROM survey_duplicates
         WHERE submitted_by_resident_id = ? AND submitted_via = ? AND status = 'Waiting'
         ORDER BY id DESC LIMIT 1 FOR UPDATE"
    );
    $held_stmt->execute([$resident_id, SURVEY_VIA_ONLINE]);
    $held = $held_stmt->fetch() ?: null;

    $existing = $queued ?: $held;
    $updated = $existing !== null;
    $old_photo = null;
    if ($existing) {
        // Keep the photo they already attached unless they chose a new one.
        $old_photo = (json_decode((string) $existing['submitted_data'], true) ?: [])['_photo'] ?? null;
        if (!isset($data['_photo']) && $old_photo) {
            $data['_photo'] = $old_photo;
            $old_photo = null; // still in use: don't delete it below
        }
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);

    $check = survey_duplicate_check($pdo, $data, $resident_id, $queued ? (int) $queued['id'] : null, $held ? (int) $held['id'] : null);

    if (!$existing) {
        $stored = survey_store_submission($pdo, $data, SURVEY_VIA_ONLINE, $resident_id, $resident_id);
        $new_id = $stored['id'];
    } elseif ($queued && !$check) {
        $pdo->prepare("UPDATE survey_submissions SET submitted_data = ? WHERE id = ? AND verification_status = 'Pending'")
            ->execute([$json, (int) $queued['id']]);
        $new_id = (int) $queued['id'];
    } elseif ($held && $check) {
        $pdo->prepare('UPDATE survey_duplicates SET submitted_data = ?, match_kind = ?, match_resident_id = ?, match_note = ? WHERE id = ?')
            ->execute([$json, $check['kind'], $check['resident_id'], $check['note'], (int) $held['id']]);
        $new_id = (int) $held['id'];
    } elseif ($queued) {
        // The edited answers now look like a duplicate: hold the entry instead of leaving it in the queue.
        $pdo->prepare('DELETE FROM survey_submissions WHERE id = ?')->execute([(int) $queued['id']]);
        $pdo->prepare(
            'INSERT INTO survey_duplicates (submitted_by_resident_id, submitted_via, submitted_data, match_kind, match_resident_id, match_note, status, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$resident_id, SURVEY_VIA_ONLINE, $json, $check['kind'], $check['resident_id'], $check['note'], 'Waiting', $queued['date_added']]);
        $new_id = (int) $pdo->lastInsertId();
    } else {
        // Held as a possible duplicate, but the edited answers no longer look like one: back to the normal queue.
        $pdo->prepare(
            'INSERT INTO survey_submissions (resident_id, submitted_by_resident_id, submitted_via, submitted_data, verification_status, date_added)
             VALUES (NULL, ?, ?, ?, ?, ?)'
        )->execute([$resident_id, SURVEY_VIA_ONLINE, $json, VERIFICATION_PENDING, $held['date_added']]);
        $new_id = (int) $pdo->lastInsertId();
        $pdo->prepare("UPDATE survey_duplicates SET status = 'Resolved', resolution = 'Edited, no longer a duplicate', resolved_date = NOW(), released_submission_id = ?, submitted_data = '{}' WHERE id = ?")
            ->execute([$new_id, (int) $held['id']]);
    }
    $pdo->commit();

    // The replaced photo is no longer referenced (only after the commit).
    survey_photo_delete($old_photo);

    error_log(sprintf(
        'Resident census %s: resident_records.id=%d census #%d (%s)',
        $updated ? 'update' : 'submission', $resident_id, $new_id, $check ? 'held as a possible duplicate: ' . $check['kind'] : 'review queue'
    ));

    // index.php shows a confirmation card for ?submitted=1 / =updated (no flash needed).
    header('Location: ' . BASE_URL . '/modules/resident/survey/index.php?submitted=' . ($updated ? 'updated' : '1'));
    exit;
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Only delete a photo this request stored, never one the pending row still points at.
    if (isset($photo['path']) && $photo['path']) {
        survey_photo_delete($photo['path']);
    }
    error_log('Resident census submission failed: ' . $e->getMessage());
    flash_form_errors(['Something went wrong while submitting your census. Please try again.'], $_POST);
    redirect(BASE_URL . '/modules/resident/survey/index.php');
}
