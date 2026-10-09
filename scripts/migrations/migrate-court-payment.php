<?php
/**
 * Brings an EXISTING database up to the mandatory-PayMongo court reservation schema (see the
 * court_reservations and court_reservation_transactions comments in docs/DATABASE_SCHEMA.sql); a fresh
 * install gets it from the schema file. Five independently idempotent steps: 4 nullable columns on
 * court_reservations (NULL is right for older rows), the uq_court_ref_code UNIQUE key, widening the
 * slot_lock generated column so 'Expired' also frees a slot, creating court_reservation_transactions,
 * and seeding the court_reservation_fee setting (not load-bearing: barangay_setting() falls back to
 * the catalog default).
 * Run: php scripts/migrations/migrate-court-payment.php [--apply].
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

function index_exists(PDO $pdo, string $table, string $index_name): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.statistics
          WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?'
    );
    $stmt->execute([$table, $index_name]);
    return (bool) $stmt->fetchColumn();
}

function table_exists(PDO $pdo, string $name): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.tables
          WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->execute([$name]);
    return (bool) $stmt->fetchColumn();
}

echo "=====================================================================\n";
echo " Barangay RMS  court reservation payment migration\n";
echo "=====================================================================\n";
echo " Mode: " . ($apply ? 'APPLY' : 'dry run') . "\n";
echo "=====================================================================\n\n";

// --- Step 1: nullable columns -----------------------------------------
$new_columns = [
    'ref_code'              => "ADD COLUMN ref_code VARCHAR(6) NULL",
    'paymongo_link_id'      => "ADD COLUMN paymongo_link_id VARCHAR(64) NULL",
    'paymongo_checkout_url' => "ADD COLUMN paymongo_checkout_url VARCHAR(512) NULL",
    'payment_expires_at'    => "ADD COLUMN payment_expires_at DATETIME NULL",
];
$missing_columns = [];
foreach ($new_columns as $col => $ddl) {
    if (column_exists($pdo, 'court_reservations', $col)) {
        echo "  [1] court_reservations.{$col}: already exists  skipping.\n";
    } else {
        echo "  [1] court_reservations.{$col}: MISSING" . ($apply ? '  adding...' : '  would add.') . "\n";
        $missing_columns[$col] = $ddl;
    }
}
if ($apply && $missing_columns) {
    foreach ($missing_columns as $col => $ddl) {
        $pdo->exec("ALTER TABLE court_reservations {$ddl}");
        echo "      -> added {$col}.\n";
    }
}

// --- Step 2: uq_court_ref_code -----------------------------------------
if (index_exists($pdo, 'court_reservations', 'uq_court_ref_code')) {
    echo "  [2] uq_court_ref_code: already exists  skipping.\n";
} else {
    echo "  [2] uq_court_ref_code: MISSING" . ($apply ? '  adding...' : '  would add.') . "\n";
    if ($apply) {
        $pdo->exec('ALTER TABLE court_reservations ADD UNIQUE KEY uq_court_ref_code (ref_code)');
        echo "      -> added.\n";
    }
}

// --- Step 3: slot_lock generated-column expression ---------------------
$gen_expr_stmt = $pdo->prepare(
    "SELECT generation_expression FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name = 'court_reservations' AND column_name = 'slot_lock'"
);
$gen_expr_stmt->execute();
$current_expr = (string) $gen_expr_stmt->fetchColumn();
$needs_widening = stripos($current_expr, 'Expired') === false;

if (!$needs_widening) {
    echo "  [3] slot_lock expression: already includes 'Expired'  skipping.\n";
} else {
    echo "  [3] slot_lock expression: MISSING 'Expired'" . ($apply ? '  widening...' : '  would widen.') . "\n";
    if ($apply) {
        try {
            $pdo->exec(
                "ALTER TABLE court_reservations
                 MODIFY COLUMN slot_lock VARCHAR(80)
                   GENERATED ALWAYS AS (
                     IF(status IN ('Rejected', 'Expired'), NULL,
                        CONCAT(reservation_date, '|', time_start, '|', time_end))
                   ) STORED"
            );
            echo "      -> widened via MODIFY COLUMN.\n";
        } catch (PDOException $e) {
            // Fallback for a MySQL/MariaDB version that rejects MODIFY on a
            // generated column (supported on MySQL 8+/MariaDB 10.2+, so this
            // should be rare)  drop and recreate it, then restore the
            // UNIQUE index MODIFY would normally have kept in place.
            echo "      MODIFY COLUMN failed (" . $e->getMessage() . "), falling back to DROP+ADD...\n";
            $pdo->exec('ALTER TABLE court_reservations DROP COLUMN slot_lock');
            $pdo->exec(
                "ALTER TABLE court_reservations
                 ADD COLUMN slot_lock VARCHAR(80)
                   GENERATED ALWAYS AS (
                     IF(status IN ('Rejected', 'Expired'), NULL,
                        CONCAT(reservation_date, '|', time_start, '|', time_end))
                   ) STORED"
            );
            if (!index_exists($pdo, 'court_reservations', 'uq_court_active_slot')) {
                $pdo->exec('ALTER TABLE court_reservations ADD UNIQUE KEY uq_court_active_slot (slot_lock)');
            }
            echo "      -> widened via DROP+ADD, uq_court_active_slot verified.\n";
        }
    }
}

// --- Step 4: court_reservation_transactions -----------------------------
if (table_exists($pdo, 'court_reservation_transactions')) {
    echo "  [4] court_reservation_transactions: already exists  skipping.\n";
} else {
    echo "  [4] court_reservation_transactions: MISSING" . ($apply ? '  creating...' : '  would create.') . "\n";
    if ($apply) {
        $pdo->exec(
            "CREATE TABLE court_reservation_transactions (
              id INT AUTO_INCREMENT PRIMARY KEY,
              reservation_id INT NOT NULL,
              payment_type INT,
              firstname VARCHAR(50),
              midname VARCHAR(50),
              lastname VARCHAR(50),
              amount DECIMAL(10,2) NOT NULL,
              transac_date DATETIME DEFAULT CURRENT_TIMESTAMP,
              CONSTRAINT fk_crt_reservation FOREIGN KEY (reservation_id) REFERENCES court_reservations(id),
              CONSTRAINT fk_crt_paytype FOREIGN KEY (payment_type) REFERENCES payment_type(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        echo "      -> created.\n";
    }
}

// --- Step 5: court_reservation_fee setting ------------------------------
$fee_exists_stmt = $pdo->prepare('SELECT 1 FROM barangay_settings WHERE setting_key = ?');
$fee_exists_stmt->execute(['court_reservation_fee']);
if ($fee_exists_stmt->fetchColumn() !== false) {
    echo "  [5] barangay_settings.court_reservation_fee: already exists  skipping.\n";
} else {
    echo "  [5] barangay_settings.court_reservation_fee: MISSING" . ($apply ? '  inserting default...' : '  would insert default.') . "\n";
    if ($apply) {
        $ins = $pdo->prepare('INSERT INTO barangay_settings (setting_key, setting_value) VALUES (?, ?)');
        $ins->execute(['court_reservation_fee', '300.00']);
        echo "      -> inserted (₱300.00 placeholder  adjust via the admin Fees page).\n";
    }
}

echo "\n=====================================================================\n";
if (!$apply) {
    echo " Dry run  no changes made. Re-run with --apply to apply the above.\n";
} else {
    echo " Done.\n";
}
echo "=====================================================================\n";
