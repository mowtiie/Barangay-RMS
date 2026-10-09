<?php
/**
 * Creates survey_round_ranges (includes/round-assignments.php): which Health Worker covers which range of
 * household numbers in a survey round, with an optional sitio. Not in the approved data dictionary;
 * confirm with the adviser.
 * Run: php scripts/migrations/migrate-round-ranges.php [--apply]. Idempotent: skipped if the table exists.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
$stmt->execute(['survey_round_ranges']);

$sql = "CREATE TABLE survey_round_ranges (
  id INT AUTO_INCREMENT PRIMARY KEY,
  round_id INT NOT NULL,
  user_id INT NOT NULL,
  sitio VARCHAR(50) NULL,
  number_from INT UNSIGNED NOT NULL,
  number_to INT UNSIGNED NOT NULL,
  created_by INT NOT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY idx_range_round (round_id),
  CONSTRAINT fk_range_round FOREIGN KEY (round_id) REFERENCES survey_rounds(id),
  CONSTRAINT fk_range_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_range_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

echo $apply ? "Applying round ranges migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if ($stmt->fetchColumn()) {
    echo "  survey_round_ranges: already migrated, skipping.\n";
} else {
    echo "  survey_round_ranges: would be created.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  survey_round_ranges: created.\n";
    }
}
echo "\nDone.\n";
