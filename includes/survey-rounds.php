<?php
/**
 * The one-time household sweep a DILG request triggers (docs/plans/CENSUS_FIELDS_PLAN.md 7.8). The
 * roster lives permanently in the household and resident records; a round is only a wrapper: a name,
 * dates, Open / Closed, and which households were confirmed.
 * - A household is MARKED surveyed explicitly, because one whose roster did not change files no
 *   survey.
 * - Closing FREEZES the totals (aggregates only, no personal data), so the DILG submission cannot
 *   change when residents are edited later.
 * - A round covers every household that counts: non-archived with at least one active resident, the
 *   same set the Household Composition report and the CBMR use (includes/household-composition.php).
 */

require_once __DIR__ . '/household-composition.php';
require_once __DIR__ . '/round-assignments.php';

const SURVEY_ROUND_OPEN = 'Open';

/** What staff read for a stored round status (the stored value stays Open). */
function survey_round_status_label(string $status): string
{
    return $status === SURVEY_ROUND_OPEN ? 'Scheduled' : $status;
}
const SURVEY_ROUND_CLOSED = 'Closed';

/** The round currently open, or null. At most one is open at a time. */
function survey_round_open(PDO $pdo): ?array
{
    $row = $pdo->query("SELECT * FROM survey_rounds WHERE status = 'Open' AND archive IS NULL ORDER BY id DESC LIMIT 1")->fetch();
    return $row ?: null;
}

function survey_round_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM survey_rounds WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/**
 * Every household that counts in a round, with what a BHW needs to see: how
 * many members, whether a Head and everyone's position are recorded, and
 * whether (and by whom) it was marked surveyed in this round.
 *
 * @param string $sitio '' = every sitio
 * @return array<int,array<string,mixed>>
 */
function survey_round_households(PDO $pdo, int $round_id, string $sitio = ''): array
{
    $where = '';
    $params = [];
    if ($sitio !== '') {
        $where = ' AND h.sitio = ?';
        $params[] = $sitio;
    }
    $rows = household_composition_households($pdo, $where, $params);

    $marks = [];
    $stmt = $pdo->prepare(
        "SELECT m.household_id, m.surveyed_at, CONCAT_WS(' ', u.fname, u.lname) AS by_name
         FROM survey_round_households m JOIN users u ON u.id = m.surveyed_by
         WHERE m.round_id = ?"
    );
    $stmt->execute([$round_id]);
    foreach ($stmt as $m) {
        $marks[(int) $m['household_id']] = $m;
    }

    $ranges = round_coverage($pdo, $round_id);
    foreach ($rows as &$r) {
        $owner = range_owner($ranges, $r);
        $r['owner_user_id'] = $owner ? (int) $owner['user_id'] : null;
        $r['owner_name'] = $owner['name'] ?? null;
        $r['owner_first'] = $owner['first_name'] ?? null;
        $r['owner_middle'] = $owner['middle_name'] ?? null;
        $r['owner_last'] = $owner['last_name'] ?? null;
        $r['owner_range'] = $owner ? range_label($owner) : null;
        $m = $marks[(int) $r['id']] ?? null;
        $r['surveyed_at'] = $m['surveyed_at'] ?? null;
        $r['surveyed_by_name'] = $m['by_name'] ?? null;
        $r['has_head'] = (int) $r['heads'] > 0;
        $r['positions_complete'] = (int) $r['positioned'] === (int) $r['members'];
    }
    unset($r);
    return $rows;
}

/** Ids of the households that count right now (the ones a round can mark). @return int[] */
function survey_round_universe_ids(PDO $pdo): array
{
    return array_map(fn ($h) => (int) $h['id'], household_composition_households($pdo));
}

/** One household's contribution to a running tally: the composition counts plus surveyed and members. */
function survey_round_tally(array $tally, array $h): array
{
    $tally = household_composition_add($tally, $h);
    $tally['surveyed'] += $h['surveyed_at'] !== null ? 1 : 0;
    $tally['members'] += (int) $h['members'];
    return $tally;
}

/**
 * Totals for a round, as of now: per sitio and overall. Used live while a
 * round is open and frozen into survey_rounds.frozen_data at close. Only
 * counts, never a name.
 *
 * @return array{as_of:string, total:array<string,int>, sitios:array<string,array<string,int>>}
 */
function survey_round_snapshot(PDO $pdo, int $round_id): array
{
    $keys = array_keys(household_composition_columns());
    $zero = array_fill_keys(array_merge($keys, ['surveyed', 'members']), 0);

    $sitios = [];
    $total = $zero;
    foreach (survey_round_households($pdo, $round_id) as $h) {
        $name = $h['sitio'] !== null && $h['sitio'] !== '' ? $h['sitio'] : '(No sitio)';
        $sitios[$name] = survey_round_tally($sitios[$name] ?? $zero, $h);
        $total = survey_round_tally($total, $h);
    }
    ksort($sitios, SORT_NATURAL | SORT_FLAG_CASE);
    return ['as_of' => date('Y-m-d'), 'total' => $total, 'sitios' => $sitios];
}

/** "52 of 120 households (43%)". */
function survey_round_progress_text(int $surveyed, int $households): string
{
    $pct = $households > 0 ? (int) round($surveyed * 100 / $households) : 0;
    return number_format($surveyed) . ' of ' . number_format($households) . ' household' . ($households === 1 ? '' : 's') . ' (' . $pct . '%)';
}

/** @return string|null an error message for a round's name and dates, or null when they are fine */
function survey_round_validate(string $name, string $start, string $end): ?string
{
    if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
        return 'Please give the round a name between 3 and 100 characters, for example "DILG request 2026".';
    }
    $s = DateTime::createFromFormat('Y-m-d', $start);
    $e = DateTime::createFromFormat('Y-m-d', $end);
    if (!$s || $s->format('Y-m-d') !== $start || !$e || $e->format('Y-m-d') !== $end) {
        return 'Please choose a start date and a target end date.';
    }
    if ($e < $s) {
        return 'The target end date cannot be before the start date.';
    }
    return null;
}
