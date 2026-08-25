<?php
/**
 * =====================================================================
 * SHARED OFFICIAL/STAFF FORM — modules/admin/officials/_form.php
 * =====================================================================
 * Shared by create.php and edit.php. Same pattern as Resident Records.
 *
 * Expects these variables to already be set by the including page:
 *   $official   assoc array of current DB values (empty [] for create.php)
 *   $old        assoc array of resubmitted $_POST values after a failed
 *                validation attempt (empty [] on a normal, first page load)
 *   $errors     string[] of validation error messages to display
 *   $form_action where the form POSTs to, e.g. 'controller.php?action=add'
 * =====================================================================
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
    <ul style="color:red;">
        <?php foreach ($errors as $err): ?>
            <li><?= esc($err) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<form method="post" action="<?= esc($form_action) ?>" enctype="multipart/form-data" id="official-form">
    <?= csrf_input() ?>

    <label for="firstname">First Name *</label>
    <input type="text" id="firstname" name="firstname" value="<?= esc(field_value('firstname', $old, $official)) ?>" required>

    <label for="midname">Middle Name</label>
    <input type="text" id="midname" name="midname" value="<?= esc(field_value('midname', $old, $official)) ?>">

    <label for="lastname">Last Name *</label>
    <input type="text" id="lastname" name="lastname" value="<?= esc(field_value('lastname', $old, $official)) ?>" required>

    <label for="position">Position *</label>
    <input type="text" id="position" name="position" value="<?= esc(field_value('position', $old, $official)) ?>" required>

    <label for="status">Status</label>
    <select id="status" name="status">
        <option value="">-- Select --</option>
        <option value="1" <?= field_value('status', $old, $official) === '1' ? 'selected' : '' ?>>Active</option>
        <option value="0" <?= field_value('status', $old, $official) === '0' ? 'selected' : '' ?>>Inactive</option>
    </select>

    <label for="start_term">Start Term (Year)</label>
    <input type="number" id="start_term" name="start_term" min="1900" max="2100" value="<?= esc(field_value('start_term', $old, $official)) ?>">

    <label for="end_term">End Term (Year)</label>
    <input type="number" id="end_term" name="end_term" min="1900" max="2100" value="<?= esc(field_value('end_term', $old, $official)) ?>">

    <label for="dob">Date of Birth</label>
    <input type="date" id="dob" name="dob" value="<?= esc(field_value('dob', $old, $official)) ?>" max="<?= date('Y-m-d') ?>">

    <label for="gender">Gender</label>
    <select id="gender" name="gender">
        <option value="">-- Select --</option>
        <?php foreach (['Male', 'Female'] as $g): ?>
            <option value="<?= esc($g) ?>" <?= field_value('gender', $old, $official) === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
        <?php endforeach; ?>
    </select>

    <label for="civil_status">Civil Status</label>
    <select id="civil_status" name="civil_status">
        <option value="">-- Select --</option>
        <?php foreach (['Single', 'Married', 'Widowed', 'Separated', 'Divorced'] as $cs): ?>
            <option value="<?= esc($cs) ?>" <?= field_value('civil_status', $old, $official) === $cs ? 'selected' : '' ?>><?= esc($cs) ?></option>
        <?php endforeach; ?>
    </select>

    <label for="religion">Religion</label>
    <input type="text" id="religion" name="religion" value="<?= esc(field_value('religion', $old, $official)) ?>">

    <label for="nationality">Nationality</label>
    <input type="text" id="nationality" name="nationality" value="<?= esc(field_value('nationality', $old, $official, 'Filipino')) ?>">

    <label for="pob">Place of Birth</label>
    <input type="text" id="pob" name="pob" value="<?= esc(field_value('pob', $old, $official)) ?>">

    <label for="email">Email</label>
    <input type="email" id="email" name="email" value="<?= esc(field_value('email', $old, $official)) ?>">

    <label for="contact_no">Contact Number</label>
    <input type="text" id="contact_no" name="contact_no" value="<?= esc(field_value('contact_no', $old, $official)) ?>">

    <label for="national_id_no">Government ID Number</label>
    <input type="text" id="national_id_no" name="national_id_no" value="<?= esc(field_value('national_id_no', $old, $official)) ?>">

    <label for="sitio">Sitio</label>
    <input type="text" id="sitio" name="sitio" value="<?= esc(field_value('sitio', $old, $official)) ?>">

    <label for="house_no">House Number</label>
    <input type="text" id="house_no" name="house_no" value="<?= esc(field_value('house_no', $old, $official)) ?>">

    <label for="vaccination_status">Vaccination Status</label>
    <select id="vaccination_status" name="vaccination_status">
        <option value="">-- Select --</option>
        <?php $vs_options = ['0' => 'Not Vaccinated', '1' => 'Partially Vaccinated', '2' => 'Fully Vaccinated', '3' => 'Fully Vaccinated + Booster']; ?>
        <?php foreach ($vs_options as $val => $label): ?>
            <option value="<?= esc($val) ?>" <?= field_value('vaccination_status', $old, $official) === $val ? 'selected' : '' ?>><?= esc($label) ?></option>
        <?php endforeach; ?>
    </select>

    <label for="occupation">Occupation</label>
    <input type="text" id="occupation" name="occupation" value="<?= esc(field_value('occupation', $old, $official)) ?>">

    <label for="image">Photo (JPG or PNG)</label>
    <?php if (!empty($official['image'])): ?>
        <div><img src="<?= esc(BASE_URL . '/uploads/' . $official['image']) ?>" alt="Current photo" style="max-width:150px;display:block;"></div>
        <p><small>Uploading a new file will replace this.</small></p>
    <?php endif; ?>
    <input type="file" id="image" name="image" accept="image/jpeg,image/png">

    <label for="voter_status">Voter Status</label>
    <select id="voter_status" name="voter_status">
        <option value="">-- Select --</option>
        <?php foreach (['Registered', 'Not Registered'] as $vs): ?>
            <option value="<?= esc($vs) ?>" <?= field_value('voter_status', $old, $official) === $vs ? 'selected' : '' ?>><?= esc($vs) ?></option>
        <?php endforeach; ?>
    </select>

    <label for="precinct_no">Precinct Number</label>
    <input type="text" id="precinct_no" name="precinct_no" value="<?= esc(field_value('precinct_no', $old, $official)) ?>">

    <button type="submit">Save</button>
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
        if (dob && isNaN(new Date(dob).getTime())) {
            e.preventDefault();
            alert('Please enter a valid date of birth.');
        }
    });
</script>
