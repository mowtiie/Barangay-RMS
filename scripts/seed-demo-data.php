<?php
/**
 * =====================================================================
 * ⚠️  DO NOT run this against a database that already contains real
 *     resident data — this is for the public evaluation/demo deployment
 *     and local dev ONLY, per the approved revisions (RA 10173 / Data
 *     Privacy Act compliance — see docs/MODULE_SPEC.md "Deployment
 *     notes" and CLAUDE.md's "Security & compliance" section).
 * =====================================================================
 *
 * DEMO DATA SEEDER — scripts/seed-demo-data.php
 * =====================================================================
 * Fills a fresh database (import docs/DATABASE_SCHEMA.sql first, point
 * .env at it) with realistic-but-OBVIOUSLY-fake sample data so neither
 * the admin side nor the public portal is a blank shell:
 *
 *   ~10  staff logins  — one+ per role (System Administrator, Barangay
 *                        Chairman, Barangay Secretary, Barangay Health
 *                        Worker), plus a second Secretary/BHW and one
 *                        already-archived account, so RBAC and the
 *                        "archived user loses access" behaviour can both
 *                        be demoed. Credentials are printed at the end.
 *   ~8   resident portal logins — Verified (can log in), Pending
 *                        (blocked with the pending message) and Rejected
 *                        (blocked, shows the rejection reason), so all
 *                        three registration-gate states are demoable.
 *   ~25  households in fictional sitios
 *   ~15  officials & staff
 *   ~150 residents (seniors / minors / adults in report-friendly ratios)
 *   ~18  blotter entries (mundane, non-defamatory)
 *   ~45  document requests across all 4 doc types and every status,
 *        with matching `transactions` rows for the completed ones
 *   ~8   announcements (attributed to a seeded staff account)
 *   ~18  survey submissions (Pending / Verified / Rejected, online + BHW)
 *   ~24  court reservations (Pending / Approved / Rejected, past+future)
 *   ~6   blocked court dates
 *   ~12  sms_log rows  (announcement blasts + court decisions)
 *   ~5   backup_logs rows (mostly Backup, one Restore)
 *   ~140 user_logs rows — a realistic Activity Trail: staff logins plus
 *        add/edit/archive/verify/release/approve entries wired to the
 *        seeded users and the rows they "touched". This IS the Activity
 *        Logs / Audit Trail module's data (2.8.2).
 *
 * Every name/sitio/national-ID/email/phone here is generated, not real.
 * The "sitio" values are Filipino words that read as "sample / model /
 * example" (Halimbawa, Ehemplo, Modelo, Huwaran, Patikim, Pigura) so
 * nobody skimming a report or the admin UI could mistake this for an
 * actual sitio in Barangay Balibago. Emails use the .invalid TLD
 * (RFC 2606 — reserved, guaranteed non-deliverable) for the same reason.
 *
 * NOT wired into the app anywhere — no page, cron, or install step calls
 * this. Run it yourself, once, from the command line:
 *
 *     php scripts/seed-demo-data.php --yes
 *
 * Omit --yes and it just reports what it WOULD do (target DB name + how
 * many rows already exist in the key tables) and makes no changes — so
 * you can eyeball that .env is pointed at the right (throwaway) database
 * before committing to it.
 *
 * This is a one-shot script, not idempotent — running it twice adds a
 * second batch of fake rows. The staff accounts have FIXED usernames
 * (admin, chairman, secretary, ...), so if the `users` table already
 * has rows the script REFUSES to run rather than half-seed and then
 * blow up on a duplicate-username error: seed into a fresh database.
 * Everything is inserted inside a single transaction, so a failure
 * partway through leaves the database untouched rather than half-seeded.
 * =====================================================================
 */

// Web-server execution would let anyone who finds this URL dump fake
// data into the live database on demand — this script only makes sense
// run by a human at a terminal. scripts/.htaccess also denies direct
// HTTP access to this whole folder; this is the belt-and-suspenders
// PHP-level check in case that .htaccess is ever missing/ignored.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../config/db.php';                  // $pdo, $env
require_once __DIR__ . '/../includes/constants.php';         // DOC_TYPES, ROLE_*, VERIFICATION_*
require_once __DIR__ . '/../includes/auth-helpers.php';      // hash_password()
require_once __DIR__ . '/../includes/document-requests.php'; // ref codes, status/payment lookups, fees
require_once __DIR__ . '/../includes/survey.php';            // survey_field_labels()
require_once __DIR__ . '/../includes/qr.php';                // qr_code_token()

$confirmed = in_array('--yes', $argv, true);

$existing_residents = (int) $pdo->query('SELECT COUNT(*) FROM resident_records')->fetchColumn();
$existing_users     = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

echo "=====================================================================\n";
echo " Barangay RMS — demo data seeder\n";
echo "=====================================================================\n";
echo " Target database : " . ($env['DB_NAME'] ?? '?') . " @ " . ($env['DB_HOST'] ?? '?') . "\n";
echo " resident_records already has {$existing_residents} row(s).\n";
echo " users           already has {$existing_users} row(s).\n";
if ($existing_residents > 0) {
    echo " ** If those residents are REAL records, STOP — do not proceed. **\n";
}
echo "=====================================================================\n\n";

if (!$confirmed) {
    echo "Dry run only — no changes made. Re-run with --yes to actually seed:\n";
    echo "    php scripts/seed-demo-data.php --yes\n";
    if ($existing_users > 0) {
        echo "\nNOTE: `users` is not empty. This seeder creates staff accounts\n";
        echo "with fixed usernames (admin, chairman, ...) and will refuse to run\n";
        echo "against a database that already has user rows — seed a fresh one.\n";
    }
    exit(0);
}

// The staff accounts below use fixed usernames. If `users` is non-empty
// those INSERTs would hit the UNIQUE(username) constraint and roll the
// whole transaction back — so bail out now with a clear message instead
// of letting someone discover that the hard way.
if ($existing_users > 0) {
    echo "ABORT: the `users` table already has {$existing_users} row(s).\n\n";
    echo "This seeder creates staff accounts with fixed usernames (admin,\n";
    echo "chairman, secretary, bhw, ...), which would collide with the\n";
    echo "existing rows and roll the whole run back on a duplicate username.\n\n";
    echo "Seed into a FRESH database (re-import docs/DATABASE_SCHEMA.sql into\n";
    echo "an empty schema, point .env at it, then run this again).\n";
    exit(1);
}

// ---------------------------------------------------------------------
// Fake-data pools
// ---------------------------------------------------------------------
$first_names_m = ['Juan', 'Jose', 'Antonio', 'Pedro', 'Ramon', 'Ricardo', 'Eduardo', 'Manuel', 'Francisco', 'Roberto', 'Miguel', 'Carlos', 'Ernesto', 'Alfredo', 'Danilo', 'Rodel', 'Marlon', 'Jerome', 'Kevin', 'Christian', 'Arnel', 'Benjie', 'Dennis', 'Elmer', 'Ferdinand', 'Gilbert', 'Herminio', 'Ismael', 'Joel', 'Larry', 'Noel', 'Oscar', 'Renato', 'Salvador', 'Teodoro', 'Virgilio', 'Wilfredo', 'Allan', 'Bryan', 'Cesar'];
$first_names_f = ['Maria', 'Ana', 'Rosa', 'Carmen', 'Elena', 'Teresa', 'Cristina', 'Josefina', 'Luz', 'Corazon', 'Angelica', 'Grace', 'Jasmine', 'Kristine', 'Michelle', 'Rowena', 'Divina', 'Precious', 'Angel', 'Nicole', 'Beatriz', 'Dolores', 'Emilia', 'Felisa', 'Gloria', 'Herminia', 'Imelda', 'Juanita', 'Leticia', 'Marilou', 'Norma', 'Perla', 'Remedios', 'Soledad', 'Trinidad', 'Victoria', 'Yolanda', 'Bernadette', 'Charmaine', 'Daisy'];
$last_names = ['Santos', 'Reyes', 'Cruz', 'Bautista', 'Gonzales', 'Ramos', 'Aquino', 'Torres', 'Flores', 'Mendoza', 'Villanueva', 'Castillo', 'Garcia', 'Rivera', 'Domingo', 'Marquez', 'Salazar', 'Navarro', 'Pascual', 'Ortiz', 'Delos Reyes', 'Fernandez', 'Aguilar', 'Del Rosario', 'Mercado', 'Padilla', 'Rosales', 'Tolentino', 'Velasco', 'Ignacio', 'Lim', 'Ocampo', 'Ramirez', 'Soriano', 'Valdez'];
// Fictional "sitios" — every one is a Filipino word for sample / model /
// example / figure, so it can't be read as a real place name.
$fictional_sitios = ['Sitio Halimbawa', 'Sitio Ehemplo', 'Purok Sampol', 'Sitio Modelo', 'Sitio Huwaran', 'Purok Patikim', 'Sitio Pigura'];
$occupations = ['Student', 'Farmer', 'Fisherman', 'Vendor', 'Tricycle Driver', 'OFW', 'Housewife', 'Government Employee', 'Private Employee', 'Unemployed', 'Retired', 'Self-employed', 'Carpenter', 'Sari-sari Store Owner', 'Teacher', 'Barangay Tanod', 'Construction Worker', 'Seamstress'];
$religions = ['Roman Catholic', 'Roman Catholic', 'Roman Catholic', 'Iglesia ni Cristo', 'Baptist', 'Islam', 'Seventh-day Adventist', 'Born Again Christian', ''];
$civil_statuses = ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'];
$doc_purposes = ['Employment requirement', 'School requirement', 'Loan application', 'Local employment', 'Scholarship application', 'Business permit requirement', 'Bank requirement', 'Postal ID application', 'SSS/GSIS requirement', 'Financial assistance application'];

function rand_item(array $pool) { return $pool[array_rand($pool)]; }

/** Random DOB in years [$min_age, $max_age] old, as of today. */
function random_dob(int $min_age, int $max_age): string
{
    $age = random_int($min_age, $max_age);
    $days_into_year = random_int(0, 364);
    return date('Y-m-d', strtotime("-{$age} years -{$days_into_year} days"));
}

function fake_national_id(): string
{
    // Deliberately DEMO-prefixed -- a real PhilSys/gov-ID number never
    // looks like this, so it can't be mistaken for a genuine one.
    return 'DEMO-' . random_int(1000, 9999) . '-' . random_int(1000, 9999);
}

function fake_contact_no(): string
{
    return '09' . str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
}

/** Lowercase, letters only — safe for the local part of a demo email. */
function email_slug(string ...$parts): string
{
    return strtolower(preg_replace('/[^a-z]/i', '', implode('', $parts)));
}

/** A datetime string $days ago, at a random daytime hour (never in the future). */
function days_ago(int $days): string
{
    return date('Y-m-d', strtotime("-{$days} days"))
        . sprintf(' %02d:%02d:00', random_int(6, 20), random_int(0, 59));
}

/** A future date string $days from now, 'Y-m-d'. */
function days_ahead(int $days): string
{
    return date('Y-m-d', strtotime("+{$days} days"));
}

/** @return array{firstname:string,midname:?string,lastname:string,gender:string,dob:string} */
function random_person(array $fm, array $ff, array $ln, int $min_age = 1, int $max_age = 85): array
{
    $gender = rand_item(['Male', 'Female']);
    $firstname = $gender === 'Male' ? rand_item($fm) : rand_item($ff);
    return [
        'firstname' => $firstname,
        'midname'   => rand_item($ln), // Filipino middle name is conventionally the mother's maiden surname
        'lastname'  => rand_item($ln),
        'gender'    => $gender,
        'dob'       => random_dob($min_age, $max_age),
    ];
}

// user_logs rows are collected here as [user_id, description, log_date]
// and bulk-inserted at the very end, once every id they might reference
// exists.
$log_rows = [];
function queue_log(int $user_id, string $description, string $when): void
{
    global $log_rows;
    $log_rows[] = [$user_id, $description, $when];
}

try {
    $pdo->beginTransaction();

    // -------------------------------------------------------------
    // Staff logins (users)  — one+ per role. Fixed usernames so the
    // credentials are memorable for a demo; shared simple passwords,
    // printed at the end with a "change these before real use" warning.
    // -------------------------------------------------------------
    $role_id = [];
    foreach ($pdo->query('SELECT id, access_name FROM user_access') as $r) {
        $role_id[$r['access_name']] = (int) $r['id'];
    }
    foreach ([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY, ROLE_BHW] as $needed) {
        if (!isset($role_id[$needed])) {
            throw new RuntimeException("user_access is missing the '{$needed}' role — is the schema seed complete?");
        }
    }

    // Cache Argon2id hashes by plaintext — hashing is deliberately slow.
    $hash_cache = [];
    $hash = function (string $plain) use (&$hash_cache): string {
        return $hash_cache[$plain] ??= hash_password($plain);
    };

    // [username, plaintext password, fname, lname, role, archived?]
    $staff_plan = [
        ['admin',       'Admin@123',      'Alfredo',   'Bautista',   ROLE_ADMIN,     false],
        ['chairman',    'Chairman@123',   'Corazon',   'Del Rosario', ROLE_CHAIRMAN, false],
        ['secretary',   'Secretary@123',  'Soledad',   'Mercado',    ROLE_SECRETARY, false],
        ['secretary2',  'Secretary@123',  'Renato',    'Villanueva', ROLE_SECRETARY, false],
        ['bhw',         'BHW@123',        'Beatriz',   'Aguilar',    ROLE_BHW,       false],
        ['bhw2',        'BHW@123',        'Herminia',  'Pascual',    ROLE_BHW,       false],
        ['bhw3',        'BHW@123',        'Gilbert',   'Soriano',    ROLE_BHW,       false],
        ['former.sec',  'Former@123',     'Norma',     'Valdez',     ROLE_SECRETARY, true],
    ];

    $ins_user = $pdo->prepare(
        'INSERT INTO users (fname, lname, mname, email, username, contact_no, password, user_access, date_added, archive)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $users = []; // username => ['id'=>, 'name'=>, 'role'=>, 'password'=>, 'archived'=>]
    foreach ($staff_plan as $s) {
        [$username, $password, $fname, $lname, $role, $archived] = $s;
        $added_on = days_ago(random_int(120, 200));
        $ins_user->execute([
            $fname, $lname, rand_item($last_names),
            $username . '@demo-barangay.invalid',
            $username, fake_contact_no(), $hash($password), $role_id[$role],
            $added_on,
            $archived ? days_ago(random_int(20, 60)) : null,
        ]);
        $uid = (int) $pdo->lastInsertId();
        $users[$username] = [
            'id' => $uid, 'name' => "$fname $lname", 'role' => $role,
            'password' => $password, 'archived' => $archived,
        ];
    }
    // Backfill added_by: the admin created everyone (including, notionally,
    // themselves — self-reference is fine, added_by is a nullable self-FK).
    $admin_id = $users['admin']['id'];
    $pdo->prepare('UPDATE users SET added_by = ? WHERE added_by IS NULL')->execute([$admin_id]);
    foreach ($users as $u) {
        if ($u['id'] !== $admin_id) {
            queue_log($admin_id, "Added user: {$u['name']} (#{$u['id']})", days_ago(random_int(120, 190)));
        }
    }
    echo "Seeded " . count($users) . " staff logins.\n";

    // Non-archived staff, by role, for attributing later actions.
    $active_staff = array_values(array_filter($users, fn($u) => !$u['archived']));
    $secretaries  = array_values(array_filter($users, fn($u) => $u['role'] === ROLE_SECRETARY && !$u['archived']));
    $bhws         = array_values(array_filter($users, fn($u) => $u['role'] === ROLE_BHW && !$u['archived']));
    $verifiers    = array_merge($secretaries, [$users['admin']]); // who can verify residents/surveys
    $rand_staff   = fn() => $active_staff[array_rand($active_staff)];
    $rand_secretary = fn() => $secretaries[array_rand($secretaries)];
    $rand_bhw     = fn() => $bhws[array_rand($bhws)];
    $rand_verifier = fn() => $verifiers[array_rand($verifiers)];

    // Login/logout trail for every active staff account, spread over the
    // last ~45 days — this is the bulk of the Audit Trail report volume.
    foreach ($users as $u) {
        if ($u['archived']) {
            continue;
        }
        $sessions = random_int(6, 16);
        for ($i = 0; $i < $sessions; $i++) {
            $day = random_int(0, 45);
            $login = days_ago($day);
            queue_log($u['id'], "Logged in", $login);
            queue_log($u['id'], "Logged out", date('Y-m-d H:i:s', strtotime($login . ' +' . random_int(20, 240) . ' minutes')));
        }
    }
    // The archived account had a short history before it was archived.
    foreach (range(1, 4) as $i) {
        $login = days_ago(random_int(65, 110));
        queue_log($users['former.sec']['id'], "Logged in", $login);
        queue_log($users['former.sec']['id'], "Logged out", date('Y-m-d H:i:s', strtotime($login . ' +90 minutes')));
    }

    // -------------------------------------------------------------
    // Households
    // -------------------------------------------------------------
    $household_ids = [];
    $household_count = 25;
    $ins_household = $pdo->prepare(
        'INSERT INTO households (household_number, address, sitio, date_added)
         VALUES (?, ?, ?, ?)'
    );
    for ($i = 1; $i <= $household_count; $i++) {
        $sitio = rand_item($fictional_sitios);
        // Random suffix keeps household_number unique even if this
        // script is (against its own advice) run more than once.
        $number = 'DEMO-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT) . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
        $ins_household->execute([
            $number,
            random_int(1, 200) . ' ' . $sitio,
            $sitio,
            days_ago(random_int(40, 160)),
        ]);
        $hid = (int) $pdo->lastInsertId();
        $household_ids[] = $hid;
        if ($i % 4 === 0) {
            $actor = $rand_secretary();
            queue_log($actor['id'], "Added household: {$number}", days_ago(random_int(30, 150)));
        }
    }
    echo "Seeded {$household_count} households.\n";

    // -------------------------------------------------------------
    // Officials & Staff
    // -------------------------------------------------------------
    $positions = [
        'Punong Barangay (Chairman)',
        'Barangay Secretary',
        'Barangay Treasurer',
        'Kagawad', 'Kagawad', 'Kagawad', 'Kagawad', 'Kagawad', 'Kagawad', 'Kagawad',
        'SK Chairperson',
        'Barangay Health Worker', 'Barangay Health Worker',
        'Barangay Tanod', 'Barangay Tanod',
    ];
    $ins_official = $pdo->prepare(
        'INSERT INTO officials_staffs
            (firstname, midname, lastname, dob, gender, civil_status, religion, nationality, pob,
             email, contact_no, national_id_no, sitio, vaccination_status, occupation, position,
             status, start_term, end_term, house_no, voter_status, precinct_no, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($positions as $i => $position) {
        $p = random_person($first_names_m, $first_names_f, $last_names, 25, 65);
        $sitio = rand_item($fictional_sitios);
        // A couple of past-term (inactive) officials for report variety.
        $inactive = $i >= count($positions) - 2;
        $ins_official->execute([
            $p['firstname'], $p['midname'], $p['lastname'], $p['dob'], $p['gender'],
            rand_item($civil_statuses), rand_item($religions), 'Filipino', 'Batangas, Philippines',
            email_slug($p['firstname'], '.', $p['lastname']) . '@demo-official.invalid',
            fake_contact_no(), fake_national_id(), $sitio, random_int(0, 3), 'Government Employee',
            $position, $inactive ? 0 : 1,
            $inactive ? 2019 : 2023, $inactive ? 2022 : 2026,
            (string) random_int(1, 200), 'Voter', (string) random_int(1000, 9999),
            days_ago(random_int(60, 180)),
        ]);
        if ($i % 3 === 0) {
            $actor = $rand_staff();
            queue_log($actor['id'], "Added official: {$p['firstname']} {$p['lastname']} — {$position}", days_ago(random_int(40, 170)));
        }
    }
    echo "Seeded " . count($positions) . " officials.\n";

    // -------------------------------------------------------------
    // Residents  — a handful of KNOWN portal accounts first (so the
    // demo script's juandelacruz / michaelv / ricodp / mariasantos
    // logins keep working), then the bulk of the population.
    // -------------------------------------------------------------
    $ins_resident = $pdo->prepare(
        'INSERT INTO resident_records
            (household_id, firstname, midname, lastname, dob, gender, civil_status, religion,
             nationality, pob, email, contact_no, national_id_no, sitio, vaccination_status,
             occupation, house_no, voter_status, precinct_no,
             username, password, verification_status, verified_by, verified_date,
             rejection_reason, last_seen_announcements, id_document_type, gps_lat, gps_lng, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $resident_ids = [];        // all resident ids
    $resident_names = [];      // id => "First Last"
    $portal_accounts = [];     // ['username'=>, 'password'=>, 'state'=>]
    $resident_pw = $hash('Resident@123');

    /**
     * @param array $args keys: household_id, person(array), civil_status, religion,
     *   occupation, voter_status, precinct_no, username, verification_status,
     *   verified_by, verified_date, rejection_reason, last_seen_announcements
     */
    $insert_resident = function (array $a) use ($pdo, $ins_resident, $resident_pw, &$resident_ids, &$resident_names): int {
        $p = $a['person'];
        $has_login = !empty($a['username']);
        $ins_resident->execute([
            $a['household_id'],
            $p['firstname'], $p['midname'], $p['lastname'], $p['dob'], $p['gender'],
            $a['civil_status'], $a['religion'], 'Filipino', 'Batangas, Philippines',
            $a['email'], fake_contact_no(), fake_national_id(), $a['sitio'], random_int(0, 3),
            $a['occupation'], (string) random_int(1, 200), $a['voter_status'], $a['precinct_no'],
            $a['username'] ?? null,
            $has_login ? $resident_pw : null,
            $a['verification_status'] ?? null,
            $a['verified_by'] ?? null,
            $a['verified_date'] ?? null,
            $a['rejection_reason'] ?? null,
            $a['last_seen_announcements'] ?? null,
            $has_login ? rand_item(GOV_ID_TYPES) : null,
            $has_login ? 13.9 + (random_int(0, 9999) / 100000) : null,
            $has_login ? 120.6 + (random_int(0, 9999) / 100000) : null,
            $a['date_added'] ?? days_ago(random_int(10, 160)),
        ]);
        $id = (int) $pdo->lastInsertId();
        $resident_ids[] = $id;
        $resident_names[$id] = $p['firstname'] . ' ' . $p['lastname'];
        return $id;
    };

    // --- Known portal accounts (Verified / Pending / Rejected) ---
    $known = [
        ['username' => 'juandelacruz', 'first' => 'Juan',    'last' => 'Dela Cruz',   'gender' => 'Male',   'state' => VERIFICATION_VERIFIED],
        ['username' => 'michaelv',     'first' => 'Michael',  'last' => 'Villanueva',  'gender' => 'Male',   'state' => VERIFICATION_VERIFIED],
        ['username' => 'ricodp',       'first' => 'Rico',     'last' => 'Dela Peña',   'gender' => 'Male',   'state' => VERIFICATION_PENDING],
        ['username' => 'mariasantos',  'first' => 'Maria',    'last' => 'Santos',      'gender' => 'Female', 'state' => VERIFICATION_REJECTED],
    ];
    foreach ($known as $k) {
        $verified_by = $verified_date = $rejection = $last_seen = null;
        if ($k['state'] === VERIFICATION_VERIFIED) {
            $v = $rand_verifier();
            $verified_by = $v['id'];
            $verified_date = days_ago(random_int(5, 90));
            $last_seen = days_ago(random_int(0, 10));
        } elseif ($k['state'] === VERIFICATION_REJECTED) {
            $v = $rand_verifier();
            $verified_by = $v['id'];
            $verified_date = days_ago(random_int(3, 40));
            $rejection = 'The uploaded government ID photo was too blurry to read. Please register again with a clearer, well-lit photo of the whole ID.';
        }
        $rid = $insert_resident([
            'household_id' => rand_item($household_ids),
            'person' => [
                'firstname' => $k['first'], 'midname' => rand_item($last_names),
                'lastname' => $k['last'], 'gender' => $k['gender'],
                'dob' => random_dob(21, 55),
            ],
            'civil_status' => rand_item($civil_statuses),
            'religion' => rand_item($religions),
            'sitio' => rand_item($fictional_sitios),
            'occupation' => rand_item($occupations),
            'voter_status' => 'Voter',
            'precinct_no' => (string) random_int(1000, 9999),
            'email' => $k['username'] . '@demo-resident.invalid',
            'username' => $k['username'],
            'verification_status' => $k['state'],
            'verified_by' => $verified_by,
            'verified_date' => $verified_date,
            'rejection_reason' => $rejection,
            'last_seen_announcements' => $last_seen,
            'date_added' => days_ago(random_int(30, 120)),
        ]);
        $portal_accounts[] = ['username' => $k['username'], 'password' => 'Resident@123', 'state' => $k['state']];
        if ($verified_by !== null) {
            $verb = $k['state'] === VERIFICATION_VERIFIED ? 'Verified' : 'Rejected';
            queue_log($verified_by, "{$verb} resident registration: {$k['first']} {$k['last']} (#{$rid})", $verified_date);
        }
    }

    // --- A few more generated portal accounts, across all 3 states ---
    $extra_portal = [
        [VERIFICATION_VERIFIED, 6],
        [VERIFICATION_PENDING, 2],
        [VERIFICATION_REJECTED, 1],
    ];
    $portal_seq = 1;
    foreach ($extra_portal as [$state, $n]) {
        for ($i = 0; $i < $n; $i++) {
            $p = random_person($first_names_m, $first_names_f, $last_names, 20, 60);
            $uname = substr(email_slug($p['firstname'], $p['lastname']), 0, 20) . $portal_seq++;
            $verified_by = $verified_date = $rejection = $last_seen = null;
            if ($state === VERIFICATION_VERIFIED) {
                $v = $rand_verifier();
                $verified_by = $v['id'];
                $verified_date = days_ago(random_int(2, 70));
                $last_seen = days_ago(random_int(0, 20));
            } elseif ($state === VERIFICATION_REJECTED) {
                $v = $rand_verifier();
                $verified_by = $v['id'];
                $verified_date = days_ago(random_int(2, 30));
                $rejection = rand_item([
                    'Name on the uploaded ID does not match the name entered on the form.',
                    'The GPS location provided is outside Barangay Balibago.',
                    'Uploaded document is not one of the accepted government IDs.',
                ]);
            }
            $rid = $insert_resident([
                'household_id' => rand_item($household_ids),
                'person' => $p,
                'civil_status' => rand_item($civil_statuses),
                'religion' => rand_item($religions),
                'sitio' => rand_item($fictional_sitios),
                'occupation' => rand_item($occupations),
                'voter_status' => rand_item(['Voter', 'Voter', 'Non-Voter']),
                'precinct_no' => (string) random_int(1000, 9999),
                'email' => $uname . '@demo-resident.invalid',
                'username' => $uname,
                'verification_status' => $state,
                'verified_by' => $verified_by,
                'verified_date' => $verified_date,
                'rejection_reason' => $rejection,
                'last_seen_announcements' => $last_seen,
                'date_added' => days_ago(random_int(5, 90)),
            ]);
            $portal_accounts[] = ['username' => $uname, 'password' => 'Resident@123', 'state' => $state];
            if ($verified_by !== null) {
                $verb = $state === VERIFICATION_VERIFIED ? 'Verified' : 'Rejected';
                queue_log($verified_by, "{$verb} resident registration: {$p['firstname']} {$p['lastname']} (#{$rid})", $verified_date);
            }
        }
    }
    $portal_count = count($portal_accounts);

    // --- The rest of the population (no portal login) ---
    $bulk_target = 150 - count($resident_ids);
    $senior_target = (int) round($bulk_target * 0.13);  // ~13% seniors (60+), Senior Citizen report
    $minor_target  = (int) round($bulk_target * 0.28);  // ~28% minors, for age-mix variety
    for ($i = 1; $i <= $bulk_target; $i++) {
        if ($i <= $senior_target) {
            $p = random_person($first_names_m, $first_names_f, $last_names, 60, 88);
        } elseif ($i <= $senior_target + $minor_target) {
            $p = random_person($first_names_m, $first_names_f, $last_names, 1, 17);
        } else {
            $p = random_person($first_names_m, $first_names_f, $last_names, 18, 59);
        }
        $is_minor = $p['dob'] > date('Y-m-d', strtotime('-18 years'));
        $rid = $insert_resident([
            'household_id' => rand_item($household_ids),
            'person' => $p,
            'civil_status' => $is_minor ? 'Single' : rand_item($civil_statuses),
            'religion' => rand_item($religions),
            'sitio' => rand_item($fictional_sitios),
            'occupation' => $is_minor ? 'Student' : rand_item($occupations),
            'voter_status' => $is_minor ? 'Non-Voter' : rand_item(['Voter', 'Voter', 'Non-Voter']),
            'precinct_no' => $is_minor ? null : (string) random_int(1000, 9999),
            'email' => email_slug($p['firstname'], $p['lastname']) . $i . '@demo-resident.invalid',
            'username' => null,
            'verification_status' => null,
        ]);
        // A sample of the bulk residents look like they were encoded by a
        // BHW/Secretary during house-to-house — log a slice of them.
        if ($i % 9 === 0) {
            $actor = random_int(0, 1) ? $rand_bhw() : $rand_secretary();
            queue_log($actor['id'], "Added resident: {$p['firstname']} {$p['lastname']} (#{$rid})", days_ago(random_int(3, 150)));
        }
    }
    echo "Seeded " . count($resident_ids) . " residents ({$portal_count} with portal logins, {$senior_target} seniors 60+, {$minor_target} minors).\n";

    // -------------------------------------------------------------
    // "Weeding" — a few Deceased + Moved Out residents so the
    // residency-status filter, the row badges, the Deceased Residents
    // Report, and the "excluded from Population/Senior" behaviour all
    // demo with real rows. Back-dated historical state, so (like the
    // rest of this seeder's history) it isn't written to user_logs.
    // -------------------------------------------------------------
    $weed_stmt = $pdo->prepare(
        "UPDATE resident_records
            SET residency_status = ?, date_of_death = ?, place_of_death = ?, cause_of_death = ?,
                moved_out_date = ?, moved_out_to = ?, status_remarks = ?,
                status_updated_by = ?, status_updated_at = ?
          WHERE id = ?"
    );
    $death_causes = ['Cardiac arrest', 'Pneumonia', 'Stroke (CVA)', 'Complications of diabetes', 'Natural causes (old age)', 'Road traffic accident'];
    $death_places = ['Batangas Medical Center', 'Lian Rural Health Unit', 'At residence', 'San Juan District Hospital'];
    $move_dests   = ['Barangay Malaruhatan, Lian, Batangas', 'Poblacion, Nasugbu, Batangas', 'Quezon City (work relocation)', 'Calamba, Laguna'];
    $weed_actor   = $rand_secretary();

    // Draw the deceased from the senior slice of the bulk load (the
    // first 13 ids are portal accounts, then ~$senior_target seniors).
    $senior_pool = array_slice($resident_ids, 13, max(1, $senior_target));
    shuffle($senior_pool);
    $deceased_ids = array_slice($senior_pool, 0, min(4, count($senior_pool)));
    foreach ($deceased_ids as $rid) {
        $dod = days_ago(random_int(30, 720));
        $weed_stmt->execute([
            'Deceased', substr($dod, 0, 10), rand_item($death_places), rand_item($death_causes),
            null, null, null, $weed_actor['id'], $dod, (int) $rid,
        ]);
    }

    $moved_pool = array_values(array_diff($resident_ids, $deceased_ids));
    shuffle($moved_pool);
    $moved_ids = array_slice($moved_pool, 0, 2);
    foreach ($moved_ids as $rid) {
        $mod = days_ago(random_int(20, 400));
        $weed_stmt->execute([
            'Moved Out', null, null, null,
            substr($mod, 0, 10), rand_item($move_dests), 'Whole family relocated; barangay certificate of transfer issued.',
            $weed_actor['id'], $mod, (int) $rid,
        ]);
    }
    echo "Weeded " . count($deceased_ids) . " deceased + " . count($moved_ids) . " moved-out residents.\n";

    // -------------------------------------------------------------
    // Blotter records — fictional, mundane, non-defamatory
    // -------------------------------------------------------------
    $blotter_templates = [
        ['title' => 'Noise Complaint', 'desc' => 'Complainant reports loud videoke singing from a neighboring residence past 10 PM. Both parties agreed to a quiet-hours reminder.', 'status' => 'Settled'],
        ['title' => 'Boundary Dispute', 'desc' => 'Disagreement over a shared fence line between two adjacent lots. Scheduled for barangay mediation.', 'status' => 'Scheduled'],
        ['title' => 'Lost Pet Report', 'desc' => 'A stray dog has been wandering the sitio for several days; owner sought for reunification.', 'status' => 'Active'],
        ['title' => 'Minor Traffic Incident', 'desc' => 'Two tricycles sideswiped at a barangay intersection, no injuries reported, both drivers filed a report for insurance purposes.', 'status' => 'Settled'],
        ['title' => 'Unattended Construction Debris', 'desc' => 'Complaint that construction materials left on a footpath are blocking pedestrian access.', 'status' => 'Active'],
        ['title' => 'Curfew Reminder', 'desc' => 'A minor was found past the barangay curfew hour and released to the custody of a guardian with a verbal reminder.', 'status' => 'Settled'],
        ['title' => 'Stray Livestock', 'desc' => 'Goats belonging to an unidentified owner repeatedly entering a vegetable garden. Owner to be located and reminded to pen the animals.', 'status' => 'Scheduled'],
        ['title' => 'Water Line Disagreement', 'desc' => 'Two households dispute the sharing arrangement for a shared water connection. Referred for mediation.', 'status' => 'Scheduled'],
        ['title' => 'Improper Waste Disposal', 'desc' => 'Household garbage placed out on a non-collection day, attracting animals. Reminder issued about the collection schedule.', 'status' => 'Settled'],
        ['title' => 'Blocked Drainage', 'desc' => 'Residents report a canal blocked by debris causing minor flooding after rain. Endorsed to the barangay for clearing.', 'status' => 'Active'],
        ['title' => 'Verbal Altercation', 'desc' => 'Two neighbors exchanged heated words over a parking space. Both apologized during the barangay conference and the matter was closed.', 'status' => 'Settled'],
        ['title' => 'Missing Delivery Package', 'desc' => 'A parcel left at the wrong address was recovered and returned to the correct household with the help of a barangay tanod.', 'status' => 'Settled'],
        ['title' => 'Unleashed Dog Complaint', 'desc' => 'Complaint about a dog roaming without a leash near the elementary school. Owner reminded of the leash ordinance.', 'status' => 'Scheduled'],
        ['title' => 'Vandalism on Public Wall', 'desc' => 'Graffiti found on the barangay hall perimeter wall. Youth volunteers to assist with repainting.', 'status' => 'Active'],
        ['title' => 'Overhanging Tree Branches', 'desc' => 'Branches from a private lot extending over a footpath and power line. Owner agreed to have them trimmed.', 'status' => 'Settled'],
        ['title' => 'Parking Obstruction', 'desc' => 'A vehicle repeatedly parked across a driveway. Owner located and reminded; agreed to use another spot.', 'status' => 'Settled'],
        ['title' => 'Illegal Cockfighting Tip', 'desc' => 'Anonymous report of unpermitted cockfighting activity. Endorsed to the proper authorities for verification.', 'status' => 'Scheduled'],
        ['title' => 'Recovered Lost Wallet', 'desc' => 'A wallet found near the market was turned over to the barangay and claimed by its owner with valid ID.', 'status' => 'Settled'],
    ];
    $ins_blotter = $pdo->prepare(
        'INSERT INTO blotters (blotter_to, blotter_owner, blotter_title, blotter_desc, status, date_filed, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($blotter_templates as $b) {
        $owner = random_person($first_names_m, $first_names_f, $last_names, 25, 60);
        $to = random_person($first_names_m, $first_names_f, $last_names, 25, 60);
        $filed_days = random_int(1, 120);
        $ins_blotter->execute([
            $to['firstname'] . ' ' . $to['lastname'],
            $owner['firstname'] . ' ' . $owner['lastname'],
            $b['title'], $b['desc'], $b['status'],
            date('Y-m-d', strtotime("-{$filed_days} days")),
            days_ago($filed_days),
        ]);
        $actor = $rand_secretary();
        queue_log($actor['id'], "Filed blotter: {$b['title']}", days_ago($filed_days));
        if ($b['status'] === 'Settled') {
            queue_log($actor['id'], "Updated blotter: {$b['title']} — status set to Settled", days_ago(max(1, $filed_days - random_int(1, 10))));
        }
    }
    echo "Seeded " . count($blotter_templates) . " blotter records.\n";

    // -------------------------------------------------------------
    // Document requests — every type, every status, mixed
    // resident-linked / walk-in, mixed payment type
    // -------------------------------------------------------------
    $payment_types = ['E-Wallet', 'Bank Transfer'];
    $doc_request_plan = [];
    // 3 of each type Submitted, 2 of each Evaluation, ~6 of each Completed
    foreach ([1, 2, 3, 4] as $dt) {
        for ($i = 0; $i < 3; $i++) $doc_request_plan[] = ['doc_type' => $dt, 'status' => DOCREQ_STATUS_SUBMITTED];
        for ($i = 0; $i < 2; $i++) $doc_request_plan[] = ['doc_type' => $dt, 'status' => DOCREQ_STATUS_EVALUATION];
        for ($i = 0; $i < 6; $i++) $doc_request_plan[] = ['doc_type' => $dt, 'status' => DOCREQ_STATUS_COMPLETED];
    }
    shuffle($doc_request_plan);

    $ins_docreq = $pdo->prepare(
        'INSERT INTO document_request
            (ref_code, resident_id, doc_type, payment_type, firstname, midname, lastname, dob, pob,
             email, contactno, docreq_status, docreq_purpose, transac_status, qr_code_value, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins_transaction = $pdo->prepare(
        'INSERT INTO transactions (docreq_id, payment_type, resident_name, amount, transac_date)
         VALUES (?, ?, ?, ?, ?)'
    );
    $completed_count = 0;
    foreach ($doc_request_plan as $plan) {
        // Roughly half resident-linked, half walk-in.
        $resident_id = null;
        if (random_int(0, 1) === 1) {
            $resident_id = rand_item($resident_ids);
            $stmt = $pdo->prepare('SELECT firstname, midname, lastname, dob, pob, email, contact_no FROM resident_records WHERE id = ?');
            $stmt->execute([$resident_id]);
            $person = $stmt->fetch();
        } else {
            $p = random_person($first_names_m, $first_names_f, $last_names, 18, 70);
            $person = [
                'firstname' => $p['firstname'], 'midname' => $p['midname'], 'lastname' => $p['lastname'],
                'dob' => $p['dob'], 'pob' => 'Batangas, Philippines',
                'email' => email_slug($p['firstname'], '.', $p['lastname']) . '@demo-resident.invalid',
                'contact_no' => fake_contact_no(),
            ];
        }

        $status = $plan['status'];
        $is_completed = $status === DOCREQ_STATUS_COMPLETED;
        $ref_code = generate_ref_code($pdo);
        $payment_type_id = payment_type_id($pdo, rand_item($payment_types));
        $qr_token = $is_completed ? qr_code_token() : null;
        $filed_days = random_int(1, 75);
        $filed_at = days_ago($filed_days);

        $ins_docreq->execute([
            $ref_code, $resident_id, $plan['doc_type'], $payment_type_id,
            $person['firstname'], $person['midname'], $person['lastname'], $person['dob'], $person['pob'],
            $person['email'], $person['contact_no'],
            docreq_status_id($pdo, $status),
            rand_item($doc_purposes),
            $is_completed ? DOCREQ_TRANSAC_PAID : DOCREQ_TRANSAC_PENDING,
            $qr_token, $filed_at,
        ]);
        $docreq_id = (int) $pdo->lastInsertId();
        $doc_name = DOC_TYPES[$plan['doc_type']];
        $who = trim($person['firstname'] . ' ' . $person['lastname']);

        if ($status !== DOCREQ_STATUS_SUBMITTED) {
            $actor = $rand_secretary();
            queue_log($actor['id'], "Moved document request {$ref_code} ({$doc_name}) to Evaluation", days_ago(max(1, $filed_days - random_int(1, 5))));
        }
        if ($is_completed) {
            $releaser = $rand_secretary();
            $released_days = max(1, $filed_days - random_int(1, 8));
            $ins_transaction->execute([
                $docreq_id, $payment_type_id, substr($who, 0, 50),
                docreq_fee($plan['doc_type']), days_ago($released_days),
            ]);
            queue_log($releaser['id'], "Released {$doc_name} ({$ref_code}) to {$who}", days_ago($released_days));
            $completed_count++;
        }
    }
    echo "Seeded " . count($doc_request_plan) . " document requests ({$completed_count} Completed, with matching transactions rows).\n";

    // -------------------------------------------------------------
    // Announcements — attributed to a seeded staff account
    // -------------------------------------------------------------
    $announcements = [
        ['title' => 'Free Medical and Dental Mission', 'desc' => 'The barangay health center will hold a free medical and dental mission next month. All residents are welcome; please bring a valid ID.'],
        ['title' => 'Community Clean-Up Drive', 'desc' => 'Join your neighbors for a barangay-wide clean-up drive this weekend. Meet at the barangay hall at 7:00 AM. Gloves and trash bags will be provided.'],
        ['title' => 'Barangay Fiesta Schedule', 'desc' => "This year's barangay fiesta activities have been finalized. Watch for the posted schedule at the barangay hall and on this page."],
        ['title' => 'Anti-Dengue Campaign', 'desc' => 'Search and destroy mosquito breeding sites every Saturday. Barangay health workers will visit households to check for stagnant water.'],
        ['title' => 'Senior Citizen Pension Payout', 'desc' => 'The quarterly social pension payout for registered senior citizens is scheduled at the barangay hall. Please bring your OSCA ID and booklet.'],
        ['title' => 'Free Skills Training: Basic Dressmaking', 'desc' => 'Slots are open for a free basic dressmaking and tailoring livelihood course. Register at the barangay office; limited slots available.'],
        ['title' => 'Water Interruption Advisory', 'desc' => 'The water district has advised a scheduled service interruption for pipeline maintenance. Please store enough water for the affected hours.'],
        ['title' => 'Barangay Assembly Day', 'desc' => 'All residents are invited to the quarterly Barangay Assembly to discuss the budget, projects, and peace and order updates.'],
    ];
    $ins_announcement = $pdo->prepare(
        'INSERT INTO announcements (announcement_title, announcement_desc, posted_by, date_added)
         VALUES (?, ?, ?, ?)'
    );
    foreach ($announcements as $a) {
        $poster = random_int(0, 1) ? $rand_secretary() : $users['chairman'];
        $posted_days = random_int(1, 60);
        $ins_announcement->execute([$a['title'], $a['desc'], $poster['id'], days_ago($posted_days)]);
        queue_log($poster['id'], "Posted announcement: {$a['title']}", days_ago($posted_days));
    }
    echo "Seeded " . count($announcements) . " announcements.\n";

    // -------------------------------------------------------------
    // Survey submissions — Pending / Verified / Rejected, online + BHW
    // -------------------------------------------------------------
    $survey_field_keys = array_keys(survey_field_labels());
    $ins_survey = $pdo->prepare(
        'INSERT INTO survey_submissions
            (resident_id, submitted_via, submitted_data, duplicate_flag,
             verification_status, verified_by, verified_date, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $make_survey_payload = function (array $p) use ($survey_field_keys, $fictional_sitios, $occupations, $civil_statuses): string {
        $vals = [
            'firstname'      => $p['firstname'],
            'midname'        => $p['midname'],
            'lastname'       => $p['lastname'],
            'dob'            => $p['dob'],
            'gender'         => $p['gender'],
            'civil_status'   => rand_item($civil_statuses),
            'religion'       => 'Roman Catholic',
            'nationality'    => 'Filipino',
            'pob'            => 'Batangas, Philippines',
            'contact_no'     => fake_contact_no(),
            'national_id_no' => fake_national_id(),
            'sitio'          => rand_item($fictional_sitios),
            'occupation'     => rand_item($occupations),
            'house_no'       => (string) random_int(1, 200),
            'voter_status'   => rand_item(['Registered', 'Not Registered']),
            'precinct_no'    => (string) random_int(1000, 9999),
        ];
        // Keep only the agreed field set, in order.
        $ordered = [];
        foreach ($survey_field_keys as $k) {
            $ordered[$k] = $vals[$k] ?? null;
        }
        return json_encode($ordered, JSON_UNESCAPED_UNICODE);
    };

    $survey_plan = [
        [VERIFICATION_PENDING, SURVEY_VIA_ONLINE, 5],
        [VERIFICATION_PENDING, SURVEY_VIA_BHW, 3],
        [VERIFICATION_VERIFIED, SURVEY_VIA_ONLINE, 4],
        [VERIFICATION_VERIFIED, SURVEY_VIA_BHW, 2],
        [VERIFICATION_REJECTED, SURVEY_VIA_ONLINE, 3],
    ];
    $survey_count = 0;
    foreach ($survey_plan as [$state, $via, $n]) {
        for ($i = 0; $i < $n; $i++) {
            $p = random_person($first_names_m, $first_names_f, $last_names, 18, 70);
            $added_days = random_int(1, 60);
            $verified_by = $verified_date = null;
            $resident_id = null;
            $dup = random_int(0, 4) === 0 ? 1 : 0;

            if ($state === VERIFICATION_VERIFIED) {
                $v = $rand_verifier();
                $verified_by = $v['id'];
                $verified_date = days_ago(max(1, $added_days - random_int(1, 10)));
                $resident_id = rand_item($resident_ids); // merged into an existing record
                queue_log($verified_by, "Verified survey submission — merged into resident #{$resident_id}", $verified_date);
            } elseif ($state === VERIFICATION_REJECTED) {
                $v = $rand_verifier();
                $verified_by = $v['id'];
                $verified_date = days_ago(max(1, $added_days - random_int(1, 10)));
                $dup = 1; // rejected demo rows read as "already on file"
                queue_log($verified_by, "Rejected survey submission from {$p['firstname']} {$p['lastname']} (possible duplicate)", $verified_date);
            }

            $ins_survey->execute([
                $resident_id, $via, $make_survey_payload($p), $dup,
                $state, $verified_by, $verified_date, days_ago($added_days),
            ]);
            $survey_count++;
        }
    }
    echo "Seeded {$survey_count} survey submissions.\n";

    // -------------------------------------------------------------
    // Blocked court dates (staff-closed days)
    // -------------------------------------------------------------
    $ins_blocked = $pdo->prepare(
        'INSERT INTO court_blocked_dates (blocked_date, reason, added_by, date_added) VALUES (?, ?, ?, ?)'
    );
    $blocked_plan = [
        [12, 'Barangay Fiesta preparations'],
        [13, 'Barangay Fiesta'],
        [27, 'Nutrition Month culminating activity'],
        [41, 'Quarterly Barangay Assembly'],
        [66, 'Court floor re-varnishing'],
        [95, 'Christmas community program'],
    ];
    foreach ($blocked_plan as [$ahead, $reason]) {
        $blocker = random_int(0, 1) ? $rand_secretary() : $users['admin'];
        $date = days_ahead($ahead);
        $ins_blocked->execute([$date, $reason, $blocker['id'], days_ago(random_int(1, 20))]);
        queue_log($blocker['id'], "Blocked court date {$date} ({$reason})", days_ago(random_int(1, 20)));
    }
    echo "Seeded " . count($blocked_plan) . " blocked court dates.\n";

    // -------------------------------------------------------------
    // Court reservations — Pending / Approved / Rejected, past + future.
    // slot_lock (generated column) is UNIQUE for non-Rejected rows, so
    // every Pending/Approved row gets a distinct date+time block.
    // -------------------------------------------------------------
    $court_purposes = ['Basketball tournament', 'Barangay assembly', 'Birthday celebration', 'Wedding reception', 'Zumba fitness session', 'Youth organization meeting', 'Livelihood seminar', 'Volleyball practice', 'Christmas party', 'Community meeting', 'Senior citizens gathering', 'Dance practice'];
    $court_reject_reasons = [
        'The requested slot conflicts with a scheduled barangay event.',
        'That slot is already reserved and approved for another resident.',
        'Incomplete requirements — please submit a letter of intent to the barangay office.',
        'The court is closed for maintenance on the requested date.',
    ];
    $ins_court = $pdo->prepare(
        'INSERT INTO court_reservations
            (resident_id, purpose, reservation_date, time_start, time_end, status, rejection_reason, date_created)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $used_slots = [];
    $court_target = 24;
    $court_made = 0;
    $guard = 0;
    while ($court_made < $court_target && $guard++ < 400) {
        // Weighted: a chunk in the past (history), the rest upcoming.
        $offset = random_int(0, 3) === 0 ? -random_int(1, 60) : random_int(1, 90);
        $date = date('Y-m-d', strtotime(($offset >= 0 ? "+{$offset}" : $offset) . ' days'));
        $start_h = random_int(6, 19);
        $dur = rand_item([1, 2, 2, 3]);
        $end_h = min(22, $start_h + $dur);
        if ($end_h <= $start_h) {
            continue;
        }
        $start_dt = sprintf('%s %02d:00:00', $date, $start_h);
        $end_dt = sprintf('%s %02d:00:00', $date, $end_h);
        $slot_key = "{$date}|{$start_dt}|{$end_dt}";

        // Decide status. Past dates are Approved or Rejected (resolved);
        // future dates are a mix of all three.
        if ($offset < 0) {
            $status = random_int(0, 3) === 0 ? COURT_STATUS_REJECTED : COURT_STATUS_APPROVED;
        } else {
            $status = rand_item([COURT_STATUS_PENDING, COURT_STATUS_PENDING, COURT_STATUS_APPROVED, COURT_STATUS_REJECTED]);
        }

        // slot_lock is NULL for Rejected, so those may share a slot;
        // Pending/Approved must be unique.
        if ($status !== COURT_STATUS_REJECTED) {
            if (isset($used_slots[$slot_key])) {
                continue;
            }
            $used_slots[$slot_key] = true;
        }

        $created_days = $offset < 0 ? (abs($offset) + random_int(3, 20)) : random_int(1, 40);
        $reason = null;
        if ($status === COURT_STATUS_REJECTED) {
            $reason = rand_item($court_reject_reasons);
        }
        $ins_court->execute([
            rand_item($resident_ids), rand_item($court_purposes),
            $date, $start_dt, $end_dt, $status, $reason, days_ago($created_days),
        ]);
        $cid = (int) $pdo->lastInsertId();

        if ($status === COURT_STATUS_APPROVED) {
            $actor = $rand_secretary();
            queue_log($actor['id'], "Approved court reservation #{$cid} for {$date} {$start_h}:00", days_ago(max(1, $created_days - random_int(1, 5))));
        } elseif ($status === COURT_STATUS_REJECTED) {
            $actor = $rand_secretary();
            queue_log($actor['id'], "Rejected court reservation #{$cid} for {$date}", days_ago(max(1, $created_days - random_int(1, 5))));
        }
        $court_made++;
    }
    echo "Seeded {$court_made} court reservations.\n";

    // -------------------------------------------------------------
    // sms_log — one row per message the system WOULD have sent
    // (announcement blasts + court reservation decisions)
    // -------------------------------------------------------------
    $ins_sms = $pdo->prepare('INSERT INTO sms_log (contact_no, message, date_sent) VALUES (?, ?, ?)');
    $sms_count = 0;
    foreach (array_slice($announcements, 0, 4) as $a) {
        foreach (range(1, random_int(1, 3)) as $x) {
            $ins_sms->execute([
                fake_contact_no(),
                "Barangay Balibago: {$a['title']}. Visit the barangay hall or the Residents Portal for details.",
                days_ago(random_int(1, 55)),
            ]);
            $sms_count++;
        }
    }
    foreach (range(1, 5) as $x) {
        $ins_sms->execute([
            fake_contact_no(),
            'Barangay Balibago: Your court reservation request has been ' . rand_item(['APPROVED', 'declined']) . '. Log in to the Residents Portal for details.',
            days_ago(random_int(1, 40)),
        ]);
        $sms_count++;
    }
    echo "Seeded {$sms_count} sms_log rows.\n";

    // -------------------------------------------------------------
    // backup_logs — mostly Backup, one Restore
    // -------------------------------------------------------------
    $ins_backup = $pdo->prepare(
        'INSERT INTO backup_logs (file_name, action, method, created_by, date_created) VALUES (?, ?, ?, ?, ?)'
    );
    $backup_plan = [
        ['Backup', 'mysqldump', 45],
        ['Backup', 'mysqldump', 30],
        ['Backup', 'PHP-native', 16],
        ['Restore', 'PHP-native', 15],
        ['Backup', 'mysqldump', 3],
    ];
    foreach ($backup_plan as [$action, $method, $ago]) {
        $ts = strtotime("-{$ago} days");
        $fname = 'census_db_' . date('Ymd_His', $ts) . '.sql';
        $ins_backup->execute([$fname, $action, $method, $admin_id, date('Y-m-d H:i:s', $ts)]);
        $verb = $action === 'Restore' ? "Restored database from {$fname}" : "Created database backup {$fname}";
        queue_log($admin_id, $verb, date('Y-m-d H:i:s', $ts));
    }
    echo "Seeded " . count($backup_plan) . " backup_logs rows.\n";

    // -------------------------------------------------------------
    // user_logs — flush the Activity Trail collected above
    // -------------------------------------------------------------
    $ins_log = $pdo->prepare('INSERT INTO user_logs (user_id, description, log_date) VALUES (?, ?, ?)');
    usort($log_rows, fn($a, $b) => strcmp($a[2], $b[2])); // chronological
    foreach ($log_rows as [$uid, $desc, $when]) {
        $ins_log->execute([$uid, $desc, $when]);
    }
    echo "Seeded " . count($log_rows) . " user_logs (activity trail) rows.\n";

    $pdo->commit();

    // -------------------------------------------------------------
    // Credentials summary
    // -------------------------------------------------------------
    echo "\n=====================================================================\n";
    echo " STAFF LOGINS  (admin side — modules/admin/login.php)\n";
    echo "=====================================================================\n";
    printf(" %-14s %-16s %-26s %s\n", 'USERNAME', 'PASSWORD', 'ROLE', 'NOTE');
    foreach ($users as $uname => $u) {
        printf(" %-14s %-16s %-26s %s\n", $uname, $u['password'], $u['role'], $u['archived'] ? '(archived — cannot log in)' : '');
    }
    echo "\n";
    echo "=====================================================================\n";
    echo " RESIDENT PORTAL LOGINS  (modules/resident/login.php)\n";
    echo "=====================================================================\n";
    printf(" %-16s %-16s %s\n", 'USERNAME', 'PASSWORD', 'STATE');
    foreach ($portal_accounts as $pa) {
        $note = match ($pa['state']) {
            VERIFICATION_VERIFIED => 'Verified — can log in',
            VERIFICATION_PENDING  => 'Pending — blocked, shows the pending message',
            VERIFICATION_REJECTED => 'Rejected — blocked, shows the rejection reason',
            default               => $pa['state'],
        };
        printf(" %-16s %-16s %s\n", $pa['username'], $pa['password'], $note);
    }

    echo "\n=====================================================================\n";
    echo " Done. All inserts committed in one transaction.\n\n";
    echo " ** These are demo passwords. If this database is going on a public\n";
    echo "    or shared deployment, change or remove every account above\n";
    echo "    before it goes live (CLAUDE.md — Security & compliance). **\n\n";
    echo " Reminder: this data is fake and clearly marked as such (fictional\n";
    echo " sitios, .invalid emails, DEMO-prefixed ID numbers) — do not present\n";
    echo " it as real, and do not run this again against a database that has\n";
    echo " since accumulated real records.\n";
    echo "=====================================================================\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Seeding FAILED, all changes rolled back: " . $e->getMessage() . "\n");
    fwrite(STDERR, $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}
