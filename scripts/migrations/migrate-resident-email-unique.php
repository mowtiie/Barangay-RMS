<?php
/**
 * =====================================================================
 * RESIDENT EMAIL UNIQUENESS MIGRATION  scripts/migrations/migrate-resident-email-unique.php
 * =====================================================================
 * Adds a UNIQUE constraint to resident_records.email (2026-09, prerequisite
 * for resident portal login accepting email as an alternative to username
 *  see includes/auth-helpers.php's get_resident_from_db()). The column
 * was never unique in docs/DATABASE_SCHEMA.sql/the original data
 * dictionary  flagging this per CLAUDE.md's "confirm schema deviations
 * with the adviser" convention, same as households/survey_submissions.
 *
 * Run:
 *     php scripts/migrations/migrate-resident-email-unique.php            # dry run
 *     php scripts/migrations/migrate-resident-email-unique.php --apply    # add it
 *
 * WHY THIS CAN'T BE FULLY AUTOMATIC (unlike migrate-name-split.php):
 * A duplicate email is two DIFFERENT people's real contact information,
 * not a free-text field we can losslessly re-split. We can't guess which
 * of two residents should keep an email and which should lose it  that
 * needs a human (Secretary/Chairman) to look at the two records and
 * decide. So if duplicates exist, this script lists them and REFUSES to
 * add the constraint, on both dry run and --apply, until they're
 * resolved by hand in phpMyAdmin (or via Resident Records edit).
 *
 * Also normalizes '' -> NULL on --apply first: register.php and the
 * admin Resident Records form both already coerce a blank email to NULL
 * before saving (MySQL UNIQUE allows many NULLs but treats '' as a real,
 * colliding value), but this is belt-and-braces in case any other write
 * path ever left a stray ''.
 *
 * Idempotent: checks for the index before adding it, so re-running after
 * a successful --apply is a no-op (reports "already migrated").
 * =====================================================================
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
// staff without a portal account often have no email at all)  only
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
