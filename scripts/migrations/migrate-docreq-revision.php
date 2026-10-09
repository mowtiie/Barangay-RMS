<?php
/**
 * =====================================================================
 * DOCUMENT REQUEST REVISION MIGRATION  scripts/migrations/migrate-docreq-revision.php
 * =====================================================================
 * 2026-10, per adviser: Phase 1 (schema + foundations) of
 * docs/plans/DOCREQ_REVISION_PLAN.md, items S1–S12 of its §11. None of this is
 * in the original data dictionary  confirm with the adviser (the plan's
 * §15 sign-off list). S13 (the online copy limit) is a barangay_settings
 * key with a catalog default, so it needs no DDL here.
 *
 *   S1  document_request.channel ('online' | 'walkin'), backfilled
 *       'walkin' where resident_id IS NULL. Walk-ins will link to the
 *       resident they were autofilled from, so "no resident" can no
 *       longer mean "walk-in".
 *   S2  document_request.purpose_id  FK -> document_purpose (NULL = Other)
 *   S3  document_request.issued_at, backfilled for Completed rows from
 *       COALESCE(date_modified, date_added)  validity used to be counted
 *       from date_modified, which any later UPDATE would shift.
 *   S4  document_request.copies_allowed / copies_granted
 *   S5  document_request.issued_by  FK -> users
 *   S6  document_request.revoked_at / revoked_by (FK -> users) / revoke_reason
 *   S7  document_request.fee_note
 *   S8  new table document_copies (one row per numbered printed copy)
 *   S9  new table document_purpose (+ seed list, plan §8)
 *   S10 document_request_status rows 'Awaiting Payment', 'Revoked'
 *   S11 payment_type row 'Cash'
 *   S12 user_logs.user_id NULL + resident_id (FK -> resident_records,
 *       ON DELETE SET NULL) + CHECK at most one actor
 *   C   (Phase 5) closes requests still in the retired Submitted /
 *       Evaluation flow: status Revoked with a reason, logged as `system`
 *   R   deletes role_permissions rows of permission keys later phases
 *       retired from the catalog (RETIRED_PERMISSION_KEYS, near the end)
 *
 * Re-run it after pulling each later phase. Apart from C and R it is
 * purely additive.
 *
 * Run:
 *     php scripts/migrations/migrate-docreq-revision.php           # dry run
 *     php scripts/migrations/migrate-docreq-revision.php --apply
 *
 * Idempotent: every step checks before acting, so a re-run reports
 * "already migrated" for whatever is already in place. MariaDB commits
 * DDL implicitly, so steps are applied one by one rather than in a single
 * transaction; a failed run can simply be re-run after fixing the cause.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo
require_once __DIR__ . '/../../includes/constants.php';       // ROLE_* (system-actor.php needs ROLE_ADMIN)
require_once __DIR__ . '/../../includes/activity-logger.php'; // log_activity()  step C
require_once __DIR__ . '/../../includes/system-actor.php';    // system_actor_user_id()  step C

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

function column_nullable(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT is_nullable FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    return $stmt->fetchColumn() === 'YES';
}

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}

function constraint_exists(PDO $pdo, string $table, string $name): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.table_constraints
          WHERE constraint_schema = DATABASE() AND table_name = ? AND constraint_name = ?'
    );
    $stmt->execute([$table, $name]);
    return (bool) $stmt->fetchColumn();
}

/** Print what a step would do; run it only with --apply. */
function step(string $label, bool $done, callable $run): void
{
    global $apply;
    if ($done) {
        echo "  [ok]   $label: already migrated.\n";
        return;
    }
    if (!$apply) {
        echo "  [todo] $label\n";
        return;
    }
    $run();
    echo "  [done] $label\n";
}

/**
 * Plan §8 seed list. Labels are matched to document_type by name, so a
 * deployment with renamed documents just gets no seed rows for them
 * (staff add their own from Settings -> Document Purposes).
 */
const PURPOSE_SEED = [
    'Barangay Clearance' => [
        'Employment / Job application', 'Business permit', 'Police clearance', 'NBI clearance',
        'Loan application', 'Travel / Passport', 'Firearm license',
    ],
    'Certificate of Indigency' => [
        'Medical / Hospital assistance', 'Burial assistance', 'Scholarship / Educational assistance',
        'Financial assistance (DSWD / AICS)', 'PAO legal assistance', 'PhilHealth',
    ],
    'Certificate of Residency' => [
        'School enrollment', 'Scholarship', 'Bank account opening', 'Postal ID / Government ID',
        'Voter registration', 'Proof of address',
    ],
    'Barangay ID' => ['Identification', 'Proof of residency'],
];

echo $apply ? "Applying document request revision migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

// --- S9: document_purpose (before S2's FK points at it) --------------
step('S9  create table document_purpose', table_exists($pdo, 'document_purpose'), function () use ($pdo): void {
    $pdo->exec(
        'CREATE TABLE document_purpose (
           id INT AUTO_INCREMENT PRIMARY KEY,
           doc_type INT NOT NULL,
           label VARCHAR(100) NOT NULL,
           sort_order INT NOT NULL DEFAULT 0,
           date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
           date_modified DATETIME NULL,
           archive DATETIME NULL,
           CONSTRAINT fk_docpurpose_doctype FOREIGN KEY (doc_type) REFERENCES document_type(id)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
});

$purpose_count = table_exists($pdo, 'document_purpose')
    ? (int) $pdo->query('SELECT COUNT(*) FROM document_purpose')->fetchColumn()
    : 0;
step('S9  seed document_purpose (plan §8 list)', $purpose_count > 0, function () use ($pdo): void {
    $find = $pdo->prepare('SELECT id FROM document_type WHERE doctype_name = ?');
    $ins = $pdo->prepare('INSERT INTO document_purpose (doc_type, label, sort_order) VALUES (?, ?, ?)');
    foreach (PURPOSE_SEED as $doc_name => $labels) {
        $find->execute([$doc_name]);
        $doc_id = $find->fetchColumn();
        if ($doc_id === false) {
            echo "         (no document_type named '$doc_name', skipped its purposes)\n";
            continue;
        }
        foreach ($labels as $i => $label) {
            $ins->execute([(int) $doc_id, $label, ($i + 1) * 10]);
        }
    }
});

// --- S1–S7: document_request columns ----------------------------------
step('S1  document_request.channel (+ backfill walk-ins)', column_exists($pdo, 'document_request', 'channel'), function () use ($pdo): void {
    $pdo->exec("ALTER TABLE document_request ADD COLUMN channel ENUM('online','walkin') NOT NULL DEFAULT 'online' AFTER resident_id");
    $n = $pdo->exec("UPDATE document_request SET channel = 'walkin' WHERE resident_id IS NULL");
    echo "         $n existing walk-in row(s) backfilled.\n";
});

step('S2  document_request.purpose_id', column_exists($pdo, 'document_request', 'purpose_id'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE document_request ADD COLUMN purpose_id INT NULL AFTER docreq_purpose');
});
step('S2  FK fk_docreq_purpose', constraint_exists($pdo, 'document_request', 'fk_docreq_purpose'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE document_request ADD CONSTRAINT fk_docreq_purpose FOREIGN KEY (purpose_id) REFERENCES document_purpose(id)');
});

step('S3  document_request.issued_at (+ backfill released rows)', column_exists($pdo, 'document_request', 'issued_at'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE document_request ADD COLUMN issued_at DATETIME NULL AFTER qr_code_value');
    $n = $pdo->exec(
        "UPDATE document_request dr
           JOIN document_request_status s ON s.id = dr.docreq_status
            SET dr.issued_at = COALESCE(dr.date_modified, dr.date_added)
          WHERE s.status_name = 'Completed'"
    );
    echo "         $n released row(s) backfilled.\n";
});

step('S4  document_request.copies_allowed / copies_granted', column_exists($pdo, 'document_request', 'copies_allowed'), function () use ($pdo): void {
    $pdo->exec(
        'ALTER TABLE document_request
           ADD COLUMN copies_allowed INT NULL AFTER issued_at,
           ADD COLUMN copies_granted INT NOT NULL DEFAULT 0 AFTER copies_allowed'
    );
    // Already-released online requests get today's limit (setting, else
    // the catalog default of 3); walk-ins don't use the limit.
    $stmt = $pdo->prepare('SELECT setting_value FROM barangay_settings WHERE setting_key = ?');
    $stmt->execute(['docreq_online_copies']);
    $limit = (int) ($stmt->fetchColumn() ?: 3);
    $upd = $pdo->prepare(
        "UPDATE document_request SET copies_allowed = ?
          WHERE channel = 'online' AND issued_at IS NOT NULL"
    );
    $upd->execute([$limit]);
    echo '         ' . $upd->rowCount() . " released online row(s) set to $limit.\n";
});

step('S5  document_request.issued_by', column_exists($pdo, 'document_request', 'issued_by'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE document_request ADD COLUMN issued_by INT NULL AFTER copies_granted');
});
step('S5  FK fk_docreq_issued_by', constraint_exists($pdo, 'document_request', 'fk_docreq_issued_by'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE document_request ADD CONSTRAINT fk_docreq_issued_by FOREIGN KEY (issued_by) REFERENCES users(id)');
});

step('S6  document_request.revoked_at / revoked_by / revoke_reason', column_exists($pdo, 'document_request', 'revoked_at'), function () use ($pdo): void {
    $pdo->exec(
        'ALTER TABLE document_request
           ADD COLUMN revoked_at DATETIME NULL AFTER issued_by,
           ADD COLUMN revoked_by INT NULL AFTER revoked_at,
           ADD COLUMN revoke_reason TEXT NULL AFTER revoked_by'
    );
});
step('S6  FK fk_docreq_revoked_by', constraint_exists($pdo, 'document_request', 'fk_docreq_revoked_by'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE document_request ADD CONSTRAINT fk_docreq_revoked_by FOREIGN KEY (revoked_by) REFERENCES users(id)');
});

step('S7  document_request.fee_note', column_exists($pdo, 'document_request', 'fee_note'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE document_request ADD COLUMN fee_note VARCHAR(255) NULL AFTER revoke_reason');
});

// --- S8: document_copies ------------------------------------------------
step('S8  create table document_copies', table_exists($pdo, 'document_copies'), function () use ($pdo): void {
    $pdo->exec(
        "CREATE TABLE document_copies (
           id INT AUTO_INCREMENT PRIMARY KEY,
           docreq_id INT NOT NULL,
           copy_no INT NOT NULL,
           kind ENUM('original','reprint','granted') NOT NULL DEFAULT 'original',
           qr_token CHAR(32) NOT NULL,
           printed_by_user INT NULL,
           printed_by_resident INT NULL,
           printed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
           UNIQUE KEY uq_doccopy_token (qr_token),
           UNIQUE KEY uq_doccopy_number (docreq_id, copy_no),
           CONSTRAINT fk_doccopy_docreq FOREIGN KEY (docreq_id) REFERENCES document_request(id),
           CONSTRAINT fk_doccopy_user FOREIGN KEY (printed_by_user) REFERENCES users(id),
           CONSTRAINT fk_doccopy_resident FOREIGN KEY (printed_by_resident) REFERENCES resident_records(id) ON DELETE SET NULL
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
});

// --- S10 / S11: lookup rows -------------------------------------------
$has = function (string $table, string $col, string $value) use ($pdo): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM $table WHERE $col = ?"); // identifiers are literals below, never input
    $stmt->execute([$value]);
    return (bool) $stmt->fetchColumn();
};
foreach (['Awaiting Payment', 'Revoked'] as $status) {
    step("S10 document_request_status '$status'", $has('document_request_status', 'status_name', $status), function () use ($pdo, $status): void {
        $pdo->prepare('INSERT INTO document_request_status (status_name) VALUES (?)')->execute([$status]);
    });
}
step("S11 payment_type 'Cash'", $has('payment_type', 'type_name', 'Cash'), function () use ($pdo): void {
    $pdo->prepare('INSERT INTO payment_type (type_name) VALUES (?)')->execute(['Cash']);
});

// --- S12: user_logs resident actor --------------------------------------
step('S12 user_logs.user_id nullable', column_nullable($pdo, 'user_logs', 'user_id'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE user_logs MODIFY user_id INT NULL');
});
step('S12 user_logs.resident_id', column_exists($pdo, 'user_logs', 'resident_id'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE user_logs ADD COLUMN resident_id INT NULL AFTER user_id');
});
step('S12 FK fk_logs_resident', constraint_exists($pdo, 'user_logs', 'fk_logs_resident'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE user_logs ADD CONSTRAINT fk_logs_resident FOREIGN KEY (resident_id) REFERENCES resident_records(id) ON DELETE SET NULL');
});
step('S12 CHECK chk_logs_one_actor', constraint_exists($pdo, 'user_logs', 'chk_logs_one_actor'), function () use ($pdo): void {
    $pdo->exec('ALTER TABLE user_logs ADD CONSTRAINT chk_logs_one_actor CHECK (user_id IS NULL OR resident_id IS NULL)');
});

// --- C: close requests left in the retired review flow (Phase 5) ---------
// Staff review (Submitted -> Evaluation) is gone, so nothing could ever
// finish these. Plan §12 / D16: no real requests exist yet, so they are
// closed rather than handed off: status Revoked with a reason, one Audit
// Trail row each under the archived `system` account. Never auto-issued,
// since some may never have been paid.
const LEGACY_CLOSE_REASON = 'Superseded by the 2026-10 document request revision (staff review retired)';
$legacy = [];
if (column_exists($pdo, 'document_request', 'revoked_at')) {
    $legacy = $pdo->query(
        "SELECT dr.id, dr.ref_code FROM document_request dr
           JOIN document_request_status s ON s.id = dr.docreq_status
          WHERE dr.archive IS NULL AND s.status_name IN ('Submitted', 'Evaluation')"
    )->fetchAll(PDO::FETCH_ASSOC);
}
step('C   close ' . count($legacy) . ' request(s) left in the retired Submitted / Evaluation flow', !$legacy, function () use ($pdo, $legacy): void {
    $actor = system_actor_user_id($pdo);
    $revoked = (int) $pdo->query("SELECT id FROM document_request_status WHERE status_name = 'Revoked'")->fetchColumn();
    $upd = $pdo->prepare(
        'UPDATE document_request SET docreq_status = ?, revoked_at = NOW(), revoked_by = ?, revoke_reason = ?, date_modified = NOW() WHERE id = ?'
    );
    foreach ($legacy as $r) {
        $pdo->beginTransaction();
        $upd->execute([$revoked, $actor, LEGACY_CLOSE_REASON, $r['id']]);
        if ($actor !== null) {
            log_activity($actor, "Closed document request {$r['ref_code']} (#{$r['id']}): the staff review flow was retired");
        }
        $pdo->commit();
        echo "         closed {$r['ref_code']} (#{$r['id']})
";
    }
});

// --- Retired permission keys ---------------------------------------------
// Keys dropped from includes/permissions-catalog.php as each old action of
// the Submitted -> Evaluation -> Completed flow goes (Phases 3-5). Their
// role_permissions rows would otherwise linger in the Role Permissions data.
// Later phases append here; the step stays idempotent.
const RETIRED_PERMISSION_KEYS = [
    'document_requests.add',     // Phase 3: walk-ins use document_walkin.issue
    'document_requests.edit',    // Phase 5: staff review retired
    'document_requests.process', // Phase 5: staff review retired
];
if (table_exists($pdo, 'role_permissions')) {
    $ph = implode(',', array_fill(0, count(RETIRED_PERMISSION_KEYS), '?'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM role_permissions WHERE permission_key IN ($ph)");
    $stmt->execute(RETIRED_PERMISSION_KEYS);
    $left = (int) $stmt->fetchColumn();
    step('R   remove retired permission keys (' . implode(', ', RETIRED_PERMISSION_KEYS) . ')', $left === 0, function () use ($pdo, $ph, $left): void {
        $pdo->prepare("DELETE FROM role_permissions WHERE permission_key IN ($ph)")->execute(RETIRED_PERMISSION_KEYS);
        echo "         $left row(s) removed.\n";
    });
}

echo "\nDone.\n";
if (!$apply) {
    echo "Nothing was changed. Re-run with --apply.\n";
} else {
    echo "Next: php scripts/migrations/migrate-permissions.php --apply   (adds the new permission keys)\n";
}
