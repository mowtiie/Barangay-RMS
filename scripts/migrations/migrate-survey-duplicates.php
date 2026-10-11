<?php
/**
 * Possible duplicate census entries (adviser, 2026-10-12): a suspected duplicate is held in its own temporary table,
 * survey_duplicates, until the Secretary decides, instead of carrying survey_submissions.duplicate_flag. Creates the table
 * and drops the flag column (pending rows that carried the flag stay in the normal queue). Not in the approved data
 * dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-survey-duplicates.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function has_table(PDO $pdo, string $name): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$name]);
    return (bool) $stmt->fetchColumn();
}

function has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

echo $apply ? "Applying survey duplicates migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if (has_table($pdo, 'survey_duplicates')) {
    echo "  survey_duplicates: already exists, skipping.\n";
} else {
    echo "  survey_duplicates: would be created.\n";
    if ($apply) {
        $pdo->exec("CREATE TABLE survey_duplicates (
          id INT AUTO_INCREMENT PRIMARY KEY,
          submitted_by_resident_id INT NULL,
          submitted_via VARCHAR(20) NOT NULL DEFAULT 'Online',
          submitted_data LONGTEXT NOT NULL,
          match_kind VARCHAR(20) NOT NULL,
          match_resident_id INT NULL,
          match_note VARCHAR(255) NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'Waiting',
          resolution VARCHAR(60) NULL,
          resolved_by INT NULL,
          resolved_date DATETIME NULL,
          released_submission_id INT NULL,
          date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_dup_status (status),
          INDEX idx_dup_submitter (submitted_by_resident_id),
          CONSTRAINT fk_dup_submitter FOREIGN KEY (submitted_by_resident_id) REFERENCES resident_records(id),
          CONSTRAINT fk_dup_match FOREIGN KEY (match_resident_id) REFERENCES resident_records(id),
          CONSTRAINT fk_dup_resolver FOREIGN KEY (resolved_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        echo "  survey_duplicates: created.\n";
    }
}

if (has_column($pdo, 'survey_submissions', 'duplicate_flag')) {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM survey_submissions WHERE duplicate_flag = 1 AND verification_status = 'Pending'")->fetchColumn();
    echo "  survey_submissions.duplicate_flag: would be dropped ($n pending flagged row(s) stay in the normal queue).\n";
    if ($apply) {
        $pdo->exec('ALTER TABLE survey_submissions DROP COLUMN duplicate_flag');
        echo "  survey_submissions.duplicate_flag: dropped.\n";
    }
} else {
    echo "  survey_submissions.duplicate_flag: already dropped, skipping.\n";
}
