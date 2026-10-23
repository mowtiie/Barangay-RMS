<?php
/**
 * Adds accounts to a freshly set-up database (import docs/DATABASE_SCHEMA.sql first). Choose with
 * --mode=live|mock, or it asks.
 * - LIVE: the real accounts (Chairman, Secretary, Health Worker and a Verified resident in their own
 *   household). Emails and numbers are reachable on purpose: every login asks for a one-time code by
 *   email, so an unreachable address would lock the account out (docs/plans/OTP_PLAN.md). The System
 *   Administrator comes only from scripts/setup/create-admin.php, never from here.
 * - MOCK (the demo set): the same accounts plus the System Administrator, and the whole system filled with
 *   sample records (scripts/seed/mock-bulk-data.php); --bulk=N (default 25, at most 500) sets how many of
 *   each, --no-bulk adds only the accounts. The sample people have realistic usernames, emails and
 *   numbers that cannot receive a code (example.com mail, unassigned mobile prefix).
 * Passwords are stored as hashes only; the plain text is not in this file.
 * Without --yes it only reports what it would add. It refuses if any of its usernames or emails
 * already exist and inserts everything in one transaction, so a failure leaves the database untouched.
 * Both modes use the same accounts, so run only one of them per database. Both also post 4 generic
 * announcements. email_verified_at is left empty; the first successful code login sets it.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php';          // $pdo, $env
require_once __DIR__ . '/../../includes/constants.php'; // ROLE_*, VERIFICATION_*
require_once __DIR__ . '/../../includes/auth-helpers.php'; // hash_password()
require_once __DIR__ . '/mock-bulk-data.php';           // seed_mock_bulk(): the sample records

$confirmed = in_array('--yes', $argv, true);

// How many sample records of each kind MOCK mode adds (0 = accounts only).
$bulk = 25;
foreach ($argv as $arg) {
    if (preg_match('/^--bulk=(\d+)$/', $arg, $m)) {
        $bulk = (int) $m[1];
    }
}
if (in_array('--no-bulk', $argv, true)) {
    $bulk = 0;
}
if ($bulk < 0 || $bulk > 500) {
    fwrite(STDERR, "--bulk must be between 1 and 500 (or use --no-bulk).\n");
    exit(1);
}

// ---------------------------------------------------------------------
// Which set? --mode=live|mock, otherwise ask.
// ---------------------------------------------------------------------
$mode = null;
foreach ($argv as $arg) {
    if (preg_match('/^--mode=(.*)$/i', $arg, $m)) {
        $mode = strtolower(trim($m[1]));
    }
}
if ($mode !== null && !in_array($mode, ['live', 'mock'], true)) {
    fwrite(STDERR, "Unknown --mode '{$mode}'. Use --mode=live or --mode=mock.\n");
    exit(1);
}
if ($mode === null) {
    echo "Which accounts do you want to add?\n";
    echo "  [1] Live accounts  Chairman, Secretary, Health Worker and a resident (no sample records)\n";
    echo "  [2] Demo set       the same accounts plus the System Administrator and sample records\n";
    echo "Choose 1 or 2: ";
    $answer = fgets(STDIN);
    if ($answer === false) {
        fwrite(STDERR, "\nNo answer (not an interactive terminal?). Pass --mode=live or --mode=mock.\n");
        exit(1);
    }
    $mode = match (strtolower(trim($answer))) {
        '1', 'live' => 'live',
        '2', 'mock' => 'mock',
        default     => null,
    };
    if ($mode === null) {
        fwrite(STDERR, "Not a valid choice, nothing seeded.\n");
        exit(1);
    }
    echo "\n";
}

// ---------------------------------------------------------------------
// The plans
// ---------------------------------------------------------------------
// [role, first, middle, last, username, password HASH, email, contact_no]. Reachable emails and numbers on purpose:
// every login asks for a one-time code by email (docs/plans/OTP_PLAN.md).
$real_staff = [
    ROLE_ADMIN     => ['Vrixzandro', 'Cunamay', 'Eliponga', 'vrixzandro.eliponga05', '$argon2id$v=19$m=65536,t=4,p=1$RXVyZ2VFNjJEVU9XRFRuQQ$i0r6ekvkAqUyUvhd7FoQKr8Z2i+lfxs55+xRNLE8hBc', 'mowtiie.dev@gmail.com', '09270725460'],
    ROLE_CHAIRMAN  => ['Dave Andrew', 'Pascual', 'Ferrer', 'dave.ferrer82', '$argon2id$v=19$m=65536,t=4,p=1$NWE1L0dKYWdkbW9VYWNEbA$2TEPBO6o4Uo/pLIFOjaMrgeCAEIcS2CmLjb+ZiPOei0', 'ferrerd324@gmail.com', '09458041231'],
    ROLE_SECRETARY => ['Tristan Jude', 'Macapagal', 'Cabasis', 'tristan.cabasis23', '$argon2id$v=19$m=65536,t=4,p=1$RG1XQzQ4SGk1bHV1NE9wLg$P0ejngKDMfuDqneDUJ+gjEUXig09MddhAiSNxjDDJVg', 'tristancabasis101@gmail.com', '09816603665'],
    ROLE_BHW       => ['John Carlo', 'Perez', 'Perez', 'carlo.perez28', '$argon2id$v=19$m=65536,t=4,p=1$cm1CYlYzQmtROU1RZWIxQw$gY/rEuSypELLkeCw6gCOIBqo2/Ox7VzPi+oHNJ9Xz8Q', 'johncarloperez451@gmail.com', '09567727326'],
];
// [first, middle, last, username, password HASH, email, contact_no]
$real_resident = ['Juan', 'Dela Cruz', 'Ramos', 'juan.delacruz22', '$argon2id$v=19$m=65536,t=4,p=1$MUdsUk5YUnlPbnJGRWR0cw$v9G8Qj40m+qJX4XIgd1Edwvh3zdi7HCKwthjgickqLU', 'serbissco@gmail.com', '09695692347'];

$staff_plan = [];
foreach ($real_staff as $role => $row) {
    if ($role === ROLE_ADMIN && $mode === 'live') {
        continue; // the Administrator comes only from scripts/setup/create-admin.php on a live database
    }
    $staff_plan[] = [$role, ...$row];
}
$resident_plan = [$real_resident];

if ($mode === 'live') {
    $bulk = 0; // sample records are for the demo set only
    $household_number = 'HH-0001';
    $household_address = 'House 1, Balibago, Lian, Batangas';
    $household_sitio = 'Sitio Halimbawa';
    $household_house_no = '1';
} else {
    $household_number = 'HH-0001';
    $household_address = 'House 12, Sitio Aplaya, Balibago, Lian, Batangas';
    $household_sitio = 'Sitio Aplaya';
    $household_house_no = '12';
}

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
$check_household = $pdo->prepare('SELECT 1 FROM households WHERE household_number = ?');
$check_household->execute([$household_number]);
if ($check_household->fetchColumn()) {
    $clashes[] = "household {$household_number}";
}

if ($bulk > 0) {
    $check_bulk = $pdo->prepare('SELECT 1 FROM households WHERE household_number = ?');
    $check_bulk->execute(['HH-0002']);
    if ($check_bulk->fetchColumn()) {
        $clashes[] = 'the sample records (household HH-0002 already exists); use --no-bulk to add only the accounts';
    }
}

echo "=====================================================================\n";
echo " Barangay RMS  account seeder (" . ($mode === 'live' ? 'LIVE' : 'DEMO') . " set)\n";
echo "=====================================================================\n";
echo " Target database      : " . ($env['DB_NAME'] ?? '?') . " @ " . ($env['DB_HOST'] ?? '?') . "\n";
if ($mode === 'live') {
    echo " System Administrator : " . ($admin_id !== null ? "found (users.id {$admin_id})" : 'none yet') . "\n";
}
echo "=====================================================================\n\n";

if ($clashes) {
    echo "ABORT: these already exist, so nothing was seeded:\n";
    foreach ($clashes as $c) {
        echo "  - {$c}\n";
    }
    echo "\nThis seeder is meant for a database that was just set up"
        . ($mode === 'mock' ? " (or one that doesn't have these accounts yet).\n" : ".\n");
    exit(1);
}

if ($mode === 'live' && $admin_id === null) {
    echo "NOTE: no System Administrator yet. Create one with\n";
    echo "      php scripts/setup/create-admin.php\n";
    echo "      (before seeding, the seeded accounts are recorded as added by it).\n\n";
}

if (!$confirmed) {
    echo "Would add:\n";
    foreach ($staff_plan as [$role, , , , $username, , $email]) {
        printf("  %-24s %-18s %s\n", $role, $username, $email);
    }
    foreach ($resident_plan as [, , , $username, , $email]) {
        printf("  %-24s %-18s %s\n", 'Resident', $username, $email);
    }
    echo "  1 household ({$household_number}) and " . count($announcements) . " announcements\n";
    if ($bulk > 0) {
        echo "  + {$bulk} each of: households, residents, officials & staff, blotters, announcements, document requests,
";
        echo "    court reservations, survey submissions, audit-trail entries (and 8 blocked court dates)
";
    }
    echo "
";
    echo "Dry run only  no changes made. Re-run with --yes to actually seed:\n";
    echo "    php scripts/seed/seed-demo-data.php --mode={$mode} --yes\n";
    exit(0);
}

try {
    $pdo->beginTransaction();

    $role_id = [];
    foreach ($pdo->query('SELECT id, access_name FROM user_access') as $r) {
        $role_id[$r['access_name']] = (int) $r['id'];
    }

    $ins_user = $pdo->prepare(
        'INSERT INTO users (fname, mname, lname, email, username, contact_no, password, user_access, added_by, notice_version, notice_acknowledged_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $staff_ids = []; // role => id
    foreach ($staff_plan as [$role, $first, $middle, $last, $username, $password, $email, $contact]) {
        if (!isset($role_id[$role])) {
            throw new RuntimeException("user_access is missing the '{$role}' role  is the schema seed complete?");
        }
        // A mock Administrator has no one above it (like create-admin.php's);
        // everything after it is recorded as added by it.
        $added_by = $role === ROLE_ADMIN ? null : $admin_id;
        // Demo accounts have already agreed to the staff notice, so a demo login is not interrupted by it.
        $ins_user->execute([$first, $middle, $last, $email, $username, $contact, $password, $role_id[$role], $added_by, STAFF_NOTICE_VERSION]);
        $staff_ids[$role] = (int) $pdo->lastInsertId();
        if ($role === ROLE_ADMIN) {
            $admin_id = $staff_ids[$role];
        }
    }
    echo "Seeded " . count($staff_plan) . " staff accounts.\n";

    // Barangay Employee Records for the real officers, so the public About page and the staff list agree with the logins.
    $employee_positions = [
        ROLE_CHAIRMAN  => ['Punong Barangay', 2023, 2028],
        ROLE_SECRETARY => ['Barangay Secretary', 2023, 2027],
        ROLE_BHW       => ['Barangay Health Worker', null, null],
    ];
    $ins_employee = $pdo->prepare(
        'INSERT INTO officials_staffs (firstname, midname, lastname, position, status, start_term, end_term, email, contact_no, sitio, image)
         VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($staff_plan as [$role, $first, $middle, $last, , , $email, $contact]) {
        if (isset($employee_positions[$role])) {
            [$position, $term_start, $term_end] = $employee_positions[$role];
            $employee_sitio = ($role === ROLE_BHW && $mode === 'mock') ? $household_sitio : null;
            $ins_employee->execute([$first, $middle, $last, $position, $term_start, $term_end, $email, $contact, $employee_sitio, mock_employee_avatar('', null)]);
        }
    }
    echo "Seeded " . count($employee_positions) . " barangay employee records.\n";

    // Placeholders (not in the account list) so the records are complete.
    // Edit them in Household Records / Resident Records.
    $pdo->prepare('INSERT IGNORE INTO sitios (name) VALUES (?)')->execute([$household_sitio]);
    $pdo->prepare('INSERT INTO households (household_number, address, sitio) VALUES (?, ?, ?)')
        ->execute([$household_number, $household_address, $household_sitio]);
    $household_id = (int) $pdo->lastInsertId();

    $ins_resident = $pdo->prepare(
        'INSERT INTO resident_records
            (household_id, firstname, midname, lastname, dob, gender, civil_status, nationality,
             sitio, house_no, email, contact_no, voter_status, username, password,
             verification_status, verified_by, verified_date, last_seen_announcements)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
    );
    $first_resident_id = null;
    foreach ($resident_plan as [$first, $middle, $last, $username, $password, $email, $contact]) {
        $ins_resident->execute([
            $household_id, $first, $middle, $last, '1995-01-01', 'Male', 'Single', 'Filipino',
            $household_sitio, $household_house_no, $email, $contact, 'Registered', $username, $password,
            VERIFICATION_VERIFIED, $staff_ids[ROLE_SECRETARY],
        ]);
        $first_resident_id ??= (int) $pdo->lastInsertId();
    }
    echo "Seeded 1 household and " . count($resident_plan) . " resident account.\n";

    $ins_announcement = $pdo->prepare(
        'INSERT INTO announcements (announcement_title, announcement_desc, posted_by) VALUES (?, ?, ?)'
    );
    foreach ($announcements as [$title, $desc]) {
        $ins_announcement->execute([$title, $desc, $staff_ids[ROLE_CHAIRMAN]]);
    }
    echo "Seeded " . count($announcements) . " announcements.\n";

    if ($bulk > 0) {
        echo "Seeding sample records ({$bulk} of each)...
";
        $bulk_counts = seed_mock_bulk($pdo, $bulk, $staff_ids, (int) $first_resident_id);
        foreach ($bulk_counts as $what => $count) {
            printf("  %-22s %d
", $what, $count);
        }
    }

    $pdo->commit();

    echo "\nDone. Accounts created (only password hashes are stored; the passwords are the ones you chose):\n";
    printf("  %-24s %s\n", 'Role', 'Username');
    foreach ($staff_plan as [$role, , , , $username]) {
        printf("  %-24s %s\n", $role, $username);
    }
    foreach ($resident_plan as [, , , $username]) {
        printf("  %-24s %s\n", 'Resident', $username);
    }
    if ($admin_id === null) {
        echo "\nNext: create the System Administrator with  php scripts/setup/create-admin.php\n";
    }
    echo "\nEvery login asks for a code sent to the account's email, so mail must be set up (or OTP_ENABLED=0 for a quick test).\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Seeding FAILED, all changes rolled back: " . $e->getMessage() . "\n");
    fwrite(STDERR, $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}
