<?php
/**
 * Who covers which households in a survey round (Survey Rounds, Assign households). The Secretary or
 * Chairman gives each Health Worker one or more RANGES of household numbers, for example 1 to 50, with an
 * optional sitio for barangays whose numbering restarts in each sitio. A household belongs to whoever's
 * range covers it, so a new household inside a range joins that person with nothing to maintain.
 * Households no range covers belong to their sitio's Health Worker (Sitio Health Workers, set by the Head BHW).
 * It guides, it does not block: someone can still open another person's household, with a warning.
 * Not in the approved data dictionary (table survey_round_ranges), confirm with the adviser.
 */

/** The number a household number ends in ("HH-0012" is 12, "12" is 12), or null when it has no digits at the end. */
function household_number_value(?string $number): ?int
{
    if ($number !== null && preg_match('/(\d{1,9})\s*$/', $number, $m)) {
        return (int) $m[1];
    }
    return null;
}

/** The ranges of a round, with the person's name. @return array<int,array<string,mixed>> */
function round_ranges(PDO $pdo, int $round_id): array
{
    try {
        $stmt = $pdo->prepare(
            "SELECT g.id, g.user_id, g.sitio, g.number_from, g.number_to, CONCAT_WS(' ', u.fname, u.lname) AS name, u.fname AS first_name, u.mname AS middle_name, u.lname AS last_name
             FROM survey_round_ranges g JOIN users u ON u.id = g.user_id
             WHERE g.round_id = ?
             ORDER BY u.lname, u.fname, g.number_from"
        );
        $stmt->execute([$round_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];   // table not created yet (migrate-round-ranges.php): everyone sees everything, as before
    }
}

/** Does this range cover this household (a row with household_number and sitio)? */
function range_covers(array $range, array $household): bool
{
    $n = household_number_value($household['household_number'] ?? null);
    if ($n === null || $n < (int) $range['number_from'] || $n > (int) $range['number_to']) {
        return false;
    }
    return $range['sitio'] === null || $range['sitio'] === ''
        || mb_strtolower(trim((string) ($household['sitio'] ?? ''))) === mb_strtolower(trim((string) $range['sitio']));
}

/**
 * May this staff member open a resident of this household? Where the open round has given out household ranges, only the
 * households the person covers; with no open round or no ranges nothing narrows it (everyone sees every household, as for the
 * rest of field work).
 *
 * @param array $household a row with household_number and sitio
 */
function staff_covers_household(PDO $pdo, int $user_id, array $household): bool
{
    $round = survey_round_open($pdo);
    $ranges = $round ? round_coverage($pdo, (int) $round['id']) : sitio_bhw_ranges($pdo);
    if (!$ranges) {
        return true;
    }
    $owner = range_owner($ranges, $household);
    return $owner !== null && (int) $owner['user_id'] === $user_id;
}

/** Who covers what in a round: the household ranges given out for it, then each sitio's Health Worker for the rest. */
function round_coverage(PDO $pdo, int $round_id): array
{
    return array_merge(round_ranges($pdo, $round_id), sitio_bhw_ranges($pdo));
}

/** The range that covers a household, or null. */
function range_owner(array $ranges, array $household): ?array
{
    foreach ($ranges as $r) {
        if (range_covers($r, $household)) {
            return $r;
        }
    }
    return null;
}

/** Do two ranges cover any household in common? A range without a sitio overlaps every sitio. */
function ranges_overlap(array $a, array $b): bool
{
    $sa = mb_strtolower(trim((string) ($a['sitio'] ?? '')));
    $sb = mb_strtolower(trim((string) ($b['sitio'] ?? '')));
    if ($sa !== '' && $sb !== '' && $sa !== $sb) {
        return false;
    }
    return (int) $a['number_from'] <= (int) $b['number_to'] && (int) $b['number_from'] <= (int) $a['number_to'];
}

/** @return string|null an error message for a new range, or null when it is fine */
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

/** "Sitio Aplaya, 1 to 50" or "1 to 50". */
function range_label(array $r): string
{
    if (!empty($r['from_sitio'])) {
        return $r['sitio'] . ' (sitio)';
    }
    return (($r['sitio'] ?? '') !== '' ? $r['sitio'] . ', ' : '') . (int) $r['number_from'] . ' to ' . (int) $r['number_to'];
}

/**
 * Totals per person and the households nobody covers.
 *
 * @param array<int,array<string,mixed>> $households rows from survey_round_households() (with owner_user_id)
 * @return array{people: array<int,array{name:string,total:int,done:int,ranges:string[]}>, uncovered: array<int,array<string,mixed>>}
 */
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

/** Active staff who can be given households: Health Workers, and the Secretary and Chairman. @return array<int,string> id => name */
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
