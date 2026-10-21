<?php
/**
 * Adds a UNIQUE constraint to resident_records.email, the prerequisite for resident login accepting an
 * email as well as a username (get_resident_from_db() in includes/auth-helpers.php). The column was
 * never unique in the original data dictionary; confirm with the adviser.
 * It cannot be fully automatic: a duplicate email is two different people's real contact information,
 * and only a human can decide which resident keeps it. If duplicates exist, the script lists them and
 * REFUSES to add the constraint, on a dry run and on --apply, until they are fixed by hand (phpMyAdmin
 * or Resident Records). --apply also normalizes '' to NULL first (UNIQUE allows many NULLs but treats
 * '' as a colliding value; the forms already coerce a blank email to NULL).
 * Run: php scripts/migrations/migrate-resident-email-unique.php [--apply]. Idempotent (it checks for
 * the index).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function unique_index_exists(PDO $pdo, string $table, string $index_name): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.statistics
          WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?'
    );
    $stmt->execute([$table, $index_name]);
    return (bool) $stmt->fetchColumn();
}

const INDEX_NAME = 'uq_resident_email';

echo $apply ? "Applying resident email uniqueness migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if (unique_index_exists($pdo, 'resident_records', INDEX_NAME)) {
    echo "  resident_records.email: already migrated (unique index found)  skipping.\n";
    exit(0);
}

if ($apply) {
    $normalized = $pdo->exec("UPDATE resident_records SET email = NULL WHERE email = ''");
    if ($normalized > 0) {
        echo "  Normalized {$normalized} blank ('') email(s) to NULL first.\n";
    }
}

// Duplicate check. NULL/blank emails never collide (residents added by
// staff without a portal account often have no email at all), only
// real, non-empty duplicates block the migration.
$dupes = $pdo->query(
    "SELECT email, COUNT(*) AS n, GROUP_CONCAT(id ORDER BY id) AS ids
       FROM resident_records
      WHERE email IS NOT NULL AND email <> ''
      GROUP BY email
     HAVING COUNT(*) > 1"
)->fetchAll();

if ($dupes) {
    echo "  BLOCKED: " . count($dupes) . " email(s) are shared by more than one resident record.\n";
    echo "  Resolve these by hand (Resident Records edit, or directly in phpMyAdmin) before\n";
    echo "  re-running this script  pick which record keeps the email and clear/replace it\n";
    echo "  on the other(s):\n\n";
    foreach ($dupes as $row) {
        echo "    {$row['email']}  ->  resident_records.id IN ({$row['ids']})\n";
    }
    echo "\n  No changes made.\n";
    exit(1);
}

$count = (int) $pdo->query("SELECT COUNT(*) FROM resident_records WHERE email IS NOT NULL AND email <> ''")->fetchColumn();
echo "  resident_records.email: no duplicates found ({$count} row(s) have an email set).\n";

if (!$apply) {
    echo "  Run with --apply to add the UNIQUE constraint.\n";
    exit(0);
}

$pdo->exec('ALTER TABLE resident_records ADD UNIQUE KEY ' . INDEX_NAME . ' (email)');
echo "  Done  UNIQUE KEY " . INDEX_NAME . " added on resident_records.email.\n";
