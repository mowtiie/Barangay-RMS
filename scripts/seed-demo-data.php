<?php
/**
 * =====================================================================
 * SEED ACCOUNTS  scripts/seed-demo-data.php
 * =====================================================================
 * Adds the barangay staff and a sample resident to a database that was
 * just set up (import docs/DATABASE_SCHEMA.sql first, point .env at it):
 *
 *   3  staff accounts   Barangay Chairman, Barangay Secretary, Barangay
 *                       Health Worker
 *   1  resident account a Verified portal login, in its own household
 *   4  announcements    generic barangay notices, posted by the Chairman
 *
 * The System Administrator is NOT seeded: create it with
 * scripts/create-admin.php (interactive, password never stored in the
 * repo). Run that first, so the seeded accounts are recorded as added by
 * the Administrator; the order isn't enforced.
 *
 * The emails and contact numbers are REAL and reachable on purpose: every
 * staff and resident login asks for a one-time code sent by email (SMS as
 * the fallback), so an unreachable address would lock the account out
 * (docs/OTP_PLAN.md). Passwords are stored as hashes only; the plain
 * passwords are kept outside the repo. email_verified_at is left empty;
 * the first successful code login sets it.
 *
 * No other residents, households, blotters, surveys or fake audit trail
 * are seeded  the census data is entered through the app.
 *
 * Run once from the command line:
 *
 *     php scripts/create-admin.php
 *     php scripts/seed-demo-data.php --yes
 *
 * Without --yes it only reports the target database and what is already
 * in it. It refuses to run if any of its usernames or emails already
 * exist, and everything is inserted in one transaction, so a failure
 * leaves the database untouched.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../config/db.php';          // $pdo, $env
require_once __DIR__ . '/../includes/constants.php'; // ROLE_*, VERIFICATION_*

$confirmed = in_array('--yes', $argv, true);

// [role, first, middle, last, username, password HASH, email, contact_no]
$staff_plan = [
    [ROLE_CHAIRMAN,  'Dave Andrew',  'Pascual',   'Ferrer',  'dave.ferrer82',     '$argon2id$v=19$m=65536,t=4,p=1$R2pDLkVWOFBIOXJDUWk5Ng$ahf6azd330t2TG3PLUpaX/wZ/Hey4F1gxZAKBqyzG1U', 'ferrerd324@gmail.com',        '09458041231'],
    [ROLE_SECRETARY, 'Tristan Jude', 'Macapagal', 'Cabasis', 'tristan.cabasis23', '$argon2id$v=19$m=65536,t=4,p=1$Um8yeUVCSnRGVjhzR3pjNg$0l1KKdLlDJTG29QVUv4on2TgLT3YdwddEd5DNaWP5hI', 'tristancabasis101@gmail.com', '09816603665'],
    [ROLE_BHW,       'John Carlo',   'Perez',     'Perez',   'carlo.perez28',     '$argon2id$v=19$m=65536,t=4,p=1$endQTi9Kc3h3eE9rUXR1eg$a+2WKfMTsYB7iEhV+JZOIhRrIzTOCmlzT/2R8hAGSzQ', 'johncarloperez451@gmail.com', '09567727326'],
];

// [first, middle, last, username, password HASH, email, contact_no]
$resident_plan = [
    ['Juan', 'Dela Cruz', 'Ramos', 'juan.delacruz22', '$argon2id$v=19$m=65536,t=4,p=1$bi96N3BZeHN2RmJxMU5wVA$JL6JTmc4aK85tkfRWpVPkmBDVstl4aNA5uaPim0KGf8', 'serbissco@gmail.com', '09695692347'],
];

$announcements = [
    ['Free Medical and Dental Mission', 'The barangay health center will hold a free medical and dental mission next month. All residents are welcome; please bring a valid ID.'],
    ['Community Clean-Up Drive', 'Join your neighbors for a barangay-wide clean-up drive this weekend. Meet at the barangay hall at 7:00 AM. Gloves and trash bags will be provided.'],
    ['Anti-Dengue Campaign', 'Search and destroy mosquito breeding sites every Saturday. Barangay health workers will visit households to check for stagnant water.'],
    ['Barangay Assembly Day', 'All residents are invited to the quarterly Barangay Assembly to discuss the budget, projects, and peace and order updates.'],
];

$admin_id = $pdo->prepare(
    'SELECT u.id FROM users u JOIN user_access a ON a.id = u.user_access
     WHERE a.access_name = ? AND u.archive IS NULL ORDER BY u.id LIMIT 1'
);
$admin_id->execute([ROLE_ADMIN]);
$admin_id = $admin_id->fetchColumn();
$admin_id = $admin_id === false ? null : (int) $admin_id;

// Anything this script would insert that already exists (usernames and
// emails are UNIQUE, so these would otherwise fail halfway).
$clashes = [];
$check_user = $pdo->prepare('SELECT 1 FROM users WHERE username = ? OR email = ?');
foreach ($staff_plan as [, , , , $username, , $email]) {
    $check_user->execute([$username, $email]);
    if ($check_user->fetchColumn()) {
        $clashes[] = "staff {$username} / {$email}";
    }
}
$check_resident = $pdo->prepare('SELECT 1 FROM resident_records WHERE username = ? OR email = ?');
foreach ($resident_plan as [, , , $username, , $email]) {
    $check_resident->execute([$username, $email]);
    if ($check_resident->fetchColumn()) {
        $clashes[] = "resident {$username} / {$email}";
    }
}
$household_exists = (bool) $pdo->query("SELECT 1 FROM households WHERE household_number = 'HH-0001'")->fetchColumn();
if ($household_exists) {
    $clashes[] = 'household HH-0001';
}

echo "=====================================================================\n";
echo " Barangay RMS  account seeder\n";
echo "=====================================================================\n";
echo " Target database      : " . ($env['DB_NAME'] ?? '?') . " @ " . ($env['DB_HOST'] ?? '?') . "\n";
echo " System Administrator : " . ($admin_id !== null ? "found (users.id {$admin_id})" : 'none yet') . "\n";
echo "=====================================================================\n\n";

if ($clashes) {
    echo "ABORT: these already exist, so nothing was seeded:\n";
    foreach ($clashes as $c) {
        echo "  - {$c}\n";
    }
    echo "\nThis seeder is meant for a database that was just set up.\n";
    exit(1);
}

if ($admin_id === null) {
    echo "NOTE: no System Administrator yet. Create one with\n";
    echo "      php scripts/create-admin.php\n";
    echo "      (before seeding, the seeded accounts are recorded as added by it).\n\n";
}

if (!$confirmed) {
    echo "Dry run only  no changes made. Re-run with --yes to actually seed:\n";
    echo "    php scripts/seed-demo-data.php --yes\n";
    exit(0);
}

try {
    $pdo->beginTransaction();

    $role_id = [];
    foreach ($pdo->query('SELECT id, access_name FROM user_access') as $r) {
        $role_id[$r['access_name']] = (int) $r['id'];
    }

    $ins_user = $pdo->prepare(
        'INSERT INTO users (fname, mname, lname, email, username, contact_no, password, user_access, added_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $staff_ids = []; // role => id
    foreach ($staff_plan as [$role, $first, $middle, $last, $username, $password, $email, $contact]) {
        if (!isset($role_id[$role])) {
            throw new RuntimeException("user_access is missing the '{$role}' role  is the schema seed complete?");
        }
        $ins_user->execute([$first, $middle, $last, $email, $username, $contact, $password, $role_id[$role], $admin_id]);
        $staff_ids[$role] = (int) $pdo->lastInsertId();
    }
    echo "Seeded " . count($staff_plan) . " staff accounts.\n";

    // Placeholders (not in the account list) so the records are complete.
    // Edit them in Household Records / Resident Records.
    $pdo->prepare('INSERT INTO households (household_number, address, sitio) VALUES (?, ?, ?)')
        ->execute(['HH-0001', 'House 1, Balibago, Lian, Batangas', 'Sitio Halimbawa']);
    $household_id = (int) $pdo->lastInsertId();

    $ins_resident = $pdo->prepare(
        'INSERT INTO resident_records
            (household_id, firstname, midname, lastname, dob, gender, civil_status, nationality,
             sitio, house_no, email, contact_no, voter_status, username, password,
             verification_status, verified_by, verified_date, last_seen_announcements)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
    );
    foreach ($resident_plan as [$first, $middle, $last, $username, $password, $email, $contact]) {
        $ins_resident->execute([
            $household_id, $first, $middle, $last, '1995-01-01', 'Male', 'Single', 'Filipino',
            'Sitio Halimbawa', '1', $email, $contact, 'Voter', $username, $password,
            VERIFICATION_VERIFIED, $staff_ids[ROLE_SECRETARY],
        ]);
    }
    echo "Seeded 1 household and " . count($resident_plan) . " resident account.\n";

    $ins_announcement = $pdo->prepare(
        'INSERT INTO announcements (announcement_title, announcement_desc, posted_by) VALUES (?, ?, ?)'
    );
    foreach ($announcements as [$title, $desc]) {
        $ins_announcement->execute([$title, $desc, $staff_ids[ROLE_CHAIRMAN]]);
    }
    echo "Seeded " . count($announcements) . " announcements.\n";

    $pdo->commit();

    echo "\nDone. Accounts created (passwords are not stored in this script, only their hashes):\n";
    foreach ($staff_plan as [$role, , , , $username]) {
        printf("  %-24s %s\n", $role, $username);
    }
    foreach ($resident_plan as [, , , $username]) {
        printf("  %-24s %s\n", 'Resident', $username);
    }
    if ($admin_id === null) {
        echo "\nNext: create the System Administrator with  php scripts/create-admin.php\n";
    }
    echo "\nEvery login asks for a code sent to the account's email.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Seeding FAILED, all changes rolled back: " . $e->getMessage() . "\n");
    fwrite(STDERR, $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}
