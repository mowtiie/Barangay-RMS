<?php
/**
 * One-command version of docs/guides/SETUP.md section 4, for anyone who prefers it to phpMyAdmin. It
 * connects to the server in .env WITHOUT selecting DB_NAME (it may not exist), creates it (utf8mb4),
 * imports docs/DATABASE_SCHEMA.sql with the same quote/comment-aware splitter Backup & Restore uses
 * (backup_restore_php_native()), and seeds the role permissions by running
 * scripts/migrations/migrate-permissions.php --apply as a subprocess. That last step is required:
 * has_permission() fails closed on an empty role_permissions table, so every Chairman, Secretary and
 * BHW would be locked out.
 * It does NOT seed accounts or demo data; that is the separate opt-in seed-demo-data.php.
 * Safety: without --apply it only reports. With --apply and no --drop it REFUSES a database that
 * already has tables; --drop wipes and recreates the whole database. --drop-tables is for shared hosting, where a script
 * cannot drop or create a database: it empties the existing database (every table, foreign keys off) and imports the schema again.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../includes/backup-helper.php'; // backup_restore_php_native(), backup_quote_ident()

$apply = in_array('--apply', $argv, true);
$drop  = in_array('--drop', $argv, true);
$drop_tables = in_array('--drop-tables', $argv, true);
if ($drop && $drop_tables) {
    fwrite(STDERR, "Use --drop or --drop-tables, not both.\n");
    exit(1);
}

// ---------------------------------------------------------------------
// Load .env by hand, config/db.php can't be used here, because it
// connects straight to DB_NAME and dies if that database doesn't exist
// yet, which is exactly the situation this script is meant to handle.
// ---------------------------------------------------------------------
$env_file = dirname(__DIR__, 2) . '/.env';
if (!file_exists($env_file)) {
    fwrite(STDERR, "Database config error: .env file not found. Copy .env.example to .env and fill in your local DB credentials.\n");
    exit(1);
}
$env = parse_ini_file($env_file);
if ($env === false) {
    fwrite(STDERR, "Database config error: could not parse .env file (check for syntax errors  should be plain KEY=VALUE lines, ';' for comments).\n");
    exit(1);
}

$db_host = $env['DB_HOST'] ?? '';
$db_name = $env['DB_NAME'] ?? '';
$db_user = $env['DB_USER'] ?? '';
$db_pass = $env['DB_PASS'] ?? '';

if ($db_host === '' || $db_name === '') {
    fwrite(STDERR, "DB_HOST / DB_NAME missing from .env  check it against .env.example.\n");
    exit(1);
}

$schema_path = dirname(__DIR__, 2) . '/docs/DATABASE_SCHEMA.sql';
if (!is_file($schema_path)) {
    fwrite(STDERR, "Can't find docs/DATABASE_SCHEMA.sql  is this being run from the project root?\n");
    exit(1);
}

// ---------------------------------------------------------------------
// Connect at the SERVER level (no dbname) so CREATE/DROP DATABASE work
// regardless of whether DB_NAME exists yet.
// ---------------------------------------------------------------------
try {
    $server_pdo = new PDO(
        'mysql:host=' . $db_host . ';charset=utf8mb4',
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    fwrite(STDERR, "Could not connect to the MySQL/MariaDB server at '{$db_host}': " . $e->getMessage() . "\n");
    exit(1);
}

$exists_stmt = $server_pdo->prepare(
    'SELECT 1 FROM information_schema.schemata WHERE schema_name = ?'
);
$exists_stmt->execute([$db_name]);
$db_exists = (bool) $exists_stmt->fetchColumn();

$table_count = 0;
if ($db_exists) {
    $count_stmt = $server_pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?'
    );
    $count_stmt->execute([$db_name]);
    $table_count = (int) $count_stmt->fetchColumn();
}

echo "=====================================================================\n";
echo " Barangay RMS  database setup\n";
echo "=====================================================================\n";
echo " Target server   : {$db_host}\n";
echo " Target database : {$db_name}  " . ($db_exists ? "exists, {$table_count} table(s)" : 'does not exist') . "\n";
echo " Mode            : " . ($apply ? ($drop ? 'APPLY + DROP existing first' : ($drop_tables ? 'APPLY + EMPTY the existing tables first' : 'APPLY')) : 'dry run') . "\n";
echo "=====================================================================\n\n";

if ($drop_tables && !$db_exists) {
    fwrite(STDERR, "--drop-tables needs the database '{$db_name}' to exist already (create it in cPanel, MySQL Databases).\n");
    exit(1);
}

if ($db_exists && $table_count > 0 && !$drop && !$drop_tables) {
    echo "'{$db_name}' already has {$table_count} table(s) in it.\n\n";
    echo "This script only sets up a FRESH database  it won't import on top\n";
    echo "of an existing one. Either point .env at an empty database name, or\n";
    echo "re-run with --apply --drop to DROP '{$db_name}' and recreate it from\n";
    echo "scratch (this destroys everything currently in it).\n";
    exit($apply ? 1 : 0);
}

if (!$apply) {
    echo "Dry run  no changes made. This would:\n";
    if ($drop_tables) {
        echo "  1. DROP all {$table_count} table(s) in {$db_name} (the database itself stays)\n";
        echo "  2. Import docs/DATABASE_SCHEMA.sql\n";
        echo "  3. Seed the role-permissions matrix (scripts/migrations/migrate-permissions.php --apply)\n";
        echo "\nRe-run with --apply to actually do this. THIS ERASES EVERYTHING IN {$db_name}.\n";
        exit(0);
    }
    if ($drop && $db_exists) {
        echo "  1. DROP DATABASE {$db_name} (destroying its {$table_count} table(s))\n";
        echo "  2. CREATE DATABASE {$db_name}\n";
    } elseif (!$db_exists) {
        echo "  1. CREATE DATABASE {$db_name}\n";
    } else {
        echo "  1. (database already exists and is empty  reuse it)\n";
    }
    echo "  " . ($drop && $db_exists ? '3' : '2') . ". Import docs/DATABASE_SCHEMA.sql\n";
    echo "  " . ($drop && $db_exists ? '4' : '3') . ". Seed the role-permissions matrix (scripts/migrations/migrate-permissions.php --apply)\n";
    echo "\nRe-run with --apply to actually do this";
    echo $db_exists && $table_count > 0 ? " (add --drop too  see above).\n" : ".\n";
    exit(0);
}

$quoted_name = backup_quote_ident($db_name);

if ($drop_tables) {
    try {
        $tables = $server_pdo->prepare('SELECT table_name, table_type FROM information_schema.tables WHERE table_schema = ?');
        $tables->execute([$db_name]);
        $server_pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables->fetchAll() as $t) {
            $name = backup_quote_ident($db_name) . '.' . backup_quote_ident($t['table_name']);
            $server_pdo->exec(($t['table_type'] === 'VIEW' ? 'DROP VIEW ' : 'DROP TABLE ') . $name);
        }
        $server_pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        echo "Emptied database '{$db_name}' ({$table_count} table(s) dropped).\n";
    } catch (PDOException $e) {
        fwrite(STDERR, "Could not empty the database: " . $e->getMessage() . "\n");
        exit(1);
    }
}

try {
    if ($drop && $db_exists) {
        $server_pdo->exec("DROP DATABASE {$quoted_name}");
        echo "Dropped existing database '{$db_name}'.\n";
    }

    $server_pdo->exec("CREATE DATABASE IF NOT EXISTS {$quoted_name} CHARACTER SET utf8mb4");
    echo "Database '{$db_name}' ready.\n";
} catch (PDOException $e) {
    fwrite(STDERR, "Could not create the database: " . $e->getMessage() . "\n");
    exit(1);
}

// Fresh connection scoped to the (now-existing) database, so the
// unqualified CREATE TABLE / INSERT statements in the schema file land
// in the right place.
try {
    $db_pdo = new PDO(
        'mysql:host=' . $db_host . ';dbname=' . $db_name . ';charset=utf8mb4',
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    fwrite(STDERR, "Database was created but the follow-up connection to it failed: " . $e->getMessage() . "\n");
    exit(1);
}

echo "Importing docs/DATABASE_SCHEMA.sql ...\n";
$import = backup_restore_php_native($db_pdo, $schema_path);
if (!$import['ok']) {
    fwrite(STDERR, "Schema import FAILED: " . $import['error'] . "\n");
    exit(1);
}
echo "Imported schema ({$import['statements_run']} statement(s)).\n\n";

echo "Seeding the role-permissions matrix ...\n";
echo "---------------------------------------------------------------------\n";
$exit_code = 0;
passthru(
    escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/migrations/migrate-permissions.php') . ' --apply',
    $exit_code
);
echo "---------------------------------------------------------------------\n\n";

if ($exit_code !== 0) {
    fwrite(STDERR, "migrate-permissions.php exited with an error (code {$exit_code})  the database\n");
    fwrite(STDERR, "was created and the schema imported, but the permissions matrix is not\n");
    fwrite(STDERR, "seeded. Re-run: php scripts/migrations/migrate-permissions.php --apply\n");
    exit(1);
}

echo "=====================================================================\n";
echo " Done. '{$db_name}' is a fresh, usable database.\n";
echo "=====================================================================\n";
echo " Next steps:\n";
echo "   - Create the first System Administrator: php scripts/setup/create-admin.php\n";
echo "   - Then, optionally, the Chairman/Secretary/BHW + a sample resident:\n";
echo "       php scripts/seed/seed-demo-data.php --yes      (asks: live or mock accounts)\n";
echo "=====================================================================\n";
