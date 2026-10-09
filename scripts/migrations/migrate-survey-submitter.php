<?php
/**
 * Adds survey_submissions.submitted_by_resident_id (INT NULL, FK to resident_records) so a resident
 * can see where their online survey stands, and a second submission while one is pending updates it
 * instead of filing a duplicate. Not in the approved data dictionary; confirm with the adviser.
 * It is a new column, not resident_id, because resident_id means "the record this survey was merged
 * into": it is filled only by a reviewer's Verify & Merge, and the duplicate check and merge depend on
 * it staying empty until then (the submitter and the merge target can even differ). BHW-assisted
 * surveys leave the new column NULL.
 * Run: php scripts/migrations/migrate-survey-submitter.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

echo $apply ? "Applying survey submitter migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$stmt = $pdo->prepare(
    'SELECT 1 FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
);
$stmt->execute(['survey_submissions', 'submitted_by_resident_id']);

if ($stmt->fetchColumn()) {
    echo "  survey_submissions.submitted_by_resident_id: already migrated, skipping.\n";
    exit(0);
}

echo "  survey_submissions.submitted_by_resident_id: missing.\n";

if (!$apply) {
    echo "\n  Run with --apply to add it.\n";
    exit(0);
}

$pdo->exec(
    'ALTER TABLE survey_submissions
       ADD COLUMN submitted_by_resident_id INT NULL AFTER resident_id,
       ADD INDEX idx_survey_submitter (submitted_by_resident_id),
       ADD CONSTRAINT fk_survey_submitter FOREIGN KEY (submitted_by_resident_id) REFERENCES resident_records(id)'
);
echo "  Added survey_submissions.submitted_by_resident_id with its index and foreign key.\n";
echo "\n  Done. Surveys submitted before this have no submitter and show no status.\n";
