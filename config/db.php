<?php
/**
 * Gives every page the PDO connection `$pdo`, using the DB_* settings in .env (docs/guides/ENV.md).
 * All SQL in the project goes through prepared statements on this connection (CLAUDE.md).
 * The tables are described in docs/DATABASE_SCHEMA.sql.
 */

// Credentials live in .env (never committed, see .gitignore) so each machine and the live server can differ
// without a code change. Copy .env.example to .env on a new machine.
$env_file = dirname(__DIR__) . '/.env';

if (!file_exists($env_file)) {
    die('Database config error: .env file not found. Copy .env.example to .env and fill in your local DB credentials.');
}

$env = parse_ini_file($env_file);

if ($env === false) {
    die('Database config error: could not parse .env file (check for syntax errors: it should be plain KEY=VALUE lines).');
}

// PHP and MySQL must share one clock: the app compares PHP times (date(), strtotime()) with MySQL times (NOW()),
// for example the login lockout window. Asia/Manila has no daylight saving, so a fixed offset is exact.
date_default_timezone_set(trim($env['APP_TIMEZONE'] ?? '') ?: 'Asia/Manila');

try {
    // charset=utf8mb4 must match the tables (also utf8mb4) or text can come back garbled.
    $dsn = 'mysql:host=' . $env['DB_HOST'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4';

    $pdo = new PDO(
        $dsn,
        $env['DB_USER'],
        $env['DB_PASS'],
        [
            // A failed query throws instead of silently returning false.
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Real server-side prepared statements: the SQL and the values travel separately, which is what stops
            // SQL injection, and typed columns are compared with the right type.
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $pdo->prepare('SET time_zone = ?')->execute([date('P')]);
} catch (PDOException $e) {
    // The message can reveal the database host and user name, so a browser only gets a generic line and the
    // detail goes to the error log. Command-line scripts (setup, migrations) still print it.
    error_log('Database connection failed: ' . $e->getMessage());
    if (PHP_SAPI === 'cli') {
        die('Database connection failed: ' . $e->getMessage() . PHP_EOL);
    }
    http_response_code(503);
    die('The system could not reach the database. Please try again in a moment.');
}

function test_db_connection(PDO $pdo): array {
    try {
        $pdo->query('SELECT 1');
        return ['success' => true, 'message' => 'Database connection OK.'];
    } catch (PDOException $e) {
        return ['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()];
    }
}
