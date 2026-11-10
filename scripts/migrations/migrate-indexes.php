<?php
/**
 * Database review (2026-11): indexes for the lookups that scanned whole tables (the public QR check, the PayMongo webhook,
 * the Audit Trail date filter, the per-IP login limit, the census queue), a UNIQUE rule on the QR token, and the JSON check
 * survey_duplicates was missing; also the resident indexes behind census matching. Adds indexes and constraints; the one data
 * change is trimming spaces around resident names and ID numbers so the plain comparisons keep matching.
 * Run: php scripts/migrations/migrate-indexes.php [--apply]. Idempotent. Take a backup first.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

function index_exists(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1');
    $stmt->execute([$table, $index]);
    return (bool) $stmt->fetchColumn();
}

/** $sql is a fixed statement written below, never input. */
function add_index(PDO $pdo, bool $apply, string $table, string $index, string $sql, string $why): void
{
    if (index_exists($pdo, $table, $index)) {
        echo "  {$table}.{$index}: already exists, skipping.\n";
        return;
    }
    echo "  {$table}.{$index}: would be added ({$why}).\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  {$table}.{$index}: added.\n";
    }
}

// QR token: UNIQUE only if no two documents already share one (NULLs do not count).
$dupes = (int) $pdo->query(
    'SELECT COUNT(*) FROM (SELECT qr_code_value FROM document_request WHERE qr_code_value IS NOT NULL
      GROUP BY qr_code_value HAVING COUNT(*) > 1) d'
)->fetchColumn();
if ($dupes > 0 && !index_exists($pdo, 'document_request', 'uq_docreq_qr')) {
    echo "  document_request.uq_docreq_qr: NOT added, {$dupes} QR token(s) are shared by more than one request.\n"
        . "    Find them: SELECT qr_code_value, COUNT(*) FROM document_request WHERE qr_code_value IS NOT NULL GROUP BY qr_code_value HAVING COUNT(*) > 1;\n";
} else {
    add_index($pdo, $apply, 'document_request', 'uq_docreq_qr',
        'ALTER TABLE document_request ADD UNIQUE KEY uq_docreq_qr (qr_code_value)',
        'public QR verify lookup, one token per document');
}

add_index($pdo, $apply, 'document_request', 'idx_docreq_paymongo',
    'ALTER TABLE document_request ADD KEY idx_docreq_paymongo (paymongo_link_id)', 'PayMongo webhook lookup');
add_index($pdo, $apply, 'court_reservations', 'idx_court_paymongo',
    'ALTER TABLE court_reservations ADD KEY idx_court_paymongo (paymongo_link_id)', 'PayMongo webhook lookup');
add_index($pdo, $apply, 'user_logs', 'idx_logs_date',
    'ALTER TABLE user_logs ADD KEY idx_logs_date (log_date)', 'Audit Trail date filter and newest-first order');
add_index($pdo, $apply, 'login_attempts', 'idx_login_attempts_ip',
    'ALTER TABLE login_attempts ADD KEY idx_login_attempts_ip (ip_address, attempt_time)', 'per-IP login and registration limits');
add_index($pdo, $apply, 'survey_submissions', 'idx_survey_status',
    'ALTER TABLE survey_submissions ADD KEY idx_survey_status (verification_status)', 'census review queue');

// Resident matching (find_matching_resident(), find_similar_residents()) now compares plain columns, so these indexes apply.
// The collation ignores case and trailing spaces, but a LEADING space would make a name or ID number stop matching, so
// trim those first. The only data change in this script: surrounding whitespace, nothing else.
$untrimmed = (int) $pdo->query(
    'SELECT COUNT(*) FROM resident_records
      WHERE CHAR_LENGTH(firstname) <> CHAR_LENGTH(TRIM(firstname))
         OR CHAR_LENGTH(lastname) <> CHAR_LENGTH(TRIM(lastname))
         OR CHAR_LENGTH(national_id_no) <> CHAR_LENGTH(TRIM(national_id_no))'
)->fetchColumn();
if ($untrimmed === 0) {
    echo "  resident_records names and ID numbers: no surrounding spaces, nothing to trim.\n";
} else {
    echo "  resident_records: {$untrimmed} row(s) have spaces around a name or ID number; would be trimmed.\n";
    if ($apply) {
        $n = $pdo->exec(
            'UPDATE resident_records
                SET firstname = TRIM(firstname), lastname = TRIM(lastname), national_id_no = TRIM(national_id_no)
              WHERE CHAR_LENGTH(firstname) <> CHAR_LENGTH(TRIM(firstname))
                 OR CHAR_LENGTH(lastname) <> CHAR_LENGTH(TRIM(lastname))
                 OR CHAR_LENGTH(national_id_no) <> CHAR_LENGTH(TRIM(national_id_no))'
        );
        echo "  resident_records: trimmed {$n} row(s).\n";
    }
}
add_index($pdo, $apply, 'resident_records', 'idx_resident_name_dob',
    'ALTER TABLE resident_records ADD KEY idx_resident_name_dob (lastname, firstname, dob)', 'census match by name and birth date');
add_index($pdo, $apply, 'resident_records', 'idx_resident_natid',
    'ALTER TABLE resident_records ADD KEY idx_resident_natid (national_id_no)', 'census match by ID number');
add_index($pdo, $apply, 'resident_records', 'idx_resident_dob',
    'ALTER TABLE resident_records ADD KEY idx_resident_dob (dob)', 'similar-resident search by birth year');

// survey_duplicates.submitted_data: the same JSON check survey_submissions already has.
$stmt = $pdo->prepare(
    "SELECT 1 FROM information_schema.check_constraints
      WHERE constraint_schema = DATABASE() AND table_name = 'survey_duplicates' AND check_clause LIKE '%submitted_data%' LIMIT 1"
);
$stmt->execute();
if ($stmt->fetchColumn()) {
    echo "  survey_duplicates.submitted_data JSON check: already exists, skipping.\n";
} else {
    $bad = (int) $pdo->query('SELECT COUNT(*) FROM survey_duplicates WHERE NOT JSON_VALID(submitted_data)')->fetchColumn();
    if ($bad > 0) {
        echo "  survey_duplicates.submitted_data JSON check: NOT added, {$bad} row(s) are not valid JSON.\n"
            . "    Find them: SELECT id FROM survey_duplicates WHERE NOT JSON_VALID(submitted_data);\n";
    } else {
        echo "  survey_duplicates.submitted_data JSON check: would be added.\n";
        if ($apply) {
            $pdo->exec('ALTER TABLE survey_duplicates ADD CONSTRAINT chk_dup_json CHECK (JSON_VALID(submitted_data))');
            echo "  survey_duplicates.submitted_data JSON check: added.\n";
        }
    }
}

echo $apply ? "\nDone.\n" : "\nNothing was changed.\n";
