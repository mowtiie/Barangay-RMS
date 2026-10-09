<?php
/**
 * =====================================================================
 * PLACE OF BIRTH  includes/place-of-birth.php
 * =====================================================================
 * 2026-10, per adviser: the single free-text "Place of birth" field is
 * split into two  City/Municipality (free text) and Province (picked
 * from PH_PROVINCES in includes/constants.php)  on every record that
 * had it: resident_records, document_request, officials_staffs (columns
 * pob_city / pob_province, replacing `pob`), plus the survey's
 * submitted_data JSON (keys pob_city / pob_province).
 *
 * One helper set for all six forms (Resident Records, Officials, staff
 * + resident Document Request, resident Survey, BHW intake) so the
 * rules and the markup can't drift between them. Both fields stay
 * optional, as the old one was.
 *
 * Picking a province suggests its cities/municipalities in the City field
 * (initPlaceOfBirth() in assets/js/ui.js, data in assets/data/ph-cities.json,
 * built from the PSGC 2023 list). The City stays free text: the suggestions
 * are a convenience, so a place missing from the list can still be typed.
 *
 * Auto-loaded by includes/init.php.
 * =====================================================================
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/helpers.php'; // esc()

const POB_CITY_MAX = 100;

/**
 * Validates the two posted fields.
 *
 * @return array{0: string[], 1: ?string, 2: ?string} [errors, city, province]
 */
function pob_validate(array $post): array
{
    $errors = [];
    $city = trim((string) ($post['pob_city'] ?? ''));
    $province = trim((string) ($post['pob_province'] ?? ''));

    if (mb_strlen($city) > POB_CITY_MAX) {
        $errors[] = 'City/municipality of birth must be at most ' . POB_CITY_MAX . ' characters.';
    }
    if ($province !== '' && !in_array($province, PH_PROVINCES, true)) {
        $errors[] = 'Please choose the province of birth from the list.';
    }

    return [$errors, $city !== '' ? $city : null, $province !== '' ? $province : null];
}

/** "Lian, Batangas" for display; handles either half missing, and abroad. */
function pob_format(?string $city, ?string $province): string
{
    $city = trim((string) $city);
    $province = trim((string) $province);
    if ($province === POB_PROVINCE_ABROAD) {
        return $city !== '' ? "{$city} (outside the Philippines)" : 'Outside the Philippines';
    }
    return implode(', ', array_filter([$city, $province], fn ($p) => $p !== ''));
}

/**
 * Outputs the City + Province form groups. $group_attrs is copied onto
 * each wrapper so it slots into whichever row layout the host form uses
 * (e.g. 'style="flex:1; min-width:160px;"').
 *
 * $opts (all optional, used by the resident survey):
 *   'hint'             text shown under the City field (what the question means)
 *   'default_province' province pre-selected when the record has none yet
 *   'home_city'        city listed first in the suggestions when the chosen
 *                      province is the default_province (this barangay's town)
 */
function render_pob_fields(?string $city, ?string $province, string $group_attrs = '', array $opts = []): void
{
    $city = (string) $city;
    $province = (string) $province;
    if ($province === '' && $city === '' && isset($opts['default_province']) && in_array($opts['default_province'], PH_PROVINCES, true)) {
        $province = $opts['default_province'];
    }
    // A stored value that isn't in the list (shouldn't happen after the
    // migration, but never silently blank a record on edit) is shown as
    // its own option; saving it then asks the user to pick a listed one.
    $legacy = $province !== '' && !in_array($province, PH_PROVINCES, true);
    ?>
    <div class="form-group" <?= $group_attrs ?>>
        <label for="pob_city">City/Municipality of birth</label>
        <input type="text" id="pob_city" name="pob_city" class="form-input" list="pob_city_list" autocomplete="off"
               data-cities-url="<?= esc(BASE_URL . '/assets/data/ph-cities.json') ?>"
               <?php if (!empty($opts['home_city']) && !empty($opts['default_province'])): ?>data-home-city="<?= esc($opts['home_city']) ?>" data-home-province="<?= esc($opts['default_province']) ?>"<?php endif; ?>
               maxlength="<?= POB_CITY_MAX ?>" value="<?= esc($city) ?>" placeholder="e.g. Lian">
        <datalist id="pob_city_list"></datalist>
        <?php if (!empty($opts['hint'])): ?><span class="form-help"><?= esc($opts['hint']) ?></span><?php endif; ?>
    </div>
    <div class="form-group" <?= $group_attrs ?>>
        <label for="pob_province">Province of birth</label>
        <select id="pob_province" name="pob_province" class="form-select">
            <option value="">Select province...</option>
            <?php if ($legacy): ?>
                <option value="<?= esc($province) ?>" selected><?= esc($province) ?> (not in list — please re-select)</option>
            <?php endif; ?>
            <?php foreach (PH_PROVINCES as $p): ?>
                <option value="<?= esc($p) ?>" <?= $p === $province ? 'selected' : '' ?>><?= esc($p) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php
}

/**
 * Best-effort split of an old single-field value, used ONLY by
 * scripts/migrations/migrate-split-place-of-birth.php:
 *   "Lian, Batangas"           -> ['Lian', 'Batangas']
 *   "Batangas, Philippines"    -> [null, 'Batangas']   (trailing country dropped)
 *   "Batangas"                 -> [null, 'Batangas']   (a lone province name)
 *   "Calaca City"              -> ['Calaca City', null] (unknown -> city, staff can fix)
 *   "Tokyo, Japan"             -> ['Tokyo, Japan', 'Outside the Philippines']
 * Province matches are case-insensitive and returned in PH_PROVINCES' spelling.
 *
 * @return array{0: ?string, 1: ?string} [city, province]
 */
function pob_split_legacy(?string $pob): array
{
    $parts = array_values(array_filter(array_map('trim', explode(',', (string) $pob)), fn ($p) => $p !== ''));
    if (!$parts) {
        return [null, null];
    }

    if (count($parts) > 1 && preg_match('/^(philippines|phils?\.?|ph)$/i', end($parts))) {
        array_pop($parts);
    }

    $match = function (string $s): ?string {
        $s = preg_replace('/\s+province$/i', '', $s);
        if (strcasecmp($s, 'Metro Manila') === 0 || strcasecmp($s, 'NCR') === 0) {
            return 'Metro Manila';
        }
        foreach (PH_PROVINCES as $p) {
            if ($p !== POB_PROVINCE_ABROAD && strcasecmp($p, $s) === 0) {
                return $p;
            }
        }
        return null;
    };

    $province = $match(end($parts));
    if ($province !== null) {
        array_pop($parts);
        return [$parts ? implode(', ', $parts) : null, $province];
    }

    // Two+ parts but the last isn't a PH province: most likely "City, Country" abroad.
    if (count($parts) > 1) {
        return [implode(', ', $parts), POB_PROVINCE_ABROAD];
    }
    return [$parts[0], null];
}
