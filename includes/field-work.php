<?php
/**
 * Helpers for the BHW Field Work page (modules/admin/survey-rounds/fieldwork.php): one screen per
 * household visit. Facilities save straight to the household (households.edit). A change to a member
 * is NEVER written to resident_records here: it becomes a Pending BHW-Assisted roster submission that
 * the Secretary reviews, like every other BHW-collected change (CLAUDE.md, Roles).
 */

require_once __DIR__ . '/survey-rounds.php';
require_once __DIR__ . '/census-fields.php';
require_once __DIR__ . '/survey.php';

/** The BHW sources of a roster edit are marked with this in the submission's _reported_by. */
const FIELDWORK_REPORTED_BY = 'BHW';

/** Member fields the visit page can change, key => label. */
function fieldwork_member_fields(): array
{
    return [
        'position_in_family'     => 'Role in the family',
        'family_no'              => 'Family number',
        'educational_attainment' => 'Highest education',
        'employment_status'      => 'Work',
    ];
}

/** @return array<string,mixed>|null the household, if it is an active one that counts in a round */
function fieldwork_household(PDO $pdo, int $household_id): ?array
{
    if (!in_array($household_id, survey_round_universe_ids($pdo), true)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM households WHERE id = ? AND archive IS NULL');
    $stmt->execute([$household_id]);
    return $stmt->fetch() ?: null;
}

/** Active members, family first then Head first. @return array<int,array<string,mixed>> */
function fieldwork_members(PDO $pdo, int $household_id): array
{
    $stmt = $pdo->prepare(
        "SELECT id, firstname, midname, lastname, dob, gender, position_in_family, family_no,
                educational_attainment, employment_status, username, email, contact_no
         FROM resident_records
         WHERE household_id = ? AND archive IS NULL AND residency_status = 'Active'
         ORDER BY family_no, (position_in_family = 'Head') DESC, dob, id"
    );
    $stmt->execute([$household_id]);
    return $stmt->fetchAll();
}

/** Whole years old, or null when the date is missing. */
function fieldwork_age(?string $dob): ?int
{
    if (!$dob) {
        return null;
    }
    try {
        return (int) (new DateTime($dob))->diff(new DateTime('today'))->y;
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Members who already have a change waiting for review (same name and birth date), by resident id.
 *
 * @param array<int,array<string,mixed>> $members
 * @return array<int,true>
 */
function fieldwork_waiting_ids(PDO $pdo, array $members): array
{
    if (!$members) {
        return [];
    }
    // One read of everything waiting, instead of find_pending_survey_duplicate() (two queries) per member. Same match rule:
    // first name, last name (trimmed, case folded) and birth date.
    $key = static fn ($first, $last, $dob): string => mb_strtolower(trim((string) $first)) . '|' . mb_strtolower(trim((string) $last)) . '|' . $dob;
    $pending = [];
    $rows = $pdo->query(
        "SELECT JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.firstname')) AS f, JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.lastname')) AS l,
                JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.dob')) AS d
           FROM survey_submissions WHERE verification_status = 'Pending'
         UNION ALL
         SELECT JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.firstname')), JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.lastname')),
                JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.dob'))
           FROM survey_duplicates WHERE status = 'Waiting'"
    );
    foreach ($rows as $r) {
        $pending[$key($r['f'], $r['l'], $r['d'])] = true;
    }

    $waiting = [];
    foreach ($members as $m) {
        if (!empty($m['firstname']) && !empty($m['lastname']) && !empty($m['dob']) && isset($pending[$key($m['firstname'], $m['lastname'], $m['dob'])])) {
            $waiting[(int) $m['id']] = true;
        }
    }
    return $waiting;
}

/**
 * What is still missing for a household, as a checklist the BHW can read at a glance.
 * Education is only asked of members 5 and over.
 *
 * @param array<int,array<string,mixed>> $members
 * @return array<int,array{done:bool, text:string}>
 */
function fieldwork_checklist(array $household, array $members, int $waiting): array
{
    $heads = 0;
    $no_position = 0;
    $no_education = 0;
    foreach ($members as $m) {
        $heads += $m['position_in_family'] === 'Head' ? 1 : 0;
        $no_position += ($m['position_in_family'] ?? '') === '' ? 1 : 0;
        $age = fieldwork_age($m['dob']);
        $no_education += (($m['educational_attainment'] ?? '') === '' && ($age === null || $age >= 5)) ? 1 : 0;
    }
    $facilities_missing = array_filter([$household['toilet_type'], $household['water_source'], $household['garbage_disposal']], static fn ($v) => $v === null || $v === '');

    $items = [];
    $items[] = ['done' => $heads === 1, 'text' => $heads === 1 ? 'Head of the household is set' : ($heads === 0 ? 'No head of the household yet' : 'More than one head is set (a household has one)')];
    $items[] = ['done' => $no_position === 0, 'text' => $no_position === 0 ? 'Everyone has a role in the family' : $no_position . ' of ' . count($members) . ' still need a role in the family'];
    $items[] = ['done' => $no_education === 0, 'text' => $no_education === 0 ? 'Highest education is filled in' : $no_education . ' still need highest education'];
    $items[] = ['done' => !$facilities_missing, 'text' => !$facilities_missing ? 'Toilet, water and garbage are filled in' : 'Toilet, water or garbage not filled in yet'];
    if ($waiting > 0) {
        $items[] = ['done' => true, 'text' => $waiting . ' change' . ($waiting === 1 ? ' is' : 's are') . ' waiting for the Secretary to review'];
    }
    return $items;
}

/** Number of unfinished checklist lines (the waiting-for-review note is not counted). */
function fieldwork_open_items(array $checklist): int
{
    return count(array_filter($checklist, static fn ($i) => !$i['done']));
}

/**
 * The next household still to visit in the same round, after $after_id, wrapping to the first.
 * Stays in the same sitio when one is given.
 */
function fieldwork_next_pending(PDO $pdo, int $round_id, int $after_id, string $sitio = '', ?int $only_owner = null): ?int
{
    $pending = array_values(array_filter(
        survey_round_households($pdo, $round_id, $sitio),
        static fn ($h) => $h['surveyed_at'] === null && (int) $h['id'] !== $after_id
            && ($only_owner === null || (int) $h['owner_user_id'] === $only_owner)
    ));
    foreach ($pending as $h) {
        if ((int) $h['id'] > $after_id) {
            return (int) $h['id'];
        }
    }
    return $pending ? (int) $pending[0]['id'] : null;
}

/** The sentence under a household card: what is missing, from the numbers the list already has. */
function fieldwork_card_hint(array $h): string
{
    $bits = [];
    if (!$h['has_head']) {
        $bits[] = 'no head set';
    }
    if (!$h['positions_complete']) {
        $bits[] = (int) $h['positioned'] . ' of ' . (int) $h['members'] . ' have a role';
    }
    return $bits ? ucfirst(implode(', ', $bits)) : 'Roles are complete';
}

/**
 * Turn what the BHW typed for each member into proposals, without writing anything.
 *
 * @param array<int,array<string,mixed>> $members the household's active members
 * @param array<int|string,mixed> $posted $_POST['m'], keyed by resident id
 * @return array{0:string[], 1:array<int,array<string,mixed>>} [errors, resident id => changed fields]
 */
function fieldwork_member_changes(array $members, array $posted): array
{
    $errors = [];
    $changes = [];
    $effective_heads = 0;

    foreach ($members as $m) {
        $id = (int) $m['id'];
        $row = is_array($posted[$id] ?? null) ? $posted[$id] : null;
        $position = $m['position_in_family'];

        if ($row !== null) {
            [$row_errors, $clean] = census_extra_validate([
                'employment_status'      => $row['employment_status'] ?? '',
                'educational_attainment' => $row['educational_attainment'] ?? '',
                'position_in_family'     => $row['position_in_family'] ?? '',
                'family_no'              => $row['family_no'] ?? '',
            ]);
            $name = trim($m['firstname'] . ' ' . $m['lastname']);
            foreach ($row_errors as $e) {
                $errors[] = $name . ': ' . $e;
            }

            $diff = [];
            foreach (array_keys(fieldwork_member_fields()) as $f) {
                $new = $clean[$f];
                $old = $f === 'family_no' ? (int) $m['family_no'] : ($m[$f] ?? null);
                // A blank choice never erases what is on file.
                if ($new === null || $new === '' || (string) $new === (string) $old) {
                    continue;
                }
                $diff[$f] = $new;
            }
            if ($diff) {
                $changes[$id] = $diff;
            }
            $position = $diff['position_in_family'] ?? $position;
        }
        $effective_heads += $position === 'Head' ? 1 : 0;
    }

    if ($effective_heads > 1) {
        $errors[] = 'A household has one head. Change the other head\'s role before choosing a new one.';
    }
    return [$errors, $changes];
}

/**
 * Changes a BHW proposed during visits that still wait for review, for one household, each with the
 * old and new value and whether it can be approved in bulk (the person is found, still lives in the
 * household, and the change would not give it a second Head).
 *
 * @return array<int,array{id:int, name:string, changes:array<string,array{0:string,1:string}>, safe:bool, problem:string}>
 */
function fieldwork_pending_changes(PDO $pdo, int $household_id): array
{
    $stmt = $pdo->prepare(
        "SELECT id, submitted_data FROM survey_submissions
         WHERE verification_status = 'Pending' AND submitted_via = ?
           AND JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$._reported_by')) = ?
           AND JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$._household_id')) = ?
         ORDER BY id"
    );
    $stmt->execute([SURVEY_VIA_BHW, FIELDWORK_REPORTED_BY, (string) $household_id]);

    $labels = fieldwork_member_fields();
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $data = json_decode($row['submitted_data'], true) ?: [];
        $match = find_matching_resident($pdo, $data);
        $changes = [];
        foreach ($labels as $f => $label) {
            if (array_key_exists($f, $data) && $data[$f] !== null && $data[$f] !== '') {
                $changes[$label] = [$match ? (string) ($match[$f] ?? '') : '', (string) $data[$f]];
            }
        }
        $problem = '';
        if (!$match) {
            $problem = 'The person could not be found any more.';
        } elseif ((int) $match['household_id'] !== $household_id) {
            $problem = 'The person is no longer in this household.';
        } else {
            $problem = survey_head_conflict($pdo, $data, $match) ?? '';
        }
        $out[] = [
            'id'      => (int) $row['id'],
            'name'    => trim(($data['firstname'] ?? '') . ' ' . ($data['lastname'] ?? '')),
            'changes' => $changes,
            'safe'    => $problem === '',
            'problem' => $problem,
            'data'    => $data,
            'match'   => $match,
        ];
    }
    return $out;
}

/** Households that have BHW visit changes waiting, household id => how many. @return array<int,int> */
function fieldwork_pending_households(PDO $pdo): array
{
    $rows = $pdo->prepare(
        "SELECT JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$._household_id')) AS hid, COUNT(*) AS n
         FROM survey_submissions
         WHERE verification_status = 'Pending' AND submitted_via = ?
           AND JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$._reported_by')) = ?
         GROUP BY hid"
    );
    $rows->execute([SURVEY_VIA_BHW, FIELDWORK_REPORTED_BY]);
    $out = [];
    foreach ($rows->fetchAll() as $r) {
        if ((int) $r['hid'] > 0) {
            $out[(int) $r['hid']] = (int) $r['n'];
        }
    }
    return $out;
}

/** The household facility columns the visit screen edits. */
const FIELDWORK_FACILITY_COLUMNS = ['toilet_type' => 'Toilet', 'water_source' => 'Water source', 'garbage_disposal' => 'Garbage disposal'];

/**
 * Combine facilities that were changed by someone else while this form was open (a three-way merge by field).
 * $base is what the form showed, $current what is saved now, $mine what was posted (null = left as "Not recorded").
 *
 * @return array{0: array<string,?string>, 1: array<int,array{label:string,saved:?string,mine:?string}>} [merged, conflicts]
 */
function fieldwork_merge_facilities(array $base, array $current, array $mine): array
{
    $merged = [];
    $conflicts = [];
    foreach (FIELDWORK_FACILITY_COLUMNS as $col => $label) {
        $b = $base[$col] ?? null;
        $c = $current[$col] ?? null;
        $m = $mine[$col] ?? null;
        if ($m === null || $m === $b) {
            $merged[$col] = $c;             // you did not change it: keep what is saved now
        } elseif ($c === $b || $c === $m) {
            $merged[$col] = $m;             // only you changed it (or you both chose the same)
        } else {
            $merged[$col] = $m;             // both changed it differently
            $conflicts[] = ['label' => $label, 'saved' => $c, 'mine' => $m];
        }
    }
    return [$merged, $conflicts];
}
