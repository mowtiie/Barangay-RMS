<?php
/**
 * =====================================================================
 * SHARED HOUSEHOLD FORM — modules/admin/households/_form.php
 * =====================================================================
 * Shared by create.php and edit.php. Same pattern as Resident/Officials.
 * Simpler form: just three fields (household_number, address, sitio).
 *
 * Expects these variables to already be set by the including page:
 *   $household   assoc array of current DB values (empty [] for create.php)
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
    <ul style="color:red;">
        <?php foreach ($errors as $err): ?>
            <li><?= esc($err) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<form method="post" action="<?= esc($form_action) ?>" id="household-form">
    <?= csrf_input() ?>

    <label for="household_number">Household Number *</label>
    <input type="text" id="household_number" name="household_number" value="<?= esc(field_value('household_number', $old, $household)) ?>" required>

    <label for="address">Address</label>
    <input type="text" id="address" name="address" value="<?= esc(field_value('address', $old, $household)) ?>">

    <label for="sitio">Sitio</label>
    <input type="text" id="sitio" name="sitio" value="<?= esc(field_value('sitio', $old, $household)) ?>">

    <button type="submit">Save</button>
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
