<?php
/**
 * ONE-TIME. Drops survey_round_ranges: household ranges were removed (a household's Health Worker is its sitio's).
 * Run: php scripts/migrations/drop-round-ranges.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
$stmt->execute(['survey_round_ranges']);

echo $apply ? "Dropping survey_round_ranges...\n\n" : "Dry run (pass --apply to make changes)...\n\n";
if (!$stmt->fetchColumn()) {
    echo "  survey_round_ranges: not there, nothing to do.\n";
    exit(0);
}
echo '  survey_round_ranges: ' . (int) $pdo->query('SELECT COUNT(*) FROM survey_round_ranges')->fetchColumn() . " row(s) would be dropped.\n";
if ($apply) {
    $pdo->exec('DROP TABLE survey_round_ranges');
    echo "  survey_round_ranges: dropped.\n";
}
