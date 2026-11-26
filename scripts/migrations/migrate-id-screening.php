<?php
/**
 * Creates id_screenings (the server-side ID photo check, defense panel A3). Not in the approved data
 * dictionary; confirm with the adviser. Plan: docs/plans/ID_VALIDATION_PLAN.md section 9.
 * Run: php scripts/migrations/migrate-id-screening.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
$stmt->execute(['id_screenings']);

echo $apply ? "Applying ID screening migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if ($stmt->fetchColumn()) {
    echo "  id_screenings: already exists.\n";
    $col = $pdo->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'id_screenings' AND column_name = 'staff_checked_by'");
    if ($col->fetchColumn()) {
        echo "  staff_checked_by: already there, skipping.\n";
        exit;
    }
    echo "  staff_checked_by, staff_checked_at: would be added.\n";
    if ($apply) {
        $pdo->exec('ALTER TABLE id_screenings ADD COLUMN staff_checked_by INT NULL AFTER engine, ADD COLUMN staff_checked_at DATETIME NULL AFTER staff_checked_by,
                    ADD CONSTRAINT fk_id_screenings_staff FOREIGN KEY (staff_checked_by) REFERENCES users(id)');
        echo "  staff_checked_by, staff_checked_at: added.\n";
    }
    exit;
}

echo "  id_screenings: would be created.\n";
if ($apply) {
    $pdo->exec("CREATE TABLE id_screenings (
      id INT AUTO_INCREMENT PRIMARY KEY,
      resident_id INT NOT NULL,
      verdict ENUM('Looks valid','Needs attention','Not screened') NOT NULL DEFAULT 'Not screened',
      score TINYINT UNSIGNED NOT NULL DEFAULT 0,
      checks JSON NULL,
      image_hash CHAR(64) NULL,
      idnum_hash CHAR(64) NULL,
      engine VARCHAR(40) NOT NULL DEFAULT 'none',
      staff_checked_by INT NULL,
      staff_checked_at DATETIME NULL,
      date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
      date_modified DATETIME NULL,
      archive DATETIME NULL,
      UNIQUE KEY uq_id_screenings_resident (resident_id),
      INDEX idx_id_screenings_image (image_hash),
      INDEX idx_id_screenings_idnum (idnum_hash),
      CONSTRAINT fk_id_screenings_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id),
      CONSTRAINT fk_id_screenings_staff FOREIGN KEY (staff_checked_by) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "  id_screenings: created.\n";
}
