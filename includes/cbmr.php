<?php
/**
 * The quarterly Community Based Monitoring Report (docs/plans/CENSUS_FIELDS_PLAN.md 7.5): one per
 * calendar quarter, barangay-wide (no sitio breakdown, since small health counts by sitio could
 * identify a person). cbmr_layout() lays it out in the paper form's order.
 * - 'derived' lines are counted from the roster and FROZEN into frozen_data on submit. Never typed.
 * - 'typed' lines are totals the BHW enters.
 * - PRIVACY (RA 10173): health items are totals only. No named person's health data is ever stored.
 * Due cbmr_due_days (Barangay Settings) after the quarter ends; a later submission is flagged late,
 * not blocked.
 */

require_once __DIR__ . '/barangay-settings.php';

const CBMR_STATUS_DRAFT = 'Draft';
const CBMR_STATUS_SUBMITTED = 'Submitted';

/** Largest total a typed field accepts (a barangay never reaches it; it just stops typos like an extra digit run). */
const CBMR_TYPED_MAX = 99999;

/** @return array<int,string> quarter number => short month range */
function cbmr_quarter_months(): array
{
    return [1 => 'Jan to Mar', 2 => 'Apr to Jun', 3 => 'Jul to Sep', 4 => 'Oct to Dec'];
}

function cbmr_quarter_label(int $year, int $quarter): string
{
    return 'Q' . $quarter . ' ' . $year . ' (' . (cbmr_quarter_months()[$quarter] ?? '') . ')';
}

/** @return array{0:string,1:string} first and last day of the quarter, Y-m-d */
function cbmr_quarter_bounds(int $year, int $quarter): array
{
    $first_month = ($quarter - 1) * 3 + 1;
    $start = sprintf('%04d-%02d-01', $year, $first_month);
    $end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $first_month + 2)));
    return [$start, $end];
}

function cbmr_due_days(): int
{
    return max(1, (int) barangay_setting('cbmr_due_days'));
}

/** The day the report is due: the quarter's last day plus the due-days setting. */
function cbmr_due_date(int $year, int $quarter): string
{
    return date('Y-m-d', strtotime(cbmr_quarter_bounds($year, $quarter)[1] . ' +' . cbmr_due_days() . ' days'));
}

/** @return array{0:int,1:int} year, quarter of today (or of $today, Y-m-d) */
function cbmr_period_of(?string $today = null): array
{
    $t = strtotime($today ?? date('Y-m-d'));
    return [(int) date('Y', $t), (int) ceil((int) date('n', $t) / 3)];
}

/** @return array{0:int,1:int} the quarter before $year/$quarter */
function cbmr_previous_period(int $year, int $quarter): array
{
    return $quarter === 1 ? [$year - 1, 4] : [$year, $quarter - 1];
}

/** A draft opens on the quarter's first day: no report for a quarter that has not started. */
function cbmr_period_started(int $year, int $quarter, ?string $today = null): bool
{
    return cbmr_quarter_bounds($year, $quarter)[0] <= ($today ?? date('Y-m-d'));
}

/**
 * The form, in the paper form's order. Item shapes:
 *   ['section' => 'Title']
 *   ['type' => 'd'|'t', 'key' => ..., 'label' => ..., 'indent' => 0|1]
 * 'd' is counted from the roster, 't' is typed by the BHW.
 *
 * @return array<int,array<string,mixed>>
 */
function cbmr_layout(): array
{
    $d = static fn (string $key, string $label, int $indent = 0): array => ['type' => 'd', 'key' => $key, 'label' => $label, 'indent' => $indent];
    $t = static fn (string $key, string $label, int $indent = 0): array => ['type' => 't', 'key' => $key, 'label' => $label, 'indent' => $indent];

    return [
        ['section' => 'Population and housing'],
        $d('population', 'Total number of population'),
        $d('houses', 'Number of houses'),
        $d('families', 'Number of families'),

        ['section' => 'Toilet'],
        $d('toilet_sanitary', 'Houses with toilet: sanitary', 1),
        $d('toilet_unsanitary', 'Houses with toilet: unsanitary', 1),
        $d('toilet_none', 'Houses without toilet'),
        $d('toilet_unrecorded', 'Houses with no toilet information yet', 1),

        ['section' => 'Water supply source'],
        $d('water_safe', 'Safe water', 1),
        $d('water_followup', 'For follow-up', 1),
        $d('water_danger', 'Danger', 1),
        $d('water_unrecorded', 'Houses with no water information yet', 1),

        ['section' => 'Women of reproductive age and adolescents'],
        $d('mwra_total', 'Number of MWRA (15 to 49 years old)'),
        $d('mwra_male_single', 'Male, single', 1),
        $d('mwra_male_married', 'Male, married', 1),
        $d('mwra_female_single', 'Female, single', 1),
        $d('mwra_female_married', 'Female, married', 1),
        $d('adolescent_male', 'Number of adolescents (10 to 25 years old): male', 1),
        $d('adolescent_female', 'Number of adolescents (10 to 25 years old): female', 1),

        ['section' => 'Pregnant, post-partum and breastfeeding women'],
        $t('pregnant_total', 'Number of pregnant women'),
        $t('pregnant_prenatal', 'With prenatal check-up', 1),
        $t('pregnant_no_prenatal', 'Without prenatal check-up', 1),
        $t('pregnant_tt2plus', 'Given TT2 plus', 1),
        $t('pregnant_tt1', 'Given TT1 only', 1),
        $t('high_risk_women', 'Number of high-risk women'),
        $t('postpartum_mothers', 'Number of post-partum (PP) mothers'),
        $t('exclusive_bf', 'Number of mothers with exclusive breastfeeding (BF)'),
        $t('bf_mothers_0_2', 'Total number of BF mothers with 0 to 2 years old children'),

        ['section' => 'Family planning'],
        $t('fp_non_acceptors', 'Total number of non-family planning (FP) acceptors'),
        $t('fp_acceptors', 'Total number of FP acceptors'),
        $t('fp_pills', 'Pills', 1),
        $t('fp_dmpa', 'DMPA', 1),
        $t('fp_iud', 'IUD', 1),
        $t('fp_condom', 'Condom', 1),
        $t('fp_nfp_ovulation', 'NFP: ovulation method', 1),
        $t('fp_nfp_bbt', 'NFP: basal body temperature', 1),
        $t('fp_nfp_symptothermal', 'NFP: symptothermal', 1),
        $t('fp_btl', 'BTL', 1),
        $t('fp_vasectomy', 'Vasectomy', 1),
        $t('fp_current_users', 'Family planning users: current users'),
        $t('fp_drop_outs', 'Family planning users: drop-outs'),

        ['section' => 'Children 0 to 6 years old'],
        $d('child_0_11m_male', '0 to 11 months: male', 1),
        $d('child_0_11m_female', '0 to 11 months: female', 1),
        $d('child_1_5_male', '1 to 5 years old: male', 1),
        $d('child_1_5_female', '1 to 5 years old: female', 1),
        $d('child_6_male', '6 years old: male', 1),
        $d('child_6_female', '6 years old: female', 1),

        ['section' => 'Nutritional status'],
        $t('nut_normal_male', 'Normal: male', 1),
        $t('nut_normal_female', 'Normal: female', 1),
        $t('nut_low_male', 'Below normal, low: male', 1),
        $t('nut_low_female', 'Below normal, low: female', 1),
        $t('nut_vlow_male', 'Below normal, very low: male', 1),
        $t('nut_vlow_female', 'Below normal, very low: female', 1),
        $t('nut_above_male', 'Above normal: male', 1),
        $t('nut_above_female', 'Above normal: female', 1),

        ['section' => 'Immunization and deaths'],
        $t('fully_immunized', 'Number of fully immunized children'),
        $t('maternal_deaths', 'Number of maternal deaths'),
        $t('infant_deaths', 'Number of infant deaths'),

        ['section' => 'Garbage disposal'],
        $d('garbage_covered', 'Garbage with cover', 1),
        $d('garbage_uncovered', 'Garbage without cover', 1),
        $d('garbage_burn_truck', 'Burning / garbage truck', 1),
        $d('garbage_none', 'No garbage', 1),
        $d('garbage_unrecorded', 'Houses with no garbage information yet', 1),

        ['section' => 'Control of communicable diseases'],
        $t('tb_patients', 'Number of TB patients'),
        $t('tb_cured', 'Number of TB patients cured'),
    ];
}

/** @return string[] every typed key, in form order */
function cbmr_typed_keys(): array
{
    $keys = [];
    foreach (cbmr_layout() as $item) {
        if (($item['type'] ?? '') === 't') {
            $keys[] = $item['key'];
        }
    }
    return $keys;
}

/**
 * Clean the typed totals from a raw $_POST['typed'].
 *
 * A blank box is "not entered yet" (null): fine in a draft, but a report
 * cannot be submitted until every total is entered ($require_all), so a
 * forgotten line cannot go in as if it were zero.
 *
 * @return array{0: string[], 1: array<string,int|null>} [errors, values]
 */
function cbmr_validate_typed(array $post, bool $require_all): array
{
    $errors = [];
    $values = [];
    $labels = [];
    foreach (cbmr_layout() as $item) {
        if (($item['type'] ?? '') === 't') {
            $labels[$item['key']] = $item['label'];
        }
    }
    $raw = is_array($post['typed'] ?? null) ? $post['typed'] : [];

    foreach ($labels as $key => $label) {
        $v = trim((string) ($raw[$key] ?? ''));
        if ($v === '') {
            $values[$key] = null;
            if ($require_all) {
                $errors[] = '"' . $label . '" has no total yet. Enter 0 if there are none.';
            }
            continue;
        }
        if (!ctype_digit($v) || (int) $v > CBMR_TYPED_MAX) {
            $errors[] = '"' . $label . '" must be a whole number from 0 to ' . CBMR_TYPED_MAX . '.';
            $values[$key] = null;
            continue;
        }
        $values[$key] = (int) $v;
    }
    return [$errors, $values];
}

/**
 * The figures counted from the roster, as of today. Only ACTIVE residents
 * and non-archived households with at least one active member count.
 * Residents without a date of birth drop out of the age-based lines.
 *
 * @return array<string,int>
 */
function cbmr_derived(PDO $pdo): array
{
    $age = 'TIMESTAMPDIFF(YEAR, dob, CURDATE())';
    $months = 'TIMESTAMPDIFF(MONTH, dob, CURDATE())';
    $res = $pdo->query(
        "SELECT COUNT(*) AS population,
                COALESCE(SUM($age BETWEEN 15 AND 49), 0) AS mwra_total,
                COALESCE(SUM($age BETWEEN 15 AND 49 AND gender = 'Male' AND civil_status = 'Single'), 0) AS mwra_male_single,
                COALESCE(SUM($age BETWEEN 15 AND 49 AND gender = 'Male' AND civil_status = 'Married'), 0) AS mwra_male_married,
                COALESCE(SUM($age BETWEEN 15 AND 49 AND gender = 'Female' AND civil_status = 'Single'), 0) AS mwra_female_single,
                COALESCE(SUM($age BETWEEN 15 AND 49 AND gender = 'Female' AND civil_status = 'Married'), 0) AS mwra_female_married,
                COALESCE(SUM($age BETWEEN 10 AND 25 AND gender = 'Male'), 0) AS adolescent_male,
                COALESCE(SUM($age BETWEEN 10 AND 25 AND gender = 'Female'), 0) AS adolescent_female,
                COALESCE(SUM($months BETWEEN 0 AND 11 AND gender = 'Male'), 0) AS child_0_11m_male,
                COALESCE(SUM($months BETWEEN 0 AND 11 AND gender = 'Female'), 0) AS child_0_11m_female,
                COALESCE(SUM($months BETWEEN 12 AND 71 AND gender = 'Male'), 0) AS child_1_5_male,
                COALESCE(SUM($months BETWEEN 12 AND 71 AND gender = 'Female'), 0) AS child_1_5_female,
                COALESCE(SUM($months BETWEEN 72 AND 83 AND gender = 'Male'), 0) AS child_6_male,
                COALESCE(SUM($months BETWEEN 72 AND 83 AND gender = 'Female'), 0) AS child_6_female
         FROM resident_records
         WHERE archive IS NULL AND residency_status = 'Active'"
    )->fetch();

    $hh = $pdo->query(
        "SELECT COUNT(*) AS houses,
                COALESCE(SUM(fam), 0) AS families,
                COALESCE(SUM(toilet_type = 'Sanitary'), 0) AS toilet_sanitary,
                COALESCE(SUM(toilet_type = 'Unsanitary'), 0) AS toilet_unsanitary,
                COALESCE(SUM(toilet_type = 'No toilet'), 0) AS toilet_none,
                COALESCE(SUM(toilet_type IS NULL), 0) AS toilet_unrecorded,
                COALESCE(SUM(water_source = 'Safe'), 0) AS water_safe,
                COALESCE(SUM(water_source = 'For follow-up'), 0) AS water_followup,
                COALESCE(SUM(water_source = 'Danger'), 0) AS water_danger,
                COALESCE(SUM(water_source IS NULL), 0) AS water_unrecorded,
                COALESCE(SUM(garbage_disposal = 'With cover'), 0) AS garbage_covered,
                COALESCE(SUM(garbage_disposal = 'Without cover'), 0) AS garbage_uncovered,
                COALESCE(SUM(garbage_disposal IN ('Burning', 'Garbage truck')), 0) AS garbage_burn_truck,
                COALESCE(SUM(garbage_disposal = 'No garbage'), 0) AS garbage_none,
                COALESCE(SUM(garbage_disposal IS NULL), 0) AS garbage_unrecorded
         FROM (
             SELECT h.id, h.toilet_type, h.water_source, h.garbage_disposal, COUNT(DISTINCT r.family_no) AS fam
             FROM households h
             JOIN resident_records r ON r.household_id = h.id AND r.archive IS NULL AND r.residency_status = 'Active'
             WHERE h.archive IS NULL
             GROUP BY h.id, h.toilet_type, h.water_source, h.garbage_disposal
         ) x"
    )->fetch();

    $out = [];
    foreach (array_merge($res, $hh) as $k => $v) {
        $out[$k] = (int) $v;
    }
    return $out;
}

/**
 * Soft checks (never block a save or a submit): totals that should add up
 * but do not. Shown as notes so the BHW can recheck the logbook.
 *
 * @param array<string,int|null> $typed
 * @param array<string,int>      $derived
 * @return string[]
 */
function cbmr_consistency_notes(array $typed, array $derived): array
{
    $notes = [];
    $n = static fn (string $k): int => (int) ($typed[$k] ?? 0);
    $has = static fn (string ...$ks): bool => count(array_filter($ks, static fn ($k) => ($typed[$k] ?? null) !== null)) === count($ks);

    if ($has('pregnant_total', 'pregnant_prenatal', 'pregnant_no_prenatal')
        && $n('pregnant_prenatal') + $n('pregnant_no_prenatal') !== $n('pregnant_total')) {
        $notes[] = 'Pregnant women with and without a prenatal check-up (' . ($n('pregnant_prenatal') + $n('pregnant_no_prenatal'))
            . ') do not add up to the number of pregnant women (' . $n('pregnant_total') . ').';
    }

    $methods = ['fp_pills', 'fp_dmpa', 'fp_iud', 'fp_condom', 'fp_nfp_ovulation', 'fp_nfp_bbt', 'fp_nfp_symptothermal', 'fp_btl', 'fp_vasectomy'];
    if ($has('fp_acceptors', ...$methods)) {
        $sum = array_sum(array_map($n, $methods));
        if ($sum !== $n('fp_acceptors')) {
            $notes[] = 'The family planning methods add up to ' . $sum . ' but the total number of FP acceptors is ' . $n('fp_acceptors') . '.';
        }
    }

    $nutrition = ['nut_normal_male', 'nut_normal_female', 'nut_low_male', 'nut_low_female', 'nut_vlow_male', 'nut_vlow_female', 'nut_above_male', 'nut_above_female'];
    if ($has(...$nutrition)) {
        $children = ($derived['child_0_11m_male'] ?? 0) + ($derived['child_0_11m_female'] ?? 0) + ($derived['child_1_5_male'] ?? 0)
            + ($derived['child_1_5_female'] ?? 0) + ($derived['child_6_male'] ?? 0) + ($derived['child_6_female'] ?? 0);
        $sum = array_sum(array_map($n, $nutrition));
        if ($sum > $children) {
            $notes[] = 'The nutritional status totals add up to ' . $sum . ', more than the ' . $children . ' children aged 0 to 6 counted from the household roster.';
        }
    }
    return $notes;
}

/**
 * The quarterly report still to hand in: the most recently ENDED quarter,
 * if it has no submitted report. Drives the staff notification bell.
 *
 * @return array{year:int,quarter:int,due:string,overdue:bool}|null null when there is nothing to hand in
 */
function cbmr_pending_report(PDO $pdo, ?string $today = null): ?array
{
    $today = $today ?? date('Y-m-d');
    [$year, $quarter] = cbmr_previous_period(...cbmr_period_of($today));
    $stmt = $pdo->prepare("SELECT 1 FROM cbmr_reports WHERE report_year = ? AND report_quarter = ? AND status = ? AND archive IS NULL");
    $stmt->execute([$year, $quarter, CBMR_STATUS_SUBMITTED]);
    if ($stmt->fetchColumn()) {
        return null;
    }
    $due = cbmr_due_date($year, $quarter);
    return ['year' => $year, 'quarter' => $quarter, 'due' => $due, 'overdue' => $today > $due];
}

/**
 * The report as a table in the paper form's order. Counted lines show their
 * number; typed lines show the saved total, or (when $editable) a number box.
 *
 * @param array<string,int>      $derived, counted figures (live, or the frozen ones of a submitted report)
 * @param array<string,int|null> $typed    saved totals
 * @param array<string,mixed>    $old      raw posted 'typed' values after a failed save (win over $typed)
 * @param array<string,int|null> $previous last quarter's totals, shown as a hint under each box
 */
function render_cbmr_table(array $derived, array $typed, bool $editable, array $old = [], array $previous = []): void
{
    $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    ?>
    <table class="table-striped cbmr-table">
        <tbody>
        <?php foreach (cbmr_layout() as $item): ?>
            <?php if (isset($item['section'])): ?>
                <tr class="cbmr-section"><th colspan="2" scope="colgroup"><?= $e($item['section']) ?></th></tr>
                <?php continue; ?>
            <?php endif; ?>
            <?php
            $key = $item['key'];
            $indent = !empty($item['indent']);
            ?>
            <tr>
                <td class="<?= $indent ? 'cbmr-indent' : '' ?>"><?= $item['type'] === 't' && $editable
                    ? '<label for="typed_' . $e($key) . '">' . $e($item['label']) . '</label>'
                    : $e($item['label']) ?></td>
                <td class="cbmr-value">
                    <?php if ($item['type'] === 'd'): ?>
                        <?= number_format((int) ($derived[$key] ?? 0)) ?>
                    <?php elseif ($editable): ?>
                        <?php $shown = array_key_exists($key, $old) ? (string) $old[$key] : (isset($typed[$key]) ? (string) $typed[$key] : ''); ?>
                        <input type="number" class="form-input cbmr-input" id="typed_<?= $e($key) ?>" name="typed[<?= $e($key) ?>]"
                               min="0" max="<?= CBMR_TYPED_MAX ?>" step="1" inputmode="numeric" value="<?= $e($shown) ?>">
                        <?php if (isset($previous[$key])): ?><small class="cbmr-hint">last quarter: <?= number_format((int) $previous[$key]) ?></small><?php endif; ?>
                    <?php else: ?>
                        <?= isset($typed[$key]) ? number_format((int) $typed[$key]) : '<span class="text-muted">not entered</span>' ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}

/**
 * Combine a draft that was saved by someone else while you were editing it (a three-way merge by line).
 * $base is what your form showed when you opened it, $saved is what is saved now, $mine is what you
 * posted. A line only you changed keeps yours, a line only they changed keeps theirs, and a line both
 * changed differently is a conflict (your number is kept in the result, so you can decide).
 *
 * @param array<string,int|null> $base
 * @param array<string,int|null> $saved
 * @param array<string,int|null> $mine
 * @return array{0: array<string,int|null>, 1: array<int,array{label:string,saved:?int,mine:?int}>} [merged, conflicts]
 */
function cbmr_merge_typed(array $base, array $saved, array $mine): array
{
    $labels = [];
    foreach (cbmr_layout() as $item) {
        if (($item['type'] ?? '') === 't') {
            $labels[$item['key']] = $item['label'];
        }
    }
    $merged = [];
    $conflicts = [];
    foreach ($labels as $key => $label) {
        $b = $base[$key] ?? null;
        $s = $saved[$key] ?? null;
        $m = $mine[$key] ?? null;
        if ($m === $b) {
            $merged[$key] = $s;              // you did not touch it: keep what is saved now
        } elseif ($s === $b || $s === $m) {
            $merged[$key] = $m;              // only you changed it (or you both typed the same)
        } else {
            $merged[$key] = $m;              // both changed it differently
            $conflicts[] = ['label' => $label, 'saved' => $s, 'mine' => $m];
        }
    }
    return [$merged, $conflicts];
}

/** Who last saved this draft, and when: ['name' => ..., 'when' => ...], or null when it was never saved. */
function cbmr_last_saver(PDO $pdo, int $report_id): ?array
{
    $stmt = $pdo->prepare(
        "SELECT CONCAT_WS(' ', u.fname, u.lname) AS name, l.log_date AS `when`
         FROM user_logs l JOIN users u ON u.id = l.user_id
         WHERE l.description LIKE ? ORDER BY l.id DESC LIMIT 1"
    );
    $stmt->execute(['Saved CBMR #' . $report_id . ' draft%']);
    return $stmt->fetch() ?: null;
}

/** Last quarter's typed totals, or [] when there is no earlier report. @return array<string,int|null> */
function cbmr_previous_typed(PDO $pdo, int $year, int $quarter): array
{
    [$py, $pq] = cbmr_previous_period($year, $quarter);
    $stmt = $pdo->prepare('SELECT typed_data FROM cbmr_reports WHERE report_year = ? AND report_quarter = ? AND archive IS NULL');
    $stmt->execute([$py, $pq]);
    return json_decode((string) $stmt->fetchColumn(), true) ?: [];
}

/** The few styles the CBMR pages share. */
function cbmr_page_styles(): string
{
    return <<<'CSS'
.cbmr-table { width: 100%; max-width: 720px; }
.cbmr-section th { text-align: left; background: var(--color-surface-alt, rgba(127,127,127,.12)); padding-top: .9rem; }
.cbmr-indent { padding-left: 2rem; }
.cbmr-value { text-align: right; white-space: nowrap; width: 9rem; }
.cbmr-input { width: 7rem; text-align: right; }
.cbmr-hint { display: block; font-size: .75rem; opacity: .7; }
.cbmr-ready { border: 1px solid rgba(127,127,127,.4); border-radius: 10px; padding: .6rem .9rem; margin: 0 0 1rem; max-width: 720px; }
.cbmr-ready.is-ready { border-color: var(--color-success, #15803d); }
.cbmr-head { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: .25rem 1.5rem; margin: 0 0 1rem; max-width: 720px; }
.cbmr-head dt { font-size: .8rem; opacity: .7; margin: 0; }
.cbmr-head dd { margin: 0 0 .5rem; font-weight: 600; }
.cbmr-letterhead { text-align: center; margin-bottom: 1rem; display: none; }
.cbmr-badge { display: inline-block; padding: .1rem .55rem; border-radius: 999px; font-size: .8rem; font-weight: 600; border: 1px solid currentColor; }
.cbmr-badge--late { color: var(--color-danger, #b91c1c); }
.cbmr-badge--ok { color: var(--color-success, #15803d); }
@media print {
    .navbar, .sidebar, .hamburger, .no-print { display: none !important; }
    body { background: #fff !important; color: #000 !important; }
    .admin-container, .admin-layout, .main-content { display: block !important; padding: 0 !important; margin: 0 !important; background: #fff !important; overflow: visible !important; }
    .cbmr-letterhead { display: block; }
    .cbmr-table { max-width: none; font-size: 11px; border: 1px solid #000; }
    .cbmr-section th { background: #e5e7eb !important; color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    @page { margin: 1.5cm; }
}
CSS;
}
