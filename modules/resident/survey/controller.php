<?php
/**
 * =====================================================================
 * SURVEY CONTROLLER (resident side)  modules/resident/survey/controller.php
 * =====================================================================
 * The only file here that writes to survey_submissions. Validates,
 * runs the duplicate/fraud check (includes/survey.php), stores the raw
 * answers as JSON, and stops  resident_records is NOT touched here.
 * See modules/admin/survey-review/ for the human-review step that
 * actually merges a submission in.
 *
 * GOTCHA  no log_activity() here: same wall Document Request's
 * resident-side controller hit (see that file's comment). user_logs.
 * user_id is NOT NULL, FK'd to the STAFF `users` table; a resident has
 * no row there. error_log() instead  the submission still gets logged
 * for real once a Secretary/BHW verifies or rejects it, since that side
 * IS staff-initiated.
 * =====================================================================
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

[$errors, $data] = validate_survey_input($_POST);

// Someone else's survey for this same person is already waiting (e.g. a BHW
// encoded them): refuse a second copy. The resident's own pending survey is
// not a duplicate; resubmitting updates it (below).
if (empty($errors)) {
    $waiting = find_pending_survey_duplicate($pdo, $data, (int) $_SESSION['user_id']);
    if ($waiting) {
        $errors[] = 'A survey for this person was already submitted on ' . format_date($waiting['date_added'], 'M j, Y')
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
    $match = find_matching_resident($pdo, $data);
    $resident_id = (int) $_SESSION['user_id'];

    // One pending online survey per resident (2026-10): if they already
    // have one waiting for review, this submission REPLACES its answers
    // instead of adding a second row for staff to sort out. The row keeps
    // its place in the review queue (date_added unchanged).
    $pdo->beginTransaction();
    $pending = $pdo->prepare(
        "SELECT id, submitted_data FROM survey_submissions
         WHERE submitted_by_resident_id = ? AND submitted_via = ? AND verification_status = ?
         ORDER BY id DESC LIMIT 1 FOR UPDATE"
    );
    $pending->execute([$resident_id, SURVEY_VIA_ONLINE, VERIFICATION_PENDING]);
    $existing = $pending->fetch();

    $updated = false;
    $old_photo = null;
    if ($existing) {
        // Keep the photo they already attached unless they chose a new one.
        $old_photo = (json_decode((string) $existing['submitted_data'], true) ?: [])['_photo'] ?? null;
        if (!isset($data['_photo']) && $old_photo) {
            $data['_photo'] = $old_photo;
            $old_photo = null; // still in use: don't delete it below
        }

        $upd = $pdo->prepare(
            "UPDATE survey_submissions SET submitted_data = ?, duplicate_flag = ?
             WHERE id = ? AND verification_status = 'Pending'"
        );
        $upd->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $match ? 1 : 0, (int) $existing['id']]);
        // The FOR UPDATE above holds the row, so a reviewer can't decide it
        // under us. (Don't trust rowCount(): identical answers change 0 rows.)
        $updated = true;
        $new_id = (int) $existing['id'];
    }

    if (!$updated) {
        $stmt = $pdo->prepare(
            'INSERT INTO survey_submissions
                (resident_id, submitted_by_resident_id, submitted_via, submitted_data, duplicate_flag, verification_status, date_added)
             VALUES (NULL, ?, ?, ?, ?, ?, NOW())'
        );
        // resident_id stays NULL here on purpose  it's "filled once
        // matched/merged" per the schema comment, i.e. by the reviewer's
        // Verify & Merge decision, not by this duplicate-check hint. The
        // hint itself (which record, if any, looked like a match) lives in
        // duplicate_flag and gets re-derived from submitted_data again in
        // review.php, not stored as a resident_id guess here. WHO
        // submitted it is the separate submitted_by_resident_id.
        $stmt->execute([
            $resident_id,
            SURVEY_VIA_ONLINE,
            json_encode($data, JSON_UNESCAPED_UNICODE),
            $match ? 1 : 0,
            VERIFICATION_PENDING,
        ]);
        $new_id = (int) $pdo->lastInsertId();
    }
    $pdo->commit();

    // The replaced photo is no longer referenced (only after the commit).
    survey_photo_delete($old_photo);

    error_log(sprintf(
        'Resident survey %s: resident_records.id=%d survey #%d (duplicate_flag=%d)',
        $updated ? 'update' : 'submission', $resident_id, $new_id, $match ? 1 : 0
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
    error_log('Resident survey submission failed: ' . $e->getMessage());
    flash_form_errors(['Something went wrong while submitting your survey. Please try again.'], $_POST);
    redirect(BASE_URL . '/modules/resident/survey/index.php');
}
