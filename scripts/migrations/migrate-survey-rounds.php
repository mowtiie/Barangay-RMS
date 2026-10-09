<?php
/**
 * Creates survey_rounds (name, dates, Open / Closed and, once closed, the frozen totals: aggregates
 * only) and survey_round_households (which households were marked surveyed in a round, by whom and
 * when) for the one-time household sweep (docs/plans/CENSUS_FIELDS_PLAN.md 7.8,
 * includes/survey-rounds.php). Not in the approved data dictionary; confirm with the adviser (the user
 * reported the adviser approved these on 2026-10-09).
 * Run: php scripts/migrations/migrate-survey-rounds.php [--apply]. Idempotent per table.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}

// Same definitions as docs/DATABASE_SCHEMA.sql, in dependency order.
$tables = [
    'survey_rounds' => "CREATE TABLE survey_rounds (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  start_date DATE NOT NULL,
  target_end_date DATE NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Open',
  frozen_data JSON NULL,
  closed_by INT NULL,
  closed_at DATETIME NULL,
  created_by INT NOT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  CONSTRAINT fk_round_closer FOREIGN KEY (closed_by) REFERENCES users(id),
  CONSTRAINT fk_round_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB",
    'survey_round_households' => "CREATE TABLE survey_round_households (
  id INT AUTO_INCREMENT PRIMARY KEY,
  round_id INT NOT NULL,
  household_id INT NOT NULL,
  surveyed_by INT NOT NULL,
  surveyed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_round_household (round_id, household_id),
  CONSTRAINT fk_srh_round FOREIGN KEY (round_id) REFERENCES survey_rounds(id),
  CONSTRAINT fk_srh_household FOREIGN KEY (household_id) REFERENCES households(id),
  CONSTRAINT fk_srh_user FOREIGN KEY (surveyed_by) REFERENCES users(id)
) ENGINE=InnoDB",
];

echo $apply ? "Applying survey rounds migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ($tables as $name => $sql) {
    if (table_exists($pdo, $name)) {
        echo "  {$name}: already migrated, skipping.\n";
        continue;
    }
    echo "  {$name}: would be created.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  {$name}: created.\n";
    }
}
echo "\nDone.\n";
