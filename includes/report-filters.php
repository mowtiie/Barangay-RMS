<?php
/**
 * =====================================================================
 * REPORT FILTERS  includes/report-filters.php
 * =====================================================================
 * Shared filter engine for the operational reports (modules/admin/
 * reports/). Before this, every report hand-rolled the same four things:
 * read $_GET, build the WHERE fragment + params, render the <select>s,
 * and hand the applied filters to report_meta(). Now a report declares a
 * spec and gets all of that back.
 *
 *   $filters = report_filters([
 *       'sitio' => ['type' => 'select', 'label' => 'Sitio / Purok',
 *                   'options' => $sitio_options],
 *       'age'   => ['type' => 'range', 'label' => 'Age',
 *                   'column' => 'TIMESTAMPDIFF(YEAR, dob, CURDATE())'],
 *   ]);
 *
 *   $where  = "archive IS NULL AND residency_status = 'Active'" . $filters['sql'];
 *   $params = $filters['params'];
 *   ... run the query ...
 *   $meta = report_meta('Population Report', $filters['meta'], count($rows));
 *   ... in the page body ...
 *   render_report_filters('population.php', $filters);
 *
 * FILTER TYPES
 *   select     exact match on a column.
 *              ['options' => list|assoc, 'column' => sql col (default: key)]
 *              GET: <key>
 *   range      numeric min / max over an expression.
 *              ['column' => 'expr']              GET: <key>_min, <key>_max
 *   daterange  from / to over a DATE column.
 *              ['column' => 'col']               GET: <key>_from, <key>_to
 *   search     case-insensitive LIKE across one or more columns.
 *              ['columns' => ['a', 'b']]         GET: <key>
 *   choice     dropdown where each option carries a canned SQL predicate.
 *              ['map' => ['65-69' => 'age BETWEEN 65 AND 69', ...],
 *               'labels' => ['65-69' => '65 to 69']]   GET: <key>
 *   flag       checkbox that appends a canned SQL predicate when ticked.
 *              ['sql' => 'expr']                 GET: <key>=1
 *
 * SAFETY  the same rule as includes/list-controls.php's ORDER BY builder:
 * `column`, `columns`, and the `map` / `sql` predicates are COMPILE-TIME
 * strings written in a report's own spec array, never user input, so they
 * are interpolated directly. Only the VALUES a user types or picks go
 * through `?` placeholders (select / range / daterange / search) or are
 * checked against the option whitelist (choice / flag).
 * =====================================================================
 */

/**
 * Parse $_GET against a filter spec.
 *
 * @param array<string, array> $spec  key => rule (see the file header)
 * @return array{
 *   sql: string, params: list<scalar>, meta: array<string,string>,
 *   active: bool, spec: array, values: array<string,string>
 * }
 */
function report_filters(array $spec, array $settings = []): array
{
    $sql = '';
    $params = [];
    $meta = [];
    $values = [];
    $active = false;
    $chips = [];   // one removable chip per applied filter: ['text' => 'Gender: Female', 'params' => ['gender']]
    $errors = [];  // problems with what the user typed (a reversed range), shown above the table

    foreach ($spec as $key => $rule) {
        $type  = $rule['type'] ?? 'select';
        $label = $rule['label'] ?? ucfirst(str_replace('_', ' ', $key));

        switch ($type) {
            case 'select':
                $opts = report_filter_option_values($rule['options'] ?? []);
                $val  = trim((string) ($_GET[$key] ?? ''));
                $values[$key] = $val;
                if ($val !== '' && in_array($val, $opts, true)) {
                    $col = $rule['column'] ?? $key;
                    $sql .= " AND {$col} = ?";
                    $params[] = $val;
                    $meta[$label] = report_filter_option_label($rule['options'] ?? [], $val);
                    $chips[] = ['text' => $label . ': ' . $meta[$label], 'params' => [$key]];
                    $active = true;
                }
                break;

            case 'range':
                $col = $rule['column'] ?? $key;
                $min = report_filter_int($_GET[$key . '_min'] ?? null);
                $max = report_filter_int($_GET[$key . '_max'] ?? null);
                $values[$key . '_min'] = $min === null ? '' : (string) $min;
                $values[$key . '_max'] = $max === null ? '' : (string) $max;
                if ($min !== null && $max !== null && $min > $max) {
                    $errors[] = $label . ': the minimum (' . $min . ') is higher than the maximum (' . $max . '), so this filter was not applied.';
                    $min = $max = null;
                }
                if ($min !== null) {
                    $sql .= " AND {$col} >= ?";
                    $params[] = $min;
                }
                if ($max !== null) {
                    $sql .= " AND {$col} <= ?";
                    $params[] = $max;
                }
                if ($min !== null || $max !== null) {
                    $meta[$label] = report_filter_range_label($min, $max);
                    $chips[] = ['text' => $label . ': ' . $meta[$label], 'params' => [$key . '_min', $key . '_max']];
                    $active = true;
                }
                break;

            case 'daterange':
                $col  = $rule['column'] ?? $key;
                $from = report_filter_date($_GET[$key . '_from'] ?? null);
                $to   = report_filter_date($_GET[$key . '_to'] ?? null);
                $values[$key . '_from'] = $from ?? '';
                $values[$key . '_to']   = $to ?? '';
                if ($from !== null && $to !== null && $from > $to) {
                    $errors[] = $label . ': the start date is after the end date, so this filter was not applied.';
                    $from = $to = null;
                }
                if ($from !== null) {
                    $sql .= " AND {$col} >= ?";
                    $params[] = $from;
                }
                if ($to !== null) {
                    $sql .= " AND {$col} <= ?";
                    $params[] = $to;
                }
                if ($from !== null || $to !== null) {
                    $meta[$label] = report_filter_daterange_label($from, $to);
                    $chips[] = ['text' => $label . ': ' . $meta[$label], 'params' => [$key . '_from', $key . '_to']];
                    $active = true;
                }
                break;

            case 'search':
                $cols = $rule['columns'] ?? [$key];
                $val  = mb_substr(trim((string) ($_GET[$key] ?? '')), 0, 100);
                $values[$key] = $val;
                if ($val !== '') {
                    $like = '%' . report_filter_like_escape($val) . '%';
                    $ors  = [];
                    foreach ($cols as $c) {
                        $ors[] = "{$c} LIKE ?";
                        $params[] = $like;
                    }
                    $sql .= ' AND (' . implode(' OR ', $ors) . ')';
                    $meta[$label] = '"' . $val . '"';
                    $chips[] = ['text' => $label . ': ' . $meta[$label], 'params' => [$key]];
                    $active = true;
                }
                break;

            case 'choice':
                $map = $rule['map'] ?? [];
                $val = trim((string) ($_GET[$key] ?? ''));
                $values[$key] = $val;
                if ($val !== '' && isset($map[$val])) {
                    $sql .= ' AND (' . $map[$val] . ')';
                    $meta[$label] = $rule['labels'][$val] ?? $val;
                    $chips[] = ['text' => $label . ': ' . $meta[$label], 'params' => [$key]];
                    $active = true;
                }
                break;

            case 'flag':
                $on = (($_GET[$key] ?? '') === '1');
                $values[$key] = $on ? '1' : '';
                if ($on && !empty($rule['sql'])) {
                    $sql .= ' AND (' . $rule['sql'] . ')';
                    $meta[$label] = 'Yes';
                    $chips[] = ['text' => $label, 'params' => [$key]];
                    $active = true;
                }
                break;
        }
    }

    return [
        'sql'    => $sql,
        'params' => $params,
        'meta'   => $meta,
        'active' => $active,
        'spec'   => $spec,
        'values' => $values,
        'chips'  => $chips,
        'errors' => $errors,
        'clear'  => $settings['clear_params'] ?? [],   // params a "Clear" should set to a value (e.g. ['employment' => '']) instead of dropping
    ];
}

/**
 * Render the .report-toolbar <form> for a spec. Call in the page body,
 * after report_filters(). $action is the report's own filename.
 */
function render_report_filters(string $action, array $filters): void
{
    $spec   = $filters['spec'] ?? [];
    $values = $filters['values'] ?? [];
    if (!$spec) {
        return;
    }
    ?>
    <?php foreach ($filters['errors'] ?? [] as $problem): ?>
        <div class="alert alert-error no-print" role="alert"><?= esc($problem) ?></div>
    <?php endforeach; ?>
    <form method="get" action="<?= esc($action) ?>" class="report-toolbar no-print" data-autosubmit>
        <?php report_filters_keep_view(); ?>
        <?php foreach ($spec as $key => $rule): ?>
            <?php
            $type  = $rule['type'] ?? 'select';
            $label = $rule['label'] ?? ucfirst(str_replace('_', ' ', $key));
            ?>
            <?php if ($type === 'select' || $type === 'choice'): ?>
                <div class="form-group">
                    <label for="rf-<?= esc($key) ?>"><?= esc($label) ?></label>
                    <select id="rf-<?= esc($key) ?>" name="<?= esc($key) ?>" class="form-select">
                        <option value="">All</option>
                        <?php foreach (report_filter_render_options($rule) as $ov => $ol): ?>
                            <option value="<?= esc((string) $ov) ?>" <?= (string) ($values[$key] ?? '') === (string) $ov ? 'selected' : '' ?>>
                                <?= esc($ol) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php elseif ($type === 'range'): ?>
                <div class="form-group" role="group" aria-labelledby="rf-<?= esc($key) ?>-label">
                    <span class="form-label" id="rf-<?= esc($key) ?>-label"><?= esc($label) ?></span>
                    <div class="report-filter-range">
                        <input type="number" name="<?= esc($key) ?>_min" min="0" max="150" inputmode="numeric"
                               placeholder="min" value="<?= esc($values[$key . '_min'] ?? '') ?>"
                               aria-label="<?= esc($label) ?>  minimum">
                        <span aria-hidden="true">&ndash;</span>
                        <input type="number" name="<?= esc($key) ?>_max" min="0" max="150" inputmode="numeric"
                               placeholder="max" value="<?= esc($values[$key . '_max'] ?? '') ?>"
                               aria-label="<?= esc($label) ?>  maximum">
                    </div>
                </div>
            <?php elseif ($type === 'daterange'): ?>
                <div class="form-group" role="group" aria-labelledby="rf-<?= esc($key) ?>-label">
                    <span class="form-label" id="rf-<?= esc($key) ?>-label"><?= esc($label) ?></span>
                    <div class="report-filter-range">
                        <input type="date" name="<?= esc($key) ?>_from" value="<?= esc($values[$key . '_from'] ?? '') ?>"
                               aria-label="<?= esc($label) ?>  from">
                        <span aria-hidden="true">&ndash;</span>
                        <input type="date" name="<?= esc($key) ?>_to" value="<?= esc($values[$key . '_to'] ?? '') ?>"
                               aria-label="<?= esc($label) ?>  to">
                    </div>
                </div>
            <?php elseif ($type === 'search'): ?>
                <div class="form-group">
                    <label for="rf-<?= esc($key) ?>"><?= esc($label) ?></label>
                    <input type="text" id="rf-<?= esc($key) ?>" name="<?= esc($key) ?>" class="form-input"
                           value="<?= esc($values[$key] ?? '') ?>"
                           placeholder="<?= esc($rule['placeholder'] ?? '') ?>">
                </div>
            <?php elseif ($type === 'flag'): ?>
                <div class="form-group report-filter-flag">
                    <label>
                        <input type="checkbox" name="<?= esc($key) ?>" value="1" <?= ($values[$key] ?? '') === '1' ? 'checked' : '' ?>>
                        <?= esc($label) ?>
                    </label>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
        <button type="submit" class="btn btn-primary">Apply Filters</button>
        <?php if (!empty($filters['active'])): ?>
            <a href="<?= esc($action . ($filters['clear'] ? '?' . http_build_query($filters['clear']) : '')) ?>" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
    </form>
    <?php
}

/**
 * Distinct non-empty values of $column (for a data-driven `select`, e.g.
 * the Sitio and Precinct dropdowns). $table / $column / $where are code
 * constants  never user input.
 *
 * @return string[]
 */
function report_distinct_options(PDO $pdo, string $table, string $column, string $where): array
{
    $sql = "SELECT DISTINCT {$column} AS v
              FROM {$table}
             WHERE {$where} AND {$column} IS NOT NULL AND {$column} <> ''
             ORDER BY {$column}";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

// ---------------------------------------------------------------------
// internals
// ---------------------------------------------------------------------

/** Submittable values of an options list (list => itself; assoc => keys). */
function report_filter_option_values(array $options): array
{
    if ($options === []) {
        return [];
    }
    return array_is_list($options) ? $options : array_map('strval', array_keys($options));
}

/** Human label for a chosen option value (assoc => its label; list => itself). */
function report_filter_option_label(array $options, string $value): string
{
    if (!array_is_list($options) && isset($options[$value])) {
        return (string) $options[$value];
    }
    return $value;
}

/** value => label pairs for rendering a select / choice control. */
function report_filter_render_options(array $rule): array
{
    if (($rule['type'] ?? 'select') === 'choice') {
        $out = [];
        foreach (array_keys($rule['map'] ?? []) as $k) {
            $out[$k] = $rule['labels'][$k] ?? $k;
        }
        return $out;
    }
    $options = $rule['options'] ?? [];
    if ($options === []) {
        return [];
    }
    if (array_is_list($options)) {
        return array_combine($options, $options);
    }
    return $options;
}

/** A non-negative integer in 0..150, or null. */
function report_filter_int($raw): ?int
{
    if ($raw === null || $raw === '' || !is_numeric($raw)) {
        return null;
    }
    $n = (int) $raw;
    return ($n >= 0 && $n <= 150) ? $n : null;
}

/** A valid YYYY-MM-DD string, or null. */
function report_filter_date($raw): ?string
{
    $raw = trim((string) ($raw ?? ''));
    if ($raw === '') {
        return null;
    }
    $d = DateTime::createFromFormat('Y-m-d', $raw);
    return ($d && $d->format('Y-m-d') === $raw) ? $raw : null;
}

/** Escape a value for a LIKE pattern (so a typed % or _ is literal). */
function report_filter_like_escape(string $v): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v);
}

/* These strings land in report_meta()'s plain-text "Filters applied"
   line (CSV cell + esc()'d HTML), so keep them ASCII  no entities. */
function report_filter_range_label(?int $min, ?int $max): string
{
    if ($min !== null && $max !== null) {
        return $min . ' to ' . $max;
    }
    if ($min !== null) {
        return $min . ' and up';
    }
    return 'up to ' . $max;
}

function report_filter_daterange_label(?string $from, ?string $to): string
{
    if ($from !== null && $to !== null) {
        return format_date($from) . ' to ' . format_date($to);
    }
    if ($from !== null) {
        return 'from ' . format_date($from);
    }
    return 'until ' . format_date($to);
}

/**
 * Hidden inputs that carry the chosen sort and optional columns through a
 * filter change (the filter form is a GET form, so anything not in it would
 * be dropped and the report would jump back to its default order).
 */
function report_filters_keep_view(): void
{
    foreach (['sort', 'dir', 'layout'] as $k) {   // layout: Household Composition's By sitio / Each household
        if (isset($_GET[$k]) && is_scalar($_GET[$k]) && $_GET[$k] !== '') {
            echo '<input type="hidden" name="' . esc($k) . '" value="' . esc((string) $_GET[$k]) . '">';
        }
    }
    foreach ((array) ($_GET['show'] ?? []) as $name) {
        if (is_scalar($name) && $name !== '') {
            echo '<input type="hidden" name="show[]" value="' . esc((string) $name) . '">';
        }
    }
}

/** A name box: matches "First Last", "Last First", or a bit of either. */
function report_name_search_filter(): array
{
    return [
        'type'        => 'search',
        'label'       => 'Name',
        'placeholder' => 'First or last name',
        'columns'     => ["CONCAT_WS(' ', firstname, midname, lastname)", "CONCAT_WS(' ', lastname, firstname, midname)"],
    ];
}

/** Age brackets as a dropdown. $age_expr is the report's own SQL age expression (compile-time text). */
function report_age_band_filter(string $age_expr): array
{
    return [
        'type'   => 'choice',
        'label'  => 'Age group',
        'map'    => [
            'under5' => "$age_expr < 5",
            'child'  => "$age_expr BETWEEN 5 AND 12",
            'teen'   => "$age_expr BETWEEN 13 AND 17",
            'adult'  => "$age_expr BETWEEN 18 AND 59",
            'senior' => "$age_expr >= 60",
        ],
        'labels' => ['under5' => 'Under 5', 'child' => '5 to 12', 'teen' => '13 to 17', 'adult' => '18 to 59', 'senior' => '60 and above'],
    ];
}

/** Voter status as a dropdown that counts both spellings the system has used. */
function report_voter_status_filter(): array
{
    return [
        'type'   => 'choice',
        'label'  => 'Voter Status',
        'map'    => [
            'Voter'     => "voter_status IN ('Voter', 'Registered')",
            'Non-Voter' => "voter_status IN ('Non-Voter', 'Not Registered')",
        ],
        'labels' => ['Voter' => 'Voter (Registered)', 'Non-Voter' => 'Non-Voter (Not Registered)'],
    ];
}
