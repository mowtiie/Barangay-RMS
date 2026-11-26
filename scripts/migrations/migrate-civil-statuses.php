<?php
/**
 * Defense panel (2026-11, docs/plans/DEFENSE_FEEDBACK_PLAN.md G2): there is no divorce in the Philippines, and the civil status list
 * becomes editable. Creates civil_statuses (Single, Married, Widowed, Separated, Annulled) and turns every stored "Divorced" into
 * "Annulled" on residents, employees, documents and waiting census submissions. Not in the approved data dictionary; confirm with
 * the adviser. Run afterwards: php scripts/migrations/migrate-permissions.php --apply is NOT needed (the catalog default applies).
 * Run: php scripts/migrations/migrate-civil-statuses.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
const STARTING = ['Single', 'Married', 'Widowed', 'Separated', 'Annulled'];

echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
$stmt->execute(['civil_statuses']);
if ($stmt->fetchColumn()) {
    echo "  civil_statuses: already exists, skipping.\n";
} else {
    echo "  civil_statuses: would be created with " . count(STARTING) . " starting statuses.\n";
    if ($apply) {
        $pdo->exec("CREATE TABLE civil_statuses (
          id INT AUTO_INCREMENT PRIMARY KEY,
          label VARCHAR(20) NOT NULL,
          sort_order INT NOT NULL DEFAULT 0,
          date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
          date_modified DATETIME NULL,
          archive DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ins = $pdo->prepare('INSERT INTO civil_statuses (label, sort_order) VALUES (?, ?)');
        foreach (STARTING as $i => $label) {
            $ins->execute([$label, ($i + 1) * 10]);
        }
        echo "  civil_statuses: created and seeded.\n";
    }
}

foreach (['resident_records', 'officials_staffs', 'document_request'] as $table) {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM $table WHERE civil_status = 'Divorced'")->fetchColumn();
    echo "  $table: $n row(s) with Divorced.\n";
    if ($apply && $n > 0) {
        $pdo->exec("UPDATE $table SET civil_status = 'Annulled' WHERE civil_status = 'Divorced'");
        echo "  $table: changed to Annulled.\n";
    }
}
$json = "JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.civil_status')) = 'Divorced'";
$n = (int) $pdo->query("SELECT COUNT(*) FROM survey_submissions WHERE $json")->fetchColumn();
echo "  survey_submissions: $n submission(s) with Divorced.\n";
if ($apply && $n > 0) {
    $pdo->exec("UPDATE survey_submissions SET submitted_data = JSON_SET(submitted_data, '$.civil_status', 'Annulled') WHERE $json");
    echo "  survey_submissions: changed to Annulled.\n";
}
echo "\nDone.\n";
