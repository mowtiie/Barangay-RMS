<?php
/**
 * =====================================================================
 * DOCUMENT VALIDITY MIGRATION  scripts/migrations/migrate-document-validity.php
 * =====================================================================
 * 2026-10, per adviser: adds document validity periods, distinct from
 * data retention (how long WE keep a request's personal data;
 * includes/data-retention.php)  this is about how long the ISSUED
 * document stays valid for its purpose. See includes/document-validity.php.
 *
 * Two columns:
 *   - document_type.validity_months  the CURRENT policy (months),
 *     editable by Chairman/Secretary (Fees & Validity page). 0 = never
 *     expires. Seeded: Barangay Clearance/Indigency/Residency = 6,
 *     Barangay ID = 36.
 *   - document_request.validity_months_at_release  FROZEN at release
 *     time (set by handle_advance() going forward), so a later policy
 *     change only affects documents released after it, never ones
 *     already issued (decided 2026-10). This migration backfills it for
 *     every ALREADY-Completed request using TODAY's document_type
 *     setting  the best available approximation, since what the
 *     setting actually was on each request's own release date was never
 *     recorded before this feature existed.
 *
 * Run:
 *     php scripts/migrations/migrate-document-validity.php           # dry run
 *     php scripts/migrations/migrate-document-validity.php --apply
 *
 * Idempotent: each column is checked before being added/backfilled, so
 * a re-run after --apply reports "already migrated" for that part.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

// name => default months (matches docs/DATABASE_SCHEMA.sql's seed; 0 = never expires).
const DEFAULTS = [
    'Barangay Clearance'       => 6,
    'Certificate of Indigency' => 6,
    'Certificate of Residency' => 6,
    'Barangay ID'              => 36,
];

echo $apply ? "Applying document-validity migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

// --- Part 1: document_type.validity_months ("current policy") -------
if (column_exists($pdo, 'document_type', 'validity_months')) {
    echo "  document_type.validity_months: already migrated, skipping.\n";
} else {
    $rows = $pdo->query('SELECT id, doctype_name FROM document_type')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $months = DEFAULTS[$row['doctype_name']] ?? 6; // an unrecognized name (custom deployment) falls back to 6
        echo "  {$row['doctype_name']}: would set validity_months = {$months}.\n";
    }
    if ($apply) {
        $pdo->exec('ALTER TABLE document_type ADD COLUMN validity_months INT NOT NULL DEFAULT 6');
        $upd = $pdo->prepare('UPDATE document_type SET validity_months = ? WHERE id = ?');
        foreach ($rows as $row) {
            $upd->execute([DEFAULTS[$row['doctype_name']] ?? 6, $row['id']]);
        }
        echo '  document_type.validity_months: done, column added, ' . count($rows) . " row(s) set.\n";
    }
}

// --- Part 2: document_request.validity_months_at_release (frozen) ---
if (column_exists($pdo, 'document_request', 'validity_months_at_release')) {
    echo "  document_request.validity_months_at_release: already migrated, skipping.\n";
    echo "\nDone.\n";
    exit(0);
}

// Needs document_type.validity_months to already exist to backfill from
// (either from a prior run of Part 1 above, or this same run just above).
if (!column_exists($pdo, 'document_type', 'validity_months')) {
    echo "  document_request.validity_months_at_release: waiting on document_type.validity_months, run again.\n";
    exit($apply ? 1 : 0);
}

$completed = $pdo->query(
    "SELECT dr.id, dt.validity_months
       FROM document_request dr
       JOIN document_request_status drs ON drs.id = dr.docreq_status
       JOIN document_type dt ON dt.id = dr.doc_type
      WHERE drs.status_name = 'Completed'"
)->fetchAll(PDO::FETCH_ASSOC);

echo '  document_request.validity_months_at_release: ' . count($completed)
    . " already-released request(s) would be backfilled at TODAY's document_type setting"
    . " (the exact setting on each one's own release date was never recorded before this feature).\n";

if (!$apply) {
    echo "\nDone.\n";
    exit(0);
}

$pdo->exec('ALTER TABLE document_request ADD COLUMN validity_months_at_release INT NULL');

$upd = $pdo->prepare('UPDATE document_request SET validity_months_at_release = ? WHERE id = ?');
foreach ($completed as $row) {
    $upd->execute([(int) $row['validity_months'], $row['id']]);
}

echo '  document_request.validity_months_at_release: done, column added, ' . count($completed) . " row(s) backfilled.\n";
echo "Done.\n";
