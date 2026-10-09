<?php

function household_number_value(?string $number): ?int
{
    if ($number !== null && preg_match('/(\d{1,9})\s*$/', $number, $m)) {
        return (int) $m[1];
    }
    return null;
}

function round_ranges(PDO $pdo, int $round_id): array
{
    try {
        $stmt = $pdo->prepare(
            "SELECT g.id, g.user_id, g.sitio, g.number_from, g.number_to, CONCAT_WS(' ', u.fname, u.lname) AS name
             FROM survey_round_ranges g JOIN users u ON u.id = g.user_id
             WHERE g.round_id = ?
             ORDER BY u.lname, u.fname, g.number_from"
        );
        $stmt->execute([$round_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function range_covers(array $range, array $household): bool
{
    $n = household_number_value($household['household_number'] ?? null);
    if ($n === null || $n < (int) $range['number_from'] || $n > (int) $range['number_to']) {
        return false;
    }
    return $range['sitio'] === null || $range['sitio'] === ''
        || mb_strtolower(trim((string) ($household['sitio'] ?? ''))) === mb_strtolower(trim((string) $range['sitio']));
}

function range_owner(array $ranges, array $household): ?array
{
    foreach ($ranges as $r) {
        if (range_covers($r, $household)) {
            return $r;
        }
    }
    return null;
}

function ranges_overlap(array $a, array $b): bool
{
    $sa = mb_strtolower(trim((string) ($a['sitio'] ?? '')));
    $sb = mb_strtolower(trim((string) ($b['sitio'] ?? '')));
    if ($sa !== '' && $sb !== '' && $sa !== $sb) {
        return false;
    }
    return (int) $a['number_from'] <= (int) $b['number_to'] && (int) $b['number_from'] <= (int) $a['number_to'];
}

function range_error(array $existing, ?string $sitio, int $from, int $to): ?string
{
    if ($from < 1 || $to < 1 || $from > 999999 || $to > 999999) {
        return 'Household numbers must be whole numbers from 1 to 999999.';
    }
    if ($from > $to) {
        return 'The first number cannot be bigger than the last.';
    }
    foreach ($existing as $r) {
        if (ranges_overlap($r, ['sitio' => $sitio, 'number_from' => $from, 'number_to' => $to])) {
            return 'That overlaps ' . $r['name'] . "'s range (" . range_label($r) . '). A household can have only one person.';
        }
    }
    return null;
}

function range_label(array $r): string
{
    return (($r['sitio'] ?? '') !== '' ? $r['sitio'] . ', ' : '') . (int) $r['number_from'] . ' to ' . (int) $r['number_to'];
}

function round_assignment_stats(array $households, array $ranges): array
{
    $people = [];
    foreach ($ranges as $r) {
        $uid = (int) $r['user_id'];
        $people[$uid]['name'] = $r['name'];
        $people[$uid]['ranges'][] = range_label($r);
        $people[$uid]['total'] = $people[$uid]['total'] ?? 0;
        $people[$uid]['done'] = $people[$uid]['done'] ?? 0;
    }
    $uncovered = [];
    foreach ($households as $h) {
        $uid = (int) ($h['owner_user_id'] ?? 0);
        if ($uid === 0) {
            $uncovered[] = $h;
            continue;
        }
        $people[$uid]['total']++;
        $people[$uid]['done'] += $h['surveyed_at'] !== null ? 1 : 0;
    }
    return ['people' => $people, 'uncovered' => $uncovered];
}

function assignable_staff(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT u.id, CONCAT_WS(' ', u.fname, u.lname) AS name
         FROM users u JOIN user_access a ON a.id = u.user_access
         WHERE u.archive IS NULL AND a.access_name IN (?, ?, ?)
         ORDER BY u.lname, u.fname"
    );
    $stmt->execute([ROLE_BHW, ROLE_SECRETARY, ROLE_CHAIRMAN]);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(int) $row['id']] = $row['name'];
    }
    return $out;
}
