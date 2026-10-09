<?php
/**
 * =====================================================================
 * HOUSEHOLD REPORT CONTROLLER  modules/resident/household/controller.php
 * =====================================================================
 * The only file here that writes. A verified resident reports one person in
 * THEIR OWN household; the report is stored as a Pending survey submission
 * (submitted_via 'Household') and nothing in resident_records changes until
 * staff review it (modules/admin/survey-review/). The rules live in
 * includes/household-roster.php; this file enforces them on every request,
 * whatever the page showed.
 *
 * The household, sitio and house number come from the REPORTER'S record,
 * never from the form. The reporter's own action is logged under their
 * resident id (log_resident_activity()).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/household-roster.php';

require_resident_login();
require_feature('eservice.survey');  // the same e-service switch as the survey (module 2.8.4)

$page = BASE_URL . '/modules/resident/household/index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $page);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$reporter_id = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
$stmt->execute([$reporter_id]);
$resident = $stmt->fetch() ?: [];

$check = $resident ? household_reporter_check($pdo, $resident) : ['ok' => false, 'message' => 'Your record could not be found.'];
if (!$check['ok']) {
    redirect($page, $check['message'], 'error');
}
$household = $check['household'];
$household_id = (int) $household['id'];

[$errors, $data] = validate_household_member($_POST);

// Stop a flood: only so many reports waiting at once.
$waiting = $pdo->prepare(
    "SELECT COUNT(*) FROM survey_submissions WHERE submitted_by_resident_id = ? AND submitted_via = ? AND verification_status = ?"
);
$waiting->execute([$reporter_id, SURVEY_VIA_HOUSEHOLD, VERIFICATION_PENDING]);
if ((int) $waiting->fetchColumn() >= HOUSEHOLD_ROSTER_PENDING_MAX) {
    $errors[] = 'You already have ' . HOUSEHOLD_ROSTER_PENDING_MAX . ' reports waiting for review. Please wait for the barangay to review them, or visit the barangay hall.';
}

if (empty($errors)) {
    // The same person already waiting for review (someone else's survey, a BHW's, or an earlier report).
    $dup = find_pending_survey_duplicate($pdo, $data);
    if ($dup) {
        $errors[] = 'A survey for this person (same name and date of birth) has already been submitted on '
            . format_date($dup['date_added'], 'M j, Y') . ' and is waiting for review.';
    }
    // One Head per household: say so now, not at review.
    if (($head_error = household_head_conflict($pdo, $household_id, $data['position_in_family'])) !== null) {
        $errors[] = $head_error;
    }
}

if (!empty($errors)) {
    flash_form_errors($errors, $_POST);
    redirect($page);
}

// What only the server may decide: where this person lives, and who reported them.
$data['sitio'] = $household['sitio'] ?: ($resident['sitio'] ?? null);
$data['house_no'] = $resident['house_no'] ?? null;
$data['_household_id'] = $household_id;
$data['_reported_by'] = $check['reported_by'];   // 'Head' or 'Member' (no head recorded yet)
$data['_reporter_id'] = $reporter_id;

try {
    $match = find_matching_resident($pdo, $data);
    $ins = $pdo->prepare(
        'INSERT INTO survey_submissions
            (resident_id, submitted_by_resident_id, submitted_via, submitted_data, duplicate_flag, verification_status, date_added)
         VALUES (NULL, ?, ?, ?, ?, ?, NOW())'
    );
    $ins->execute([
        $reporter_id,
        SURVEY_VIA_HOUSEHOLD,
        json_encode($data, JSON_UNESCAPED_UNICODE),
        $match ? 1 : 0,
        VERIFICATION_PENDING,
    ]);
    $new_id = (int) $pdo->lastInsertId();
} catch (PDOException $e) {
    error_log('Household report failed: ' . $e->getMessage());
    flash_form_errors(['Something went wrong while sending this. Please try again.'], $_POST);
    redirect($page);
}

log_resident_activity($reporter_id, "Reported a household member (survey submission #$new_id)");

redirect($page, 'Thank you. The barangay will review this before anything in the record changes.', 'success');
