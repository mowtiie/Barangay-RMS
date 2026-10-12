<?php
/**
 * Predefined blotter reasons (adviser, 2026-10-12): the list a blotter's reason is picked from, editable under Settings, Blotter
 * Reasons. Creates blotter_reasons with a starting list and adds blotters.reason_id (the chosen reason; a blotter also keeps the
 * wording in blotter_title, so renaming or archiving a reason never changes a filed blotter). Not in the approved data
 * dictionary; confirm with the adviser. Run migrate-permissions.php --apply afterwards for the new permission.
 * Run: php scripts/migrations/migrate-blotter-reasons.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function has_table(PDO $pdo, string $name): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$name]);
    return (bool) $stmt->fetchColumn();
}

function has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

const STARTING_REASONS = [
    'Noise complaint',
    'Physical altercation',
    'Verbal abuse or threats',
    'Harassment',
    'Theft',
    'Vandalism or damage to property',
    'Property or boundary dispute',
    'Debt or unpaid obligation',
    'Family or domestic dispute',
    'Animal-related complaint',
    'Trespassing',
    'Public disturbance',
];

echo $apply ? "Applying blotter reasons migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if (has_table($pdo, 'blotter_reasons')) {
    echo "  blotter_reasons: already exists, skipping.\n";
} else {
    echo "  blotter_reasons: would be created with " . count(STARTING_REASONS) . " starting reasons.\n";
    if ($apply) {
        $pdo->exec("CREATE TABLE blotter_reasons (
          id INT AUTO_INCREMENT PRIMARY KEY,
          label VARCHAR(100) NOT NULL,
          sort_order INT NOT NULL DEFAULT 0,
          date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
          date_modified DATETIME NULL,
          archive DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ins = $pdo->prepare('INSERT INTO blotter_reasons (label, sort_order, date_added) VALUES (?, ?, NOW())');
        foreach (STARTING_REASONS as $i => $label) {
            $ins->execute([$label, ($i + 1) * 10]);
        }
        echo "  blotter_reasons: created and seeded.\n";
    }
}

if (has_column($pdo, 'blotters', 'reason_id')) {
    echo "  blotters.reason_id: already exists, skipping.\n";
} else {
    echo "  blotters.reason_id: would be added (NULL for existing blotters, whose title is their reason).\n";
    if ($apply) {
        $pdo->exec('ALTER TABLE blotters
            ADD COLUMN reason_id INT NULL AFTER blotter_desc,
            ADD INDEX idx_blotter_reason (reason_id),
            ADD CONSTRAINT fk_blotter_reason FOREIGN KEY (reason_id) REFERENCES blotter_reasons(id)');
        echo "  blotters.reason_id: added with its index and foreign key.\n";
    }
}

$has_fk = $pdo->prepare("SELECT 1 FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND table_name = 'blotters' AND referenced_table_name = 'blotter_reasons'");
$has_fk->execute();
if ($has_fk->fetchColumn()) {
    echo "  blotters.reason_id foreign key: already exists, skipping.\n";
} elseif (has_column($pdo, 'blotters', 'reason_id') && has_table($pdo, 'blotter_reasons')) {
    echo "  blotters.reason_id foreign key: missing, would be added (a database built from DATABASE_SCHEMA.sql before 2026-10-13 lacks it).\n";
    if ($apply) {
        $pdo->exec('UPDATE blotters SET reason_id = NULL WHERE reason_id IS NOT NULL AND reason_id NOT IN (SELECT id FROM blotter_reasons)');
        $pdo->exec('ALTER TABLE blotters
            ADD INDEX idx_blotter_reason (reason_id),
            ADD CONSTRAINT fk_blotter_reason FOREIGN KEY (reason_id) REFERENCES blotter_reasons(id)');
        echo "  blotters.reason_id foreign key: added.\n";
    }
}
echo "\nDone.\n";
