<?php
/**
 * =====================================================================
 * CENSUS FIELDS  includes/census-fields.php
 * =====================================================================
 * 2026-10: the extra census details the paper promised and the system
 * lacked (docs/thesis/PAPER_VS_SYSTEM.md, section 5). One place for the
 * option lists, the validation and the shared form block, used by:
 *   - Resident Records (modules/admin/residents/)
 *   - the online survey and BHW intake (modules/resident/survey/,
 *     modules/admin/survey-review/), through includes/survey.php
 *   - the Vaccination and Employment reports (modules/admin/reports/)
 *
 * Columns on resident_records (NOT in the approved data dictionary
 * confirm with the adviser; scripts/migrate-census-fields.php):
 *   employment_status, educational_attainment, is_pwd, is_solo_parent,
 *   is_ofw, is_osy.
 *
 * PRIVACY (RA 10173): disability is sensitive personal information. The
 * PWD flag is a yes/no marker only (no disability type, no ID number),
 * is shown only to staff who can open Resident Records, and is never
 * printed on a document or shown on the resident portal.
 * =====================================================================
 */

/** resident_records.employment_status values. "Unemployed" means without work; students, retirees and homemakers are counted separately, not as unemployed. */
const EMPLOYMENT_STATUSES = ['Employed', 'Self-employed', 'Unemployed', 'Student', 'Retired', 'Homemaker'];

/** resident_records.educational_attainment values (highest level reached). */
const EDUCATION_LEVELS = [
    'No formal education',
    'Elementary',
    'High school',
    'Senior high school',
    'Vocational / technical',
    'College',
    'Postgraduate',
];

/** Yes/no sector flags on resident_records (TINYINT(1)): column => label. */
const SECTOR_FLAGS = [
    'is_pwd'         => 'Person with disability (PWD)',
    'is_solo_parent' => 'Solo parent',
    'is_ofw'         => 'Overseas Filipino worker (OFW)',
    'is_osy'         => 'Out-of-school youth',
];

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
    return ['employment_status' => 'Employment status', 'educational_attainment' => 'Educational attainment'] + SECTOR_FLAGS;
}

/** Value to store when a submission does not carry the field (old pending surveys). */
function census_extra_default(string $key): ?int
{
    return array_key_exists($key, SECTOR_FLAGS) ? 0 : null;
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
    if ($d['educational_attainment'] !== null && !in_array($d['educational_attainment'], EDUCATION_LEVELS, true)) {
        $errors[] = 'Please choose an educational attainment from the list.';
        $d['educational_attainment'] = null;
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
 * @param callable $val        fn(string $key): mixed  current value (same closure the form uses)
 * @param string   $group_attr extra attributes for each .form-group (the intake lays them out in a flex row)
 */
function render_census_extra_fields(callable $val, string $group_attr = ''): void
{
    $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    ?>
    <div class="form-group" <?= $group_attr ?>>
        <label for="employment_status">Employment status</label>
        <select id="employment_status" name="employment_status" class="form-select">
            <option value="">-- Select --</option>
            <?php foreach (EMPLOYMENT_STATUSES as $s): ?>
                <option value="<?= $e($s) ?>" <?= (string) $val('employment_status') === $s ? 'selected' : '' ?>><?= $e($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" <?= $group_attr ?>>
        <label for="educational_attainment">Highest education reached</label>
        <select id="educational_attainment" name="educational_attainment" class="form-select">
            <option value="">-- Select --</option>
            <?php foreach (EDUCATION_LEVELS as $s): ?>
                <option value="<?= $e($s) ?>" <?= (string) $val('educational_attainment') === $s ? 'selected' : '' ?>><?= $e($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" <?= $group_attr ?>>
        <span class="form-label">Tick any that apply</span>
        <?php foreach (SECTOR_FLAGS as $flag => $label): ?>
            <label class="check-row" style="display:flex; gap:var(--spacing-8); align-items:flex-start; font-weight:normal; cursor:pointer; margin-top:var(--spacing-8);">
                <input type="checkbox" name="<?= $e($flag) ?>" value="1" <?= !empty($val($flag)) && (string) $val($flag) !== '0' ? 'checked' : '' ?> style="margin-top:4px;">
                <span><?= $e($label) ?></span>
            </label>
        <?php endforeach; ?>
    </div>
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
    return ['type' => 'select', 'label' => 'Education', 'options' => EDUCATION_LEVELS];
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

