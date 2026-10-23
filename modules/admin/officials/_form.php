<?php
/**
 * Shared by form.php (add and edit). Expects $official (current values, [] when adding), $old (the
 * resubmitted POST after a failed validation), $errors and $form_action.
 */

function field_value(string $name, array $old, array $official, string $default = ''): string {
    if (array_key_exists($name, $old)) {
        return (string)$old[$name];
    }
    if (array_key_exists($name, $official) && $official[$name] !== null) {
        return (string)$official[$name];
    }
    return $default;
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

<form method="post" action="<?= esc($form_action) ?>" data-warn-unsaved enctype="multipart/form-data" id="official-form" class="form-grid">
    <?= csrf_input() ?>

    <div class="form-group">
        <label for="firstname">First Name *</label>
        <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc(field_value('firstname', $old, $official)) ?>" required>
    </div>

    <div class="form-group">
        <label for="midname">Middle Name</label>
        <input type="text" id="midname" name="midname" class="form-input" value="<?= esc(field_value('midname', $old, $official)) ?>">
    </div>

    <div class="form-group">
        <label for="lastname">Last Name *</label>
        <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc(field_value('lastname', $old, $official)) ?>" required>
    </div>

    <div class="form-group">
        <label for="position">Position *</label>
        <input type="text" id="position" name="position" class="form-input" value="<?= esc(field_value('position', $old, $official)) ?>" required placeholder="e.g. Barangay Captain, Kagawad, SK Chairperson">
    </div>

    <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status" class="form-select">
            <option value="">-- Select --</option>
            <option value="1" <?= field_value('status', $old, $official) === '1' ? 'selected' : '' ?>>Active</option>
            <option value="0" <?= field_value('status', $old, $official) === '0' ? 'selected' : '' ?>>Inactive</option>
        </select>
    </div>

    <div class="form-group">
        <label for="start_term">Start Term (Year)</label>
        <input type="number" id="start_term" name="start_term" class="form-input" min="1950" max="2100" value="<?= esc(field_value('start_term', $old, $official)) ?>">
    </div>

    <div class="form-group">
        <label for="end_term">End Term (Year)</label>
        <input type="number" id="end_term" name="end_term" class="form-input" min="1950" max="2100" value="<?= esc(field_value('end_term', $old, $official)) ?>">
    </div>

    <div class="form-group">
        <label for="dob">Date of Birth</label>
        <input type="date" id="dob" name="dob" class="form-input" value="<?= esc(field_value('dob', $old, $official)) ?>" min="1900-01-01" max="<?= date('Y-m-d', strtotime('-18 years')) ?>">
    </div>

    <div class="form-group">
        <label for="gender">Gender</label>
        <select id="gender" name="gender" class="form-select">
            <option value="">-- Select --</option>
            <?php foreach (GENDERS as $g): ?>
                <option value="<?= esc($g) ?>" <?= field_value('gender', $old, $official) === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label for="civil_status">Civil Status</label>
        <select id="civil_status" name="civil_status" class="form-select">
            <option value="">-- Select --</option>
            <?php foreach (CIVIL_STATUSES as $cs): ?>
                <option value="<?= esc($cs) ?>" <?= field_value('civil_status', $old, $official) === $cs ? 'selected' : '' ?>><?= esc($cs) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label for="religion">Religion</label>
        <input type="text" id="religion" name="religion" class="form-input" value="<?= esc(field_value('religion', $old, $official)) ?>">
    </div>

    <div class="form-group">
        <label for="nationality">Nationality</label>
        <input type="text" id="nationality" name="nationality" class="form-input" value="<?= esc(field_value('nationality', $old, $official, 'Filipino')) ?>">
    </div>

    <?php render_pob_fields(field_value('pob_city', $old, $official), field_value('pob_province', $old, $official)); ?>

    <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" class="form-input" value="<?= esc(field_value('email', $old, $official)) ?>">
    </div>

    <div class="form-group">
        <label for="contact_no">Contact Number</label>
        <input type="text" id="contact_no" name="contact_no" class="form-input" value="<?= esc(field_value('contact_no', $old, $official)) ?>">
    </div>

    <div class="form-group">
        <label for="national_id_no">Government ID Number</label>
        <input type="text" id="national_id_no" name="national_id_no" class="form-input" value="<?= esc(field_value('national_id_no', $old, $official)) ?>">
    </div>

    <div class="form-group">
        <label for="sitio">Sitio</label>
        <?php render_sitio_field($pdo, 'sitio', 'sitio', field_value('sitio', $old, $official)); ?>
    </div>

    <div class="form-group">
        <label for="house_no">House Number</label>
        <input type="text" id="house_no" name="house_no" class="form-input" value="<?= esc(field_value('house_no', $old, $official)) ?>">
    </div>

    <div class="form-group">
        <label for="vaccination_status">Vaccination Status</label>
        <select id="vaccination_status" name="vaccination_status" class="form-select">
            <option value="">-- Select --</option>
            <?php $vs_options = ['0' => 'Not Vaccinated', '1' => 'Partially Vaccinated', '2' => 'Fully Vaccinated', '3' => 'Fully Vaccinated + Booster']; ?>
            <?php foreach ($vs_options as $val => $label): ?>
                <option value="<?= esc($val) ?>" <?= field_value('vaccination_status', $old, $official) === $val ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label for="occupation">Occupation</label>
        <input type="text" id="occupation" name="occupation" class="form-input" value="<?= esc(field_value('occupation', $old, $official)) ?>">
    </div>

    <div class="form-group">
        <label for="image">Photo</label>
        <p class="text-muted"><small>JPG or PNG.</small></p>
        <?php if (!empty($official['image'])): ?>
            <div><img src="<?= esc(BASE_URL . '/uploads/' . $official['image']) ?>" alt="Current photo" style="max-width:150px;display:block;"></div>
            <p><small>Uploading a new file will replace this.</small></p>
        <?php endif; ?>
        <input type="file" id="image" name="image" class="form-input" accept="image/jpeg,image/png">
    </div>

    <div class="form-group">
        <label for="voter_status">Voter Status</label>
        <select id="voter_status" name="voter_status" class="form-select">
            <option value="">-- Select --</option>
            <?php foreach (['Registered', 'Not Registered'] as $vs): ?>
                <option value="<?= esc($vs) ?>" <?= field_value('voter_status', $old, $official) === $vs ? 'selected' : '' ?>><?= esc($vs) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label for="precinct_no">Precinct Number</label>
        <input type="text" id="precinct_no" name="precinct_no" class="form-input" value="<?= esc(field_value('precinct_no', $old, $official)) ?>">
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<script>
    document.getElementById('official-form').addEventListener('submit', function (e) {
        var firstname = document.getElementById('firstname').value.trim();
        var lastname = document.getElementById('lastname').value.trim();
        var position = document.getElementById('position').value.trim();
        var email = document.getElementById('email').value.trim();
        var dob = document.getElementById('dob').value;

        if (!firstname || !lastname || !position) {
            e.preventDefault();
            alert('First name, last name, and position are required.');
            return;
        }
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            e.preventDefault();
            alert('Please enter a valid email address.');
            return;
        }
        var startTerm = parseInt(document.getElementById('start_term').value, 10);
        var endTerm = parseInt(document.getElementById('end_term').value, 10);
        var maxYears = <?= OFFICIAL_TERM_DEFAULT_YEARS ?>;
        <?= 'var termRules = ' . json_encode(OFFICIAL_TERM_RULES) . ';' ?>

        for (var i = 0; i < termRules.length; i++) {
            if (new RegExp(termRules[i][0], 'i').test(position)) {
                maxYears = termRules[i][1];
                break;
            }
        }
        if (!isNaN(startTerm) && !isNaN(endTerm) && endTerm - startTerm > maxYears) {
            e.preventDefault();
            alert('A term for this position cannot be longer than ' + maxYears + ' years.');
            return;
        }
        if (dob && isNaN(new Date(dob).getTime())) {
            e.preventDefault();
            alert('Please enter a valid date of birth.');
        }
    });
</script>
