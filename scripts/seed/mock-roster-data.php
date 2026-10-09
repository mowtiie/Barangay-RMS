<?php
/**
 * Used by mock-bulk-data.php (MOCK mode only) so the roster, the Household Composition report, survey
 * rounds and the CBMR have something real to show.
 * - mock_roster_regroup() puts the mock residents into real families (a Head, usually a Spouse,
 *   children, the odd Partner, Parent or second family). The mock people are random, so the interesting
 *   cases are placed on purpose: a few households without a mother or female guardian (some with a male
 *   companion), second families, and one household with no positions recorded, so every column of the
 *   composition report has numbers and "not yet classified" shows.
 * - mock_roster_extras() adds household facilities, a family for the mock portal account, a closed and
 *   an open survey round, three CBMR reports (a draft for the last finished quarter, one on time, one
 *   late) and household reports from the mock account.
 * Deterministic (the caller seeds mt_srand); counts and made-up names only, and the CBMR health items
 * are totals. Only defines functions; call it inside the caller's transaction, after the roster, CBMR
 * and survey-round tables exist.
 */

require_once __DIR__ . '/../../includes/survey-rounds.php';   // household_composition_*(), survey_round_*()
require_once __DIR__ . '/../../includes/cbmr.php';            // quarters, cbmr_derived(), cbmr_typed_keys()

/**
 * Regroup the active mock residents into families. Updates resident_records
 * and the $residents array (household, sitio, house number) so the modules
 * seeded afterwards use the new addresses.
 *
 * The mock people are random, so the interesting cases are placed on
 * purpose rather than left to chance: a few motherless households (male
 * head, no female spouse or partner) with daughters and sons, one or two of
 * them with a male companion; a couple of second families (family number 2);
 * a single-parent household; and one household with no positions recorded.
 *
 * @param array<int,array> $residents       id => seed row (by reference: hh, sitio, house are updated)
 * @param array<int,array> $open_households ['id','sitio','no','archived'] rows of households that are not archived
 * @return array<string,int>
 */
function mock_roster_regroup(PDO $pdo, array &$residents, array $open_households): array
{
    $pool = array_values(array_filter($residents, fn ($r) => in_array($r['kind'], ['normal', 'pending', 'rejected'], true)));
    if (count($pool) < 6 || count($open_households) < 3) {
        return ['families' => 0];
    }

    $adults = array_values(array_filter($pool, fn ($r) => $r['age'] >= 18));
    $kids = array_values(array_filter($pool, fn ($r) => $r['age'] < 18));
    if (count($adults) < 3) {
        return ['families' => 0];
    }

    // Heads: adults closest to 45, so children and spouses fit around them.
    usort($adults, fn ($a, $b) => abs($a['age'] - 45) <=> abs($b['age'] - 45) ?: $a['id'] <=> $b['id']);
    $k = max(3, min(count($open_households), count($adults), (int) round(count($pool) / 3.5)));
    $groups = [];   // g => ['hh' => household row, 'head' => resident, 'members' => [[resident, position, family_no]]]
    for ($g = 0; $g < $k; $g++) {
        $groups[$g] = ['hh' => $open_households[$g], 'head' => $adults[$g], 'members' => [[$adults[$g], 'Head', 1]]];
    }
    $rest = array_slice($adults, $k);   // adults who are not a head yet
    $take = function (callable $fits) use (&$rest) {
        foreach ($rest as $i => $r) {
            if ($fits($r)) {
                array_splice($rest, $i, 1);
                return $r;
            }
        }
        return null;
    };

    // Motherless households: every second male-headed group, up to four. The first and third also have a male companion.
    $male_heads = array_keys(array_filter($groups, fn ($grp) => $grp['head']['sex'] === 'Male'));
    $mless = [];
    foreach ($male_heads as $i => $g) {
        if ($i % 2 === 0 && count($mless) < 4) {
            $mless[] = $g;
        }
    }
    foreach ($mless as $i => $g) {
        if ($i % 2 === 0) {
            $c = $take(fn ($r) => $r['sex'] === 'Male' && $r['age'] >= 20 && $r['age'] <= 60);
            if ($c) { $groups[$g]['members'][] = [$c, 'Partner', 1]; }
        }
    }

    // Everyone else gets a spouse where one fits (every sixth household is a single-parent or one-person household).
    foreach ($groups as $g => &$grp) {
        if (in_array($g, $mless, true) || $g % 6 === 5) {
            continue;
        }
        $h = $grp['head'];
        $s = $take(fn ($r) => $r['sex'] !== $h['sex'] && abs($r['age'] - $h['age']) <= 14);
        if ($s) { $grp['members'][] = [$s, 'Spouse', 1]; }
    }
    unset($grp);

    // Children. First the planned cases (a daughter and a son in the first motherless household, a daughter in the
    // second, a son in the third), then everyone else wherever the head is 16 to 50 years older.
    $fits = fn (array $kid, int $g): bool => ($gap = $groups[$g]['head']['age'] - $kid['age']) >= 16 && $gap <= 50 && count($groups[$g]['members']) < 7;
    $add = function (array $kid, int $g) use (&$groups): void {
        $groups[$g]['members'][] = [$kid, $kid['sex'] === 'Female' ? 'Daughter' : 'Son', 1];
    };
    $left = $kids;
    foreach ([[0, 'Female'], [0, 'Male'], [1, 'Female'], [2, 'Male']] as [$which, $sex]) {
        if (!isset($mless[$which])) {
            continue;
        }
        foreach ($left as $i => $kid) {
            if ($kid['sex'] === $sex && $fits($kid, $mless[$which])) {
                $add($kid, $mless[$which]);
                array_splice($left, $i, 1);
                break;
            }
        }
    }
    foreach (array_values($left) as $n => $kid) {
        $placed = false;
        for ($t = 0; $t < $k && !$placed; $t++) {
            $g = ($n * 5 + $t) % $k;
            if (!in_array($g, $mless, true) && $fits($kid, $g)) {
                $add($kid, $g);
                $placed = true;
            }
        }
        if (!$placed) {
            $groups[$n % $k]['members'][] = [$kid, 'Other relative', 1];
        }
    }

    // Second families (family number 2): a younger adult living with another family's household.
    $second_homes = [];
    foreach ([2, 6] as $g) {
        if (isset($groups[$g])) {
            $a = $take(fn ($r) => $r['age'] >= 20 && $r['age'] <= 45);
            if ($a) {
                $groups[$g]['members'][] = [$a, 'Other relative', 2];
                $second_homes[] = $g;
            }
        }
    }

    // Leftover adults: one parent of the head per household, otherwise a household of their own.
    $extra_homes = array_slice($open_households, $k);
    $extra_i = 0;
    $has_parent = [];
    foreach ($rest as $n => $r) {
        $g = $n % $k;
        if ($r['age'] >= $groups[$g]['head']['age'] + 15 && empty($has_parent[$g])) {
            $groups[$g]['members'][] = [$r, 'Parent', 1];
            $has_parent[$g] = true;
        } elseif ($extra_i < count($extra_homes)) {
            $groups[] = ['hh' => $extra_homes[$extra_i++], 'head' => $r, 'members' => [[$r, 'Head', 1]]];
        } else {
            $groups[$g]['members'][] = [$r, 'Other relative', 1];
        }
    }

    // One household with no positions recorded at all (the "not yet classified" case).
    foreach (array_keys($groups) as $g) {
        if ($g >= 3 && !in_array($g, $mless, true) && !in_array($g, $second_homes, true)) {
            foreach ($groups[$g]['members'] as &$m) { $m[1] = null; $m[2] = 1; }
            unset($m);
            break;
        }
    }

    $upd = $pdo->prepare('UPDATE resident_records SET household_id = ?, sitio = ?, house_no = ?, position_in_family = ?, family_no = ? WHERE id = ?');
    $positioned = 0;
    foreach ($groups as $grp) {
        foreach ($grp['members'] as [$r, $position, $family]) {
            $upd->execute([$grp['hh']['id'], $grp['hh']['sitio'], $grp['hh']['no'], $position, $family, $r['id']]);
            $residents[$r['id']]['hh'] = $grp['hh']['id'];
            $residents[$r['id']]['sitio'] = $grp['hh']['sitio'];
            $residents[$r['id']]['house'] = $grp['hh']['no'];
            $positioned += $position !== null ? 1 : 0;
        }
    }
    return ['families' => count($groups), 'positioned' => $positioned];
}

/** A weighted pick: ['value' => weight, ...]; a null key is allowed ("not recorded"). */
function mock_roster_weighted(array $weights)
{
    $roll = mt_rand(1, array_sum($weights));
    foreach ($weights as $value => $w) {
        $roll -= $w;
        if ($roll <= 0) {
            return $value === '' ? null : $value;
        }
    }
    return null;
}

/** Plausible, internally consistent CBMR totals (never one person's data). */
function mock_cbmr_typed(array $derived, bool $complete = true): array
{
    $r = fn (int $a, int $b): int => mt_rand($a, $b);
    $children = (int) ($derived['child_0_11m_male'] + $derived['child_0_11m_female'] + $derived['child_1_5_male']
        + $derived['child_1_5_female'] + $derived['child_6_male'] + $derived['child_6_female']);

    $pregnant = $r(1, 7);
    $prenatal = max(0, $pregnant - $r(0, 2));
    $acceptors = $r(12, 40);
    $methods = ['fp_pills', 'fp_dmpa', 'fp_iud', 'fp_condom', 'fp_nfp_ovulation', 'fp_nfp_bbt', 'fp_nfp_symptothermal', 'fp_btl', 'fp_vasectomy'];
    $split = array_fill_keys($methods, 0);
    for ($i = 0; $i < $acceptors; $i++) {
        $split[$methods[min(count($methods) - 1, (int) floor(mt_rand(0, 99) ** 2 / 1250))]]++;   // pills and DMPA most common
    }
    $current = (int) round($acceptors * 0.85);

    // Nutrition buckets add up to at most the children counted from the roster.
    $nut = ['nut_normal_male' => 0, 'nut_normal_female' => 0, 'nut_low_male' => 0, 'nut_low_female' => 0, 'nut_vlow_male' => 0, 'nut_vlow_female' => 0, 'nut_above_male' => 0, 'nut_above_female' => 0];
    $keys = array_keys($nut);
    for ($i = 0; $i < $children; $i++) {
        $nut[$keys[mt_rand(0, 99) < 70 ? mt_rand(0, 1) : mt_rand(2, 7)]]++;
    }

    $tb = $r(0, 4);
    $typed = array_merge([
        'pregnant_total' => $pregnant, 'pregnant_prenatal' => $prenatal, 'pregnant_no_prenatal' => $pregnant - $prenatal,
        'pregnant_tt2plus' => $r(0, $pregnant), 'pregnant_tt1' => $r(0, $pregnant),
        'high_risk_women' => $r(0, 3), 'postpartum_mothers' => $r(1, 7), 'exclusive_bf' => $r(1, 6), 'bf_mothers_0_2' => $r(4, 14),
        'fp_non_acceptors' => $r(15, 60), 'fp_acceptors' => $acceptors, 'fp_current_users' => $current, 'fp_drop_outs' => $acceptors - $current,
    ], $split, $nut, [
        'fully_immunized' => min($children, $r(2, 20)), 'maternal_deaths' => 0, 'infant_deaths' => $r(0, 10) === 0 ? 1 : 0,
        'tb_patients' => $tb, 'tb_cured' => $r(0, $tb),
    ]);

    if (!$complete) {   // a draft: only the first part is entered so far
        $keep = array_slice(array_keys($typed), 0, 14);
        $typed = array_intersect_key($typed, array_flip($keep));
    }
    $out = [];
    foreach (cbmr_typed_keys() as $key) {
        $out[$key] = $typed[$key] ?? null;
    }
    return $out;
}

/**
 * Everything else the roster work needs. Call after the survey submissions
 * are seeded (the household reports sit in the same review queue).
 *
 * @param array<int,array> $open_households not archived
 * @param array            $staff           role name => users.id
 * @param array<string,bool> $used_people   name registry from mk_person() (by reference)
 * @return array<string,int>
 */
function mock_roster_extras(PDO $pdo, array $open_households, array $staff, int $mock_res, array &$used_people): array
{
    $out = [];
    $sec = $staff[ROLE_SECRETARY];
    $chair = $staff[ROLE_CHAIRMAN];
    $bhw = $staff[ROLE_BHW];

    // ---- household facilities (a few left blank, so "no information yet" shows)
    $upd = $pdo->prepare('UPDATE households SET toilet_type = ?, water_source = ?, garbage_disposal = ?, facilities_updated_at = ? WHERE id = ?');
    foreach ($open_households as $h) {
        $toilet = mock_roster_weighted(['Sanitary' => 70, 'Unsanitary' => 15, 'No toilet' => 5, '' => 10]);
        $water = mock_roster_weighted(['Safe' => 60, 'For follow-up' => 20, 'Danger' => 5, '' => 15]);
        $garbage = mock_roster_weighted(['With cover' => 35, 'Without cover' => 20, 'Burning' => 15, 'Garbage truck' => 20, 'No garbage' => 5, '' => 5]);
        $stamp = ($toilet || $water || $garbage) ? mk_ago(1, 90) : null;
        $upd->execute([$toilet, $water, $garbage, $stamp, $h['id']]);
    }
    $out['household facilities'] = count($open_households);

    // ---- a family for the mock portal account, who is the household Head
    $m = $pdo->prepare('SELECT id, gender, household_id, sitio, house_no, dob FROM resident_records WHERE id = ?');
    $m->execute([$mock_res]);
    $mock = $m->fetch();
    $report_ids = [];
    if ($mock && $mock['household_id']) {
        $pdo->prepare("UPDATE resident_records SET position_in_family = 'Head', family_no = 1 WHERE id = ?")->execute([$mock_res]);
        $ins = $pdo->prepare(
            "INSERT INTO resident_records (household_id, firstname, midname, lastname, dob, gender, civil_status, religion, nationality, sitio, house_no,
                occupation, employment_status, educational_attainment, position_in_family, family_no, residency_status, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'Roman Catholic', 'Filipino', ?, ?, ?, ?, ?, ?, 1, 'Active', ?)"
        );
        $opposite = $mock['gender'] === 'Male' ? 'female' : 'male';
        $family = [
            ['Spouse', $opposite, 29, 'Married', 'Housewife', 'Homemaker', 'College graduate'],
            ['Daughter', 'female', 9, 'Single', 'Student', 'Student', 'Elementary undergraduate'],
            ['Son', 'male', 5, 'Single', null, null, null],
        ];
        foreach ($family as [$position, $sex, $age, $civil, $job, $emp, $edu]) {
            [$f, $mid, $l] = mk_person($sex, $used_people);
            $ins->execute([$mock['household_id'], $f, $mid, $l, mk_dob_for_age($age), $sex === 'female' ? 'Female' : 'Male', $civil,
                $mock['sitio'], $mock['house_no'], $job, $emp, $edu, $position, mk_ago(20, 120)]);
            $report_ids[$position] = ['id' => (int) $pdo->lastInsertId(), 'first' => $f, 'mid' => $mid, 'last' => $l, 'sex' => $sex === 'female' ? 'Female' : 'Male'];
        }
        $out['mock.resident family members'] = count($family);

        // Household reports from the mock account, in every state, for the My Household page and the review queue.
        $dob = fn (string $position): string => (string) $pdo->query('SELECT dob FROM resident_records WHERE id = ' . (int) $report_ids[$position]['id'])->fetchColumn();
        $sub = $pdo->prepare(
            "INSERT INTO survey_submissions (resident_id, submitted_by_resident_id, submitted_via, submitted_data, duplicate_flag, verification_status, verified_by, verified_date, date_added)
             VALUES (?, ?, 'Household', ?, ?, ?, ?, ?, ?)"
        );
        $base = ['sitio' => $mock['sitio'], 'house_no' => $mock['house_no'], '_household_id' => (int) $mock['household_id'], '_reported_by' => 'Head', '_reporter_id' => $mock_res];
        $json = fn (array $d) => json_encode(array_merge([
            'midname' => null, 'civil_status' => 'Single', 'contact_no' => null, 'occupation' => null, 'employment_status' => null,
            'educational_attainment' => null, 'family_no' => 1,
        ], $d, $base), JSON_UNESCAPED_UNICODE);

        [$nf, $nm, $nl] = mk_person('female', $used_people);
        $new_person = ['firstname' => $nf, 'lastname' => $nl, 'dob' => mk_dob_for_age(2), 'gender' => 'Female', 'position_in_family' => 'Daughter'];
        $sub->execute([null, $mock_res, $json($new_person), 0, 'Pending', null, null, mk_ago(0, 3)]);   // a new person

        $d = $report_ids['Daughter'];   // the same person again: staff compare it with the record (a proposed edit)
        $sub->execute([null, $mock_res, $json(['firstname' => $d['first'], 'lastname' => $d['last'], 'dob' => $dob('Daughter'), 'gender' => 'Female',
            'position_in_family' => 'Daughter', 'occupation' => 'Student', 'employment_status' => 'Student', 'educational_attainment' => 'Elementary graduate']), 1, 'Pending', null, null, mk_ago(0, 2)]);

        $s = $report_ids['Spouse'];     // already reviewed and approved
        $when = mk_ago(15, 40);
        $sub->execute([$s['id'], $mock_res, $json(['firstname' => $s['first'], 'lastname' => $s['last'], 'dob' => $dob('Spouse'), 'gender' => $s['sex'], 'position_in_family' => 'Spouse', 'civil_status' => 'Married']),
            0, 'Verified', $sec, date('Y-m-d H:i:s', strtotime($when) + 7200), $when]);

        [$rf, $rm, $rl] = mk_person('male', $used_people);   // reviewed and not accepted, with a reason
        $when = mk_ago(8, 14);
        $sub->execute([null, $mock_res, $json(['firstname' => $rf, 'lastname' => $rl, 'dob' => mk_dob_for_age(34), 'gender' => 'Male', 'position_in_family' => 'Head',
            '_review_note' => 'This household already has a head. If the recorded head has changed, please visit the barangay hall.']),
            0, 'Rejected', $sec, date('Y-m-d H:i:s', strtotime($when) + 7200), $when]);
        $out['household reports'] = 4;
    }

    // ---- survey rounds: one closed (frozen), one open and partly marked
    $universe = survey_round_universe_ids($pdo);
    $mark = $pdo->prepare('INSERT INTO survey_round_households (round_id, household_id, surveyed_by, surveyed_at) VALUES (?, ?, ?, ?)');
    $round = $pdo->prepare(
        'INSERT INTO survey_rounds (name, start_date, target_end_date, status, frozen_data, closed_by, closed_at, created_by, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $round->execute(['DILG household survey 2025', date('Y-m-d', strtotime('-150 days')), date('Y-m-d', strtotime('-110 days')), 'Closed', null, $sec,
        date('Y-m-d H:i:s', strtotime('-105 days')), $chair, date('Y-m-d H:i:s', strtotime('-150 days'))]);
    $closed_id = (int) $pdo->lastInsertId();
    foreach ($universe as $i => $hid) {
        if ($i % 7 !== 3) {   // most households surveyed, a few missed
            $mark->execute([$closed_id, $hid, $bhw, date('Y-m-d H:i:s', strtotime('-' . mt_rand(112, 145) . ' days'))]);
        }
    }
    $snapshot = survey_round_snapshot($pdo, $closed_id);
    $snapshot['as_of'] = date('Y-m-d', strtotime('-105 days'));
    $pdo->prepare('UPDATE survey_rounds SET frozen_data = ? WHERE id = ?')->execute([json_encode($snapshot), $closed_id]);

    $round->execute(['DILG request 2026', date('Y-m-d', strtotime('-12 days')), date('Y-m-d', strtotime('+25 days')), 'Open', null, null, null, $sec,
        date('Y-m-d H:i:s', strtotime('-12 days'))]);
    $open_id = (int) $pdo->lastInsertId();
    foreach ($universe as $i => $hid) {
        if ($i % 5 < 2) {   // about two in five so far
            $mark->execute([$open_id, $hid, $bhw, date('Y-m-d H:i:s', strtotime('-' . mt_rand(0, 11) . ' days'))]);
        }
    }
    $out['survey rounds'] = 2;

    // Who covers what in the open round: the Health Worker has 1 to 70, the Secretary 71 to 85, and 86 up (plus any
    // household number without digits) is left for the "Nobody yet" list to show.
    $range = $pdo->prepare('INSERT INTO survey_round_ranges (round_id, user_id, sitio, number_from, number_to, created_by) VALUES (?, ?, NULL, ?, ?, ?)');
    $range->execute([$open_id, $bhw, 1, 70, $sec]);
    $range->execute([$open_id, $sec, 71, 85, $sec]);
    $out['household ranges'] = 2;

    // ---- CBMR: a draft for the last finished quarter (so the reminder shows), then one on time and one late
    [$y, $q] = cbmr_previous_period(...cbmr_period_of());
    $derived = cbmr_derived($pdo);
    $cbmr = $pdo->prepare(
        'INSERT INTO cbmr_reports (report_year, report_quarter, status, typed_data, frozen_data, submitted_by, submitted_at, was_late, created_by, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $cbmr->execute([$y, $q, 'Draft', json_encode(mock_cbmr_typed($derived, false)), null, null, null, 0, $bhw, mk_ago(1, 5)]);

    [$y1, $q1] = cbmr_previous_period($y, $q);
    $sent = date('Y-m-d H:i:s', strtotime(cbmr_due_date($y1, $q1) . ' -4 days'));
    $cbmr->execute([$y1, $q1, 'Submitted', json_encode(mock_cbmr_typed($derived)), json_encode(['as_of' => substr($sent, 0, 10), 'derived' => $derived]), $bhw, $sent, 0, $bhw, $sent]);

    [$y2, $q2] = cbmr_previous_period($y1, $q1);
    $sent = date('Y-m-d H:i:s', strtotime(cbmr_due_date($y2, $q2) . ' +5 days'));
    $cbmr->execute([$y2, $q2, 'Submitted', json_encode(mock_cbmr_typed($derived)), json_encode(['as_of' => substr($sent, 0, 10), 'derived' => $derived]), $bhw, $sent, 1, $bhw, $sent]);
    $out['CBMR reports'] = 3;

    $out = array_merge($out, mock_demo_household($pdo, $staff));

    return $out;
}

/**
 * The household the defense guide visits in Field Work (docs/guides/DEFENSE_DEMO_GUIDE.md): a family in
 * Sitio Aplaya with no head set, two members without a role, two without education and no facilities, so
 * the checklist has things to show. It is created after the survey rounds, so it is not yet surveyed.
 *
 * @param array $staff role name => users.id
 * @return array<string,int>
 */
function mock_demo_household(PDO $pdo, array $staff): array
{
    $pdo->prepare('INSERT INTO households (household_number, address, sitio, date_added) VALUES (?, ?, ?, ?)')
        ->execute(['HH-AP-014', 'House 14, Sitio Aplaya, Balibago, Lian, Batangas', 'Sitio Aplaya', mk_ago(30, 60)]);
    $household_id = (int) $pdo->lastInsertId();

    $ins = $pdo->prepare(
        "INSERT INTO resident_records (household_id, firstname, midname, lastname, dob, gender, civil_status, religion, nationality, sitio, house_no,
            occupation, employment_status, educational_attainment, position_in_family, family_no, residency_status,
            verification_status, verified_by, verified_date, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'Roman Catholic', 'Filipino', 'Sitio Aplaya', '14', ?, ?, ?, ?, 1, 'Active', 'Verified', ?, NOW(), ?)"
    );
    $members = [
        ['Pedro', 'Villanueva', 'Cruz', 56, 'Male', 'Married', 'Farmer', 'Self-employed', null, null],
        ['Luz', 'Mendoza', 'Cruz', 53, 'Female', 'Married', 'Housewife', 'Homemaker', 'Elementary graduate', null],
        ['Carlo', 'Mendoza', 'Cruz', 24, 'Male', 'Single', 'Tricycle driver', 'Employed', null, 'Son'],
        ['Bea', 'Mendoza', 'Cruz', 14, 'Female', 'Single', null, 'Student', 'High school undergraduate', 'Daughter'],
    ];
    foreach ($members as [$first, $mid, $last, $age, $sex, $civil, $job, $emp, $edu, $position]) {
        $ins->execute([$household_id, $first, $mid, $last, mk_dob_for_age($age), $sex, $civil, $job, $emp, $edu, $position, $staff[ROLE_SECRETARY], mk_ago(20, 60)]);
    }
    return ['demo household members' => count($members)];
}
