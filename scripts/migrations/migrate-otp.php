<?php
/**
 * =====================================================================
 * OTP MIGRATION  scripts/migrations/migrate-otp.php
 * =====================================================================
 * 2026-10, per adviser: one-time codes at resident registration and at
 * resident + staff login, with "Remember this device" (docs/plans/OTP_PLAN.md).
 *
 *   - otp_codes          one row per code sent (hash only)
 *   - trusted_devices    remembered browsers (token hash only)
 *   - resident_records.email_verified_at
 *   - users.email_verified_at
 *
 * Not in the approved data dictionary  confirm with the adviser.
 *
 * Run:
 *     php scripts/migrations/migrate-otp.php           # dry run
 *     php scripts/migrations/migrate-otp.php --apply
 *
 * Idempotent: each part is checked first and skipped if already there.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

// Same definitions as docs/DATABASE_SCHEMA.sql.
$tables = [
    'otp_codes' => "CREATE TABLE otp_codes (
          id INT AUTO_INCREMENT PRIMARY KEY,
          purpose VARCHAR(10) NOT NULL,
          account_key VARCHAR(120) NOT NULL,
          user_id INT NULL,
          resident_id INT NULL,
          channel VARCHAR(5) NOT NULL,
          destination VARCHAR(100) NOT NULL,
          code_hash VARCHAR(255) NOT NULL,
          attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
          send_failed TINYINT(1) NOT NULL DEFAULT 0,
          expires_at DATETIME NOT NULL,
          consumed_at DATETIME NULL,
          ip_address VARCHAR(45) NOT NULL,
          date_added DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_otp_account (account_key, date_added),
          INDEX idx_otp_ip (ip_address, date_added),
          CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
          CONSTRAINT fk_otp_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'trusted_devices' => "CREATE TABLE trusted_devices (
          id INT AUTO_INCREMENT PRIMARY KEY,
          user_id INT NULL,
          resident_id INT NULL,
          token_hash CHAR(64) NOT NULL,
          label VARCHAR(100) NOT NULL,
          expires_at DATETIME NOT NULL,
          last_used_at DATETIME NULL,
          date_added DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_trusted_token (token_hash),
          CONSTRAINT fk_trusted_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
          CONSTRAINT fk_trusted_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

$columns = [
    ['resident_records', 'email_verified_at', 'ALTER TABLE resident_records ADD COLUMN email_verified_at DATETIME NULL'],
    ['users', 'email_verified_at', 'ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL'],
];

echo $apply ? "Applying OTP migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ($tables as $name => $sql) {
    if (table_exists($pdo, $name)) {
        echo "  {$name}: already migrated, skipping.\n";
        continue;
    }
    echo "  {$name}: would be created.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  {$name}: created.\n";
    }
}

foreach ($columns as [$table, $column, $sql]) {
    if (column_exists($pdo, $table, $column)) {
        echo "  {$table}.{$column}: already migrated, skipping.\n";
        continue;
    }
    echo "  {$table}.{$column}: would be added.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  {$table}.{$column}: added.\n";
    }
}
