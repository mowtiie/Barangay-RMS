<?php
/**
 * =====================================================================
 * NAME-SPLIT MIGRATION  scripts/migrations/migrate-name-split.php
 * =====================================================================
 * Splits the two remaining single-field person names in the schema into
 * firstname/midname/lastname, matching resident_records/document_request/
 * officials_staffs (2026-09, confirm with adviser  see the comments on
 * both tables in docs/DATABASE_SCHEMA.sql):
 *
 *   - transactions.resident_name          -> firstname/midname/lastname
 *   - blotters.blotter_owner (complainant) -> blotter_owner_firstname/
 *                                              _midname/_lastname
 *   - blotters.blotter_to    (complainee)  -> blotter_to_firstname/
 *                                              _midname/_lastname
 *
 * Run:
 *     php scripts/migrations/migrate-name-split.php            # dry run  reports only
 *     php scripts/migrations/migrate-name-split.php --apply     # add columns, backfill,
 *                                                     # drop the old columns
 *
 * BACKFILL HEURISTIC (best-effort  these were free-text fields, there's
 * no reliable delimiter between a middle name and a compound surname):
 *   1 word  -> firstname = that word, midname/lastname = NULL
 *              (a non-person entry like a business/group name)
 *   2 words -> firstname = word 1, lastname = word 2, midname = NULL
 *   3+ words -> firstname = first word, lastname = LAST word, midname =
 *              everything in between. For a compound surname like
 *              "Angel Del Rosario" this puts "Del" in midname and
 *              "Rosario" in lastname  WRONG as a semantic split, but it
 *              round-trips back to the same displayed full name, and the
 *              existing rows are demo data (18 blotters, 1 transaction
 *              locally), not real records. Re-encode by hand afterward if
 *              a real compound surname needs correcting.
 *
 * Idempotent: checks the OLD column before doing anything, so re-running
 * after a successful --apply is a no-op (reports "already migrated").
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

/**
 * "Juan Gonzales Dela Cruz" -> ['Juan', 'Gonzales Dela', 'Cruz']
 * See the file header for why the 3+-word case is a lossy heuristic.
 *
 * @return array{0:?string,1:?string,2:?string}
 */
function split_name(?string $name): array
{
    $name = trim((string) $name);
    if ($name === '') {
        return [null, null, null];
    }
    $words = preg_split('/\s+/', $name);
    $count = count($words);

    if ($count === 1) {
        return [$words[0], null, null];
    }
    if ($count === 2) {
        return [$words[0], null, $words[1]];
    }
    $first = array_shift($words);
    $last = array_pop($words);
    return [$first, implode(' ', $words), $last];
}

/**
 * Add three new name columns to $table, backfill them from $old_column
 * via split_name(), then drop $old_column. No-op (reports only) if
 * $old_column is already gone  either never existed here or a prior
 * --apply run already did this table.
 *
 * @param string $prefix column name prefix, e.g. '' or 'blotter_owner_'
 */
function migrate_name_column(PDO $pdo, bool $apply, string $table, string $old_column, string $prefix): void
{
    // $table/$old_column/$prefix are interpolated into ALTER/SELECT/UPDATE
    // below  identifiers can't be bound as PDO params. Every call site at
    // the bottom of this file passes a literal string (no argv-driven table
    // or column), so this can never actually trip; it's belt-and-braces so
    // the function can't be pointed at attacker input by a future caller.
    $ident = '/^[a-z_][a-z0-9_]*$/i';
    if (!preg_match($ident, $table) || !preg_match($ident, $old_column)) {
        throw new InvalidArgumentException('migrate_name_column: bad table/column name');
    }
    if ($prefix !== '' && !preg_match($ident, $prefix)) {
        throw new InvalidArgumentException("migrate_name_column: bad column prefix '{$prefix}'");
    }

    if (!column_exists($pdo, $table, $old_column)) {
        echo "  {$table}.{$old_column}: already migrated (column not found)  skipping.\n";
        return;
    }

    $count = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    echo "  {$table}.{$old_column}: {$count} row(s) to backfill into "
        . "{$prefix}firstname/{$prefix}midname/{$prefix}lastname.\n";

    if (!$apply) {
        return;
    }

    $pdo->exec(
        "ALTER TABLE {$table}
            ADD COLUMN {$prefix}firstname VARCHAR(50) AFTER {$old_column},
            ADD COLUMN {$prefix}midname VARCHAR(50) AFTER {$prefix}firstname,
            ADD COLUMN {$prefix}lastname VARCHAR(50) AFTER {$prefix}midname"
    );

    $rows = $pdo->query("SELECT id, {$old_column} FROM {$table}")->fetchAll();
    $upd = $pdo->prepare(
        "UPDATE {$table} SET {$prefix}firstname = ?, {$prefix}midname = ?, {$prefix}lastname = ? WHERE id = ?"
    );
    foreach ($rows as $row) {
        [$first, $mid, $last] = split_name($row[$old_column]);
        $upd->execute([$first, $mid, $last, $row['id']]);
    }

    $pdo->exec("ALTER TABLE {$table} DROP COLUMN {$old_column}");
    echo "  {$table}.{$old_column}: done  column dropped, {$count} row(s) backfilled.\n";
}

echo $apply ? "Applying name-split migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

migrate_name_column($pdo, $apply, 'transactions', 'resident_name', '');
migrate_name_column($pdo, $apply, 'blotters', 'blotter_owner', 'blotter_owner_');
migrate_name_column($pdo, $apply, 'blotters', 'blotter_to', 'blotter_to_');

echo "\nDone.\n";
