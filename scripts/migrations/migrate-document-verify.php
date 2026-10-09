<?php
/**
 * =====================================================================
 * DOCUMENT VERIFY RATE-LIMIT MIGRATION  scripts/migrations/migrate-document-verify.php
 * =====================================================================
 * Creates document_verify_attempts, which rate-limits the manual
 * reference-code lookup added to modules/verify-document.php (see that
 * file and docs/DATABASE_SCHEMA.sql's comment on the table). Brings an
 * EXISTING database up to date; a fresh install via
 * scripts/setup/setup-database.php already gets this from
 * docs/DATABASE_SCHEMA.sql directly.
 *
 * Run:
 *     php scripts/migrations/migrate-document-verify.php            # dry run
 *     php scripts/migrations/migrate-document-verify.php --apply     # apply
 *
 * Idempotent: checks the table exists before creating it, so a re-run
 * after a successful --apply is a no-op ("already migrated").
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function table_exists(PDO $pdo, string $name): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.tables
          WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->execute([$name]);
    return (bool) $stmt->fetchColumn();
}

echo "=====================================================================\n";
echo " Barangay RMS  document verify rate-limit migration\n";
echo "=====================================================================\n";
echo " Mode: " . ($apply ? 'APPLY' : 'dry run') . "\n";
echo "=====================================================================\n\n";

if (table_exists($pdo, 'document_verify_attempts')) {
    echo "  document_verify_attempts: already exists  skipping.\n";
    exit(0);
}

echo "  document_verify_attempts: MISSING" . ($apply ? '  creating...' : '  would create.') . "\n";

if (!$apply) {
    echo "\nDry run  no changes made. Re-run with --apply to create it.\n";
    exit(0);
}

$pdo->exec(
    "CREATE TABLE document_verify_attempts (
      id INT AUTO_INCREMENT PRIMARY KEY,
      ip_address VARCHAR(45) NOT NULL,
      attempt_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_document_verify_attempts_lookup (ip_address, attempt_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
echo "      -> created.\n";

echo "\n=====================================================================\n";
echo " Done.\n";
echo "=====================================================================\n";
