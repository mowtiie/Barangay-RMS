<?php
/**
 * Place of birth is stored as two fields everywhere it appears (shown to people as one "Place of Birth"): City/Municipality (free text) and Province (a
 * pick from PH_PROVINCES), on resident_records, document_request and officials_staffs (pob_city /
 * pob_province) and in the survey JSON. One helper set serves all six forms so the rules and markup
 * cannot drift. Both stay optional.
 * Picking a province suggests its cities (initPlaceOfBirth() in assets/js/ui.js, data in
 * assets/data/ph-cities.json from PSGC 2023); the City stays free text so a place missing from the
 * list can still be typed.
 * Auto-loaded by init.php.
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/helpers.php'; // esc()

const POB_CITY_MAX = 100;

/**
 * Validates the two posted fields.
 *
 * @return array{0: string[], 1: ?string, 2: ?string} [errors, city, province]
 */
function pob_validate(array $post, bool $required = false): array
{
    $errors = [];
    $city = trim((string) ($post['pob_city'] ?? ''));
    $province = trim((string) ($post['pob_province'] ?? ''));

    if (mb_strlen($city) > POB_CITY_MAX) {
        $errors[] = 'Place of Birth (city or municipality) must be at most ' . POB_CITY_MAX . ' characters.';
    }
    if ($province !== '' && !in_array($province, PH_PROVINCES, true)) {
        $errors[] = 'Please choose the Place of Birth province from the list.';
    }

    if ($required && ($city === '' || $province === '')) {
        $errors[] = 'Place of Birth is required: enter the city or municipality and choose the province.';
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
 * Outputs one "Place of Birth" group holding the City and Province inputs side by side. $group_attrs is copied onto
 * the wrapper so it slots into whichever row layout the host form uses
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
    $req = !empty($opts['required']) ? 'required' : '';
    $star = !empty($opts['required']) ? ' *' : '';
    if ($province === '' && $city === '' && isset($opts['default_province']) && in_array($opts['default_province'], PH_PROVINCES, true)) {
        $province = $opts['default_province'];
    }
    // A stored value that isn't in the list (shouldn't happen after the
    // migration, but never silently blank a record on edit) is shown as
    // its own option; saving it then asks the user to pick a listed one.
    $legacy = $province !== '' && !in_array($province, PH_PROVINCES, true);
    if (!empty($opts['split'])) {
        ?>
        <div class="form-group" <?= $group_attrs ?>>
            <label for="pob_city">City</label>
            <input type="text" id="pob_city" name="pob_city" class="form-input" list="pob_city_list" autocomplete="off"
                   data-cities-url="<?= esc(BASE_URL . '/assets/data/ph-cities.json') ?>"
                   <?php if (!empty($opts['home_city']) && !empty($opts['default_province'])): ?>data-home-city="<?= esc($opts['home_city']) ?>" data-home-province="<?= esc($opts['default_province']) ?>"<?php endif; ?>
                   maxlength="<?= POB_CITY_MAX ?>" value="<?= esc($city) ?>" placeholder="City or municipality, e.g. Lian">
            <datalist id="pob_city_list"></datalist>
            <?php if (!empty($opts['hint'])): ?><span class="form-help"><?= esc($opts['hint']) ?></span><?php endif; ?>
        </div>
        <div class="form-group" <?= $group_attrs ?>>
            <label for="pob_province">Province</label>
            <select id="pob_province" name="pob_province" class="form-select">
                <option value="">Select province...</option>
                <?php if ($legacy): ?>
                    <option value="<?= esc($province) ?>" selected><?= esc($province) ?> (not in list, please re-select)</option>
                <?php endif; ?>
                <?php foreach (PH_PROVINCES as $p): ?>
                    <option value="<?= esc($p) ?>" <?= $p === $province ? 'selected' : '' ?>><?= esc($p) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php
        return;
    }
    ?>
    <div class="form-group" <?= $group_attrs ?>>
        <label for="pob_city">Place of Birth<?= $star ?></label>
        <div class="pob-row" style="display:flex; gap:var(--spacing-8); flex-wrap:wrap;">
            <input type="text" id="pob_city" name="pob_city" class="form-input" list="pob_city_list" autocomplete="off"
                   style="flex:1 1 180px; min-width:0;" aria-label="Place of Birth, city or municipality" <?= $req ?>
                   data-cities-url="<?= esc(BASE_URL . '/assets/data/ph-cities.json') ?>"
                   <?php if (!empty($opts['home_city']) && !empty($opts['default_province'])): ?>data-home-city="<?= esc($opts['home_city']) ?>" data-home-province="<?= esc($opts['default_province']) ?>"<?php endif; ?>
                   maxlength="<?= POB_CITY_MAX ?>" value="<?= esc($city) ?>" placeholder="City or municipality, e.g. Lian">
            <datalist id="pob_city_list"></datalist>
            <select id="pob_province" name="pob_province" class="form-select" style="flex:1 1 180px; min-width:0;" aria-label="Place of Birth, province" <?= $req ?>>
                <option value="">Select province...</option>
                <?php if ($legacy): ?>
                    <option value="<?= esc($province) ?>" selected><?= esc($province) ?> (not in list, please re-select)</option>
                <?php endif; ?>
                <?php foreach (PH_PROVINCES as $p): ?>
                    <option value="<?= esc($p) ?>" <?= $p === $province ? 'selected' : '' ?>><?= esc($p) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if (!empty($opts['hint'])): ?><span class="form-help"><?= esc($opts['hint']) ?></span><?php endif; ?>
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
