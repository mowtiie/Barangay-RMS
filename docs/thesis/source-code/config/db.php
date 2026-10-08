<?php
$env_file = dirname(__DIR__) . '/.env';

if (!file_exists($env_file)) {
    die('Database config error: .env file not found. Copy .env.example to .env and fill in your local DB credentials.');
}

$env = parse_ini_file($env_file);

if ($env === false) {
    die('Database config error: could not parse .env file (check for syntax errors  should be plain KEY=VALUE lines).');
}

date_default_timezone_set(trim($env['APP_TIMEZONE'] ?? '') ?: 'Asia/Manila');

try {
    $dsn = 'mysql:host=' . $env['DB_HOST'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4';

    $pdo = new PDO(
        $dsn,
        $env['DB_USER'],
        $env['DB_PASS'],
        [

            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $pdo->prepare('SET time_zone = ?')->execute([date('P')]);
} catch (PDOException $e) {

    die('Database connection failed: ' . $e->getMessage());
}

function test_db_connection(PDO $pdo): array {
    try {
        $pdo->query('SELECT 1');
        return ['success' => true, 'message' => 'Database connection OK.'];
    } catch (PDOException $e) {
        return ['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()];
    }
}
