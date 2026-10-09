<?php
/**
 * Splits the remaining single-field person names into firstname/midname/lastname to match
 * resident_records and officials_staffs (confirm with the adviser; see the table comments in
 * docs/DATABASE_SCHEMA.sql): transactions.resident_name, blotters.blotter_owner (complainant) and
 * blotters.blotter_to (complainee, as blotter_to_*). --apply adds the columns, backfills and DROPS the
 * old columns.
 * The backfill is a best-effort heuristic, since these were free text with no delimiter between a
 * middle name and a compound surname: 1 word -> firstname only (a business or group name); 2 words ->
 * firstname + lastname; 3 or more -> first word, last word as lastname and everything between as
 * midname. A compound surname like "Angel Del Rosario" therefore puts "Del" in midname, which is wrong
 * as a split but round-trips to the same displayed name; re-encode such rows by hand if needed.
 * Run: php scripts/migrations/migrate-name-split.php [--apply]. Idempotent (keyed on the OLD column).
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
