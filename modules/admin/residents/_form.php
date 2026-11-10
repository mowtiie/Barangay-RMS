<?php
/**
 * Shared by form.php (add and edit) so the two cannot drift. Not a standalone page. Expects $resident
 * (current values, [] when adding), $old (the resubmitted POST after a failed validation), $errors,
 * $households (rows of id, household_number, address, sitio) and $form_action.
 * officials/_form.php shares most of this field set but does not have the same fieldset grouping; keep
 * them in step if they are meant to stay in lockstep.
 */

require_once __DIR__ . '/../../../includes/census-fields.php'; // EMPLOYMENT_STATUSES, EDUCATION_LEVELS, SECTOR_FLAGS (2026-10)

/**
 * Picks what to show in a field: a value the user just resubmitted
 * (after a validation error) wins over the value already in the
 * database, which wins over a blank default. This ordering is what
 * makes sure a failed submission never throws away what someone typed.
 */
function field_value(string $name, array $old, array $resident, string $default = ''): string {
    if (array_key_exists($name, $old)) {
        return (string)$old[$name];
    }
    if (array_key_exists($name, $resident) && $resident[$name] !== null) {
        return (string)$resident[$name];
    }
    return $default;
}

// ---------------------------------------------------------------------
// Household combobox data, see assets/js/ui.js's initCombobox() for the
// full markup/JSON contract. $selected_household_label pre-fills the
// visible search box when editing a resident who already has one set;
// household_id itself lives in the hidden input below, same as any
// other field's current value (field_value() picks it the same way).
// ---------------------------------------------------------------------
$selected_household_id = field_value('household_id', $old, $resident);
$selected_household_label = '';
$household_options = [];
foreach ($households as $h) {
    $label = $h['household_number'] . '  ' . $h['address'] . (!empty($h['sitio']) ? ' (Sitio ' . $h['sitio'] . ')' : '');
    $household_options[] = [
        'id'     => (int) $h['id'],
        'label'  => $label,
        'search' => mb_strtolower($h['household_number'] . ' ' . $h['address'] . ' ' . ($h['sitio'] ?? '')),
    ];
    if ($selected_household_id === (string) $h['id']) {
        $selected_household_label = $label;
    }
}
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $err): ?>
                <li><?= esc($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= esc($form_action) ?>" data-warn-unsaved enctype="multipart/form-data" id="resident-form" class="form-sections">
    <?= csrf_input() ?>

    <fieldset class="form-section">
        <legend>Personal Information</legend>
        <div class="form-section-grid">
            <div class="form-group">
                <label for="firstname">First Name *</label>
                <input type="text" class="form-input" id="firstname" name="firstname" value="<?= esc(field_value('firstname', $old, $resident)) ?>" required>
            </div>

            <div class="form-group">
                <label for="midname">Middle Name</label>
                <input type="text" class="form-input" id="midname" name="midname" value="<?= esc(field_value('midname', $old, $resident)) ?>">
            </div>

            <div class="form-group">
                <label for="lastname">Last Name *</label>
                <input type="text" class="form-input" id="lastname" name="lastname" value="<?= esc(field_value('lastname', $old, $resident)) ?>" required>
            </div>

            <div class="form-group">
                <label for="dob">Date of Birth *</label>
                <input type="date" class="form-input" id="dob" name="dob" value="<?= esc(field_value('dob', $old, $resident)) ?>" max="<?= date('Y-m-d') ?>" required>
            </div>

            <div class="form-group">
                <label for="gender">Gender *</label>
                <select class="form-select" id="gender" name="gender" required>
                    <option value="">-- Select --</option>
                    <?php foreach (GENDERS as $g): ?>
                        <option value="<?= esc($g) ?>" <?= field_value('gender', $old, $resident) === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="civil_status">Civil Status *</label>
                <select class="form-select" id="civil_status" name="civil_status" required>
                    <option value="">-- Select --</option>
                    <?php foreach (CIVIL_STATUSES as $cs): ?>
                        <option value="<?= esc($cs) ?>" <?= field_value('civil_status', $old, $resident) === $cs ? 'selected' : '' ?>><?= esc($cs) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="religion">Religion *</label>
                <?php render_religion_select(field_value('religion', $old, $resident), (string) ($old['religion_other'] ?? ''), 'form-select', true, true); ?>
            </div>

            <div class="form-group">
                <label for="nationality">Nationality *</label>
                <input type="text" class="form-input" id="nationality" name="nationality" required value="<?= esc(field_value('nationality', $old, $resident, 'Filipino')) ?>">
            </div>

            <?php render_pob_fields(field_value('pob_city', $old, $resident), field_value('pob_province', $old, $resident)); ?>

            <div class="form-group">
                <label for="occupation">Occupation</label>
                <input type="text" class="form-input" id="occupation" name="occupation" value="<?= esc(field_value('occupation', $old, $resident)) ?>">
            </div>
        </div>
    </fieldset>

    <fieldset class="form-section">
        <legend>Contact Information</legend>
        <div class="form-section-grid">
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" class="form-input" id="email" name="email" value="<?= esc(field_value('email', $old, $resident)) ?>">
            </div>

            <div class="form-group">
                <label for="contact_no">Contact Number</label>
                <input type="text" class="form-input" id="contact_no" name="contact_no" value="<?= esc(field_value('contact_no', $old, $resident)) ?>">
            </div>
        </div>
    </fieldset>

    <fieldset class="form-section">
        <legend>Address &amp; Household</legend>
        <div class="form-section-grid">
            <div class="form-group">
                <label for="sitio">Sitio *</label>
                <?php render_sitio_field($pdo, 'sitio', 'sitio', field_value('sitio', $old, $resident), 'form-select', 'required'); ?>
            </div>

            <div class="form-group">
                <label for="house_no">House Number</label>
                <input type="text" class="form-input" id="house_no" name="house_no" value="<?= esc(field_value('house_no', $old, $resident)) ?>">
            </div>

            <div class="form-group">
                <label for="postal_code">Postal Code</label>
                <input type="text" class="form-input" id="postal_code" name="postal_code" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" title="4 digits, for example <?= esc(DEFAULT_POSTAL_CODE) ?>"
                       value="<?= esc(field_value('postal_code', $old, $resident, DEFAULT_POSTAL_CODE)) ?>">
            </div>

            <div class="form-group">
                <label for="household_search">Household</label>
                <div class="combobox" data-combobox data-options="household-options-data">
                    <input type="text" id="household_search" class="form-input" autocomplete="off"
                           role="combobox" aria-expanded="false" aria-controls="household_options" aria-autocomplete="list"
                           placeholder="Search household number, address, or sitio&hellip;"
                           value="<?= esc($selected_household_label) ?>">
                    <input type="hidden" name="household_id" data-combobox-value value="<?= esc($selected_household_id) ?>">
                    <ul class="combobox-options" id="household_options" data-combobox-list role="listbox" hidden></ul>
                </div>
                <p class="text-muted"><small>Start typing to search. Leave blank if this resident isn't linked to a household.</small></p>
            </div>
        </div>
    </fieldset>

    <fieldset class="form-section">
        <legend>Civic &amp; Health Records</legend>
        <div class="form-section-grid">
            <div class="form-group">
                <label for="national_id_no">Government ID Number</label>
                <input type="text" class="form-input" id="national_id_no" name="national_id_no" value="<?= esc(field_value('national_id_no', $old, $resident)) ?>">
            </div>

            <div class="form-group">
                <label for="voter_status">Voter Status</label>
                <select class="form-select" id="voter_status" name="voter_status">
                    <option value="">-- Select --</option>
                    <?php foreach (['Registered', 'Not Registered'] as $vs): ?>
                        <option value="<?= esc($vs) ?>" <?= field_value('voter_status', $old, $resident) === $vs ? 'selected' : '' ?>><?= esc($vs) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="precinct_no">Precinct Number</label>
                <input type="text" class="form-input" id="precinct_no" name="precinct_no" value="<?= esc(field_value('precinct_no', $old, $resident)) ?>">
            </div>

            <div class="form-group">
                <!--
                  vaccination_status is a plain INT column with no lookup table in
                  the schema (docs/DATABASE_SCHEMA.sql doesn't define what the
                  numbers mean). This option list is a reasonable placeholder, not
                  something the data dictionary specifies, confirm the real
                  category set with the adviser before defense.
                -->
                <label for="vaccination_status">Vaccination Status</label>
                <select class="form-select" id="vaccination_status" name="vaccination_status">
                    <option value="">-- Select --</option>
                    <?php $vs_options = ['0' => 'Not Vaccinated', '1' => 'Partially Vaccinated', '2' => 'Fully Vaccinated', '3' => 'Fully Vaccinated + Booster']; ?>
                    <?php foreach ($vs_options as $val => $label): ?>
                        <option value="<?= esc($val) ?>" <?= field_value('vaccination_status', $old, $resident) === $val ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" data-vaccine-detail>
                <label for="vaccine_date">Date of Latest Dose</label>
                <input type="date" class="form-input" id="vaccine_date" name="vaccine_date" max="<?= date('Y-m-d') ?>" min="2020-01-01"
                       value="<?= esc(field_value('vaccine_date', $old, $resident)) ?>">
            </div>

            <div class="form-group" data-vaccine-detail>
                <label for="vaccine_brand">Vaccine Brand</label>
                <select class="form-select" id="vaccine_brand" name="vaccine_brand">
                    <option value="">-- Select --</option>
                    <?php foreach (VACCINE_BRANDS as $brand): ?>
                        <option value="<?= esc($brand) ?>" <?= field_value('vaccine_brand', $old, $resident) === $brand ? 'selected' : '' ?>><?= esc($brand) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </fieldset>

    <script>
        (function () {
            var status = document.getElementById('vaccination_status');
            var fields = document.querySelectorAll('[data-vaccine-detail]');
            function sync() {
                var vaccinated = status.value !== '' && parseInt(status.value, 10) >= 1;
                fields.forEach(function (f) { f.hidden = !vaccinated; });
            }
            status.addEventListener('change', sync);
            sync();
        })();
    </script>

    <fieldset class="form-section">
        <legend>Employment, Education &amp; Sectors</legend>
        <div class="form-section-grid">
            <div class="form-group">
                <label for="employment_status">Employment Status</label>
                <select class="form-select" id="employment_status" name="employment_status">
                    <option value="">-- Select --</option>
                    <?php foreach (EMPLOYMENT_STATUSES as $es): ?>
                        <option value="<?= esc($es) ?>" <?= field_value('employment_status', $old, $resident) === $es ? 'selected' : '' ?>><?= esc($es) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="text-muted"><small>Only &ldquo;Unemployed&rdquo; appears in the Unemployed Residents report.</small></p>
            </div>

            <div class="form-group">
                <label for="educational_attainment">Highest Education Reached</label>
                <select class="form-select" id="educational_attainment" name="educational_attainment">
                    <option value="">-- Select --</option>
                    <?php foreach (census_education_options(field_value('educational_attainment', $old, $resident) ?: null) as $lv): ?>
                        <option value="<?= esc($lv) ?>" <?= field_value('educational_attainment', $old, $resident) === $lv ? 'selected' : '' ?>><?= esc(census_education_label($lv)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="position_in_family">Role in the family</label>
                <select class="form-select" id="position_in_family" name="position_in_family">
                    <option value="">-- Select --</option>
                    <?php foreach (POSITION_LEVELS as $pos): ?>
                        <option value="<?= esc($pos) ?>" <?= field_value('position_in_family', $old, $resident) === $pos ? 'selected' : '' ?>><?= esc($pos) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="text-muted"><small>A household has one Head. Needs a household to be picked above.</small></p>
            </div>

            <div class="form-group">
                <label for="family_no">Family number in the household</label>
                <input type="number" class="form-input" id="family_no" name="family_no" min="1" max="<?= (int) FAMILY_NO_MAX ?>" value="<?= esc(field_value('family_no', $old, $resident, '1')) ?>">
                <p class="text-muted"><small>1 unless a second family lives in the same household (then 2).</small></p>
            </div>

            <div class="form-group">
                <span class="form-label">Sectors</span>
                <?php foreach (SECTOR_FLAGS as $flag => $flag_label): ?>
                    <label style="display:flex; gap:var(--spacing-8); align-items:flex-start; font-weight:normal; cursor:pointer; margin-top:var(--spacing-8);">
                        <input type="checkbox" name="<?= esc($flag) ?>" value="1" <?= census_flag_checked($flag, $old, $resident) ? 'checked' : '' ?> style="margin-top:4px;">
                        <span><?= esc($flag_label) ?></span>
                    </label>
                <?php endforeach; ?>
                <p class="text-muted"><small>Yes/no markers only. Disability is sensitive personal information: it is shown to staff only and is never printed on a document.</small></p>
            </div>
        </div>
    </fieldset>

    <fieldset class="form-section">
        <legend>Photo</legend>
        <div class="form-section-grid">
            <div class="form-group">
                <label for="image">ID / Photo</label>
                <p class="text-muted"><small>JPG or PNG.</small></p>
                <?php if ($current_photo = resident_photo_data_uri($resident['image'] ?? null)): ?>
                    <div><img src="<?= esc($current_photo) ?>" alt="Current photo" style="max-width:150px;display:block;margin-bottom:var(--spacing-8);"></div>
                    <p class="text-muted" style="font-size:var(--font-size-small);">Uploading a new file will replace this.</p>
                <?php endif; ?>
                <input type="file" id="image" name="image" accept="image/jpeg,image/png">
            </div>
        </div>
    </fieldset>

    <?php if (!empty($old['dup_found']) || !empty($old['confirm_new'])): ?>
        <div class="form-group">
            <label class="check-row" style="display:flex; gap:var(--spacing-8); align-items:flex-start; font-weight:normal; cursor:pointer;">
                <input type="checkbox" name="confirm_new" value="1" <?= !empty($old['confirm_new']) ? 'checked' : '' ?> style="margin-top:4px;">
                <span>This is a different person from the one(s) named above</span>
            </label>
        </div>
    <?php endif; ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<script type="application/json" id="household-options-data"><?= json_encode($household_options, JSON_UNESCAPED_UNICODE) ?></script>

<script>
    // Client-side check ONLY for instant feedback. controller.php's
    // validate_resident_input() re-checks every one of these rules
    // independently on the server, client-side validation can always
    // be bypassed (disabled JS, direct POST via curl, edited DOM), so
    // it exists purely for a faster feedback loop, never as the actual
    // enforcement.
    document.getElementById('resident-form').addEventListener('submit', function (e) {
        var firstname = document.getElementById('firstname').value.trim();
        var lastname = document.getElementById('lastname').value.trim();
        var email = document.getElementById('email').value.trim();
        var dob = document.getElementById('dob').value;

        if (!firstname || !lastname) {
            e.preventDefault();
            alert('First and last name are required.');
            return;
        }
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            e.preventDefault();
            alert('Please enter a valid email address.');
            return;
        }
        if (dob && isNaN(new Date(dob).getTime())) {
            e.preventDefault();
            alert('Please enter a valid date of birth.');
        }
    });
</script>
