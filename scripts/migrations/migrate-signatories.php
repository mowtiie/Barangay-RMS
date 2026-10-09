<?php
/**
 * =====================================================================
 * SIGNATORIES MIGRATION  scripts/migrations/migrate-signatories.php
 * =====================================================================
 * 2026-10 Barangay Settings revamp: the Punong Barangay's uploaded
 * signature on issued documents, frozen per document at issue time (an
 * old document keeps the signatory it was issued under after an
 * election). See includes/document-signatory.php.
 *
 * NOT IN THE APPROVED DATA DICTIONARY  confirm with the adviser:
 *   - new table document_signatories
 *   - new column document_request.signatory_id (FK)
 *
 * It:
 *   1. creates document_signatories (same DDL as docs/DATABASE_SCHEMA.sql)
 *      and seeds its first, current row from the old barangay_settings
 *      key punong_barangay_name (no signature image yet);
 *   2. adds document_request.signatory_id + its foreign key;
 *   3. backfills signatory_id on every already-issued document to that
 *      first row  the best available answer, since who signed each one
 *      was never recorded before. They keep printing the name they print
 *      today, and never pick up a signature image uploaded later.
 * The old punong_barangay_name row is left in barangay_settings, unused.
 *
 * Run:
 *     php scripts/migrations/migrate-signatories.php           # dry run
 *     php scripts/migrations/migrate-signatories.php --apply
 *
 * Idempotent: each part checks before acting.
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
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$name]);
    return (bool) $stmt->fetchColumn();
}

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

echo $apply ? "Applying signatories migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

// --- Part 1: document_signatories --------------------------------------
if (table_exists($pdo, 'document_signatories')) {
    echo "  document_signatories: already exists, skipping.\n";
} else {
    $stmt = $pdo->prepare('SELECT setting_value FROM barangay_settings WHERE setting_key = ?');
    $stmt->execute(['punong_barangay_name']);
    $name = trim((string) $stmt->fetchColumn());
    echo '  document_signatories: would create, current signatory "' . ($name !== '' ? $name : '(no name)') . "\" (no signature yet).\n";
    if ($apply) {
        $pdo->exec(
            "CREATE TABLE document_signatories (
              id INT AUTO_INCREMENT PRIMARY KEY,
              signatory_name VARCHAR(150) NOT NULL DEFAULT '',
              signature_path VARCHAR(255) NULL,
              added_by INT NULL,
              date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
              date_modified DATETIME NULL,
              archive DATETIME NULL,
              CONSTRAINT fk_signatory_added_by FOREIGN KEY (added_by) REFERENCES users(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $pdo->prepare('INSERT INTO document_signatories (signatory_name) VALUES (?)')->execute([$name]);
        echo "  document_signatories: done.\n";
    }
}

// --- Part 2 + 3: document_request.signatory_id -------------------------
if (column_exists($pdo, 'document_request', 'signatory_id')) {
    echo "  document_request.signatory_id: already migrated, skipping.\n\nDone.\n";
    exit(0);
}
$issued = (int) $pdo->query('SELECT COUNT(*) FROM document_request WHERE issued_at IS NOT NULL')->fetchColumn();
echo "  document_request.signatory_id: would add, and backfill {$issued} already-issued document(s) to the first signatory.\n";
if (!$apply) {
    echo "\nDone.\n";
    exit(0);
}
if (!table_exists($pdo, 'document_signatories')) {
    echo "  document_signatories missing, run again.\n";
    exit(1);
}
$pdo->exec(
    'ALTER TABLE document_request
       ADD COLUMN signatory_id INT NULL AFTER validity_months_at_release,
       ADD CONSTRAINT fk_docreq_signatory FOREIGN KEY (signatory_id) REFERENCES document_signatories(id)'
);
$first = (int) $pdo->query('SELECT MIN(id) FROM document_signatories')->fetchColumn();
$n = $pdo->prepare('UPDATE document_request SET signatory_id = ? WHERE issued_at IS NOT NULL AND signatory_id IS NULL');
$n->execute([$first]);
echo '  document_request.signatory_id: done, ' . $n->rowCount() . " row(s) backfilled.\n\nDone.\n";
