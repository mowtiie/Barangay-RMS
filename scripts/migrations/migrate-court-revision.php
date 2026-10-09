<?php
/**
 * =====================================================================
 * COURT RESERVATION REVISION MIGRATION  scripts/migrations/migrate-court-revision.php
 * =====================================================================
 * 2026-10 adviser revision (docs/plans/COURT_REVISION_PLAN.md, Phase 1): the
 * staff approval step is removed  a paid reservation is Confirmed  and
 * staff can cancel / reschedule / track manual refunds. Brings an
 * EXISTING database up to date; a fresh install via
 * scripts/setup/setup-database.php already gets the schema from
 * docs/DATABASE_SCHEMA.sql directly.
 *
 * Run:
 *     php scripts/migrations/migrate-court-revision.php            # dry run
 *     php scripts/migrations/migrate-court-revision.php --apply     # apply
 *
 * Every step checks its own "already done?" condition, so a re-run (or a
 * re-run after a partial failure) skips what's done:
 *   1. Add the new nullable columns to court_reservations (confirmed_at,
 *      policy_accepted_at, cancel_*, refund_*) and their FKs.
 *   2. status DEFAULT 'Pending'  'Pending Payment' (every insert sets it
 *      explicitly; this is just so the default isn't a retired value).
 *   3. Widen slot_lock so 'Cancelled' also frees a slot.
 *   4. Create court_reservation_reschedules.
 *   5. Data: 'Approved'  'Confirmed'.
 *   6. Data: legacy 'Pending' (paid, waiting for staff), oldest first
 *      'Confirmed' unless it overlaps a Confirmed row, in which case
 *      'Cancelled' + refund due (printed so staff can call the resident).
 *   7. Data: paid Rejected / Expired rows  refund_status 'Due' (what the
 *      old "Refund due" badge was computing on the fly).
 *   8. Permission key court_reservations.decide  court_reservations.manage.
 *
 * Steps 5-7 run in one transaction.
 *
 * NOT IN THE APPROVED DATA DICTIONARY  confirm with adviser (plan §9).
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

function fk_exists(PDO $pdo, string $table, string $name): bool
{
    $stmt = $pdo->prepare(
        "SELECT 1 FROM information_schema.table_constraints
          WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = ? AND constraint_type = 'FOREIGN KEY'"
    );
    $stmt->execute([$table, $name]);
    return (bool) $stmt->fetchColumn();
}

echo "=====================================================================\n";
echo " Barangay RMS  court reservation revision migration (2026-10)\n";
echo "=====================================================================\n";
echo " Mode: " . ($apply ? 'APPLY' : 'dry run') . "\n";
echo "=====================================================================\n\n";

// --- Step 1: columns + FKs ----------------------------------------------
$new_columns = [
    'confirmed_at'       => 'ADD COLUMN confirmed_at DATETIME NULL AFTER status',
    'policy_accepted_at' => 'ADD COLUMN policy_accepted_at DATETIME NULL AFTER confirmed_at',
    'cancel_reason'      => 'ADD COLUMN cancel_reason TEXT NULL AFTER rejection_reason',
    'cancelled_by'       => 'ADD COLUMN cancelled_by INT NULL AFTER cancel_reason',
    'cancelled_at'       => 'ADD COLUMN cancelled_at DATETIME NULL AFTER cancelled_by',
    'refund_status'      => 'ADD COLUMN refund_status VARCHAR(10) NULL AFTER cancelled_at',
    'refunded_at'        => 'ADD COLUMN refunded_at DATETIME NULL AFTER refund_status',
    'refunded_by'        => 'ADD COLUMN refunded_by INT NULL AFTER refunded_at',
    'refund_note'        => 'ADD COLUMN refund_note VARCHAR(255) NULL AFTER refunded_by',
];
foreach ($new_columns as $col => $ddl) {
    if (column_exists($pdo, 'court_reservations', $col)) {
        echo "  [1] court_reservations.{$col}: already exists  skipping.\n";
        continue;
    }
    echo "  [1] court_reservations.{$col}: MISSING" . ($apply ? '  adding...' : '  would add.') . "\n";
    if ($apply) {
        $pdo->exec("ALTER TABLE court_reservations {$ddl}");
    }
}

$new_fks = [
    'fk_court_cancelled_by' => 'ADD CONSTRAINT fk_court_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users(id)',
    'fk_court_refunded_by'  => 'ADD CONSTRAINT fk_court_refunded_by FOREIGN KEY (refunded_by) REFERENCES users(id)',
];
foreach ($new_fks as $name => $ddl) {
    if (fk_exists($pdo, 'court_reservations', $name)) {
        echo "  [1] {$name}: already exists  skipping.\n";
        continue;
    }
    echo "  [1] {$name}: MISSING" . ($apply ? '  adding...' : '  would add.') . "\n";
    if ($apply) {
        $pdo->exec("ALTER TABLE court_reservations {$ddl}");
    }
}

// --- Step 2: status default ----------------------------------------------
$def = $pdo->query(
    "SELECT column_default FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name = 'court_reservations' AND column_name = 'status'"
)->fetchColumn();
if (is_string($def) && stripos($def, 'Pending Payment') !== false) {
    echo "  [2] status default: already 'Pending Payment'  skipping.\n";
} else {
    echo "  [2] status default: " . var_export($def, true) . ($apply ? '  changing...' : '  would change') . " to 'Pending Payment'.\n";
    if ($apply) {
        $pdo->exec("ALTER TABLE court_reservations ALTER COLUMN status SET DEFAULT 'Pending Payment'");
    }
}

// --- Step 3: slot_lock releases on Cancelled ----------------------------
$expr = (string) $pdo->query(
    "SELECT generation_expression FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name = 'court_reservations' AND column_name = 'slot_lock'"
)->fetchColumn();
if (stripos($expr, 'Cancelled') !== false) {
    echo "  [3] slot_lock expression: already includes 'Cancelled'  skipping.\n";
} else {
    echo "  [3] slot_lock expression: MISSING 'Cancelled'" . ($apply ? '  widening...' : '  would widen.') . "\n";
    if ($apply) {
        $gen = "VARCHAR(80) GENERATED ALWAYS AS (
                  IF(status IN ('Rejected', 'Expired', 'Cancelled'), NULL,
                     CONCAT(reservation_date, '|', time_start, '|', time_end))
                ) STORED";
        try {
            $pdo->exec("ALTER TABLE court_reservations MODIFY COLUMN slot_lock {$gen}");
            echo "      -> widened via MODIFY COLUMN.\n";
        } catch (PDOException $e) {
            // Same fallback as scripts/migrations/migrate-court-payment.php step 3.
            echo "      MODIFY COLUMN failed (" . $e->getMessage() . "), falling back to DROP+ADD...\n";
            $pdo->exec('ALTER TABLE court_reservations DROP COLUMN slot_lock');
            $pdo->exec("ALTER TABLE court_reservations ADD COLUMN slot_lock {$gen}");
            echo "      -> widened via DROP+ADD.\n";
        }
        if (!index_exists($pdo, 'court_reservations', 'uq_court_active_slot')) {
            $pdo->exec('ALTER TABLE court_reservations ADD UNIQUE KEY uq_court_active_slot (slot_lock)');
            echo "      -> uq_court_active_slot restored.\n";
        }
    }
}

// --- Step 4: reschedule history -----------------------------------------
if (table_exists($pdo, 'court_reservation_reschedules')) {
    echo "  [4] court_reservation_reschedules: already exists  skipping.\n";
} else {
    echo "  [4] court_reservation_reschedules: MISSING" . ($apply ? '  creating...' : '  would create.') . "\n";
    if ($apply) {
        $pdo->exec(
            "CREATE TABLE court_reservation_reschedules (
              id INT AUTO_INCREMENT PRIMARY KEY,
              reservation_id INT NOT NULL,
              old_time_start DATETIME NOT NULL,
              old_time_end DATETIME NOT NULL,
              new_time_start DATETIME NOT NULL,
              new_time_end DATETIME NOT NULL,
              requested_by VARCHAR(10) NOT NULL,
              is_exception TINYINT(1) NOT NULL DEFAULT 0,
              reason TEXT NOT NULL,
              staff_id INT NOT NULL,
              date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
              CONSTRAINT fk_crr_reservation FOREIGN KEY (reservation_id) REFERENCES court_reservations(id),
              CONSTRAINT fk_crr_staff FOREIGN KEY (staff_id) REFERENCES users(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }
}

// --- Steps 5-7: data ------------------------------------------------------
// Needs the step 1 columns; in a dry run on an un-migrated DB, report counts only.
$columns_ready = column_exists($pdo, 'court_reservations', 'refund_status');
$paid_sql = 'EXISTS (SELECT 1 FROM court_reservation_transactions t WHERE t.reservation_id = cr.id)';

$approved = (int) $pdo->query("SELECT COUNT(*) FROM court_reservations WHERE status = 'Approved'")->fetchColumn();
echo "  [5] 'Approved' rows to mark 'Confirmed': {$approved}\n";

$pending = $pdo->query(
    "SELECT cr.id, cr.ref_code, cr.reservation_date, cr.time_start, cr.time_end,
            rr.firstname, rr.lastname, rr.contact_no
       FROM court_reservations cr JOIN resident_records rr ON rr.id = cr.resident_id
      WHERE cr.status = 'Pending'
      ORDER BY cr.date_created, cr.id"
)->fetchAll();
echo "  [6] legacy 'Pending' rows to resolve: " . count($pending) . "\n";

$refund_count = $columns_ready
    ? (int) $pdo->query(
        "SELECT COUNT(*) FROM court_reservations cr
          WHERE cr.status IN ('Rejected', 'Expired') AND cr.refund_status IS NULL AND {$paid_sql}"
    )->fetchColumn()
    : (int) $pdo->query(
        "SELECT COUNT(*) FROM court_reservations cr WHERE cr.status IN ('Rejected', 'Expired') AND {$paid_sql}"
    )->fetchColumn();
echo "  [7] paid Rejected/Expired rows to mark refund due: {$refund_count}\n";

$to_call = [];
if ($apply && ($approved + count($pending) + $refund_count) > 0) {
    try {
        $pdo->beginTransaction();

        $pdo->exec("UPDATE court_reservations SET status = 'Confirmed' WHERE status = 'Approved'");

        $overlap = $pdo->prepare(
            "SELECT 1 FROM court_reservations
              WHERE reservation_date = ? AND status = 'Confirmed' AND id <> ?
                AND time_start < ? AND time_end > ?
              LIMIT 1"
        );
        $confirm = $pdo->prepare("UPDATE court_reservations SET status = 'Confirmed', confirmed_at = NOW() WHERE id = ?");
        $cancel = $pdo->prepare(
            "UPDATE court_reservations
                SET status = 'Cancelled', cancelled_at = NOW(),
                    cancel_reason = 'Overlapping booking at system changeover',
                    refund_status = 'Due'
              WHERE id = ?"
        );
        foreach ($pending as $row) {
            $overlap->execute([$row['reservation_date'], $row['id'], $row['time_end'], $row['time_start']]);
            if ($overlap->fetchColumn() === false) {
                $confirm->execute([$row['id']]);
            } else {
                $cancel->execute([$row['id']]);
                $to_call[] = $row;
            }
        }

        $pdo->exec(
            "UPDATE court_reservations cr SET cr.refund_status = 'Due'
              WHERE cr.status IN ('Rejected', 'Expired') AND cr.refund_status IS NULL AND {$paid_sql}"
        );

        $pdo->commit();
        echo "      -> data migrated.\n";
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo "      !! data migration failed, rolled back: " . $e->getMessage() . "\n";
        exit(1);
    }
}

if ($to_call) {
    echo "\n  Cancelled because they overlapped a confirmed booking  contact these residents about a reschedule or refund:\n";
    foreach ($to_call as $r) {
        printf(
            "    #%d ref %s  %s %s %s-%s  %s\n",
            $r['id'], $r['ref_code'] ?? '-', trim($r['firstname'] . ' ' . $r['lastname']),
            $r['reservation_date'], substr($r['time_start'], 11, 5), substr($r['time_end'], 11, 5),
            $r['contact_no'] ?? 'no contact no.'
        );
    }
}

// --- Step 8: permission key rename ----------------------------------------
$old_key = 'court_reservations.decide';
$new_key = 'court_reservations.manage';
$old_rows = $pdo->prepare('SELECT user_access, can_access FROM role_permissions WHERE permission_key = ?');
$old_rows->execute([$old_key]);
$old_rows = $old_rows->fetchAll();
if (!$old_rows) {
    echo "\n  [8] {$old_key}: no rows  skipping.\n";
} else {
    echo "\n  [8] {$old_key}  {$new_key}: " . count($old_rows) . ' role row(s)' . ($apply ? '  renaming...' : '  would rename.') . "\n";
    if ($apply) {
        $pdo->beginTransaction();
        // Keep the role's existing on/off choice; if a manage row already
        // exists (e.g. migrate-permissions.php ran first), it wins.
        $ins = $pdo->prepare(
            'INSERT IGNORE INTO role_permissions (user_access, permission_key, can_access, date_modified)
             VALUES (?, ?, ?, NOW())'
        );
        foreach ($old_rows as $r) {
            $ins->execute([$r['user_access'], $new_key, $r['can_access']]);
        }
        $pdo->prepare('DELETE FROM role_permissions WHERE permission_key = ?')->execute([$old_key]);
        $pdo->commit();
    }
}

echo "\nDone." . ($apply ? '' : ' Dry run only  re-run with --apply to make these changes.') . "\n";
