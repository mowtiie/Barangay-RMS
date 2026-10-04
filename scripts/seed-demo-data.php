<?php
/**
 * =====================================================================
 * SEED ACCOUNTS  scripts/seed-demo-data.php
 * =====================================================================
 * Fills a FRESH database (import docs/DATABASE_SCHEMA.sql first, point
 * .env at it) with just what the system needs to be logged into:
 *
 *   4  staff accounts   one per role (System Administrator, Barangay
 *                       Chairman, Barangay Secretary, Barangay Health
 *                       Worker)
 *   1  resident account a Verified portal login, in its own household
 *   4  announcements    generic barangay notices, posted by the Chairman
 *
 * The emails and contact numbers are REAL and reachable on purpose: every
 * staff and resident login asks for a one-time code sent by email (SMS as
 * the fallback), so an unreachable address would lock the account out
 * (docs/OTP_PLAN.md). email_verified_at is left empty; the first
 * successful code login sets it.
 *
 * No other residents, households, blotters, surveys or fake audit trail
 * are seeded  the census data is entered through the app.
 *
 * Run once from the command line:
 *
 *     php scripts/seed-demo-data.php --yes
 *
 * Without --yes it only reports the target database and what is already
 * in it. It refuses to run if `users` already has rows (the usernames are
 * fixed), and everything is inserted in one transaction, so a failure
 * leaves the database untouched.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../config/db.php';             // $pdo, $env
require_once __DIR__ . '/../includes/constants.php';    // ROLE_*, VERIFICATION_*
require_once __DIR__ . '/../includes/auth-helpers.php'; // 

$confirmed = in_array('--yes', $argv, true);

$existing_residents = (int) $pdo->query('SELECT COUNT(*) FROM resident_records')->fetchColumn();
// Excludes the archived `system` account (includes/system-actor.php), which
// the first retention/backup run can create before seeding.
$existing_users = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE username <> 'system'")->fetchColumn();

echo "=====================================================================\n";
echo " Barangay RMS  account seeder\n";
echo "=====================================================================\n";
echo " Target database : " . ($env['DB_NAME'] ?? '?') . " @ " . ($env['DB_HOST'] ?? '?') . "\n";
echo " resident_records already has {$existing_residents} row(s).\n";
echo " users           already has {$existing_users} row(s).\n";
echo "=====================================================================\n\n";

if (!$confirmed) {
    echo "Dry run only  no changes made. Re-run with --yes to actually seed:\n";
    echo "    php scripts/seed-demo-data.php --yes\n";
    exit(0);
}

if ($existing_users > 0) {
    echo "ABORT: the `users` table already has {$existing_users} row(s).\n";
    echo "Seed into a FRESH database (re-import docs/DATABASE_SCHEMA.sql into\n";
    echo "an empty schema, point .env at it, then run this again).\n";
    exit(1);
}

// [role, first, middle, last, username, password HASH, email, contact_no]
$staff_plan = [
    [ROLE_ADMIN,     'Vrixzandro',   'Cunamay',   'Eliponga', 'vrixzandro.eliponga05', '$argon2id$v=19$m=65536,t=4,p=1$YVBQc1RDQm83dlptdjF2Vg$qoiOYI0Tvbza2ZZ/XDHCrg1I9y1kdrbDE0WtqHF81Ms',     'mowtiie.dev@gmail.com',       '09270725460'],
    [ROLE_CHAIRMAN,  'Dave Andrew',  'Pascual',   'Ferrer',   'dave.ferrer82',         '$argon2id$v=19$m=65536,t=4,p=1$R2pDLkVWOFBIOXJDUWk5Ng$ahf6azd330t2TG3PLUpaX/wZ/Hey4F1gxZAKBqyzG1U',     'ferrerd324@gmail.com',        '09458041231'],
    [ROLE_SECRETARY, 'Tristan Jude', 'Macapagal', 'Cabasis',  'tristan.cabasis23',     '$argon2id$v=19$m=65536,t=4,p=1$Um8yeUVCSnRGVjhzR3pjNg$0l1KKdLlDJTG29QVUv4on2TgLT3YdwddEd5DNaWP5hI', 'tristancabasis101@gmail.com', '09816603665'],
    [ROLE_BHW,       'John Carlo',   'Perez',     'Perez',    'carlo.perez28',         '$argon2id$v=19$m=65536,t=4,p=1$endQTi9Kc3h3eE9rUXR1eg$a+2WKfMTsYB7iEhV+JZOIhRrIzTOCmlzT/2R8hAGSzQ',     'johncarloperez451@gmail.com', '09567727326'],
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

try {
    $pdo->beginTransaction();

    $role_id = [];
    foreach ($pdo->query('SELECT id, access_name FROM user_access') as $r) {
        $role_id[$r['access_name']] = (int) $r['id'];
    }

    $ins_user = $pdo->prepare(
        'INSERT INTO users (fname, mname, lname, email, username, contact_no, password, user_access)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $staff_ids = []; // role => id
    foreach ($staff_plan as [$role, $first, $middle, $last, $username, $password, $email, $contact]) {
        if (!isset($role_id[$role])) {
            throw new RuntimeException("user_access is missing the '{$role}' role  is the schema seed complete?");
        }
        $ins_user->execute([$first, $middle, $last, $email, $username, $contact, $password, $role_id[$role]]);
        $staff_ids[$role] = (int) $pdo->lastInsertId();
    }
    // The Administrator created everyone (self-reference is fine: nullable self-FK).
    $pdo->prepare('UPDATE users SET added_by = ?')->execute([$staff_ids[ROLE_ADMIN]]);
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
    echo "\nEvery login asks for a code sent to the account's email.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Seeding FAILED, all changes rolled back: " . $e->getMessage() . "\n");
    fwrite(STDERR, $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}
