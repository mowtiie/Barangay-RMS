<?php
/**
 * Used by seed-demo-data.php in MOCK mode only: fills the system with sample records (25 of each by
 * default) so every list, report, queue and calendar has data while you test. Households and residents
 * (including pending and rejected registrations, deceased, moved-out and archived ones), officials,
 * blotters, announcements, document requests, court reservations, survey submissions and audit-trail
 * entries, plus the roster work in mock-roster-data.php.
 * The people look real (usernames, emails, numbers) but cannot receive a login code: emails are at
 * example.com (reserved, never delivers) and numbers use the unassigned 0900 prefix. The random generator is seeded, so the same count always gives the same
 * data. The pending and rejected registrations have a random unknown password: they cannot log in,
 * which is the point, since they are waiting for the Secretary.
 * Only defines functions; it must be called inside the caller's transaction.
 */

require_once __DIR__ . '/mock-roster-data.php';   // 2026-10-09: families, facilities, survey rounds, CBMR, household reports

function mk_rnd(int $a, int $b): int { return mt_rand($a, $b); }
function mk_pick(array $a) { return $a[mt_rand(0, count($a) - 1)]; }
function mk_chance(int $pct): bool { return mt_rand(1, 100) <= $pct; }
/** A datetime between $min and $max days ago (random time of day). */
function mk_ago(int $min, int $max): string { return date('Y-m-d H:i:s', time() - mt_rand($min * 86400, $max * 86400)); }

function mk_names(): array
{
    return [
        'male'   => ['Jose', 'Juan', 'Mark', 'John Paul', 'Christian', 'Michael', 'Joshua', 'Angelo', 'Ramon', 'Carlo', 'Rodel', 'Arnel', 'Noel', 'Jericho', 'Dennis', 'Ernesto', 'Roberto', 'Eduardo', 'Rafael', 'Vincent', 'Emmanuel', 'Gerald', 'Allan', 'Benjamin', 'Cesar'],
        'female' => ['Maria', 'Ana', 'Rosalie', 'Jasmine', 'Angelica', 'Christine', 'Mary Grace', 'Joan', 'Lourdes', 'Maricel', 'Rhea', 'Cecilia', 'Teresita', 'Jennifer', 'Kristine', 'Liza', 'Nena', 'Pilar', 'Rowena', 'Shiela', 'Trisha', 'Vilma', 'Aileen', 'Bernadette', 'Corazon'],
        'last'   => ['Dimaano', 'Magnaye', 'Macatangay', 'Atienza', 'Alvarez', 'Hernandez', 'Maranan', 'Dimacuha', 'Landicho', 'Mendoza', 'Villanueva', 'Cabrera', 'Panganiban', 'Dela Cruz', 'Reyes', 'Santos', 'Garcia', 'Ramos', 'Bautista', 'Manalo', 'Aguilar', 'Castillo', 'Navarro', 'Pascual', 'Salazar', 'Torres', 'Valdez', 'Zamora', 'Abad', 'Bernardo', 'Carandang', 'Dizon', 'Evangelista', 'Fernandez', 'Gonzales', 'Ilagan', 'Lopez', 'Marasigan', 'Nepomuceno', 'Ocampo'],
    ];
}

/** A unique "first middle last" so the same person never appears twice. */
function mk_person(string $sex, array &$used): array
{
    $n = mk_names();
    for ($i = 0; $i < 200; $i++) {
        $first = mk_pick($n[$sex]);
        $last = mk_pick($n['last']);
        $mid = mk_pick($n['last']);
        $key = "$first|$last";
        if ($mid !== $last && !isset($used[$key])) {
            $used[$key] = true;
            return [$first, $mid, $last];
        }
    }
    return [mk_pick($n[$sex]), mk_pick($n['last']), mk_pick($n['last']) . ' ' . count($used)];
}

/** Lowercase letters and digits only, for a username or email name. */
function mk_slug(string $text): string { return preg_replace('/[^a-z0-9]/', '', strtolower($text)); }

/** A believable username (first.last + 2 digits) that is unique per $seq. */
function mk_username(string $first, string $last, int $seq): string { return mk_slug($first) . '.' . mk_slug($last) . sprintf('%02d', $seq); }

/** A believable email on example.com, which can never receive a message. */
function mk_email(string $first, string $last, int $seq): string { return mk_username($first, $last, $seq) . '@example.com'; }

/** A 11-digit mobile number shaped like a real one, on the unassigned 0900 prefix. */
function mk_phone(string $salt, int $seq): string { return sprintf('0900%07d', crc32($salt . $seq) % 10000000); }

function mk_dob_for_age(int $age): string
{
    return date('Y-m-d', strtotime("-{$age} years -" . mk_rnd(0, 360) . ' days'));
}

/**
 * @param int   $n        how many of each (households, residents, ...)
 * @param array $staff    role name => users.id for the four staff roles (ROLE_ADMIN may be missing)
 * @param int   $mock_res resident_records.id of the single mock portal account
 * @return array<string,int> what was inserted, by kind
 */
/** Copies a bundled illustrated avatar into uploads/official-pics and returns its stored path. */
function mock_employee_avatar(string $position, ?string $gender): string
{
    $roles = ['punong' => 'punong', 'kagawad' => 'kagawad', 'sk ' => 'sk', 'secretary' => 'secretary', 'treasurer' => 'treasurer', 'health' => 'bhw', 'tanod' => 'tanod', 'lupon' => 'lupon'];
    $name = 'placeholder';
    foreach ($roles as $needle => $role) {
        if (str_contains(strtolower($position) . ' ', $needle)) {
            $name = $role . '-' . (strtolower((string) $gender) === 'female' ? 'f' : 'm');
            break;
        }
    }
    $dir = dirname(__DIR__, 2) . '/uploads/official-pics/';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $file = bin2hex(random_bytes(16)) . '.png';
    copy(dirname(__DIR__, 2) . '/assets/img/avatars/' . $name . '.png', $dir . $file);
    return 'official-pics/' . $file;
}

function seed_mock_bulk(PDO $pdo, int $n, array $staff, int $mock_res): array
{
    mt_srand(20261009);
    $out = [];
    $sec = $staff[ROLE_SECRETARY];
    $chair = $staff[ROLE_CHAIRMAN];
    $bhw = $staff[ROLE_BHW];
    $staff_ids = array_values($staff);
    $now = time();
    $used_people = [];

    // ---- lookups
    $doc_types = [];
    foreach ($pdo->query('SELECT id, doctype_name, fee_amount, validity_months FROM document_type ORDER BY id') as $r) {
        $doc_types[(int) $r['id']] = ['name' => $r['doctype_name'], 'fee' => (float) $r['fee_amount'], 'months' => (int) $r['validity_months']];
    }
    $status_id = [];
    foreach ($pdo->query('SELECT id, status_name FROM document_request_status') as $r) { $status_id[$r['status_name']] = (int) $r['id']; }
    $pay_id = [];
    foreach ($pdo->query('SELECT id, type_name FROM payment_type') as $r) { $pay_id[$r['type_name']] = (int) $r['id']; }
    $purposes = [];
    foreach ($pdo->query('SELECT id, doc_type, label FROM document_purpose WHERE archive IS NULL ORDER BY id') as $r) {
        $purposes[(int) $r['doc_type']][] = ['id' => (int) $r['id'], 'label' => $r['label']];
    }
    $signatory = (int) $pdo->query('SELECT id FROM document_signatories ORDER BY id LIMIT 1')->fetchColumn();
    $unusable_hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_ARGON2ID); // nobody knows it

    // Seven, as the barangay has; Aplaya is the one named in its own survey sample, the rest are placeholders.
    $sitios = ['Sitio Aplaya', 'Sitio Centro', 'Sitio Looban', 'Sitio Riverside', 'Sitio Bagong Silang', 'Sitio Hulo', 'Sitio Mabini'];
    $add_sitio = $pdo->prepare('INSERT IGNORE INTO sitios (name) VALUES (?)');
    foreach ($sitios as $name) {
        $add_sitio->execute([$name]);
    }

    // ================================================================ households
    $ins = $pdo->prepare('INSERT INTO households (household_number, address, sitio, date_added, archive) VALUES (?, ?, ?, ?, ?)');
    $households = [];
    for ($i = 1; $i <= $n; $i++) {
        $sitio = $sitios[($i - 1) % count($sitios)];
        $number = sprintf('HH-%04d', $i + 1);
        $archived = ($i % 25 === 0) ? date('Y-m-d H:i:s', $now - 3 * 86400) : null;
        $ins->execute([$number, "House $i, $sitio, Balibago, Lian, Batangas", $sitio, mk_ago(60, 200), $archived]);
        $households[] = ['id' => (int) $pdo->lastInsertId(), 'sitio' => $sitio, 'no' => (string) $i, 'archived' => $archived !== null];
    }
    $out['households'] = $n;
    $open_households = array_values(array_filter($households, fn ($h) => !$h['archived']));

    // ================================================================ residents
    $employment_jobs = ['Factory worker', 'Teacher', 'Tricycle driver', 'Farmer', 'Sari-sari store owner', 'Carpenter', 'Nurse aide', 'Fisherman', 'Security guard', 'Electrician', 'Seamstress', 'Barangay staff', 'Construction worker', 'Market vendor', 'Call center agent'];
    // 2026-10-09: the finer levels (undergraduate / graduate), so the Educational Attainment report can tell a dropout from a graduate.
    $edu_by_age = fn (int $age) => $age < 6 ? null
        : ($age < 12 ? mk_pick(['Elementary undergraduate', 'Elementary undergraduate', 'Elementary graduate'])
        : ($age < 16 ? mk_pick(['High school undergraduate', 'High school undergraduate', 'Elementary graduate'])
        : ($age < 18 ? mk_pick(['Senior high school undergraduate', 'High school graduate'])
        : mk_pick(['No formal education', 'Elementary undergraduate', 'Elementary graduate', 'High school undergraduate', 'High school undergraduate', 'High school graduate', 'High school graduate',
                   'Senior high school undergraduate', 'Senior high school graduate', 'Vocational / technical', 'College undergraduate', 'College graduate', 'College graduate', 'Postgraduate']))));

    $ins_res = $pdo->prepare(
        'INSERT INTO resident_records
            (household_id, firstname, midname, lastname, dob, gender, civil_status, religion, nationality, pob_city, pob_province,
             email, username, password, contact_no, national_id_no, sitio, vaccination_status, occupation, employment_status,
             educational_attainment, is_pwd, is_solo_parent, is_ofw, is_osy, house_no, voter_status, precinct_no,
             verification_status, id_document_type, gps_lat, gps_lng, gps_accuracy_m, gps_in_boundary, verified_by, verified_date,
             rejection_reason, residency_status, date_of_death, place_of_death, cause_of_death, moved_out_date, moved_out_to,
             status_remarks, status_updated_by, status_updated_at, date_added, archive)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    // Which resident number plays which special role (fixed positions, so the UI always has examples when n >= 25).
    $kind = [];
    foreach (['pending' => [3, 9, 15, 21], 'rejected' => [5, 17], 'deceased' => [7, 19], 'moved' => [11, 23], 'archived' => [13, 25]] as $k => $positions) {
        foreach ($positions as $pos) {
            if ($pos <= $n) { $kind[$pos] = $k; }
        }
    }

    $residents = []; // id => [..] for later modules
    for ($i = 1; $i <= $n; $i++) {
        $sex = ($i % 2 === 0) ? 'female' : 'male';
        $g = $sex === 'female' ? 'Female' : 'Male';
        [$first, $mid, $last] = mk_person($sex, $used_people);

        $roll = mk_rnd(1, 100);
        if (($kind[$i] ?? '') === 'deceased') { $age = mk_rnd(66, 90); }
        elseif ($i % 8 === 0) { $age = mk_rnd(60, 88); }          // seniors always present
        elseif ($roll <= 14) { $age = mk_rnd(1, 17); }
        elseif ($roll <= 60) { $age = mk_rnd(18, 39); }
        elseif ($roll <= 84) { $age = mk_rnd(40, 59); }
        else { $age = mk_rnd(60, 88); }
        $dob = mk_dob_for_age($age);

        $civil = $age < 18 ? 'Single' : ($age < 25 ? mk_pick(['Single', 'Single', 'Married']) : ($age < 60 ? mk_pick(['Married', 'Married', 'Single', 'Separated', 'Widowed']) : mk_pick(['Married', 'Widowed', 'Widowed', 'Separated'])));

        $h = $open_households[($i * 7) % count($open_households)];
        $k = $kind[$i] ?? 'normal';

        // work / school
        if ($age < 6) { $emp = null; $job = null; }
        elseif ($age < 18) { $emp = 'Student'; $job = 'Student'; }
        elseif ($age < 60) {
            $emp = mk_pick(['Employed', 'Employed', 'Employed', 'Self-employed', 'Self-employed', 'Unemployed', 'Unemployed', 'Homemaker', 'Student']);
            $job = in_array($emp, ['Employed', 'Self-employed'], true) ? mk_pick($employment_jobs) : ($emp === 'Homemaker' ? 'Housewife' : ($emp === 'Student' ? 'Student' : 'None'));
        } else {
            $emp = mk_pick(['Retired', 'Retired', 'Retired', 'Self-employed', 'Homemaker', 'Employed']);
            $job = $emp === 'Retired' ? 'Retired' : ($emp === 'Homemaker' ? 'Housewife' : mk_pick($employment_jobs));
        }
        if ($i % 11 === 0) { $emp = null; }                            // a few never recorded, to show "Not recorded"
        $edu = $edu_by_age($age);
        $pwd = $i % 17 === 0 ? 1 : 0;
        $solo = ($age >= 22 && $age <= 55 && in_array($civil, ['Separated', 'Widowed'], true) && mk_chance(40)) ? 1 : 0;
        $ofw = ($age >= 21 && $age <= 55 && $emp === 'Employed' && mk_chance(15)) ? 1 : 0;
        $osy = ($age >= 12 && $age <= 24 && $emp !== 'Student' && mk_chance(60)) ? 1 : 0;
        $vacc = $age < 5 ? null : mk_pick([0, 1, 2, 2, 2, 3, 3]);
        if ($i % 13 === 0) { $vacc = null; }

        $voter = $age >= 18 ? (mk_chance(72) ? 'Registered' : 'Not Registered') : null;
        $precinct = $voter === 'Registered' ? sprintf('%04dA', mk_rnd(1, 12)) : null;

        $username = $password = $verification = $id_type = $gps_lat = $gps_lng = $gps_acc = $gps_in = $verified_by = $verified_date = $reject = null;
        $residency = 'Active'; $dod = $pod = $cod = $moved_date = $moved_to = $remarks = $status_by = $status_at = $archive = null;
        $added = mk_ago(5, 150);

        switch ($k) {
            case 'pending':
                $username = mk_username($first, $last, $i); $password = $unusable_hash; $verification = 'Pending';
                $id_type = mk_pick(['PhilSys ID', 'Driver\'s License', 'UMID', 'Voter\'s ID']);
                $gps_lat = 14.0319 + mk_rnd(-40, 40) / 10000; $gps_lng = 120.6502 + mk_rnd(-40, 40) / 10000; $gps_acc = mk_rnd(15, 180);
                $gps_in = ($i % 5 === 0) ? 0 : 1; $added = mk_ago(0, 6); $civil = $age < 18 ? 'Single' : $civil;
                break;
            case 'rejected':
                $username = mk_username($first, $last, $i); $password = $unusable_hash; $verification = 'Rejected';
                $id_type = mk_pick(['PhilSys ID', 'UMID']); $gps_lat = 14.0319 + mk_rnd(-60, 60) / 10000; $gps_lng = 120.6502 + mk_rnd(-60, 60) / 10000;
                $gps_acc = mk_rnd(20, 400); $gps_in = 0; $verified_by = $sec; $verified_date = mk_ago(2, 25);
                $reject = mk_pick(['The ID photo is blurry; please upload a clearer picture.', 'The location is outside the barangay boundary.', 'The name on the ID does not match the registration.']);
                break;
            case 'deceased':
                $residency = 'Deceased'; $dod = date('Y-m-d', $now - mk_rnd(20, 400) * 86400); $pod = mk_pick(['At home, ' . $h['sitio'], 'Lian District Hospital', 'Batangas Medical Center']);
                $cod = mk_pick(['Heart failure', 'Pneumonia', 'Stroke', 'Natural causes', 'Diabetes complications']); $status_by = $sec; $status_at = mk_ago(1, 20);
                break;
            case 'moved':
                $residency = 'Moved Out'; $moved_date = date('Y-m-d', $now - mk_rnd(20, 300) * 86400); $moved_to = mk_pick(['Nasugbu, Batangas', 'Quezon City', 'Calatagan, Batangas', 'Cavite', 'Laguna']);
                $remarks = 'Transferred residence with the family.'; $status_by = $sec; $status_at = mk_ago(1, 20);
                break;
            case 'archived':
                $archive = mk_ago(1, 10);
                break;
        }
        if ($age < 18 && $k === 'normal') { $civil = 'Single'; }

        $ins_res->execute([
            $h['id'], $first, $mid, $last, $dob, $g, $civil, mk_pick(['Roman Catholic', 'Roman Catholic', 'Roman Catholic', 'Iglesia ni Cristo', 'Born Again Christian']), 'Filipino',
            mk_pick(['Lian', 'Lian', 'Nasugbu', 'Balayan', 'Tuy', 'Calatagan']), 'Batangas',
            mk_email($first, $last, $i), $username, $password, mk_phone('res', $i),
            ($age >= 18 && mk_chance(60)) ? sprintf('%04d-%04d-%04d-%04d', crc32("id1$i") % 10000, crc32("id2$i") % 10000, crc32("id3$i") % 10000, crc32("id4$i") % 10000) : null, $h['sitio'], $vacc, $job, $emp,
            $edu, $pwd, $solo, $ofw, $osy, $h['no'], $voter, $precinct,
            $verification, $id_type, $gps_lat, $gps_lng, $gps_acc, $gps_in, $verified_by, $verified_date,
            $reject, $residency, $dod, $pod, $cod, $moved_date, $moved_to,
            $remarks, $status_by, $status_at, $added, $archive,
        ]);
        $rid = (int) $pdo->lastInsertId();
        $residents[$rid] = ['id' => $rid, 'first' => $first, 'mid' => $mid, 'last' => $last, 'dob' => $dob, 'sex' => $g, 'civil' => $civil, 'sitio' => $h['sitio'],
                            'house' => $h['no'], 'age' => $age, 'kind' => $k, 'email' => mk_email($first, $last, $i), 'phone' => mk_phone('res', $i),
                            'hh' => $h['id'], 'emp' => $emp, 'edu' => $edu];
    }
    $out['residents'] = $n;

    // 2026-10-09: put them into real families (Head, Spouse, children ...) BEFORE the modules below use their
    // household, sitio and house number. See scripts/seed/mock-roster-data.php.
    $roster = mock_roster_regroup($pdo, $residents, $open_households);
    $out['families (with positions)'] = $roster['families'];

    // residents that can have documents / reservations / verified surveys
    $active = array_values(array_filter($residents, fn ($r) => in_array($r['kind'], ['normal'], true) && $r['age'] >= 14));
    $adult = array_values(array_filter($residents, fn ($r) => in_array($r['kind'], ['normal'], true) && $r['age'] >= 18));
    if (!$active) { $active = array_values($residents); }

    // The one mock portal account (mock.resident) also owns some documents, reservations and surveys, so the
    // resident side of the UI (My Documents, My Reservations, Survey status, the notification bell) has data too.
    $mock = null;
    $mrow = $pdo->prepare('SELECT * FROM resident_records WHERE id = ?');
    $mrow->execute([$mock_res]);
    if ($m = $mrow->fetch()) {
        $mock = ['id' => (int) $m['id'], 'first' => $m['firstname'], 'mid' => $m['midname'] ?? '', 'last' => $m['lastname'], 'dob' => $m['dob'], 'sex' => $m['gender'], 'civil' => $m['civil_status'],
                 'sitio' => $m['sitio'], 'house' => $m['house_no'], 'age' => 31, 'kind' => 'normal', 'email' => $m['email'], 'phone' => $m['contact_no'], 'hh' => (int) $m['household_id'], 'emp' => 'Employed', 'edu' => 'College graduate'];
        $pdo->prepare('UPDATE resident_records SET last_seen_announcements = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', $now - 20 * 86400), $mock_res]);
    }
    if (!$adult) { $adult = $active; }

    // ================================================================ officials & staff
    $plan = [];
    foreach ([['Punong Barangay', 1], ['Barangay Kagawad', 7], ['SK Chairperson', 1], ['SK Kagawad', 7], ['Barangay Secretary', 1], ['Barangay Treasurer', 1], ['Barangay Health Worker', 10], ['Barangay Tanod', 12], ['Lupon Tagapamayapa Member', 10]] as [$pos, $cnt]) {
        for ($j = 0; $j < $cnt; $j++) { $plan[] = $pos; }
    }
    $ins = $pdo->prepare(
        'INSERT INTO officials_staffs (firstname, midname, lastname, dob, gender, civil_status, religion, nationality, pob_city, pob_province,
            email, contact_no, sitio, vaccination_status, occupation, position, status, start_term, end_term, house_no, voter_status, precinct_no, date_added, archive, image)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $employee_count = min($n, count($plan));
    for ($i = 1; $i <= $employee_count; $i++) {
        if (in_array($i, [1, 17, 19], true)) {
            continue; // the real Punong Barangay, Secretary and first Health Worker, added with their accounts
        }
        $pos = $plan[$i - 1];
        $sex = in_array($pos, ['SK Chairperson', 'SK Kagawad'], true) ? mk_pick(['male', 'female']) : (($i % 3 === 0) ? 'female' : 'male');
        [$first, $mid, $last] = mk_person($sex, $used_people);
        $sk = in_array($pos, ['SK Chairperson', 'SK Kagawad'], true);
        $age = $sk ? mk_rnd(18, 24) : mk_rnd(28, 62);
        $past = ($i % 19 === 0);
        $archived = ($i % 24 === 0);
        $elected = $sk || in_array($pos, ['Punong Barangay', 'Barangay Kagawad'], true);
        $health_worker = $pos === 'Barangay Health Worker';
        $secretary_or_treasurer = in_array($pos, ['Barangay Secretary', 'Barangay Treasurer'], true);
        [$term_start, $term_end] = $past ? [2018, 2023] : ($elected ? [2023, 2028] : ($health_worker ? [null, null] : ($secretary_or_treasurer ? [2023, 2027] : [2023, 2026])));
        $ins->execute([
            $first, $mid, $last, mk_dob_for_age($age), $sex === 'female' ? 'Female' : 'Male', $sk ? 'Single' : mk_pick(['Married', 'Married', 'Single', 'Widowed']),
            'Roman Catholic', 'Filipino', 'Lian', 'Batangas', mk_email($first, $last, $i + 100), mk_phone('off', $i),
            mk_pick($sitios), mk_pick([2, 2, 3]), $sk ? 'Student' : mk_pick(['Farmer', 'Teacher', 'Businessperson', 'Tricycle driver', 'Retired']), $pos,
            ($past || $archived) ? 0 : 1, $term_start, $term_end, (string) mk_rnd(1, 120), 'Registered', sprintf('%04dA', mk_rnd(1, 12)), mk_ago(30, 300),
            $archived ? mk_ago(1, 10) : null,
            mock_employee_avatar($pos, $sex),
        ]);
    }
    $out['officials & staff'] = $employee_count;

    // ================================================================ blotters
    $titles = [
        ['Noise complaint', 'Loud music past 10 PM during a family gathering. Neighbors asked the household to lower the volume.'],
        ['Boundary dispute', 'Disagreement over the property line between two adjacent lots along the barangay road.'],
        ['Verbal altercation', 'Heated argument between neighbors over a parking space in front of the sari-sari store.'],
        ['Stray animals', 'Complaint about free-roaming dogs damaging a neighbor\'s vegetable garden.'],
        ['Unpaid debt', 'Complainant says the borrowed amount was not returned on the agreed date.'],
        ['Minor property damage', 'A fence was damaged when a tricycle backed into it; the owner asks for repair costs.'],
        ['Disturbance of peace', 'Late-night drinking session on the street caused a disturbance.'],
        ['Water supply dispute', 'Argument over a shared water line connection and who pays the bill.'],
        ['Livestock trespass', 'Pigs entered a neighboring yard and damaged plants.'],
        ['Threats', 'Complainant reports verbal threats after a disagreement over a rental payment.'],
    ];
    $ins = $pdo->prepare(
        'INSERT INTO blotters (blotter_to_firstname, blotter_to_midname, blotter_to_lastname, blotter_owner_firstname, blotter_owner_midname, blotter_owner_lastname,
            blotter_title, blotter_desc, status, date_filed, date_added, archive)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    for ($i = 1; $i <= $n; $i++) {
        [$tf, $tm, $tl] = mk_person(mk_pick(['male', 'female']), $used_people);
        [$of, $om, $ol] = mk_person(mk_pick(['male', 'female']), $used_people);
        [$title, $desc] = $titles[($i - 1) % count($titles)];
        $filed = mk_ago(1, 150);
        $status = mk_pick(['Active', 'Active', 'Settled', 'Settled', 'Scheduled']);
        $ins->execute([$tf, $tm, $tl, $of, $om, $ol, $title . ' #' . $i, $desc, $status, substr($filed, 0, 10), $filed, ($i % 25 === 0) ? mk_ago(1, 8) : null]);
    }
    $out['blotters'] = $n;

    // ================================================================ announcements
    $topics = [
        ['Free Medical and Dental Mission', 'The barangay health center holds a free medical and dental mission. All residents are welcome; please bring a valid ID.'],
        ['Community Clean-Up Drive', 'Join your neighbors for a barangay-wide clean-up drive. Meet at the barangay hall at 7:00 AM; gloves and trash bags are provided.'],
        ['Anti-Dengue Campaign', 'Search and destroy mosquito breeding sites every Saturday. Health workers will visit households to check for stagnant water.'],
        ['Barangay Assembly', 'All residents are invited to the Barangay Assembly to discuss the budget, projects, and peace and order updates.'],
        ['Vaccination Schedule', 'Free vaccination for children and senior citizens at the health center. Bring your vaccination card.'],
        ['Basketball League Registration', 'Teams may now register for the barangay basketball league. Forms are available at the barangay hall.'],
        ['Water Interruption Notice', 'Water service will be interrupted for pipe repairs. Please store enough water for the day.'],
        ['Senior Citizen Pension Update', 'Senior citizens are reminded to update their records at the barangay hall for the social pension.'],
        ['Livelihood Training', 'A free livelihood training on food processing is open to interested residents. Limited slots.'],
        ['Road Repair Advisory', 'Expect traffic along the main road while repairs are ongoing. Please use the alternate route.'],
        ['Voter Registration Reminder', 'Residents who are not yet registered voters may visit the COMELEC office in town during the registration period.'],
        ['Fire Safety Seminar', 'The fire marshal will lead a short seminar on household fire safety at the covered court.'],
        ['Scholarship Applications', 'Applications for the barangay scholarship program are open for qualified students.'],
        ['Barangay Fiesta Schedule', 'Fiesta activities start with a mass and a parade. See the schedule at the barangay hall.'],
        ['Curfew for Minors', 'Reminder that minors must be home by 10:00 PM. Parents are asked to cooperate.'],
        ['Garbage Collection Schedule', 'Segregate biodegradable and non-biodegradable waste. Collection days are posted at the barangay hall.'],
        ['Court Reservation Reminder', 'Reserve the barangay court through the portal. Payment confirms the reservation.'],
        ['New Office Hours', 'The barangay hall is open Monday to Friday, 8:00 AM to 5:00 PM.'],
        ['Blood Donation Drive', 'Join our blood donation drive in partnership with the Red Cross. Donors receive a free snack.'],
        ['Tree Planting Activity', 'Volunteers are invited to plant trees along the riverbank this weekend.'],
        ['Disaster Preparedness Drill', 'A community drill for earthquakes and floods will be held. Everyone is encouraged to join.'],
        ['Lost and Found', 'A wallet and a set of keys were turned in at the barangay hall. Owners may claim them with proof.'],
        ['Youth Sports Fest', 'The SK invites the youth to a sports fest with games and prizes.'],
        ['Document Request Online', 'Barangay documents can now be requested online and paid through PayMongo. Walk-in requests are still accepted.'],
        ['Census Update', 'Health workers are updating household records. Please have your household members\' details ready.'],
    ];
    $ins = $pdo->prepare('INSERT INTO announcements (announcement_title, announcement_desc, posted_by, date_added, archive) VALUES (?, ?, ?, ?, ?)');
    for ($i = 1; $i <= $n; $i++) {
        [$title, $desc] = $topics[($i - 1) % count($topics)];
        $round = intdiv($i - 1, count($topics)) + 1;
        $ins->execute([
            $round > 1 ? "$title (Part $round)" : $title, $desc, mk_pick([$chair, $chair, $sec]), mk_ago(0, 100), ($i % 20 === 0) ? mk_ago(1, 8) : null,
        ]);
    }
    $out['announcements'] = $n;

    // ================================================================ document requests (+ revenue, QR copies)
    $ins_doc = $pdo->prepare(
        'INSERT INTO document_request
            (ref_code, resident_id, channel, doc_type, payment_type, firstname, midname, lastname, dob, pob_city, pob_province, address, sex, civil_status,
             emergency_name, emergency_contact, email, contactno, docreq_status, docreq_purpose, purpose_id, transac_status, qr_code_value, issued_at,
             copies_allowed, issued_by, revoked_at, revoked_by, revoke_reason, validity_months_at_release, signatory_id, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins_tx = $pdo->prepare('INSERT INTO transactions (docreq_id, payment_type, firstname, midname, lastname, amount, transac_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $ins_copy = $pdo->prepare('INSERT INTO document_copies (docreq_id, copy_no, kind, qr_token, printed_by_user, printed_by_resident, printed_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $ref_chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $used_refs = [];
    $new_ref = function () use (&$used_refs, $ref_chars, $pdo) {
        for ($t = 0; $t < 50; $t++) {
            $c = '';
            for ($i = 0; $i < 6; $i++) { $c .= $ref_chars[mt_rand(0, 31)]; }
            if (preg_match('/[0-9]/', $c) && !isset($used_refs[$c])) { $used_refs[$c] = true; return $c; }
        }
        throw new RuntimeException('could not make a unique reference code');
    };
    $doc_ids = [];
    for ($i = 1; $i <= $n; $i++) {
        $r = ($mock && $i % 10 === 1) ? $mock : $active[($i * 5) % count($active)];
        $dt = ($i % 4) + 1;
        $type = $doc_types[$dt] ?? reset($doc_types);
        $dt = array_key_first(array_filter($doc_types, fn ($x) => $x === $type));
        $walkin = ($i % 7) < 3; // ~43% walk-in
        $when = mk_ago(0, 44);
        $purpose = isset($purposes[$dt]) ? mk_pick($purposes[$dt]) : null;
        $status_roll = mk_rnd(1, 100);
        if ($walkin) { $state = 'completed'; }
        else { $state = $status_roll <= 62 ? 'completed' : ($status_roll <= 86 ? 'awaiting' : 'revoked'); }
        $fee = $type['fee'];
        $paid_via = $walkin ? $pay_id['Cash'] : $pay_id['PayMongo'];
        $qr = ($state === 'awaiting') ? null : bin2hex(random_bytes(16));
        $ins_doc->execute([
            $new_ref(), $r['id'], $walkin ? 'walkin' : 'online', $dt, $state === 'awaiting' ? $pay_id['PayMongo'] : $paid_via,
            $r['first'], $r['mid'], $r['last'], $r['dob'], 'Lian', 'Batangas', "House {$r['house']}, {$r['sitio']}, Balibago, Lian, Batangas", $r['sex'], $r['civil'],
            $walkin ? 'Lourdes ' . $r['last'] : null, $walkin ? mk_phone('emg', $i) : null, $r['email'], $r['phone'],
            $status_id[$state === 'awaiting' ? 'Awaiting Payment' : ($state === 'revoked' ? 'Revoked' : 'Completed')],
            $purpose['label'] ?? 'Employment', $purpose['id'] ?? null,
            $state === 'awaiting' ? 'Pending' : ($walkin ? 'Paid' : 'Success'), $qr, $state === 'awaiting' ? null : $when,
            $walkin ? null : 0, $walkin ? $sec : null,
            $state === 'revoked' ? date('Y-m-d H:i:s', strtotime($when) + 86400) : null, $state === 'revoked' ? $sec : null,
            $state === 'revoked' ? mk_pick(['Issued to the wrong person.', 'Details were found to be incorrect.', 'Requested by the resident.']) : null,
            $state === 'awaiting' ? null : $type['months'], $state === 'awaiting' ? null : $signatory, $when,
        ]);
        $doc_id = (int) $pdo->lastInsertId();
        $doc_ids[] = $doc_id;
        if ($state !== 'awaiting') {
            $ins_tx->execute([$doc_id, $paid_via, $r['first'], $r['mid'], $r['last'], number_format($fee, 2, '.', ''), $when]);
            if ($walkin || mk_chance(70)) {
                $ins_copy->execute([$doc_id, 1, 'original', bin2hex(random_bytes(16)), $walkin ? $sec : null, $walkin ? null : $r['id'], $when]);
                if (mk_chance(20)) {
                    $ins_copy->execute([$doc_id, 2, 'reprint', bin2hex(random_bytes(16)), $walkin ? $sec : null, $walkin ? null : $r['id'], date('Y-m-d H:i:s', strtotime($when) + 3600)]);
                }
            }
        }
    }
    $out['document requests'] = $n;

    // ================================================================ court reservations
    $ins_c = $pdo->prepare(
        'INSERT INTO court_reservations
            (resident_id, purpose, reservation_date, time_start, time_end, status, confirmed_at, policy_accepted_at, cancel_reason, cancelled_by, cancelled_at,
             refund_status, refunded_at, refunded_by, refund_note, ref_code, payment_expires_at, date_created)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins_ct = $pdo->prepare('INSERT INTO court_reservation_transactions (reservation_id, payment_type, firstname, midname, lastname, amount, transac_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $slots = [['08:00:00', '10:00:00'], ['10:00:00', '12:00:00'], ['13:00:00', '15:00:00'], ['15:00:00', '17:00:00'], ['18:00:00', '20:00:00']];
    $court_purposes = ['Basketball practice', 'Birthday party', 'Zumba session', 'Barangay league game', 'Church youth activity', 'Volleyball tournament', 'Family reunion', 'School PE activity'];
    $fee = 300.00;
    $cancelled_count = 0;
    $span = max(20, intdiv($n * 4, 5));        // days covered, half in the past, half ahead
    for ($i = 0; $i < $n; $i++) {
        $r = ($mock && $i % 10 === 0) ? $mock : $active[($i * 3) % count($active)];
        $day = ($i % $span) - intdiv($span, 2);
        $slot = $slots[intdiv($i, $span) % count($slots)];
        $date = date('Y-m-d', strtotime("$day days"));
        $past = $day < 0;
        // fixed pattern, so every status (and both refund states) always shows up
        if ($i % 8 === 3) { $state = 'Cancelled'; }
        elseif ($i % 8 === 6) { $state = 'Expired'; }
        elseif (!$past && $i % 5 === 4) { $state = 'Pending Payment'; }
        else { $state = 'Confirmed'; }
        $created = date('Y-m-d H:i:s', strtotime($date) - mk_rnd(2, 10) * 86400);
        $confirmed = in_array($state, ['Confirmed', 'Cancelled'], true) ? date('Y-m-d H:i:s', strtotime($created) + 600) : null;
        $cancel_reason = $cancelled_by = $cancelled_at = $refund = $refunded_at = $refunded_by = $refund_note = null;
        if ($state === 'Cancelled') {
            $cancel_reason = mk_pick(['The court is under repair that day.', 'Barangay event moved to the same date.', 'Bad weather advisory.']);
            $cancelled_by = mk_pick([$sec, $chair]); $cancelled_at = date('Y-m-d H:i:s', strtotime($confirmed) + 86400);
            if (($cancelled_count++ % 2) === 0) { $refund = 'Refunded'; $refunded_at = date('Y-m-d H:i:s', strtotime($cancelled_at) + 86400); $refunded_by = $sec; $refund_note = 'Refunded in cash at the barangay hall.'; }
            else { $refund = 'Due'; }
        }
        $ins_c->execute([
            $r['id'], mk_pick($court_purposes), $date, "$date {$slot[0]}", "$date {$slot[1]}", $state, $confirmed, $created, $cancel_reason, $cancelled_by, $cancelled_at,
            $refund, $refunded_at, $refunded_by, $refund_note, $new_ref(), $state === 'Pending Payment' ? date('Y-m-d H:i:s', $now + 7200) : null, $created,
        ]);
        $cid = (int) $pdo->lastInsertId();
        if ($confirmed !== null) {
            $ins_ct->execute([$cid, $pay_id['PayMongo'], $r['first'], $r['mid'], $r['last'], number_format($fee, 2, '.', ''), $confirmed]);
        }
    }
    $out['court reservations'] = $n;

    $ins = $pdo->prepare('INSERT INTO court_blocked_dates (blocked_date, reason, added_by) VALUES (?, ?, ?)');
    foreach (['Barangay fiesta', 'Court resurfacing', 'Municipal sports event', 'Barangay assembly', 'Election-related use', 'Maintenance', 'Holiday program', 'Flood relief operations'] as $j => $reason) {
        $ins->execute([date('Y-m-d', strtotime('+' . (60 + $j * 7) . ' days')), $reason, mk_pick([$sec, $chair])]);
    }
    $out['court blocked dates'] = 8;

    // ================================================================ survey submissions
    $ins = $pdo->prepare(
        'INSERT INTO survey_submissions (resident_id, submitted_by_resident_id, submitted_via, submitted_data, verification_status, verified_by, verified_date, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $dup_ins = $pdo->prepare(
        'INSERT INTO survey_duplicates (submitted_by_resident_id, submitted_via, submitted_data, match_kind, match_resident_id, match_note, status, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $survey_data = function (array $p, array $extra = []): string {
        return json_encode(array_merge([
            'firstname' => $p['first'], 'midname' => $p['mid'], 'lastname' => $p['last'], 'dob' => $p['dob'], 'gender' => $p['sex'], 'civil_status' => $p['civil'],
            'religion' => 'Roman Catholic', 'nationality' => 'Filipino', 'pob_city' => 'Lian', 'pob_province' => 'Batangas', 'contact_no' => $p['phone'],
            'national_id_no' => null, 'sitio' => $p['sitio'], 'occupation' => $p['emp'] ?? 'None', 'house_no' => $p['house'], 'voter_status' => 'Registered', 'precinct_no' => null,
            'employment_status' => $p['emp'], 'educational_attainment' => $p['edu'], 'is_pwd' => 0, 'is_solo_parent' => 0, 'is_ofw' => 0, 'is_osy' => 0,
        ], $extra), JSON_UNESCAPED_UNICODE);
    };
    $pool = array_values($residents);
    for ($i = 1; $i <= $n; $i++) {
        $p = $pool[($i * 3) % count($pool)];
        $roll = ($i % 10);
        $via = ($i % 3 === 0) ? 'Online' : 'BHW-Assisted';
        if ($mock && in_array($i, [14, 23, 24], true)) { $p = $mock; $via = 'Online'; }   // the mock account's own surveys: two approved, the latest still waiting
        $when = mk_ago(0, 60);
        if ($roll <= 3) {            // pending
            $dup = ($i % 10 === 2) ? 1 : 0;   // matches an existing resident, so the review screen shows its duplicate warning
            if ($dup) { $data = $survey_data($p); $res_id = null; }
            else {                    // a new person, not in the records
                [$f, $m, $l] = mk_person(mk_pick(['male', 'female']), $used_people);
                $fake = ['first' => $f, 'mid' => $m, 'last' => $l, 'dob' => mk_dob_for_age(mk_rnd(2, 80)), 'sex' => mk_pick(['Male', 'Female']), 'civil' => 'Single', 'phone' => mk_phone('svy', $i),
                         'sitio' => mk_pick($sitios), 'house' => (string) mk_rnd(1, 99), 'emp' => mk_pick(['Employed', 'Unemployed', 'Student', null]), 'edu' => mk_pick(['High school graduate', 'College graduate', null])];
                $data = $survey_data($fake); $res_id = null;
            }
            if ($via === 'BHW-Assisted') { $d = json_decode($data, true); $d['_household_id'] = $households[($i * 3) % count($households)]['id']; $data = json_encode($d, JSON_UNESCAPED_UNICODE); }
            if ($dup) {              // held in the temporary table until the Secretary decides
                $dup_ins->execute([$via === 'Online' ? $p['id'] : null, $via, $data, 'Exact', $p['id'], 'Same name and birth date, or the same ID number, as a resident on file.', 'Waiting', $when]);
            } else {
                $ins->execute([$res_id, $via === 'Online' ? $p['id'] : null, $via, $data, 'Pending', null, null, $when]);
            }
        } elseif ($roll <= 8) {      // verified (merged into an existing record)
            $ins->execute([$p['id'], $via === 'Online' ? $p['id'] : null, $via, $survey_data($p), 'Verified', $sec, date('Y-m-d H:i:s', strtotime($when) + 7200), $when]);
        } else {                     // rejected
            $ins->execute([null, $via === 'Online' ? $p['id'] : null, $via,
                $survey_data($p, ['_review_note' => mk_pick(['Please fill in your date of birth correctly.', 'This looks like a duplicate of an existing record.', 'The household number does not exist.'])]),
                'Rejected', $sec, date('Y-m-d H:i:s', strtotime($when) + 7200), $when]);
        }
    }
    $out['survey submissions'] = $n;

    // ================================================================ roster extras (2026-10-09)
    // Household facilities, the mock account's family and household reports, survey rounds and CBMR reports.
    $out = array_merge($out, mock_roster_extras($pdo, $open_households, $staff, $mock_res, $used_people));

    // ================================================================ audit trail
    $ins = $pdo->prepare('INSERT INTO user_logs (user_id, resident_id, description, log_date) VALUES (?, ?, ?, ?)');
    $actions = [
        fn ($id) => "Added resident #$id", fn ($id) => "Edited resident #$id", fn ($id) => "Archived resident #$id", fn ($id) => "Added household #$id",
        fn ($id) => "Edited household #$id", fn ($id) => "Added blotter #$id", fn ($id) => "Edited blotter #$id", fn ($id) => "Posted announcement #$id",
        fn ($id) => "Issued walk-in document #$id", fn ($id) => "Revoked document #$id", fn ($id) => "Verified survey submission #$id", fn ($id) => "Cancelled court reservation #$id",
        fn ($id) => "Approved resident registration #$id", fn ($id) => "Logged in", fn ($id) => "Exported Population Report",
    ];
    $resident_actions = [fn ($id) => "Requested document #$id", fn ($id) => "Reserved the court #$id", fn ($id) => "Submitted a survey", fn ($id) => "Registered an account"];
    $actors = array_values(array_filter([$sec, $chair, $bhw]));
    for ($i = 1; $i <= $n + 10; $i++) {
        $when = mk_ago(0, 60);
        if ($i % 6 === 0) {
            $rid = $active[$i % count($active)]['id'];
            $ins->execute([null, $rid, mk_pick($resident_actions)(mk_rnd(1, $n)), $when]);
        } else {
            $ins->execute([mk_pick($actors), null, mk_pick($actions)(mk_rnd(1, $n)), $when]);
        }
    }
    $out['audit trail entries'] = $n + 10;

    return $out;
}
