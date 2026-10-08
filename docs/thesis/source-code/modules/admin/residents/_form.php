<?php

require_once __DIR__ . '/../../../includes/census-fields.php';

function field_value(string $name, array $old, array $resident, string $default = ''): string {
    if (array_key_exists($name, $old)) {
        return (string)$old[$name];
    }
    if (array_key_exists($name, $resident) && $resident[$name] !== null) {
        return (string)$resident[$name];
    }
    return $default;
}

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

<form method="post" action="<?= esc($form_action) ?>" enctype="multipart/form-data" id="resident-form" class="form-sections">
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
                <label for="dob">Date of Birth</label>
                <input type="date" class="form-input" id="dob" name="dob" value="<?= esc(field_value('dob', $old, $resident)) ?>" max="<?= date('Y-m-d') ?>">
            </div>

            <div class="form-group">
                <label for="gender">Gender</label>
                <select class="form-select" id="gender" name="gender">
                    <option value="">-- Select --</option>
                    <?php foreach (['Male', 'Female'] as $g): ?>
                        <option value="<?= esc($g) ?>" <?= field_value('gender', $old, $resident) === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="civil_status">Civil Status</label>
                <select class="form-select" id="civil_status" name="civil_status">
                    <option value="">-- Select --</option>
                    <?php foreach (['Single', 'Married', 'Widowed', 'Separated', 'Divorced'] as $cs): ?>
                        <option value="<?= esc($cs) ?>" <?= field_value('civil_status', $old, $resident) === $cs ? 'selected' : '' ?>><?= esc($cs) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="religion">Religion</label>
                <input type="text" class="form-input" id="religion" name="religion" value="<?= esc(field_value('religion', $old, $resident)) ?>">
            </div>

            <div class="form-group">
                <label for="nationality">Nationality</label>
                <input type="text" class="form-input" id="nationality" name="nationality" value="<?= esc(field_value('nationality', $old, $resident, 'Filipino')) ?>">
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
                <label for="sitio">Sitio</label>
                <input type="text" class="form-input" id="sitio" name="sitio" value="<?= esc(field_value('sitio', $old, $resident)) ?>">
            </div>

            <div class="form-group">
                <label for="house_no">House Number</label>
                <input type="text" class="form-input" id="house_no" name="house_no" value="<?= esc(field_value('house_no', $old, $resident)) ?>">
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

                <label for="vaccination_status">Vaccination Status</label>
                <select class="form-select" id="vaccination_status" name="vaccination_status">
                    <option value="">-- Select --</option>
                    <?php $vs_options = ['0' => 'Not Vaccinated', '1' => 'Partially Vaccinated', '2' => 'Fully Vaccinated', '3' => 'Fully Vaccinated + Booster']; ?>
                    <?php foreach ($vs_options as $val => $label): ?>
                        <option value="<?= esc($val) ?>" <?= field_value('vaccination_status', $old, $resident) === $val ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </fieldset>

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
                    <?php foreach (EDUCATION_LEVELS as $lv): ?>
                        <option value="<?= esc($lv) ?>" <?= field_value('educational_attainment', $old, $resident) === $lv ? 'selected' : '' ?>><?= esc($lv) ?></option>
                    <?php endforeach; ?>
                </select>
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
                <?php if (!empty($resident['image'])): ?>
                    <div><img src="<?= esc(BASE_URL . '/uploads/' . $resident['image']) ?>" alt="Current photo" style="max-width:150px;display:block;margin-bottom:var(--spacing-8);"></div>
                    <p class="text-muted" style="font-size:var(--font-size-small);">Uploading a new file will replace this.</p>
                <?php endif; ?>
                <input type="file" id="image" name="image" accept="image/jpeg,image/png">
            </div>
        </div>
    </fieldset>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<script type="application/json" id="household-options-data"><?= json_encode($household_options, JSON_UNESCAPED_UNICODE) ?></script>

<script>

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
