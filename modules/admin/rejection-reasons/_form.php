<?php

$old = $old ?? [];
$errors = $errors ?? [];
$reason = $reason ?? [];

$val = fn (string $key) => (string) ($old[$key] ?? $reason[$key] ?? '');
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

<form method="post" action="<?= esc($form_action) ?>" id="rejection-reason-form">
    <?= csrf_input() ?>

    <div class="form-group">
        <label for="label">Reason (sent to the resident) *</label>
        <input type="text" id="label" name="label" class="form-input" maxlength="200" required
               value="<?= esc($val('label')) ?>" placeholder="e.g. Your ID photo is unreadable.">
        <?php if ($editing): ?>
            <small class="text-muted">Write it as a full sentence to the resident. Renaming only affects new rejections; a decision already made keeps its wording.</small>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label for="sort_order">Order in the list</label>
        <input type="number" id="sort_order" name="sort_order" class="form-input" min="0" max="9999" step="1"
               value="<?= esc($val('sort_order')) ?>">
        <small class="text-muted">Lower numbers come first. Leave blank to put it at the end.</small>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Reason</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>
