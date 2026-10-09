<?php
/**
 * =====================================================================
 * SHARED HOUSEHOLD FORM  modules/admin/households/_form.php
 * =====================================================================
 * Shared by form.php (add + edit modes). Same pattern as Resident/Officials.
 * Simple form: household_number, address, sitio, plus the optional CBMR facilities (2026-10-09).
 *
 * Expects these variables to already be set by the including page:
 *   $household   assoc array of current DB values (empty [] when adding)
 *   $old         assoc array of resubmitted $_POST values after failed validation
 *   $errors      string[] of validation error messages to display
 *   $form_action where the form POSTs to, e.g. 'controller.php?action=add'
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/census-fields.php'; // CBMR household facility option lists (2026-10-09)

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

    <fieldset class="form-section">
        <legend>Household facilities (for the quarterly CBMR)</legend>
        <p class="text-muted"><small>Optional. Update these whenever they change, so the quarterly report counts them correctly.
            <?php if (!empty($household['facilities_updated_at'])): ?>Last updated <?= esc(format_date($household['facilities_updated_at'], 'M j, Y')) ?>.<?php endif; ?></small></p>

        <div class="form-group">
            <label for="toilet_type">Toilet</label>
            <select id="toilet_type" name="toilet_type" class="form-select">
                <option value="">-- Select --</option>
                <?php foreach (HOUSEHOLD_TOILET_TYPES as $opt): ?>
                    <option value="<?= esc($opt) ?>" <?= field_value('toilet_type', $old, $household) === $opt ? 'selected' : '' ?>><?= esc($opt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="water_source">Water supply source</label>
            <select id="water_source" name="water_source" class="form-select">
                <option value="">-- Select --</option>
                <?php foreach (HOUSEHOLD_WATER_SOURCES as $opt): ?>
                    <option value="<?= esc($opt) ?>" <?= field_value('water_source', $old, $household) === $opt ? 'selected' : '' ?>><?= esc($opt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="garbage_disposal">Garbage disposal</label>
            <select id="garbage_disposal" name="garbage_disposal" class="form-select">
                <option value="">-- Select --</option>
                <?php foreach (HOUSEHOLD_GARBAGE_DISPOSALS as $opt): ?>
                    <option value="<?= esc($opt) ?>" <?= field_value('garbage_disposal', $old, $household) === $opt ? 'selected' : '' ?>><?= esc($opt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </fieldset>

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
