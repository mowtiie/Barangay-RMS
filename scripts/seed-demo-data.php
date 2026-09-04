<?php
/**
 * =====================================================================
 * ⚠️  DO NOT run this against a database that already contains real
 *     resident data — this is for the public evaluation/demo deployment
 *     ONLY, per the approved revisions (RA 10173 / Data Privacy Act
 *     compliance — see docs/MODULE_SPEC.md "Deployment notes" and
 *     CLAUDE.md's "Security & compliance" section).
 * =====================================================================
 *
 * DEMO DATA SEEDER — scripts/seed-demo-data.php (Phase 12A)
 * =====================================================================
 * Fills a fresh database (import docs/DATABASE_SCHEMA.sql first, point
 * .env at it) with realistic-but-OBVIOUSLY-fake sample data, so the
 * public evaluation deployment isn't a blank shell: ~40 residents, ~8
 * officials, ~8 households in fictional sitios, ~6 blotter entries
 * (mundane, non-defamatory), ~12 document requests across all 4 doc
 * types and every status, and 3 announcements.
 *
 * Every name/sitio/national-ID/email here is generated, not real. The
 * "sitio" values are Filipino words for "example/sample" (Halimbawa,
 * Ehemplo, Sampol) specifically so nobody skimming a report or the
 * admin UI could mistake this for an actual sitio in Barangay Balibago.
 * Emails use the .invalid TLD (RFC 2606 — reserved, guaranteed
 * non-deliverable) for the same reason.
 *
 * NOT wired into the app anywhere — no page, cron, or install step
 * calls this. Run it yourself, once, from the command line:
 *
 *     php scripts/seed-demo-data.php --yes
 *
 * Omit --yes and it just reports what it WOULD do (target DB name +
 * how many resident_records already exist) and makes no changes — so
 * you can eyeball that .env is pointed at the right (throwaway)
 * database before committing to it. This is a one-shot script, not
 * idempotent — running it twice adds a second batch of fake rows.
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

require_once __DIR__ . '/../config/db.php';            // $pdo, $env
require_once __DIR__ . '/../includes/constants.php';   // DOC_TYPES
require_once __DIR__ . '/../includes/document-requests.php'; // ref codes, status/payment lookups, fees
require_once __DIR__ . '/../includes/qr.php';           // qr_code_token()

$confirmed = in_array('--yes', $argv, true);

$existing_residents = (int) $pdo->query('SELECT COUNT(*) FROM resident_records')->fetchColumn();

echo "=====================================================================\n";
echo " Barangay RMS — demo data seeder\n";
echo "=====================================================================\n";
echo " Target database : " . ($env['DB_NAME'] ?? '?') . " @ " . ($env['DB_HOST'] ?? '?') . "\n";
echo " resident_records already has {$existing_residents} row(s).\n";
if ($existing_residents > 0) {
    echo " ** If those are REAL resident records, STOP — do not proceed. **\n";
}
echo "=====================================================================\n\n";

if (!$confirmed) {
    echo "Dry run only — no changes made. Re-run with --yes to actually seed:\n";
    echo "    php scripts/seed-demo-data.php --yes\n";
    exit(0);
}

// ---------------------------------------------------------------------
// Fake-data pools
// ---------------------------------------------------------------------
$first_names_m = ['Juan', 'Jose', 'Antonio', 'Pedro', 'Ramon', 'Ricardo', 'Eduardo', 'Manuel', 'Francisco', 'Roberto', 'Miguel', 'Carlos', 'Ernesto', 'Alfredo', 'Danilo', 'Rodel', 'Marlon', 'Jerome', 'Kevin', 'Christian'];
$first_names_f = ['Maria', 'Ana', 'Rosa', 'Carmen', 'Elena', 'Teresa', 'Cristina', 'Josefina', 'Luz', 'Corazon', 'Angelica', 'Grace', 'Jasmine', 'Kristine', 'Michelle', 'Rowena', 'Divina', 'Precious', 'Angel', 'Nicole'];
$last_names = ['Santos', 'Reyes', 'Cruz', 'Bautista', 'Gonzales', 'Ramos', 'Aquino', 'Torres', 'Flores', 'Mendoza', 'Villanueva', 'Castillo', 'Garcia', 'Rivera', 'Domingo', 'Marquez', 'Salazar', 'Navarro', 'Pascual', 'Ortiz'];
$fictional_sitios = ['Sitio Halimbawa', 'Sitio Ehemplo', 'Purok Sampol'];
$occupations = ['Student', 'Farmer', 'Fisherman', 'Vendor', 'Tricycle Driver', 'OFW', 'Housewife', 'Government Employee', 'Private Employee', 'Unemployed', 'Retired', 'Self-employed'];
$religions = ['Roman Catholic', 'Iglesia ni Cristo', 'Baptist', 'Islam', 'Seventh-day Adventist', ''];
$civil_statuses = ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'];
$doc_purposes = ['Employment requirement', 'School requirement', 'Loan application', 'Local employment', 'Scholarship application', 'Business permit requirement', 'Bank requirement'];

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

try {
    $pdo->beginTransaction();

    // -------------------------------------------------------------
    // Households
    // -------------------------------------------------------------
    $household_ids = [];
    $household_count = 8;
    $ins_household = $pdo->prepare(
        'INSERT INTO households (household_number, address, sitio, date_added)
         VALUES (?, ?, ?, NOW())'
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
        ]);
        $household_ids[] = (int) $pdo->lastInsertId();
    }
    echo "Seeded {$household_count} households.\n";

    // -------------------------------------------------------------
    // Officials & Staff
    // -------------------------------------------------------------
    $positions = [
        'Punong Barangay (Chairman)',
        'Barangay Secretary',
        'Barangay Treasurer',
        'Kagawad',
        'Kagawad',
        'Kagawad',
        'SK Chairperson',
        'Barangay Health Worker',
    ];
    $ins_official = $pdo->prepare(
        'INSERT INTO officials_staffs
            (firstname, midname, lastname, dob, gender, civil_status, religion, nationality, pob,
             email, contact_no, national_id_no, sitio, vaccination_status, occupation, position,
             status, start_term, end_term, house_no, voter_status, precinct_no, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    foreach ($positions as $i => $position) {
        $p = random_person($first_names_m, $first_names_f, $last_names, 25, 65);
        $sitio = rand_item($fictional_sitios);
        $ins_official->execute([
            $p['firstname'], $p['midname'], $p['lastname'], $p['dob'], $p['gender'],
            rand_item($civil_statuses), rand_item($religions), 'Filipino', 'Batangas, Philippines',
            strtolower($p['firstname'] . '.' . $p['lastname']) . '@demo-resident.invalid',
            fake_contact_no(), fake_national_id(), $sitio, random_int(0, 3), 'Government Employee',
            $position, 1, 2023, 2026, (string) random_int(1, 200), 'Voter', (string) random_int(1000, 9999),
        ]);
    }
    echo "Seeded " . count($positions) . " officials.\n";

    // -------------------------------------------------------------
    // Residents
    // -------------------------------------------------------------
    $resident_count = 40;
    $resident_ids = [];
    $ins_resident = $pdo->prepare(
        'INSERT INTO resident_records
            (household_id, firstname, midname, lastname, dob, gender, civil_status, religion,
             nationality, pob, email, contact_no, national_id_no, sitio, vaccination_status,
             occupation, house_no, voter_status, precinct_no, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $senior_target = (int) round($resident_count * 0.12);  // ~12% seniors (60+), for the Senior Citizen report
    $minor_target  = (int) round($resident_count * 0.15);  // ~15% minors, for demo variety
    for ($i = 1; $i <= $resident_count; $i++) {
        if ($i <= $senior_target) {
            $p = random_person($first_names_m, $first_names_f, $last_names, 60, 85);
        } elseif ($i <= $senior_target + $minor_target) {
            $p = random_person($first_names_m, $first_names_f, $last_names, 1, 17);
        } else {
            $p = random_person($first_names_m, $first_names_f, $last_names, 18, 59);
        }
        $is_minor = $p['dob'] > date('Y-m-d', strtotime('-18 years'));
        $sitio = rand_item($fictional_sitios);
        $ins_resident->execute([
            rand_item($household_ids),
            $p['firstname'], $p['midname'], $p['lastname'], $p['dob'], $p['gender'],
            $is_minor ? 'Single' : rand_item($civil_statuses),
            rand_item($religions), 'Filipino', 'Batangas, Philippines',
            strtolower($p['firstname'] . '.' . $p['lastname'] . $i) . '@demo-resident.invalid',
            fake_contact_no(), fake_national_id(), $sitio, random_int(0, 3),
            $is_minor ? 'Student' : rand_item($occupations),
            (string) random_int(1, 200),
            $is_minor ? 'Non-Voter' : rand_item(['Voter', 'Voter', 'Non-Voter']), // weighted toward Voter
            $is_minor ? null : (string) random_int(1000, 9999),
        ]);
        $resident_ids[] = (int) $pdo->lastInsertId();
    }
    echo "Seeded {$resident_count} residents ({$senior_target} seniors 60+, {$minor_target} minors).\n";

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
    ];
    $ins_blotter = $pdo->prepare(
        'INSERT INTO blotters (blotter_to, blotter_owner, blotter_title, blotter_desc, status, date_filed, date_added)
         VALUES (?, ?, ?, ?, ?, ?, NOW())'
    );
    foreach ($blotter_templates as $b) {
        $owner = random_person($first_names_m, $first_names_f, $last_names, 25, 60);
        $to = random_person($first_names_m, $first_names_f, $last_names, 25, 60);
        $ins_blotter->execute([
            $to['firstname'] . ' ' . $to['lastname'],
            $owner['firstname'] . ' ' . $owner['lastname'],
            $b['title'],
            $b['desc'],
            $b['status'],
            date('Y-m-d', strtotime('-' . random_int(1, 90) . ' days')),
        ]);
    }
    echo "Seeded " . count($blotter_templates) . " blotter records.\n";

    // -------------------------------------------------------------
    // Document requests — every type, every status, mixed
    // resident-linked / walk-in, mixed payment type
    // -------------------------------------------------------------
    $payment_types = ['E-Wallet', 'Bank Transfer'];
    $doc_request_plan = [
        ['doc_type' => 1, 'status' => DOCREQ_STATUS_SUBMITTED],
        ['doc_type' => 2, 'status' => DOCREQ_STATUS_SUBMITTED],
        ['doc_type' => 3, 'status' => DOCREQ_STATUS_SUBMITTED],
        ['doc_type' => 4, 'status' => DOCREQ_STATUS_EVALUATION],
        ['doc_type' => 1, 'status' => DOCREQ_STATUS_EVALUATION],
        ['doc_type' => 2, 'status' => DOCREQ_STATUS_EVALUATION],
        ['doc_type' => 1, 'status' => DOCREQ_STATUS_COMPLETED],
        ['doc_type' => 2, 'status' => DOCREQ_STATUS_COMPLETED],
        ['doc_type' => 3, 'status' => DOCREQ_STATUS_COMPLETED],
        ['doc_type' => 3, 'status' => DOCREQ_STATUS_COMPLETED],
        ['doc_type' => 4, 'status' => DOCREQ_STATUS_COMPLETED],
        ['doc_type' => 4, 'status' => DOCREQ_STATUS_COMPLETED],
    ];
    $ins_docreq = $pdo->prepare(
        'INSERT INTO document_request
            (ref_code, resident_id, doc_type, payment_type, firstname, midname, lastname, dob, pob,
             email, contactno, docreq_status, docreq_purpose, transac_status, qr_code_value, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $ins_transaction = $pdo->prepare(
        'INSERT INTO transactions (docreq_id, payment_type, resident_name, amount, transac_date)
         VALUES (?, ?, ?, ?, NOW())'
    );
    $completed_count = 0;
    foreach ($doc_request_plan as $plan) {
        // Roughly half resident-linked, half walk-in (matches how the
        // staff queue actually sees requests -- resident-submitted and
        // walk-in intake side by side).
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
                'email' => strtolower($p['firstname'] . '.' . $p['lastname']) . '@demo-resident.invalid',
                'contact_no' => fake_contact_no(),
            ];
        }

        $status = $plan['status'];
        $is_completed = $status === DOCREQ_STATUS_COMPLETED;
        $ref_code = generate_ref_code($pdo);
        $payment_type_id = payment_type_id($pdo, rand_item($payment_types));
        $qr_token = $is_completed ? qr_code_token() : null;

        $ins_docreq->execute([
            $ref_code,
            $resident_id,
            $plan['doc_type'],
            $payment_type_id,
            $person['firstname'], $person['midname'], $person['lastname'], $person['dob'], $person['pob'],
            $person['email'], $person['contact_no'],
            docreq_status_id($pdo, $status),
            rand_item($doc_purposes),
            $is_completed ? DOCREQ_TRANSAC_PAID : DOCREQ_TRANSAC_PENDING,
            $qr_token,
        ]);
        $docreq_id = (int) $pdo->lastInsertId();

        if ($is_completed) {
            $ins_transaction->execute([
                $docreq_id,
                $payment_type_id,
                trim($person['firstname'] . ' ' . $person['lastname']),
                docreq_fee($plan['doc_type']),
            ]);
            $completed_count++;
        }
    }
    echo "Seeded " . count($doc_request_plan) . " document requests ({$completed_count} Completed, with matching transactions rows).\n";

    // -------------------------------------------------------------
    // Announcements
    // -------------------------------------------------------------
    $announcements = [
        ['title' => 'Free Medical and Dental Mission', 'desc' => 'The barangay health center will hold a free medical and dental mission next month. All residents are welcome; please bring a valid ID.'],
        ['title' => 'Community Clean-Up Drive', 'desc' => 'Join your neighbors for a barangay-wide clean-up drive this weekend. Meet at the barangay hall at 7:00 AM. Gloves and trash bags will be provided.'],
        ['title' => 'Barangay Fiesta Schedule', 'desc' => 'This year\'s barangay fiesta activities have been finalized. Watch for the posted schedule at the barangay hall and on this page.'],
    ];
    $ins_announcement = $pdo->prepare(
        'INSERT INTO announcements (announcement_title, announcement_desc, posted_by, date_added)
         VALUES (?, ?, NULL, NOW())'
    );
    foreach ($announcements as $a) {
        $ins_announcement->execute([$a['title'], $a['desc']]);
    }
    echo "Seeded " . count($announcements) . " announcements.\n";

    $pdo->commit();

    echo "\n=====================================================================\n";
    echo " Done. All inserts committed in one transaction.\n";
    echo " Reminder: this data is fake and clearly marked as such (fictional\n";
    echo " sitios, .invalid emails, DEMO-prefixed ID numbers) -- do not present\n";
    echo " it as real, and do not run this again against a database that has\n";
    echo " since accumulated real resident records.\n";
    echo "=====================================================================\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Seeding FAILED, all changes rolled back: " . $e->getMessage() . "\n");
    exit(1);
}
