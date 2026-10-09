<?php
/**
 * =====================================================================
 * CREATE ADMIN  scripts/setup/create-admin.php
 * =====================================================================
 * Bootstraps the FIRST staff account on a fresh database: a single
 * System Administrator, with a proper Argon2id password hash.
 *
 * docs/DATABASE_SCHEMA.sql creates the tables and the four staff roles
 * but NO user rows, so a freshly-imported database has nobody who can
 * log in. This script fills exactly that gap and nothing else  it does
 * not touch any other table, insert demo data, or delete anything, so
 * it is safe to run against a live production database.
 *
 * After this, log in at  <your site>/staff  and create the Barangay
 * Chairman / Secretary / Health Worker accounts through
 * Utilities -> System Users (2.8.1) in the admin panel  that form
 * already offers every role, so this is the only account you ever need
 * a script for.
 *
 * The System Administrator only ever comes from THIS script, never from
 * scripts/seed/seed-demo-data.php. That one, run after this, adds the
 * Chairman / Secretary / Health Worker accounts, a sample resident and
 * announcements, recorded as added by this Administrator.
 *
 * ---------------------------------------------------------------------
 * USAGE
 *   php scripts/setup/create-admin.php
 *        interactive: prompts for each field (password entry is hidden
 *         on Linux/macOS; shown on Windows, which has no way to hide it)
 *
 *   php scripts/setup/create-admin.php --fname=Juan --lname="Dela Cruz" \
 *       --email=admin@barangay.example --username=jdelacruz --yes
 *        scripted: any field can be passed as a flag; still prompts
 *         (hidden) for the password unless --password= is also given.
 *         --yes skips the final confirmation.
 *
 *   --password=...  accepted but discouraged (leaks into shell history).
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php';                // $pdo, $env
require_once __DIR__ . '/../../includes/constants.php';       // ROLE_ADMIN
require_once __DIR__ . '/../../includes/auth-helpers.php';    // hash_password()
require_once __DIR__ . '/../../includes/activity-logger.php'; // log_activity()

// ---------------------------------------------------------------------
// Minimal --key=value / --flag parser
// ---------------------------------------------------------------------
$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z_]+)(?:=(.*))?$/i', $arg, $m)) {
        $opts[strtolower($m[1])] = array_key_exists(2, $m) ? $m[2] : true;
    }
}
$assume_yes = !empty($opts['yes']);

// "Scripted" = the four required identity fields all came from flags, so
// don't stop to prompt for anything that wasn't passed (e.g. --mname).
$scripted = isset($opts['fname'], $opts['lname'], $opts['email'], $opts['username']);

function ask(string $label, $preset): string
{
    global $scripted;
    if ($preset !== null && $preset !== true) {
        return trim((string) $preset);
    }
    if ($scripted) {
        return '';
    }
    fwrite(STDOUT, $label);
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
}

/** Read a line without echoing it (POSIX only; shown as-typed on Windows). */
function ask_secret(string $label): string
{
    static $warned = false;
    $posix = stripos(PHP_OS, 'WIN') === false;
    if (!$posix && !$warned) {
        fwrite(STDOUT, "(note: the password will be visible as you type  this terminal can't hide it)\n");
        $warned = true;
    }
    fwrite(STDOUT, $label);
    if ($posix) {
        shell_exec('stty -echo');
    }
    $line = fgets(STDIN);
    if ($posix) {
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }
    return $line === false ? '' : rtrim($line, "\r\n");
}

function fail(string $msg): void
{
    fwrite(STDERR, $msg . "\n");
    exit(1);
}

echo "=====================================================================\n";
echo " Barangay RMS  create the first System Administrator\n";
echo "=====================================================================\n";
echo " Target database : " . ($env['DB_NAME'] ?? '?') . " @ " . ($env['DB_HOST'] ?? '?') . "\n";
echo "=====================================================================\n\n";

// ---------------------------------------------------------------------
// Resolve the System Administrator role id (never hard-code it  a
// re-imported DB can have different AUTO_INCREMENT values)
// ---------------------------------------------------------------------
$stmt = $pdo->prepare('SELECT id FROM user_access WHERE access_name = ?');
$stmt->execute([ROLE_ADMIN]);
$role_id = $stmt->fetchColumn();
if ($role_id === false) {
    fail("user_access has no '" . ROLE_ADMIN . "' row.\n"
        . "Import docs/DATABASE_SCHEMA.sql into this database first.");
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE user_access = ? AND archive IS NULL');
$stmt->execute([$role_id]);
$existing_admins = (int) $stmt->fetchColumn();

// ---------------------------------------------------------------------
// Collect + validate the fields
// ---------------------------------------------------------------------
$fname    = ask('First name        : ', $opts['fname'] ?? null);
$lname    = ask('Last name         : ', $opts['lname'] ?? null);
$mname    = ask('Middle name (opt.): ', $opts['mname'] ?? null);
$mname    = $mname === '' ? null : $mname;
$email    = ask('Email             : ', $opts['email'] ?? null);
$username = ask('Username          : ', $opts['username'] ?? null);
$contact_no = ask('Contact # (opt.)  : ', $opts['contact_no'] ?? null);
$contact_no = $contact_no === '' ? null : $contact_no;

$errors = [];
if ($fname === '')                                   $errors[] = 'First name is required.';
if ($lname === '')                                   $errors[] = 'Last name is required.';
if (mb_strlen($fname) > 50 || mb_strlen($lname) > 50) $errors[] = 'First/last name must be 50 characters or fewer.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL))      $errors[] = 'Email is not a valid address.';
if (mb_strlen($email) > 50)                          $errors[] = 'Email must be 50 characters or fewer.';
if (mb_strlen($username) < 4)                        $errors[] = 'Username must be at least 4 characters.';
if (mb_strlen($username) > 30)                       $errors[] = 'Username must be 30 characters or fewer.';

if (!$errors) {
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        $errors[] = "Username '{$username}' is already taken.";
    }
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $errors[] = "Email '{$email}' is already in use.";
    }
}

if ($errors) {
    fwrite(STDERR, "\nCannot create the account:\n");
    foreach ($errors as $e) {
        fwrite(STDERR, "  - {$e}\n");
    }
    exit(1);
}

// ---------------------------------------------------------------------
// Password
// ---------------------------------------------------------------------
if (isset($opts['password']) && $opts['password'] !== true) {
    $password = (string) $opts['password'];
    fwrite(STDERR, "WARNING: --password on the command line can be recorded in your shell history.\n");
} else {
    $password = ask_secret('Password (min 8)  : ');
    $confirm  = ask_secret('Confirm password  : ');
    if ($password !== $confirm) {
        fail('Passwords do not match.');
    }
}
if (strlen($password) < 8) {
    fail('Password must be at least 8 characters.');
}

// ---------------------------------------------------------------------
// Confirm + insert
// ---------------------------------------------------------------------
echo "\nAbout to create this account:\n";
echo "  Name     : {$fname}" . ($mname !== null ? " {$mname}" : '') . " {$lname}\n";
echo "  Username : {$username}\n";
echo "  Email    : {$email}\n";
echo "  Contact  : " . ($contact_no ?? '') . "\n";
echo "  Role     : " . ROLE_ADMIN . "\n";
if ($existing_admins > 0) {
    echo "  NOTE     : {$existing_admins} active System Administrator account(s) already exist in this database.\n";
}

if (!$assume_yes) {
    $go = ask("\nProceed? [y/N]     : ", null);
    if (strtolower($go) !== 'y') {
        echo "Cancelled  nothing was written.\n";
        exit(0);
    }
}

try {
    $stmt = $pdo->prepare(
        'INSERT INTO users (fname, lname, mname, email, username, contact_no, password, user_access, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $stmt->execute([$fname, $lname, $mname, $email, $username, $contact_no, hash_password($password), $role_id]);
    $new_id = (int) $pdo->lastInsertId();

    // Audit trail: the account's first log entry is its own creation.
    log_activity($new_id, 'System Administrator account created via scripts/setup/create-admin.php (bootstrap)');
} catch (Throwable $e) {
    error_log('create-admin.php failed: ' . $e->getMessage());
    fail('Something went wrong while saving  the account was NOT created.');
}

$app_base = rtrim($env['APP_BASE_URL'] ?? '', '/');

echo "\n=====================================================================\n";
echo " Created System Administrator '{$username}' (users.id {$new_id}).\n\n";
if ($app_base !== '') {
    echo " Log in at : {$app_base}/staff\n";
} else {
    echo " Log in at : <your site>/staff   (redirects to modules/admin/login.php)\n";
}
echo " Next      : create the Chairman / Secretary / Health Worker accounts\n";
echo "             under Utilities -> System Users in the admin panel.\n";
echo "=====================================================================\n";
