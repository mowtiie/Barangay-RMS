<?php
/**
 * Near-duplicate detection for people, on top of the exact match in includes/survey.php
 * (find_matching_resident(): same first name, last name and birth date, or the same ID number).
 * It catches the usual ways one person is entered twice by different people: a spelling variation
 * ("Jon" and "John", "Dela Cruz" and "Delacruz"), a birth date with a typo (a swapped day and month,
 * one day or one year off) and a nickname that is the start of the full name.
 * It only ever WARNS: a Secretary decides, and nothing is merged or blocked automatically.
 * Two people are "similar" when the last name, the first name and the birth date are all close.
 */

/** Lower case, letters and spaces only, single spaces. */
function dup_clean(string $s): string
{
    $s = mb_strtolower($s);
    $s = preg_replace('/[^\p{L} ]+/u', ' ', $s);
    return trim(preg_replace('/\s+/u', ' ', (string) $s));
}

/** Are two names close enough to be the same person's, allowing a typo or a spelling variation? */
function dup_names_similar(string $a, string $b): bool
{
    $a = dup_clean($a);
    $b = dup_clean($b);
    if ($a === '' || $b === '') {
        return false;
    }
    if ($a === $b || str_replace(' ', '', $a) === str_replace(' ', '', $b)) {
        return true;
    }
    // Word by word, so an abbreviation matches ("Ma. Cristina" and "Maria Cristina").
    $ta = explode(' ', $a);
    $tb = explode(' ', $b);
    if (count($ta) === count($tb) && count($ta) > 1) {
        $all = true;
        foreach ($ta as $i => $word) {
            $other = $tb[$i];
            $near = $word === $other
                || (min(mb_strlen($word), mb_strlen($other)) >= 2 && (str_starts_with($word, $other) || str_starts_with($other, $word)))
                || (min(mb_strlen($word), mb_strlen($other)) >= 3 && levenshtein($word, $other) <= 1);
            $all = $all && $near;
        }
        if ($all) {
            return true;
        }
    }
    $short = min(mb_strlen($a), mb_strlen($b));
    if ($short < 3) {
        return false;
    }
    // One is the start of the other ("Jon" and "Jonathan"), at least three letters.
    if (str_starts_with($a, $b) || str_starts_with($b, $a)) {
        return true;
    }
    // A typo or two (the longer the name, the more it allows).
    // Very short names need the same first letter ("Jon" and "John", not "Ana" and "Eva").
    $allowed = $short >= 7 ? 2 : 1;
    if (($short >= 4 || mb_substr($a, 0, 1) === mb_substr($b, 0, 1)) && levenshtein($a, $b) <= $allowed) {
        return true;
    }
    // The same sound ("Jon" and "John", "Katherine" and "Catherine").
    return $short >= 4 && metaphone($a) !== '' && metaphone($a) === metaphone($b);
}

/** Are two birth dates (Y-m-d) the same, or close in a way a typing mistake would explain? */
function dup_dob_close(?string $a, ?string $b): bool
{
    if (!$a || !$b) {
        return false;
    }
    $x = DateTime::createFromFormat('Y-m-d', $a);
    $y = DateTime::createFromFormat('Y-m-d', $b);
    if (!$x || !$y) {
        return false;
    }
    if ($x == $y) {
        return true;
    }
    [$y1, $m1, $d1] = array_map('intval', explode('-', $x->format('Y-n-j')));
    [$y2, $m2, $d2] = array_map('intval', explode('-', $y->format('Y-n-j')));
    if (abs((int) $x->diff($y)->format('%a')) <= 1) {
        return true;                                        // one day off, even across a month
    }
    if ($y1 === $y2 && ($m1 === $m2 || $d1 === $d2)) {
        return true;                                        // the day or the month is wrong
    }
    if ($y1 === $y2 && $m1 === $d2 && $d1 === $m2) {
        return true;                                        // day and month swapped
    }
    return abs($y1 - $y2) === 1 && $m1 === $m2 && $d1 === $d2;   // the year is one off
}

/** Same person according to the exact rule (names and birth date identical, ignoring case)? */
function dup_is_exact(array $a, array $b): bool
{
    return mb_strtolower(trim((string) $a['firstname'])) === mb_strtolower(trim((string) $b['firstname']))
        && mb_strtolower(trim((string) $a['lastname'])) === mb_strtolower(trim((string) $b['lastname']))
        && (string) $a['dob'] === (string) $b['dob'];
}

/** Do these two people look like the same person? Both need first name, last name and birth date. */
function dup_people_similar(array $a, array $b): bool
{
    foreach (['firstname', 'lastname', 'dob'] as $k) {
        if (empty($a[$k]) || empty($b[$k])) {
            return false;
        }
    }
    return dup_names_similar((string) $a['lastname'], (string) $b['lastname'])
        && dup_names_similar((string) $a['firstname'], (string) $b['firstname'])
        && dup_dob_close((string) $a['dob'], (string) $b['dob']);
}

/**
 * People already on file who look like $data but are not an exact match (use $include_exact for both).
 * Includes deceased and moved-out residents, since a duplicate of one is still a duplicate.
 *
 * @param array $data   needs firstname, lastname, dob
 * @return array<int,array<string,mixed>> up to $limit rows: id, names, dob, sitio, household_number, residency_status
 */
function find_similar_residents(PDO $pdo, array $data, ?int $exclude_id = null, bool $include_exact = false, int $limit = 5): array
{
    if (empty($data['firstname']) || empty($data['lastname']) || empty($data['dob']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data['dob'])) {
        return [];
    }
    $year = (int) substr((string) $data['dob'], 0, 4);
    $last = dup_clean((string) $data['lastname']);

    // Narrow in SQL, decide in PHP: a birth year within one of it and a last name that starts or sounds alike.
    $stmt = $pdo->prepare(
        "SELECT r.id, r.firstname, r.midname, r.lastname, r.dob, r.sitio, r.residency_status, h.household_number
         FROM resident_records r
         LEFT JOIN households h ON h.id = r.household_id
         WHERE r.archive IS NULL AND r.dob IS NOT NULL AND ABS(YEAR(r.dob) - ?) <= 1
           AND (SOUNDEX(r.lastname) = SOUNDEX(?) OR LEFT(LOWER(r.lastname), 2) = ?)
           AND (? IS NULL OR r.id <> ?)
         LIMIT 400"
    );
    $stmt->execute([$year, $last, mb_substr($last, 0, 2), $exclude_id, $exclude_id]);

    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $exact = dup_is_exact($row, $data);
        if ($exact && !$include_exact) {
            continue;
        }
        if ($exact || dup_people_similar($row, $data)) {
            $out[] = $row;
            if (count($out) >= $limit) {
                break;
            }
        }
    }
    return $out;
}

/**
 * Pending survey submissions that look like $data but are not an exact copy (an exact copy is refused elsewhere).
 *
 * @return array<int,array{id:int,name:string,dob:string,via:string}>
 */
function find_similar_pending(PDO $pdo, array $data, ?int $exclude_submission_id = null, int $limit = 5): array
{
    if (empty($data['firstname']) || empty($data['lastname']) || empty($data['dob']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data['dob'])) {
        return [];
    }
    $year = (int) substr((string) $data['dob'], 0, 4);
    $stmt = $pdo->prepare(
        "SELECT id, submitted_data, submitted_via FROM survey_submissions
         WHERE verification_status = 'Pending' AND (? IS NULL OR id <> ?)
           AND ABS(CAST(SUBSTRING(JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.dob')), 1, 4) AS UNSIGNED) - ?) <= 1
         LIMIT 400"
    );
    $stmt->execute([$exclude_submission_id, $exclude_submission_id, $year]);

    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $other = json_decode((string) $row['submitted_data'], true) ?: [];
        if (!dup_is_exact($other + ['firstname' => '', 'lastname' => '', 'dob' => ''], $data) && dup_people_similar($other, $data)) {
            $out[] = [
                'id'   => (int) $row['id'],
                'name' => trim(($other['firstname'] ?? '') . ' ' . ($other['lastname'] ?? '')),
                'dob'  => (string) ($other['dob'] ?? ''),
                'via'  => (string) $row['submitted_via'],
            ];
            if (count($out) >= $limit) {
                break;
            }
        }
    }
    return $out;
}

/**
 * 1 when a submission should carry the "possible duplicate" flag: an exact match on file, a similar
 * person on file, or a similar submission already waiting.
 */
function survey_duplicate_flag(PDO $pdo, array $data, ?int $exclude_submission_id = null): int
{
    return (find_matching_resident($pdo, $data) || find_similar_residents($pdo, $data, null, false, 1) || find_similar_pending($pdo, $data, $exclude_submission_id, 1)) ? 1 : 0;
}

/** "Maria Cruz (born Jan 5, 2001)" for a message. */
function dup_person_label(array $r): string
{
    return trim(($r['firstname'] ?? '') . ' ' . ($r['lastname'] ?? '')) . ' (born ' . format_date($r['dob'], 'M j, Y') . ')';
}
