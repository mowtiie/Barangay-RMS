<?php
/**
 * =====================================================================
 * EMAIL LOG MIGRATION  scripts/migrations/migrate-email-log.php
 * =====================================================================
 * 2026-10, per adviser: residents are emailed an Electronic Payment
 * Acknowledgement after paying online through PayMongo. This creates the
 * `email_log` outbox/history table those emails go through  see
 * docs/DATABASE_SCHEMA.sql's email_log comment and
 * includes/payment-acknowledgement.php. Not in the approved data
 * dictionary (confirm with the adviser).
 *
 * Run:
 *     php scripts/migrations/migrate-email-log.php           # dry run
 *     php scripts/migrations/migrate-email-log.php --apply
 *
 * Idempotent: reports "already migrated" if the table exists.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

echo $apply ? "Applying email_log migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$stmt = $pdo->prepare(
    'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
);
$stmt->execute(['email_log']);

if ($stmt->fetchColumn()) {
    echo "  email_log: already migrated, skipping.\n";
    exit(0);
}

echo "  email_log: would be created.\n";

if ($apply) {
    // Same definition as docs/DATABASE_SCHEMA.sql.
    $pdo->exec(
        "CREATE TABLE email_log (
          id INT AUTO_INCREMENT PRIMARY KEY,
          email_type VARCHAR(30) NOT NULL DEFAULT 'payment_ack',
          transaction_id INT NULL,
          court_transaction_id INT NULL,
          recipient VARCHAR(100) NULL,
          subject VARCHAR(255) NOT NULL,
          status VARCHAR(10) NOT NULL DEFAULT 'Pending',
          attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
          last_error VARCHAR(255) NULL,
          dedupe_key VARCHAR(50) NULL,
          requested_by INT NULL,
          date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
          date_modified DATETIME NULL,
          date_sent DATETIME NULL,
          UNIQUE KEY uq_email_log_dedupe (dedupe_key),
          INDEX idx_email_log_status (status, date_modified),
          CONSTRAINT fk_email_txn FOREIGN KEY (transaction_id) REFERENCES transactions(id),
          CONSTRAINT fk_email_court_txn FOREIGN KEY (court_transaction_id) REFERENCES court_reservation_transactions(id),
          CONSTRAINT fk_email_requested_by FOREIGN KEY (requested_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    echo "  email_log: created.\n";
}
