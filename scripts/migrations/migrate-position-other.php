<?php
/**
 * Defense panel (2026-11, docs/plans/DEFENSE_FEEDBACK_PLAN.md C4): the family role "Other" is gone; "Other relative" stays.
 * Rewrites resident_records.position_in_family = 'Other' to 'Other relative', and the same value inside waiting census
 * submissions (survey_submissions.submitted_data). No schema change.
 * Run: php scripts/migrations/migrate-position-other.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$count = (int) $pdo->query("SELECT COUNT(*) FROM resident_records WHERE position_in_family = 'Other'")->fetchColumn();
echo "  resident_records: $count row(s) with role 'Other'.\n";
if ($apply && $count > 0) {
    $pdo->exec("UPDATE resident_records SET position_in_family = 'Other relative' WHERE position_in_family = 'Other'");
    echo "  resident_records: changed to 'Other relative'.\n";
}

$json_sql = "JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.position_in_family')) = 'Other'";
$count = (int) $pdo->query("SELECT COUNT(*) FROM survey_submissions WHERE $json_sql")->fetchColumn();
echo "  survey_submissions: $count submission(s) with role 'Other'.\n";
if ($apply && $count > 0) {
    $pdo->exec("UPDATE survey_submissions SET submitted_data = JSON_SET(submitted_data, '$.position_in_family', 'Other relative') WHERE $json_sql");
    echo "  survey_submissions: changed to 'Other relative'.\n";
}
echo "\nDone.\n";
