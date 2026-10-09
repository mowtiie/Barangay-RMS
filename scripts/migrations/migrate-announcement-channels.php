<?php
/**
 * Adds two things not in the approved data dictionary (confirm with the adviser):
 * resident_records.notify_announcements_email TINYINT(1) DEFAULT 0 (opt-IN; the email counterpart of
 * notify_announcements, which stays the SMS flag) and email_log.announcement_id INT NULL with an FK to
 * announcements(id), linking an announcement email to its announcement. A database created while the
 * email flag briefly defaulted to 1 is flipped to 0 and back-filled once, keyed on the column default
 * so a resident's own later choice is never reset.
 * Run: php scripts/migrations/migrate-announcement-channels.php [--apply]. Idempotent.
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

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}

echo $apply ? "Applying announcement channels migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if (!table_exists($pdo, 'email_log')) {
    echo "  email_log: table not found -- run scripts/migrations/migrate-email-log.php --apply first.\n";
    exit(1);
}

$steps = [];

$email_comment = "COMMENT 'Email opt-in: announcements staff choose to email'";

if (!column_exists($pdo, 'resident_records', 'notify_announcements_email')) {
    echo "  resident_records.notify_announcements_email: missing.\n";
    $steps[] = [
        'Added resident_records.notify_announcements_email (everyone starts opted out).',
        "ALTER TABLE resident_records ADD COLUMN notify_announcements_email TINYINT(1) NOT NULL DEFAULT 0 $email_comment",
    ];
} else {
    $default = $pdo->prepare(
        'SELECT COLUMN_DEFAULT FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $default->execute(['resident_records', 'notify_announcements_email']);
    if ((int) $default->fetchColumn() === 0) {
        echo "  resident_records.notify_announcements_email: already migrated (DEFAULT 0), skipping.\n";
    } else {
        $opted_in = (int) $pdo->query('SELECT COUNT(*) FROM resident_records WHERE notify_announcements_email = 1')->fetchColumn();
        echo "  resident_records.notify_announcements_email: DEFAULT is 1; {$opted_in} resident(s) will be switched to opted out.\n";
        $steps[] = [
            'Changed notify_announcements_email DEFAULT to 0 and opted existing residents out.',
            "ALTER TABLE resident_records MODIFY COLUMN notify_announcements_email TINYINT(1) NOT NULL DEFAULT 0 $email_comment",
        ];
        $steps[] = [
            'Back-filled existing residents to opted out.',
            'UPDATE resident_records SET notify_announcements_email = 0 WHERE notify_announcements_email = 1',
        ];
    }
}

if (column_exists($pdo, 'email_log', 'announcement_id')) {
    echo "  email_log.announcement_id: already migrated, skipping.\n";
} else {
    echo "  email_log.announcement_id: missing.\n";
    $steps[] = [
        'Added email_log.announcement_id with its foreign key.',
        'ALTER TABLE email_log
           ADD COLUMN announcement_id INT NULL AFTER court_transaction_id,
           ADD CONSTRAINT fk_email_announcement FOREIGN KEY (announcement_id) REFERENCES announcements(id)',
    ];
}

if (!$steps) {
    exit(0);
}
if (!$apply) {
    echo "\n  Run with --apply to make these changes.\n";
    exit(0);
}

foreach ($steps as [$done, $sql]) {
    $pdo->exec($sql);
    echo "  $done\n";
}
echo "\n  Done.\n";
