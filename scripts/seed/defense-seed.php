<?php
/**
 * One command that builds the defense demo from nothing: resets the database (setup-database.php --drop, which also
 * seeds the permissions), empties the uploads, loads the demo accounts and sample records (seed-demo-data.php --mode=mock),
 * names the Head BHW, applies the demo barangay settings (contact details, seals, Punong Barangay signature), then checks the result and prints the logins. Demo laptop only: it refuses a live address.
 * Run: php scripts/seed/defense-seed.php --yes [--bulk=25] [--keep-uploads] [--allow-live]
 * --allow-live: for a live host that is itself the demo site. It does not drop the database (shared hosting forbids it):
 * it drops every table inside DB_NAME and imports docs/DATABASE_SCHEMA.sql again (setup-database.php --drop-tables).
 * Without --yes it only reports what it would do.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

$root = dirname(__DIR__, 2);
$yes = in_array('--yes', $argv, true);
$keep_uploads = in_array('--keep-uploads', $argv, true);
$allow_live = in_array('--allow-live', $argv, true);
$bulk = 25;
foreach ($argv as $arg) {
    if (preg_match('/^--bulk=(\d+)$/', $arg, $m)) {
        $bulk = (int) $m[1];
    }
}
if ($bulk < 20 || $bulk > 500) {
    fwrite(STDERR, "--bulk must be between 20 and 500.\n");
    exit(1);
}

$env = is_readable($root . '/.env') ? (parse_ini_file($root . '/.env') ?: []) : [];

function line(string $text = ''): void
{
    echo $text . "\n";
}

function status(string $state, string $label, string $note = ''): bool
{
    printf("  [%-4s] %s%s\n", $state, $label, $note !== '' ? '  ' . $note : '');
    return $state === 'OK';
}

/** Run another PHP script and return its output; echoes it unless $quiet. */
function run_script(string $root, array $args, bool $quiet = false): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
    exec($cmd, $lines, $code);
    $out = implode("\n", $lines);
    if (!$quiet) {
        echo $out . "\n";
    }
    return [$code, $out];
}

line('=====================================================================');
line(' Barangay RMS  defense demo seeder');
line('=====================================================================');

// The demo's barangay settings, applied after every reset. Images come from docs/guides/demo-assets/ because step 2
// empties the uploads. Fees, validity and the sitios are left as the schema seeds them.
$demo_settings = [
    'contact_phone' => '(043) 555-0100',
    'contact_email' => 'support@balibago-rms.online',
    'privacy_contact_name' => 'Marco L. Aquino',
    'privacy_contact_phone' => '09000000001',
];
$demo_signatory = 'Ramon V. Castillo';
$demo_images = [
    'seal_barangay' => 'demo-seal-barangay.png',
    'seal_municipal' => 'demo-seal-municipal.png',
];
$demo_signature = 'demo-signature.png';

// ---- Safety: this wipes the database ---------------------------------------------------------------------------
$base = trim((string) ($env['APP_BASE_URL'] ?? ''));
$host = $base !== '' ? strtolower((string) parse_url($base, PHP_URL_HOST)) : 'localhost';
$is_demo_host = in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true) || str_contains($host, 'ngrok');
if (!$allow_live && (!$is_demo_host || trim((string) ($env['STAFF_HOST'] ?? '')) !== '')) {
    fwrite(STDERR, "REFUSED: .env looks like a live site (APP_BASE_URL host '{$host}' or STAFF_HOST is set).\n");
    fwrite(STDERR, "This script erases the whole database. Run it only on the demo laptop, or add --allow-live for a live demo site.\n");
    exit(1);
}
line(' Target database : ' . ($env['DB_NAME'] ?? '(DB_NAME missing)') . ' on ' . ($env['DB_HOST'] ?? 'localhost'));
line(' Site address    : ' . ($base !== '' ? $base : '(APP_BASE_URL blank, guessed from the page)'));
line(' Sample records  : ' . $bulk . ' of each kind');
line('=====================================================================');
line();

// ---- .env check for the demo -----------------------------------------------------------------------------------
line('.env check (the demo wants these):');
$warnings = 0;
$otp_on = ($env['OTP_ENABLED'] ?? '') !== '0';
$mail_set = trim((string) ($env['MAIL_HOST'] ?? '')) !== '';
$warnings += status(!$otp_on || $mail_set ? 'OK' : 'WARN', $otp_on ? 'Login codes on, mail set up' : 'OTP_ENABLED=0', $otp_on && !$mail_set ? 'MAIL_HOST is blank: codes only land in uploads/mail-preview/' : '') ? 0 : 1;
$warnings += status(($env['DATA_RETENTION_ENABLED'] ?? '') === '0' ? 'OK' : 'WARN', 'DATA_RETENTION_ENABLED=0', 'or the demo data is purged') ? 0 : 1;
$sk = (string) ($env['PAYMONGO_SECRET_KEY'] ?? '');
$warnings += status(str_starts_with($sk, 'sk_test_') ? 'OK' : 'WARN', 'PayMongo test keys', $sk === '' ? 'blank: online payment will not work' : '') ? 0 : 1;
$warnings += status(str_contains($host, 'ngrok') || ($allow_live && str_starts_with($base, 'https://')) ? 'OK' : 'WARN', $allow_live ? 'APP_BASE_URL is the https site address' : 'APP_BASE_URL is the ngrok address', 'needed for the PayMongo webhook and QR codes') ? 0 : 1;
$warnings += status(is_file($root . '/docs/guides/demo-assets/sample-gov-id.png') ? 'OK' : 'WARN', 'Sample ID image present') ? 0 : 1;
line();

if (!$yes) {
    line('Plan (nothing changed yet):');
    line($allow_live ? '  1. Drop every table in the database (it stays), import the schema, seed the permissions' : '  1. Drop and recreate the database, import the schema, seed the permissions');
    line('  2. ' . ($keep_uploads ? 'Keep' : 'Empty') . ' the uploaded files');
    line('  3. Load the demo accounts and ' . $bulk . ' sample records of each kind');
    line('  4. Name the Head BHW, apply the demo barangay settings, then check the result');
    line();
    line('Run again with --yes to do it. THIS ERASES EVERYTHING IN THE DATABASE ' . ($env['DB_NAME'] ?? '') . '.');
    exit(0);
}

// ---- 1. database -----------------------------------------------------------------------------------------------
line($allow_live ? '1. Emptying the database tables (--allow-live)...' : '1. Resetting the database...');
[$code] = run_script($root, [$root . '/scripts/setup/setup-database.php', '--apply', $allow_live ? '--drop-tables' : '--drop']);
if ($code !== 0) {
    fwrite(STDERR, "\nFAILED at step 1. Is MySQL running and is .env correct?" . ($allow_live ? ' With --allow-live the database must already exist (cPanel, MySQL Databases).' : '') . "\n");
    exit(1);
}

// ---- 2. uploads ------------------------------------------------------------------------------------------------
if ($keep_uploads) {
    line("\n2. Keeping the uploaded files (--keep-uploads).");
} else {
    line("\n2. Emptying the uploaded files...");
    [$code, $out] = run_script($root, [$root . '/scripts/tools/clear-uploads.php', '--apply'], true);
    status($code === 0 ? 'OK' : 'WARN', 'uploads emptied');
}

// ---- 3. accounts and sample records ----------------------------------------------------------------------------
line("\n3. Loading the demo accounts and sample records...");
[$code, $seed_out] = run_script($root, [$root . '/scripts/seed/seed-demo-data.php', '--yes', '--mode=mock', '--bulk=' . $bulk], true);
line(strstr($seed_out, 'Done. Accounts created', true) ?: $seed_out);
if ($code !== 0) {
    fwrite(STDERR, "\nFAILED at step 3.\n");
    exit(1);
}
$logins = [];
if (preg_match('/Role\s+Username\s+Password\n(.*?)(\n\n|$)/s', $seed_out, $m)) {
    foreach (explode("\n", trim($m[1])) as $row) {
        if (preg_match('/^\s*(.{1,24}?)\s{2,}(\S+)\s+(.+?)\s*$/', $row, $c)) {
            $logins[] = [trim($c[1]), $c[2], $c[3]];
        }
    }
}

// ---- 4. defense touches and checks -----------------------------------------------------------------------------
line("\n4. Final touches and checks...");
require_once $root . '/config/db.php'; // $pdo, now that the database exists

$pdo->exec("UPDATE users SET is_head_bhw = 0");
require_once $root . '/includes/constants.php';
$pdo->exec("UPDATE users u JOIN user_access a ON a.id = u.user_access SET u.is_head_bhw = 1 WHERE a.access_name = '" . ROLE_BHW . "' AND u.archive IS NULL");

require_once $root . '/includes/document-signatory.php';
$images_dir = $root . '/uploads/' . DOCUMENT_IMAGES_DIR;
if (!is_dir($images_dir)) {
    mkdir($images_dir, 0755, true);
}
$copy_demo_image = static function (string $file) use ($root, $images_dir): ?string {
    $ok = is_file($root . '/docs/guides/demo-assets/' . $file)
        && copy($root . '/docs/guides/demo-assets/' . $file, $images_dir . '/' . $file);
    return $ok ? DOCUMENT_IMAGES_DIR . '/' . $file : null;
};
foreach ($demo_images as $key => $file) {
    $demo_settings[$key] = $copy_demo_image($file) ?? '';
}
$chairman_id = (int) $pdo->query("SELECT u.id FROM users u JOIN user_access a ON a.id = u.user_access WHERE a.access_name = '" . ROLE_CHAIRMAN . "' AND u.archive IS NULL LIMIT 1")->fetchColumn();
$save_setting = $pdo->prepare(
    'INSERT INTO barangay_settings (setting_key, setting_value, date_modified, modified_by) VALUES (?, ?, NOW(), ?)
     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), date_modified = NOW(), modified_by = VALUES(modified_by)'
);
foreach ($demo_settings as $key => $value) {
    $save_setting->execute([$key, $value, $chairman_id]);
}
set_current_signatory($pdo, $demo_signatory, $copy_demo_image($demo_signature), $chairman_id);

$count = static fn (string $sql): int => (int) $pdo->query($sql)->fetchColumn();
$failed = 0;
$checks = [
    ['One staff account per role', $count("SELECT COUNT(DISTINCT user_access) FROM users WHERE archive IS NULL") === 4],
    ['Head BHW named', $count("SELECT COUNT(*) FROM users WHERE is_head_bhw = 1 AND archive IS NULL") === 1],
    ['The Health Worker covers a sitio', $count("SELECT COUNT(*) FROM sitios WHERE bhw_user_id IS NOT NULL AND archive IS NULL") >= 1],
    ['Seven sitios', $count("SELECT COUNT(*) FROM sitios WHERE archive IS NULL") >= 7],
    ['Residents seeded', $count("SELECT COUNT(*) FROM resident_records WHERE archive IS NULL") >= $bulk],
    ['A verified portal login', $count("SELECT COUNT(*) FROM resident_records WHERE username IS NOT NULL AND verification_status = 'Verified' AND archive IS NULL") >= 1],
    ['A scheduled census round and a closed one', $count("SELECT COUNT(*) FROM survey_rounds WHERE status = 'Open'") === 1 && $count("SELECT COUNT(*) FROM survey_rounds WHERE status = 'Closed'") >= 1],
    ['CBMR reports', $count("SELECT COUNT(*) FROM cbmr_reports") >= 3],
    ['Announcements', $count("SELECT COUNT(*) FROM announcements") >= 4],
    ['Document requests', $count("SELECT COUNT(*) FROM document_request") >= 1],
    ['Contact details, seals and the Punong Barangay signature set', $count("SELECT COUNT(*) FROM barangay_settings WHERE setting_key IN ('contact_phone','contact_email','privacy_contact_name','privacy_contact_phone','seal_barangay','seal_municipal') AND setting_value <> ''") === 6
        && $count("SELECT COUNT(*) FROM document_signatories WHERE archive IS NULL AND signatory_name <> '' AND signature_path IS NOT NULL") === 1
        && is_file($images_dir . '/' . $demo_images['seal_barangay']) && is_file($images_dir . '/' . $demo_images['seal_municipal']) && is_file($images_dir . '/' . $demo_signature)],
    ['The Chairman, Secretary and Health Worker are in Barangay Employee Records', $count("SELECT COUNT(*) FROM officials_staffs o JOIN users u ON u.fname = o.firstname AND u.lname = o.lastname AND u.email = o.email
        WHERE o.archive IS NULL AND o.status = 1 AND u.archive IS NULL AND o.position IN ('Punong Barangay','Barangay Secretary','Barangay Health Worker')") === 3],
    ['One active Punong Barangay, Secretary, Treasurer and SK Chairperson', $count("SELECT COUNT(*) FROM officials_staffs WHERE archive IS NULL AND status = 1 AND position IN ('Punong Barangay','Barangay Secretary','Barangay Treasurer','SK Chairperson')") === 4],
    ['Employee terms within the allowed length', $count("SELECT COUNT(*) FROM officials_staffs WHERE archive IS NULL AND start_term IS NOT NULL AND end_term IS NOT NULL
        AND end_term - start_term > IF(position REGEXP 'Secretary|Treasurer' AND position NOT REGEXP 'SK', 4, 5)") === 0],
    ['Every employee has a photo on disk', array_reduce(
        $pdo->query("SELECT image FROM officials_staffs WHERE archive IS NULL")->fetchAll(PDO::FETCH_COLUMN),
        static fn (bool $all, $image) => $all && $image && is_file($root . '/uploads/' . $image), true)],
    ['Role permissions seeded', $count("SELECT COUNT(*) FROM role_permissions") > 0],
    ['Staff already agreed to the notice (login not interrupted)', $count("SELECT COUNT(*) FROM users WHERE notice_version = 0 AND archive IS NULL") === 0],
    ['No pending registration left over (Maribel registers live)', $count("SELECT COUNT(*) FROM resident_records WHERE username = 'maribel.aguilar'") === 0],
];
foreach ($checks as [$label, $ok]) {
    if (!status($ok ? 'OK' : 'FAIL', $label)) {
        $failed++;
    }
}

// ---- Summary ---------------------------------------------------------------------------------------------------
line();
line('=====================================================================');
if ($failed > 0) {
    line(" {$failed} check(s) FAILED. Do not use this database for the demo until they are fixed.");
    line('=====================================================================');
    exit(1);
}
line(' Ready. Note these passwords now: only their hashes are stored.');
line('=====================================================================');
line();
printf("  %-24s %-18s %s\n", 'Role', 'Username', 'Password');
foreach ($logins as [$role, $username, $password]) {
    printf("  %-24s %-18s %s\n", $role, $username, $password);
}
printf("  %-24s %s\n", 'New resident (live)', 'maribel.aguilar (register her during the demo)');
line();
$site = $base !== '' ? $base : 'http://localhost' . ($env['BASE_URL'] ?? '');
line('  Staff login     : ' . $site . '/modules/admin/login.php   (or ' . $site . '/staff)');
line('  Resident portal : ' . $site . '/');
line('  Sample ID image : docs/guides/demo-assets/sample-gov-id.png');
line();
line('Before you start, once more:');
line('  - Apache, MySQL and ngrok are running; the PayMongo webhook points to ' . $site . '/modules/webhooks/paymongo-webhook.php');
line('  - Two Chrome windows: normal for the resident, private for staff. Zoom 110 to 125 percent.');
line('  - The seals and the Punong Barangay signature are demo placeholders (docs/guides/demo-assets/); replace them in Barangay Settings for real use.');
line('  - Do not click Backup Restore, Close round, or anything under Data Retention.');
if ($warnings > 0) {
    line("  - {$warnings} .env warning(s) above: fix them or accept them knowingly.");
}
exit(0);
