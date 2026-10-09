<?php
/**
 * =====================================================================
 * DOCUMENT DETAILS MIGRATION  scripts/migrations/migrate-document-details.php
 * =====================================================================
 * 2026-10 printed-document redesign: the details the new certificate
 * wording and the Barangay ID card print, saved on the request at the
 * time it's made (like docreq_purpose / dob / pob), not read live from
 * Resident Records, so a later edit to the record can't change a
 * document already issued, and a typed-in walk-in has them too.
 *
 * NOT IN THE APPROVED DATA DICTIONARY  confirm with the adviser. Six
 * nullable columns on document_request:
 *   address            house no. + sitio, e.g. "House No. 12, Sitio Ibaba"
 *   sex                as in Resident Records (gender)
 *   civil_status       as in Resident Records
 *   photo_path         the Resident Records photo (uploads/resident-ids/...)
 *                      at the time; Barangay ID only. The file belongs to
 *                      the resident record and is never deleted from here.
 *   emergency_name     Barangay ID only: who to contact in an emergency
 *   emergency_contact  their number
 * All six are erased by the docreq_released retention rule along with
 * the other personal details (includes/data-retention.php).
 *
 * Already-issued documents are left NULL: their printouts fall back to
 * wording without those details.
 *
 * Run:
 *     php scripts/migrations/migrate-document-details.php           # dry run
 *     php scripts/migrations/migrate-document-details.php --apply
 * Idempotent.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$columns = [
    'address'           => 'VARCHAR(150) NULL',
    'sex'               => 'VARCHAR(10) NULL',
    'civil_status'      => 'VARCHAR(20) NULL',
    'photo_path'        => 'VARCHAR(255) NULL',
    'emergency_name'    => 'VARCHAR(100) NULL',
    'emergency_contact' => 'VARCHAR(20) NULL',
];

echo $apply ? "Applying document-details migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$exists = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
$after = 'pob_province';
foreach ($columns as $name => $type) {
    $exists->execute(['document_request', $name]);
    if ($exists->fetchColumn()) {
        echo "  document_request.{$name}: already exists, skipping.\n";
    } else {
        echo "  document_request.{$name}: " . ($apply ? 'adding' : 'would add') . " {$type}.\n";
        if ($apply) {
            $pdo->exec("ALTER TABLE document_request ADD COLUMN {$name} {$type} AFTER {$after}");
        }
    }
    $after = $name;
}

echo "\nDone.\n";
