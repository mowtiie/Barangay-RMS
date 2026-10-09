<?php
/**
 * Adds six nullable columns to document_request for the printed-document redesign: address, sex,
 * civil_status, photo_path (the Resident Records photo, Barangay ID only; the file belongs to the
 * resident record and is never deleted from here), emergency_name and emergency_contact (Barangay ID
 * only). They are saved on the request when it is made, not read live, so a later edit to the record
 * cannot change an issued document and a typed-in walk-in has them too. Not in the approved data
 * dictionary; confirm with the adviser.
 * All six are erased by the docreq_released retention rule with the other personal details
 * (includes/data-retention.php). Already-issued documents stay NULL and their printouts fall back to
 * wording without those details.
 * Run: php scripts/migrations/migrate-document-details.php [--apply]. Idempotent.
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
