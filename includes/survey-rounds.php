<?php
/**
 * =====================================================================
 * SURVEY ROUNDS  includes/survey-rounds.php
 * =====================================================================
 * The one-time household sweep a DILG request triggers
 * (docs/plans/CENSUS_FIELDS_PLAN.md section 7.8). The roster itself lives
 * permanently in the household and resident records; a ROUND is only a
 * wrapper around a campaign: a name, dates, Open / Closed, and which
 * households have been confirmed so far.
 *
 *   open     the Chairman or Secretary opens a round (one at a time)
 *   gather   BHWs survey door to door (BHW intake) and residents may submit
 *            on the portal as always; nothing about gathering changes
 *   mark     a household is MARKED surveyed once its roster has been
 *            confirmed as complete. Marking is explicit because a household
 *            whose roster did not change produces no survey submission
 *   close    the totals are FROZEN (aggregates only, no personal data) so
 *            the submission to DILG cannot change when residents are edited
 *            afterwards
 *
 * A round covers EVERY household. The households that count are the same
 * ones the Household Composition report and the CBMR count: non-archived
 * households with at least one active resident (includes/household-
 * composition.php). Households not visited keep their existing data.
 * =====================================================================
 */

require_once __DIR__ . '/household-composition.php';

const SURVEY_ROUND_OPEN = 'Open';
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

    foreach ($rows as &$r) {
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
