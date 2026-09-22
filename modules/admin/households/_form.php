<?php
/**
 * =====================================================================
 * SHARED HOUSEHOLD FORM  modules/admin/households/_form.php
 * =====================================================================
 * Shared by form.php (add + edit modes). Same pattern as Resident/Officials.
 * Simpler form: just three fields (household_number, address, sitio).
 *
 * Expects these variables to already be set by the including page:
 *   $household   assoc array of current DB values (empty [] when adding)
 *   $old         assoc array of resubmitted $_POST values after failed validation
 *   $errors      string[] of validation error messages to display
 *   $form_action where the form POSTs to, e.g. 'controller.php?action=add'
 * =====================================================================
 */

function field_value(string $name, array $old, array $household, string $default = ''): string {
    if (array_key_exists($name, $old)) {
        return (string)$old[$name];
    }
    if (array_key_exists($name, $household) && $household[$name] !== null) {
        return (string)$household[$name];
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

<form method="post" action="<?= esc($form_action) ?>" id="household-form">
    <?= csrf_input() ?>

    <div class="form-group">
        <label for="household_number">Household Number *</label>
        <input type="text" id="household_number" name="household_number" class="form-input" value="<?= esc(field_value('household_number', $old, $household)) ?>" required>
        <small class="text-muted">The number or code you use to identify this household — residents get assigned to it below.</small>
    </div>

    <div class="form-group">
        <label for="address">Address</label>
        <input type="text" id="address" name="address" class="form-input" value="<?= esc(field_value('address', $old, $household)) ?>">
    </div>

    <div class="form-group">
        <label for="sitio">Sitio</label>
        <input type="text" id="sitio" name="sitio" class="form-input" value="<?= esc(field_value('sitio', $old, $household)) ?>">
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<script>
    document.getElementById('household-form').addEventListener('submit', function (e) {
        var household_number = document.getElementById('household_number').value.trim();

        if (!household_number) {
            e.preventDefault();
            alert('Household number is required.');
        }
    });
</script>
