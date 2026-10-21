<?php
/**
 * Declarative filter engine for the reports: a page declares a spec, report_filters() reads $_GET and
 * returns the WHERE fragment, params, meta, chips and errors, and render_report_filters() draws the
 * form.
 * Types and their GET keys: select (<key>), range (<key>_min, <key>_max), daterange (<key>_from,
 * <key>_to), search (<key>), choice (<key>; each option carries a canned predicate via 'map' and
 * 'labels'), flag (<key>=1).
 * SAFETY: `column`, `columns` and the `map` / `sql` predicates are compile-time strings written in a
 * report's own spec, never user input, so they are interpolated. Only user VALUES go through ?
 * placeholders or are checked against the option whitelist. Never build a spec from request data.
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

    foreach ($settings['more'] ?? [] as $group => $more_keys) {   // filters kept under "More filters", flat or ['Group' => [keys]]
        foreach ((array) $more_keys as $more_key) {
            if (isset($spec[$more_key])) {
                $spec[$more_key]['more'] = true;
                $spec[$more_key]['group'] = is_string($group) ? $group : '';
            }
        }
    }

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
                $day = !empty($rule['datetime']) ? "DATE({$col})" : $col;
                if ($from !== null) {
                    $sql .= " AND {$day} >= ?";
                    $params[] = $from;
                }
                if ($to !== null) {
                    $sql .= " AND {$day} <= ?";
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
        <?php
        $primary = [];
        $more = [];
        foreach ($spec as $key => $rule) {
            if (!empty($rule['more'])) {
                $more[$key] = $rule;
            } else {
                $primary[$key] = $rule;
            }
        }
        $applied = [];
        foreach ($filters['chips'] ?? [] as $chip) {
            foreach ($chip['params'] as $name) {
                $applied[$name] = true;
            }
        }
        $more_on = [];
        $more_groups = [];
        foreach ($more as $key => $rule) {
            $more_groups[$rule['group'] ?? ''][$key] = $rule;
            foreach (report_filter_param_names($key, $rule) as $name) {
                if (isset($applied[$name])) {
                    $more_on[$key] = $rule['label'] ?? ucfirst(str_replace('_', ' ', $key));
                }
            }
        }
        $more_note = count($more_on) > 2 ? count($more_on) . ' on' : implode(', ', $more_on);
        ?>
        <?php foreach ($primary as $key => $rule): ?>
            <?php render_report_filter_control($key, $rule, $values); ?>
        <?php endforeach; ?>
        <?php if (!empty($filters['active'])): ?>
            <a href="<?= esc($action . ($filters['clear'] ? '?' . http_build_query($filters['clear']) : '')) ?>" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
        <?php if ($more): ?>
            <details class="report-more"<?= $more_on ? ' open' : '' ?>>
                <summary class="report-more__toggle">More filters<?= $more_on ? ' (' . esc($more_note) . ')' : '' ?></summary>
                <div class="report-more__body">
                    <?php foreach ($more_groups as $group => $group_rules): ?>
                        <div class="report-more__group"<?= $group !== '' ? ' role="group" aria-label="' . esc((string) $group) . '"' : '' ?>>
                            <?php if ($group !== ''): ?><p class="report-more__group-title"><?= esc((string) $group) ?></p><?php endif; ?>
                            <div class="report-more__controls">
                                <?php foreach ($group_rules as $key => $rule): ?>
                                    <?php render_report_filter_control($key, $rule, $values); ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>
    </form>
    <?php
}

/** The names of the GET parameters one filter reads. */
function report_filter_param_names(string $key, array $rule): array
{
    return match ($rule['type'] ?? 'select') {
        'range'     => [$key . '_min', $key . '_max'],
        'daterange' => [$key . '_from', $key . '_to'],
        default     => [$key],
    };
}

/** One filter control, in the markup the filter bar uses. */
function render_report_filter_control(string $key, array $rule, array $values): void
{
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
        <?php render_period_select('rf-' . $key . '-period', $label, $key . '_from', $key . '_to', $values[$key . '_from'] ?? '', $values[$key . '_to'] ?? ''); ?>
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

/** Ready-made periods for a date range: [label => [from, to]]. A week runs Monday to Sunday. */
function report_period_presets(): array
{
    $today = new DateTimeImmutable('today');
    $monday = $today->modify('monday this week');
    return [
        'Today'      => [$today->format('Y-m-d'), $today->format('Y-m-d')],
        'This week'  => [$monday->format('Y-m-d'), $monday->modify('+6 days')->format('Y-m-d')],
        'This month' => [$today->modify('first day of this month')->format('Y-m-d'), $today->modify('last day of this month')->format('Y-m-d')],
        'Last month' => [$today->modify('first day of last month')->format('Y-m-d'), $today->modify('last day of last month')->format('Y-m-d')],
        'This year'  => [$today->format('Y') . '-01-01', $today->format('Y') . '-12-31'],
        'Last year'  => [((int) $today->format('Y') - 1) . '-01-01', ((int) $today->format('Y') - 1) . '-12-31'],
    ];
}

/**
 * A Period list (All time, Today, This week, This month, This year, Custom range). The From and To dates
 * appear only for Custom range; assets/js/ui.js (initPeriodSelects) fills them for the others.
 */
function render_period_select(string $id, string $label, string $from_key, string $to_key, string $from, string $to): void
{
    $presets = report_period_presets();
    $selected = '';
    if ($from !== '' || $to !== '') {
        $selected = 'custom';
        foreach ($presets as $name => [$a, $b]) {
            if ($from === $a && $to === $b) {
                $selected = $name;
                break;
            }
        }
    }
    ?>
    <div class="form-group report-period" data-period>
        <label for="<?= esc($id) ?>"><?= esc($label) ?></label>
        <select id="<?= esc($id) ?>" class="form-select" data-period-select>
            <option value="">All time</option>
            <?php foreach ($presets as $name => [$a, $b]): ?>
                <option value="<?= esc($name) ?>" data-from="<?= esc($a) ?>" data-to="<?= esc($b) ?>"<?= $selected === $name ? ' selected' : '' ?>><?= esc($name) ?></option>
            <?php endforeach; ?>
            <option value="custom"<?= $selected === 'custom' ? ' selected' : '' ?>>Custom range</option>
        </select>
        <div class="report-filter-range" data-period-range<?= $selected === 'custom' ? '' : ' hidden' ?>>
            <input type="date" name="<?= esc($from_key) ?>" value="<?= esc($from) ?>" aria-label="<?= esc($label) ?> from">
            <span aria-hidden="true">&ndash;</span>
            <input type="date" name="<?= esc($to_key) ?>" value="<?= esc($to) ?>" aria-label="<?= esc($label) ?> to">
        </div>
    </div>
    <?php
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
