<?php
// Load .env file
$env_file = dirname(__DIR__) . '/.env';
if (!file_exists($env_file)) {
    die('Error: .env file not found');
}

$env = parse_ini_file($env_file);
if (!$env) {
    die('Error: Could not parse .env file');
}

// PDO connection
try {
    $pdo = new PDO(
        'mysql:host=' . $env['DB_HOST'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4',
        $env['DB_USER'],
        $env['DB_PASS'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}
