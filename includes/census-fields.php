<?php
/**
 * Option lists, validation and the shared form block for the census details: employment, education,
 * position in the family, family number, the sector flags and the CBMR household facilities. Used by
 * Resident Records, the survey and BHW intake (through includes/survey.php) and the reports.
 * - The columns are not in the approved data dictionary (scripts/migrations/migrate-census-fields.php,
 *   migrate-roster-fields.php); confirm with the adviser.
 * - One Head per household: household_head_conflict().
 * - PRIVACY (RA 10173): disability is sensitive. The PWD flag is a yes/no marker only, shown only to
 *   staff who can open Resident Records, and never printed on a document or shown on the portal.
 */

/** resident_records.employment_status values. "Unemployed" means without work; students, retirees and homemakers are counted separately, not as unemployed. */
const EMPLOYMENT_STATUSES = ['Employed', 'Self-employed', 'Unemployed', 'Student', 'Retired', 'Homemaker'];

/**
 * resident_records.educational_attainment values (highest level reached).
 * 2026-10-09: finished vs not finished is split, because ALS (the barangay
 * gives its teachers this list) needs to tell a dropout from a graduate.
 */
const EDUCATION_LEVELS = [
    'No formal education',
    'Elementary undergraduate',
    'Elementary graduate',
    'High school undergraduate',
    'High school graduate',
    'Senior high school undergraduate',
    'Senior high school graduate',
    'Vocational / technical',
    'College undergraduate',
    'College graduate',
    'Postgraduate',
];

/**
 * Values saved before the split above. They do not say whether the person
 * finished, so they are still accepted (never silently blanked) and shown on
 * a record that has one, but they are no longer offered as a new choice.
 */
const EDUCATION_LEGACY = ['Elementary', 'High school', 'Senior high school', 'College'];

/** resident_records.position_in_family: the barangay roster's "position in the family". One Head per household. */
const POSITION_LEVELS = ['Head', 'Spouse', 'Partner', 'Son', 'Daughter', 'Parent', 'Other relative'];

/** Most people a household's "usually live here" count can hold (households.usual_residents). */
const HOUSEHOLD_USUAL_RESIDENTS_MAX = 60;

/** Most families counted inside one household (resident_records.family_no, 1 = the first family). */
const FAMILY_NO_MAX = 9;

/** households.toilet_type / water_source / garbage_disposal: the CBMR household facts (docs/plans/CENSUS_FIELDS_PLAN.md 7.5). */
const HOUSEHOLD_TOILET_TYPES = ['Sanitary', 'Unsanitary', 'No toilet'];
const HOUSEHOLD_WATER_SOURCES = ['Safe', 'For follow-up', 'Danger'];
const HOUSEHOLD_GARBAGE_DISPOSALS = ['With cover', 'Without cover', 'Burning', 'Garbage truck', 'No garbage'];

/** Yes/no sector flags on resident_records (TINYINT(1)): column => label. */
const SECTOR_FLAGS = [
    'is_pwd'         => 'Person with disability (PWD)',
    'is_solo_parent' => 'Solo parent',
    'is_ofw'         => 'Overseas Filipino worker (OFW)',
    'is_osy'         => 'Out-of-school youth',
];

/** resident_records.vaccine_brand: the brand of the latest dose (the date is resident_records.vaccine_date). */
const VACCINE_BRANDS = [
    'Pfizer-BioNTech', 'Moderna', 'AstraZeneca', 'Sinovac', 'Sinopharm', 'Janssen (Johnson & Johnson)',
    'Gamaleya (Sputnik)', 'Novavax', 'Other',
];

/**
 * Date and brand of the latest dose. Both optional and only kept for a vaccinated status (1 to 3); for anyone else they are cleared.
 *
 * @return array{0: string[], 1: ?string, 2: ?string} [errors, date, brand]
 */
function vaccine_details_validate(?int $status, array $post): array
{
    $errors = [];
    $date = trim((string) ($post['vaccine_date'] ?? '')) ?: null;
    $brand = trim((string) ($post['vaccine_brand'] ?? '')) ?: null;
    if ($status === null || $status < 1) {
        return [[], null, null];
    }
    if ($date !== null) {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            $errors[] = 'The vaccination date is not a valid date.';
        } elseif ($dt > new DateTime()) {
            $errors[] = 'The vaccination date cannot be in the future.';
        } elseif ((int) $dt->format('Y') < 2020) {
            $errors[] = 'The vaccination date must be in 2020 or later.';
        }
    }
    if ($brand !== null && !in_array($brand, VACCINE_BRANDS, true)) {
        $errors[] = 'Please choose the vaccine brand from the list.';
    }
    return [$errors, $date, $brand];
}

/** resident_records.vaccination_status meaning (a plain INT 0-3; same labels Resident Records uses). */
const VACCINATION_LABELS = [
    0 => 'Not vaccinated',
    1 => 'Partially vaccinated',
    2 => 'Fully vaccinated',
    3 => 'Fully vaccinated + booster',
];

/**
 * The new columns, in display order, with their label. Also the keys the
 * survey carries (survey_field_labels() merges these in).
 *
 * @return array<string,string>
 */
function census_extra_labels(): array
{
    return [
        'employment_status'      => 'Employment status',
        'educational_attainment' => 'Educational attainment',
        'position_in_family'     => 'Role in the family',
        'family_no'              => 'Family number in the household',
    ] + SECTOR_FLAGS;
}

/** Value to store when a submission does not carry the field (old pending surveys): flags 0, first family 1, the rest NULL. */
function census_extra_default(string $key): ?int
{
    if ($key === 'family_no') {
        return 1;
    }
    return array_key_exists($key, SECTOR_FLAGS) ? 0 : null;
}

/** Education choices offered on a form: the current list, plus the record's own older value so editing never blanks it. */
function census_education_options(?string $current = null): array
{
    $options = EDUCATION_LEVELS;
    if ($current !== null && in_array($current, EDUCATION_LEGACY, true)) {
        $options[] = $current;
    }
    return $options;
}

/** Label for an older education value in a select (it does not say whether the person finished). */
function census_education_label(string $level): string
{
    return in_array($level, EDUCATION_LEGACY, true) ? $level . ' (older entry: please update)' : $level;
}

/**
 * One Head per household. Returns an error message when $position is Head
 * and a different ACTIVE resident of that household already is, else null.
 * Archived, deceased and moved-out residents do not count, so a household
 * can be handed to a new head.
 *
 * @param int|null $exclude_resident_id the resident being saved (not a conflict with themself)
 */
function household_head_conflict(PDO $pdo, ?int $household_id, ?string $position, ?int $exclude_resident_id = null): ?string
{
    if ($position !== 'Head' || $household_id === null || $household_id <= 0) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT firstname, lastname FROM resident_records
         WHERE household_id = ? AND position_in_family = 'Head' AND archive IS NULL
           AND residency_status = 'Active' AND (? IS NULL OR id <> ?)
         LIMIT 1"
    );
    $stmt->execute([$household_id, $exclude_resident_id, $exclude_resident_id]);
    $head = $stmt->fetch();
    if (!$head) {
        return null;
    }
    return 'This household already has a head (' . trim($head['firstname'] . ' ' . $head['lastname'])
        . '). A household has one head: change their position first, or choose another position.';
}

/** Cleaned value of a household facility field (toilet / water / garbage): in the list or NULL. */
function household_facility_value($raw, array $allowed, string $label, array &$errors): ?string
{
    $value = trim((string) $raw);
    if ($value === '') {
        return null;
    }
    if (!in_array($value, $allowed, true)) {
        $errors[] = "Please choose a {$label} from the list.";
        return null;
    }
    return $value;
}

/**
 * Validate the extra fields from a raw $_POST.
 *
 * @return array{0: string[], 1: array<string,int|string|null>} [errors, cleaned values]
 */
function census_extra_validate(array $post): array
{
    $errors = [];
    $d = [];

    $d['employment_status'] = trim((string) ($post['employment_status'] ?? '')) ?: null;
    if ($d['employment_status'] !== null && !in_array($d['employment_status'], EMPLOYMENT_STATUSES, true)) {
        $errors[] = 'Please choose an employment status from the list.';
        $d['employment_status'] = null;
    }

    $d['educational_attainment'] = trim((string) ($post['educational_attainment'] ?? '')) ?: null;
    if ($d['educational_attainment'] !== null
        && !in_array($d['educational_attainment'], EDUCATION_LEVELS, true)
        && !in_array($d['educational_attainment'], EDUCATION_LEGACY, true)) {
        $errors[] = 'Please choose an educational attainment from the list.';
        $d['educational_attainment'] = null;
    }

    $d['position_in_family'] = trim((string) ($post['position_in_family'] ?? '')) ?: null;
    if ($d['position_in_family'] !== null && !in_array($d['position_in_family'], POSITION_LEVELS, true)) {
        $errors[] = 'Please choose a role in the family from the list.';
        $d['position_in_family'] = null;
    }

    // Blank means the first family; 2+ is a second family living in the same household.
    $family_raw = trim((string) ($post['family_no'] ?? ''));
    $d['family_no'] = 1;
    if ($family_raw !== '') {
        if (!ctype_digit($family_raw) || (int) $family_raw < 1 || (int) $family_raw > FAMILY_NO_MAX) {
            $errors[] = 'The family must be a whole number from 1 to ' . FAMILY_NO_MAX . '.';
        } else {
            $d['family_no'] = (int) $family_raw;
        }
    }

    foreach (array_keys(SECTOR_FLAGS) as $flag) {
        $d[$flag] = !empty($post[$flag]) ? 1 : 0;
    }

    return [$errors, $d];
}

/** Is a sector checkbox ticked? A failed submit ($old not empty) wins over the saved row, so unticking and re-rendering stays unticked. */
function census_flag_checked(string $key, array $old, array $row): bool
{
    return $old ? !empty($old[$key]) : !empty($row[$key]);
}

/**
 * Human text for a value in the survey review comparison table.
 *
 * @param mixed $value
 */
/** How many active members of a household carry a sector flag (a SECTOR_FLAGS column), optionally leaving one resident out. */
function household_sector_count(PDO $pdo, int $household_id, string $flag, ?int $exclude_resident_id = null): int
{
    if (!array_key_exists($flag, SECTOR_FLAGS) || $household_id <= 0) {
        return 0;
    }
    $sql = "SELECT COUNT(*) FROM resident_records WHERE household_id = ? AND archive IS NULL AND residency_status = 'Active' AND $flag = 1";
    $params = [$household_id];
    if ($exclude_resident_id !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $exclude_resident_id;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/** "None" for zero, otherwise the number. */
function sector_count_label(int $count): string
{
    return $count === 0 ? 'None' : (string) $count;
}

function census_display_value(string $key, $value): string
{
    if (array_key_exists($key, SECTOR_FLAGS)) {
        return $value === null || $value === '' ? '' : ((int) $value === 1 ? 'Yes' : 'No');
    }
    return (string) ($value ?? '');
}

/**
 * The form block shared by the online survey and the BHW intake: two
 * selects and four tick boxes.
 *
 * @param callable $val        fn(string $key): mixed, current value (same closure the form uses)
 * @param string   $group_attr extra attributes for each .form-group (the intake lays them out in a flex row)
 */
function render_census_extra_fields(callable $val, string $group_attr = '', string $part = 'all', array $required = []): void
{
    $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    ?>
    <?php if ($part === 'all' || $part === 'work'): ?>
    <div class="form-group" <?= $group_attr ?>>
        <label for="employment_status">Employment status</label>
        <select id="employment_status" name="employment_status" class="form-select"<?= isset($required['employment_status']) ? ' data-required-from-age="' . (int) $required['employment_status'] . '"' : '' ?>>
            <option value="">-- Select --</option>
            <?php foreach (EMPLOYMENT_STATUSES as $s): ?>
                <option value="<?= $e($s) ?>" <?= (string) $val('employment_status') === $s ? 'selected' : '' ?>><?= $e($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" <?= $group_attr ?>>
        <label for="educational_attainment">Highest education reached<?= !empty($required['educational_attainment']) ? ' *' : '' ?></label>
        <select id="educational_attainment" name="educational_attainment" class="form-select"<?= !empty($required['educational_attainment']) ? ' required' : '' ?>>
            <option value="">-- Select --</option>
            <?php foreach (census_education_options((string) $val('educational_attainment') ?: null) as $s): ?>
                <option value="<?= $e($s) ?>" <?= (string) $val('educational_attainment') === $s ? 'selected' : '' ?>><?= $e(census_education_label($s)) ?></option>
            <?php endforeach; ?>
        </select>
        <small class="text-muted">The highest level reached. Choose &ldquo;undergraduate&rdquo; if they did not finish it.</small>
    </div>
    <?php endif; ?>
    <?php if ($part === 'all'): ?><div class="census-sub" <?= $group_attr ?>>Household</div><?php endif; ?>
    <?php if ($part === 'all' || $part === 'family'): ?>
    <div class="form-group" <?= $group_attr ?>>
        <?php $role_req = $required['position_in_family'] ?? false; ?>
        <label for="position_in_family">Role in the family<?= $role_req === true ? ' *' : '' ?></label>
        <select id="position_in_family" name="position_in_family" class="form-select"<?= $role_req === true ? ' required' : (is_string($role_req) ? ' data-required-with="' . $e($role_req) . '"' : '') ?>>
            <option value="">-- Select --</option>
            <?php foreach (POSITION_LEVELS as $s): ?>
                <option value="<?= $e($s) ?>" <?= (string) $val('position_in_family') === $s ? 'selected' : '' ?>><?= $e($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" <?= $group_attr ?>>
        <?php if ($part === 'family'): ?>
            <label for="family_no">Which family</label>
            <select id="family_no" name="family_no" class="form-select">
                <?php for ($n = 1; $n <= FAMILY_NO_MAX; $n++): ?>
                    <option value="<?= $n ?>" <?= (int) ((string) $val('family_no') !== '' ? $val('family_no') : 1) === $n ? 'selected' : '' ?>>Family <?= $n ?></option>
                <?php endfor; ?>
            </select>
            <small class="text-muted">Choose Family 2 only when a second family lives in the same household.</small>
        <?php else: ?>
            <label for="family_no">Family number in the household</label>
            <input type="number" id="family_no" name="family_no" class="form-input" min="1" max="<?= FAMILY_NO_MAX ?>" value="<?= $e((string) $val('family_no') !== '' ? $val('family_no') : '1') ?>">
            <small class="text-muted">1 unless a second family lives in the same household (then 2).</small>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($part === 'all'): ?><div class="census-sub" <?= $group_attr ?>>Do any of these apply to you?</div><?php endif; ?>
    <?php if ($part === 'all' || $part === 'sectors'): ?>
    <div class="census-checks" <?= $group_attr ?>>
        <?php foreach (SECTOR_FLAGS as $flag => $label): ?>
            <label class="check-row">
                <input type="checkbox" name="<?= $e($flag) ?>" value="1" <?= !empty($val($flag)) && (string) $val($flag) !== '0' ? 'checked' : '' ?>>
                <span><?= $e($label) ?></span>
            </label>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($part === 'all' || $part === 'family'): ?>
    <style>
        .census-sub { grid-column: 1 / -1; margin: var(--spacing-8) 0 var(--spacing-12); padding-top: var(--spacing-16); border-top: 1px solid var(--p-border, var(--color-border)); font-size: 15px; font-weight: var(--font-weight-bold); }
        .census-checks { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--spacing-8) var(--spacing-16); margin-bottom: var(--spacing-16); }
        @media (max-width: 700px) { .census-checks { grid-template-columns: minmax(0, 1fr); } }
        .census-checks .check-row { display: flex; align-items: center; gap: var(--spacing-12); min-height: 44px; margin: 0; padding: 0 var(--spacing-16); border: 1px solid var(--p-border, var(--color-border)); border-radius: var(--border-radius-md); background: var(--color-surface); font-weight: 500; cursor: pointer; }
        .census-checks .check-row input { flex: 0 0 auto; width: 22px; height: 22px; margin: 0; accent-color: var(--p-btn, var(--color-success)); }
        .census-checks .check-row:has(input:checked) { background: var(--alert-success-bg); border-color: var(--color-success); }
    </style>
    <?php endif; ?>
    <?php
}


/** Report filter: employment status (every status plus "Not recorded"). Needs includes/report-filters.php's choice type. */
function census_employment_filter(string $key = 'employment'): array
{
    $map = [];
    $labels = [];
    foreach (EMPLOYMENT_STATUSES as $status) {
        $map[$status] = "employment_status = '" . $status . "'";   // constants from EMPLOYMENT_STATUSES, never user input
        $labels[$status] = $status;
    }
    $map['unrecorded'] = 'employment_status IS NULL';
    $labels['unrecorded'] = 'Not recorded';
    return ['type' => 'choice', 'label' => 'Employment status', 'map' => $map, 'labels' => $labels];
}

/** Report filter: highest education reached. */
function census_education_filter(): array
{
    // Older, unsplit values stay filterable so those records are not hidden from a report.
    return ['type' => 'select', 'label' => 'Education', 'options' => array_merge(EDUCATION_LEVELS, EDUCATION_LEGACY)];
}

/** Report filter: one of the four sector markers (PWD, solo parent, OFW, out-of-school youth). */
function census_sector_filter(): array
{
    $map = [];
    $labels = [];
    foreach (SECTOR_FLAGS as $column => $label) {
        $map[$column] = $column . ' = 1';
        $labels[$column] = $label;
    }
    return ['type' => 'choice', 'label' => 'Sector', 'map' => $map, 'labels' => $labels];
}

const RELIGION_NONE = 'None';

const CENSUS_OTHER = '__other';
const NATIONALITY_FILIPINO = 'Filipino';
const NATIONALITY_DUAL = 'Dual citizen';
const NATIONALITY_DUAL_MAX = 34; // "Dual citizen (" and ")" take the rest of the 50 characters in resident_records.nationality

/** @return array{0: string, 1: string} [drop-down choice, text for the box under it] */
function census_nationality_split(string $value, string $typed = ''): array
{
    $value = trim($value);
    if ($value === CENSUS_OTHER || $value === NATIONALITY_DUAL) {
        return [$value, $typed];
    }
    if ($value === '' || $value === NATIONALITY_FILIPINO) {
        return [NATIONALITY_FILIPINO, ''];
    }
    if (preg_match('/^' . preg_quote(NATIONALITY_DUAL, '/') . ' \((.+)\)$/u', $value, $m)) {
        return [NATIONALITY_DUAL, $m[1]];
    }
    return [CENSUS_OTHER, $value];
}

/** @return array{0: string, 1: string} */
function census_religion_split(string $value, string $typed = ''): array
{
    $value = trim($value);
    if ($value === CENSUS_OTHER) {
        return [CENSUS_OTHER, $typed];
    }
    if ($value === '' || in_array($value, RELIGIONS, true)) {
        return [$value, ''];
    }
    return [CENSUS_OTHER, $value];
}

/**
 * Religion drop-down with "Other (please specify)": the census (resident) and the staff forms. A value that is no longer on the list
 * (an older record) shows under Other with its text, so editing the record does not blank it.
 */
function render_religion_select(string $value, string $typed = '', string $class = 'form-select', bool $required = true, bool $staff = false): void
{
    [$choice, $text] = census_religion_split($value, $typed);
    $who = $staff ? 'the' : 'your';
    ?>
    <select id="religion" name="religion" class="<?= esc($class) ?>"<?= $required ? ' required' : '' ?> data-req-msg="Choose <?= $who ?> religion." data-other-for="religion_other"
            data-other-hint="Type <?= $who ?> religion" data-other-msg="Type <?= $who ?> religion.">
        <option value="">-- Select --</option>
        <?php foreach (RELIGIONS as $r): ?>
            <option value="<?= esc($r) ?>" <?= $choice === $r ? 'selected' : '' ?>><?= esc($r) ?></option>
        <?php endforeach; ?>
        <option value="<?= CENSUS_OTHER ?>" <?= $choice === CENSUS_OTHER ? 'selected' : '' ?>>Other (please specify)</option>
    </select>
    <input type="text" id="religion_other" name="religion_other" class="form-input" maxlength="<?= INPUT_TEXT_MAX ?>" autocomplete="off"
           value="<?= esc($text) ?>" style="display:none; margin-top:var(--spacing-8);">
    <?php
}

/** Nationality drop-down: Filipino, Dual citizen (asks for the other citizenship) or Other (please specify). */
function render_nationality_select(string $value, string $typed = '', string $class = 'form-select'): void
{
    [$choice, $text] = census_nationality_split($value, $typed);
    ?>
    <select id="nationality" name="nationality" class="<?= esc($class) ?>" required data-req-msg="Choose your nationality." data-other-for="nationality_other"
            data-other-hint="Type your nationality" data-other-msg="Type your nationality.">
        <option value="<?= NATIONALITY_FILIPINO ?>" <?= $choice === NATIONALITY_FILIPINO ? 'selected' : '' ?>>Filipino</option>
        <option value="<?= NATIONALITY_DUAL ?>" <?= $choice === NATIONALITY_DUAL ? 'selected' : '' ?>>Dual citizen</option>
        <option value="<?= CENSUS_OTHER ?>" <?= $choice === CENSUS_OTHER ? 'selected' : '' ?>>Other (please specify)</option>
    </select>
    <input type="text" id="nationality_other" name="nationality_other" class="form-input" maxlength="<?= INPUT_TEXT_MAX ?>" autocomplete="off"
           value="<?= esc($text) ?>" style="display:none; margin-top:var(--spacing-8);"
           data-dual-hint="Your other citizenship, e.g. United States" data-dual-max="<?= NATIONALITY_DUAL_MAX ?>">
    <?php
}

/**
 * Turns the census drop-downs into the single text stored today: an "Other" choice becomes the typed text, and Dual citizen
 * becomes "Dual citizen (other citizenship)". Acts only when the form posted the matching *_other box, so staff forms that
 * still post plain text are untouched.
 *
 * @return array{0: array, 1: string[]} [post with religion and nationality resolved, errors]
 */
function census_resolve_other_choices(array $post): array
{
    $errors = [];
    if (array_key_exists('religion_other', $post) && trim((string) ($post['religion'] ?? '')) === CENSUS_OTHER) {
        $post['religion'] = trim((string) $post['religion_other']);
    }
    if (array_key_exists('nationality_other', $post)) {
        $choice = trim((string) ($post['nationality'] ?? ''));
        $typed = trim((string) $post['nationality_other']);
        if ($choice === CENSUS_OTHER) {
            $post['nationality'] = $typed;
        } elseif ($choice === NATIONALITY_DUAL) {
            if ($typed === '') {
                $errors[] = 'Enter your other citizenship.';
                $post['nationality'] = NATIONALITY_DUAL;
            } elseif (mb_strlen($typed) > NATIONALITY_DUAL_MAX) {
                $errors[] = 'Your other citizenship must be at most ' . NATIONALITY_DUAL_MAX . ' characters.';
            } else {
                $post['nationality'] = NATIONALITY_DUAL . ' (' . $typed . ')';
            }
        }
    }
    return [$post, $errors];
}

