<?php
/**
 * =====================================================================
 * PLACE-OF-BIRTH SPLIT MIGRATION  scripts/migrations/migrate-split-place-of-birth.php
 * =====================================================================
 * 2026-10, per adviser: replaces the single free-text `pob` column with
 * `pob_city` (VARCHAR 100) + `pob_province` (VARCHAR 100, one of
 * PH_PROVINCES) on:
 *     resident_records, document_request, officials_staffs
 * and rewrites survey_submissions.submitted_data JSON from the `pob` key
 * to `pob_city` / `pob_province`. See includes/place-of-birth.php.
 *
 * Run:
 *     php scripts/migrations/migrate-split-place-of-birth.php           # dry run: shows how every distinct value would split
 *     php scripts/migrations/migrate-split-place-of-birth.php --apply   # add columns, backfill, drop `pob`, rewrite surveys
 *
 * BACKFILL: pob_split_legacy(): split on commas, drop a trailing
 * "Philippines", match the last part against the province list
 * (so "Batangas, Philippines" -> province Batangas, city blank;
 * "Lian, Batangas" -> Lian / Batangas). Anything it can't place goes
 * into the city field for staff to correct, never discarded. The dry run
 * prints every distinct value's result so it can be checked first.
 *
 * Idempotent and resumable: each step checks the columns first, so a
 * re-run after --apply reports "already migrated", and a run interrupted
 * between ADD and DROP picks up where it left off.
 *
 * All SQL is literal per table (CLAUDE.md: no string-built queries), so the
 * three tables are listed out in MIGRATIONS below rather than interpolated.
 * Back up the database first (Backup & Restore) on a real deployment.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo
require_once __DIR__ . '/../../includes/place-of-birth.php';

$apply = in_array('--apply', $argv, true);

const MIGRATIONS = [
    'resident_records' => [
        'add'    => 'ALTER TABLE resident_records ADD COLUMN pob_city VARCHAR(100) NULL AFTER pob, ADD COLUMN pob_province VARCHAR(100) NULL AFTER pob_city',
        'select' => 'SELECT id, pob FROM resident_records WHERE pob IS NOT NULL AND pob <> \'\'',
        'update' => 'UPDATE resident_records SET pob_city = ?, pob_province = ? WHERE id = ?',
        'drop'   => 'ALTER TABLE resident_records DROP COLUMN pob',
    ],
    'document_request' => [
        'add'    => 'ALTER TABLE document_request ADD COLUMN pob_city VARCHAR(100) NULL AFTER pob, ADD COLUMN pob_province VARCHAR(100) NULL AFTER pob_city',
        'select' => 'SELECT id, pob FROM document_request WHERE pob IS NOT NULL AND pob <> \'\'',
        'update' => 'UPDATE document_request SET pob_city = ?, pob_province = ? WHERE id = ?',
        'drop'   => 'ALTER TABLE document_request DROP COLUMN pob',
    ],
    'officials_staffs' => [
        'add'    => 'ALTER TABLE officials_staffs ADD COLUMN pob_city VARCHAR(100) NULL AFTER pob, ADD COLUMN pob_province VARCHAR(100) NULL AFTER pob_city',
        'select' => 'SELECT id, pob FROM officials_staffs WHERE pob IS NOT NULL AND pob <> \'\'',
        'update' => 'UPDATE officials_staffs SET pob_city = ?, pob_province = ? WHERE id = ?',
        'drop'   => 'ALTER TABLE officials_staffs DROP COLUMN pob',
    ],
];

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

echo $apply ? "Applying place-of-birth split...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$preview = []; // distinct old value => [city, province, count]

foreach (MIGRATIONS as $table => $sql) {
    if (!column_exists($pdo, $table, 'pob')) {
        echo "  {$table}: already migrated (no `pob` column), skipping.\n";
        continue;
    }

    $rows = $pdo->query($sql['select'])->fetchAll(PDO::FETCH_ASSOC);
    echo "  {$table}: " . count($rows) . " row(s) with a place of birth to split.\n";
    foreach ($rows as $row) {
        [$c, $p] = pob_split_legacy($row['pob']);
        $preview[$row['pob']] = [$c, $p, ($preview[$row['pob']][2] ?? 0) + 1];
    }

    if (!$apply) {
        continue;
    }

    if (!column_exists($pdo, $table, 'pob_city')) {
        $pdo->exec($sql['add']); // DDL auto-commits in MySQL, so it can't share the transaction below
    }

    $pdo->beginTransaction();
    $upd = $pdo->prepare($sql['update']);
    foreach ($rows as $row) {
        [$c, $p] = pob_split_legacy($row['pob']);
        $upd->execute([$c, $p, $row['id']]);
    }
    $pdo->commit();

    $pdo->exec($sql['drop']);
    echo "  {$table}: done, " . count($rows) . " row(s) backfilled, `pob` dropped.\n";
}

// --- survey_submissions.submitted_data JSON --------------------------
$subs = $pdo->query('SELECT id, submitted_data FROM survey_submissions')->fetchAll(PDO::FETCH_ASSOC);
$to_fix = [];
foreach ($subs as $s) {
    $data = json_decode((string) $s['submitted_data'], true);
    if (is_array($data) && array_key_exists('pob', $data)) {
        [$c, $p] = pob_split_legacy($data['pob']);
        if ($data['pob'] !== null && $data['pob'] !== '') {
            $preview[$data['pob']] = [$c, $p, ($preview[$data['pob']][2] ?? 0) + 1];
        }
        unset($data['pob']);
        $data['pob_city'] = $c;
        $data['pob_province'] = $p;
        $to_fix[$s['id']] = $data;
    }
}
echo '  survey_submissions: ' . count($to_fix) . " submission(s) with the old `pob` key.\n";
if ($apply && $to_fix) {
    $pdo->beginTransaction();
    $upd = $pdo->prepare('UPDATE survey_submissions SET submitted_data = ? WHERE id = ?');
    foreach ($to_fix as $id => $data) {
        $upd->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $id]);
    }
    $pdo->commit();
    echo "  survey_submissions: done.\n";
}

if ($preview) {
    echo "\nHow each distinct old value " . ($apply ? 'was' : 'would be') . " split:\n";
    foreach ($preview as $old => [$c, $p, $n]) {
        printf("  %-35s -> city: %-20s province: %-20s (%d)\n",
            '"' . $old . '"', $c === null ? '(blank)' : $c, $p === null ? '(blank)' : $p, $n);
    }
}

echo "\nDone.\n";
