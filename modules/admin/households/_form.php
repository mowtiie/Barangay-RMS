<?php
/**
 * Shared by form.php (add and edit). Expects $household (current values, [] when adding), $old (the
 * resubmitted POST after a failed validation), $errors and $form_action. Besides household_number,
 * address and sitio it holds the optional CBMR facilities (toilet, water, garbage).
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

$suggested_number = '';
if (!$household && !array_key_exists('household_number', $old)) {
    // Continues the last household added ("HH-014" -> "HH-015", "0099" -> "0100"), skipping numbers already taken.
    $last = $pdo->query("SELECT household_number FROM households WHERE household_number REGEXP '[0-9]$' ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($last !== false && preg_match('/^(.*?)(\d+)$/', (string) $last, $m)) {
        $taken = $pdo->prepare('SELECT 1 FROM households WHERE household_number = ? LIMIT 1');
        $n = (int) $m[2];
        for ($i = 0; $i < 200; $i++) {
            $n++;
            $candidate = $m[1] . str_pad((string) $n, strlen($m[2]), '0', STR_PAD_LEFT);
            $taken->execute([$candidate]);
            if (!$taken->fetchColumn()) {
                $suggested_number = $candidate;
                break;
            }
        }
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

<form method="post" action="<?= esc($form_action) ?>" id="household-form" data-warn-unsaved>
    <?= csrf_input() ?>

    <div class="form-group">
        <label for="household_number">Household Number *</label>
        <input type="text" id="household_number" name="household_number" class="form-input" value="<?= esc(field_value('household_number', $old, $household, $suggested_number)) ?>" required>
        <small class="text-muted">The number or code you use to identify this household. Residents get assigned to it below.<?= $suggested_number !== '' ? ' Filled in with the number after the last household added; change it if you number households differently.' : '' ?></small>
    </div>

    <div class="form-group">
        <label for="address">Address</label>
        <input type="text" id="address" name="address" class="form-input" value="<?= esc(field_value('address', $old, $household)) ?>">
    </div>

    <div class="form-group">
        <label for="sitio">Sitio</label>
        <?php render_sitio_field($pdo, 'sitio', 'sitio', field_value('sitio', $old, $household)); ?>
    </div>

    <div class="form-group">
        <label for="usual_residents">How many people usually live in this household? *</label>
        <input type="number" id="usual_residents" name="usual_residents" class="form-input" min="1" max="<?= (int) HOUSEHOLD_USUAL_RESIDENTS_MAX ?>" value="<?= esc(field_value('usual_residents', $old, $household)) ?>" required>
        <span class="form-help">Everyone who usually sleeps in the house, including children and people away for work or study. It can differ from the members listed.</span>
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
