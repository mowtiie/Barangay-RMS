<?php
/**
 * =====================================================================
 * CBMR MIGRATION  scripts/migrations/migrate-cbmr.php
 * =====================================================================
 * 2026-10-09: the quarterly Community Based Monitoring Report
 * (docs/plans/CENSUS_FIELDS_PLAN.md section 7.5, includes/cbmr.php). One table,
 * `cbmr_reports`: one row per quarter, the BHW-typed totals (typed_data),
 * and, once submitted, the frozen figures (frozen_data).
 *
 * Health items are TOTALS ONLY (RA 10173): no resident is named against a
 * health condition anywhere in this table.
 *
 * Not in the approved data dictionary  confirm with adviser (the user
 * reported on 2026-10-09 that the adviser approved the new tables).
 *
 * Run:
 *     php scripts/migrations/migrate-cbmr.php            # dry run
 *     php scripts/migrations/migrate-cbmr.php --apply
 *
 * Idempotent: skipped if the table already exists.
 * =====================================================================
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

// Same definition as docs/DATABASE_SCHEMA.sql.
$sql = "CREATE TABLE cbmr_reports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  report_year SMALLINT UNSIGNED NOT NULL,
  report_quarter TINYINT UNSIGNED NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Draft',
  typed_data JSON NULL,
  frozen_data JSON NULL,
  submitted_by INT NULL,
  submitted_at DATETIME NULL,
  was_late TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT NOT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  UNIQUE KEY uq_cbmr_period (report_year, report_quarter),
  CONSTRAINT fk_cbmr_submitter FOREIGN KEY (submitted_by) REFERENCES users(id),
  CONSTRAINT fk_cbmr_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB";

echo $apply ? "Applying CBMR migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if (table_exists($pdo, 'cbmr_reports')) {
    echo "  cbmr_reports: already migrated, skipping.\n";
} else {
    echo "  cbmr_reports: would be created.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  cbmr_reports: created.\n";
    }
}
echo "\nDone.\n";
