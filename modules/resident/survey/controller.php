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

    $stmt = $pdo->prepare(
        'INSERT INTO survey_submissions
            (resident_id, submitted_via, submitted_data, duplicate_flag, verification_status, date_added)
         VALUES (NULL, ?, ?, ?, ?, NOW())'
    );
    // resident_id stays NULL here on purpose  it's "filled once
    // matched/merged" per the schema comment, i.e. by the reviewer's
    // Verify & Merge decision, not by this duplicate-check hint. The
    // hint itself (which record, if any, looked like a match) lives in
    // duplicate_flag and gets re-derived from submitted_data again in
    // review.php, not stored as a resident_id guess here.
    $stmt->execute([
        SURVEY_VIA_ONLINE,
        json_encode($data, JSON_UNESCAPED_UNICODE),
        $match ? 1 : 0,
        VERIFICATION_PENDING,
    ]);

    $new_id = (int) $pdo->lastInsertId();

    error_log(sprintf(
        'Resident survey submission: resident_records.id=%d submitted survey #%d (duplicate_flag=%d)',
        (int) $_SESSION['user_id'], $new_id, $match ? 1 : 0
    ));

    redirect(
        BASE_URL . '/modules/resident/survey/index.php',
        'Your survey has been submitted and will be reviewed by barangay staff.',
        'success'
    );
} catch (PDOException $e) {
    survey_photo_delete($data['_photo'] ?? null);
    error_log('Resident survey submission failed: ' . $e->getMessage());
    flash_form_errors(['Something went wrong while submitting your survey. Please try again.'], $_POST);
    redirect(BASE_URL . '/modules/resident/survey/index.php');
}
