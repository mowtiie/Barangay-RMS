<?php

function dup_clean(string $s): string
{
    $s = mb_strtolower($s);
    $s = preg_replace('/[^\p{L} ]+/u', ' ', $s);
    return trim(preg_replace('/\s+/u', ' ', (string) $s));
}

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

    if (str_starts_with($a, $b) || str_starts_with($b, $a)) {
        return true;
    }

    $allowed = $short >= 7 ? 2 : 1;
    if (($short >= 4 || mb_substr($a, 0, 1) === mb_substr($b, 0, 1)) && levenshtein($a, $b) <= $allowed) {
        return true;
    }

    return $short >= 4 && metaphone($a) !== '' && metaphone($a) === metaphone($b);
}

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
        return true;
    }
    if ($y1 === $y2 && ($m1 === $m2 || $d1 === $d2)) {
        return true;
    }
    if ($y1 === $y2 && $m1 === $d2 && $d1 === $m2) {
        return true;
    }
    return abs($y1 - $y2) === 1 && $m1 === $m2 && $d1 === $d2;
}

function dup_is_exact(array $a, array $b): bool
{
    return mb_strtolower(trim((string) $a['firstname'])) === mb_strtolower(trim((string) $b['firstname']))
        && mb_strtolower(trim((string) $a['lastname'])) === mb_strtolower(trim((string) $b['lastname']))
        && (string) $a['dob'] === (string) $b['dob'];
}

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

function find_similar_residents(PDO $pdo, array $data, ?int $exclude_id = null, bool $include_exact = false, int $limit = 5): array
{
    if (empty($data['firstname']) || empty($data['lastname']) || empty($data['dob']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data['dob'])) {
        return [];
    }
    $year = (int) substr((string) $data['dob'], 0, 4);
    $last = dup_clean((string) $data['lastname']);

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

function survey_duplicate_flag(PDO $pdo, array $data, ?int $exclude_submission_id = null): int
{
    return (find_matching_resident($pdo, $data) || find_similar_residents($pdo, $data, null, false, 1) || find_similar_pending($pdo, $data, $exclude_submission_id, 1)) ? 1 : 0;
}

function dup_person_label(array $r): string
{
    return trim(($r['firstname'] ?? '') . ' ' . ($r['lastname'] ?? '')) . ' (born ' . format_date($r['dob'], 'M j, Y') . ')';
}
