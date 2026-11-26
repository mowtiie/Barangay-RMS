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

<form method="post" action="<?= esc($form_action) ?>" id="religion-form">
    <?= csrf_input() ?>

    <div class="form-group">
        <label for="label">Religion *</label>
        <input type="text" id="label" name="label" class="form-input" maxlength="50" required
               value="<?= esc($val('label')) ?>" placeholder="e.g. Methodist">
        <?php if ($editing): ?>
            <small class="text-muted">Up to 50 characters. <?= (int) ($uses ?? 0) ?> resident, employee and waiting census record(s) have this religion; renaming it changes all of them.</small>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label for="sort_order">Order in the list</label>
        <input type="number" id="sort_order" name="sort_order" class="form-input" min="0" max="9999" step="1"
               value="<?= esc($val('sort_order')) ?>">
        <small class="text-muted">Lower numbers come first. Leave blank to put it at the end.</small>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Religion</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>
