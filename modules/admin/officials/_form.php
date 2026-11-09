<?php
require_once __DIR__ . '/../../../includes/official-terms.php';
// Shared by form.php. Expects $official ([] when adding), $old, $errors and $form_action.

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

    <?php
    if (array_key_exists('position_choice', $old)) {
        $pos_choice = (string) $old['position_choice'];
        $pos_other = (string) ($old['position_other'] ?? '');
    } else {
        $saved_position = field_value('position', [], $official);
        $in_list = in_array($saved_position, OFFICIAL_POSITIONS, true);
        $pos_choice = $saved_position === '' ? '' : ($in_list ? $saved_position : OFFICIAL_POSITION_OTHER);
        $pos_other = $in_list ? '' : $saved_position;
    }
    ?>
    <div class="form-group">
        <label for="position_choice">Position *</label>
        <select id="position_choice" name="position_choice" class="form-select" required>
            <option value="">-- Select a position --</option>
            <?php foreach (OFFICIAL_POSITIONS as $p): ?>
                <option value="<?= esc($p) ?>" <?= $pos_choice === $p ? 'selected' : '' ?>><?= esc($p) ?></option>
            <?php endforeach; ?>
            <option value="<?= OFFICIAL_POSITION_OTHER ?>" <?= $pos_choice === OFFICIAL_POSITION_OTHER ? 'selected' : '' ?>>Other (type the position)</option>
        </select>
    </div>

    <div class="form-group" id="position-other-group" <?= $pos_choice === OFFICIAL_POSITION_OTHER ? '' : 'hidden' ?>>
        <label for="position_other">Other position *</label>
        <input type="text" id="position_other" name="position_other" class="form-input" maxlength="50" value="<?= esc($pos_other) ?>" placeholder="e.g. Lupon Member">
    </div>

    <div class="form-group">
        <label for="status">Status *</label>
        <select id="status" name="status" class="form-select" required>
            <option value="1" <?= field_value('status', $old, $official, '1') === '1' ? 'selected' : '' ?>>Active</option>
            <option value="0" <?= field_value('status', $old, $official, '1') === '0' ? 'selected' : '' ?>>Inactive</option>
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
        <?php render_religion_select(field_value('religion', $old, $official), (string) ($old['religion_other'] ?? ''), 'form-select', false, true); ?>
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
            <?php foreach (VACCINATION_LABELS as $val => $label): ?>
                <option value="<?= $val ?>" <?= field_value('vaccination_status', $old, $official) === (string)$val ? 'selected' : '' ?>><?= esc($label) ?></option>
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
    (function () {
        var select = document.getElementById('position_choice');
        var group = document.getElementById('position-other-group');
        var input = document.getElementById('position_other');
        function sync() {
            var other = select.value === '<?= OFFICIAL_POSITION_OTHER ?>';
            group.hidden = !other;
            input.required = other;
        }
        select.addEventListener('change', sync);
        sync();
    })();
</script>
