<?php
/**
 * =====================================================================
 * BLOTTER FORM PARTIAL — modules/admin/blotters/_form.php
 * =====================================================================
 * Shared form for create and edit. Rendered by create.php and edit.php.
 * Fields: blotter_owner, blotter_to, blotter_title, blotter_desc,
 * status, date_filed
 * =====================================================================
 */

$old = $old ?? [];
$errors = $errors ?? [];
$blotter = $blotter ?? [];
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

<div class="card">
    <form method="post" action="<?= esc($form_action) ?>" class="form-group">
        <?= csrf_input() ?>

        <div class="form-group">
            <label for="blotter_owner">Complainant Name *</label>
            <input
                type="text"
                id="blotter_owner"
                name="blotter_owner"
                class="form-input"
                value="<?= esc($old['blotter_owner'] ?? $blotter['blotter_owner'] ?? '') ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="blotter_to">Complainee Name *</label>
            <input
                type="text"
                id="blotter_to"
                name="blotter_to"
                class="form-input"
                value="<?= esc($old['blotter_to'] ?? $blotter['blotter_to'] ?? '') ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="blotter_title">Case Title/Subject *</label>
            <input
                type="text"
                id="blotter_title"
                name="blotter_title"
                class="form-input"
                value="<?= esc($old['blotter_title'] ?? $blotter['blotter_title'] ?? '') ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="blotter_desc">Case Description *</label>
            <textarea
                id="blotter_desc"
                name="blotter_desc"
                class="form-input"
                rows="6"
                required
            ><?= esc($old['blotter_desc'] ?? $blotter['blotter_desc'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label for="status">Status *</label>
            <select id="status" name="status" class="form-select" required>
                <option value="">-- Select --</option>
                <option value="Scheduled" <?= ($old['status'] ?? $blotter['status'] ?? '') === 'Scheduled' ? 'selected' : '' ?>>Scheduled</option>
                <option value="Active" <?= ($old['status'] ?? $blotter['status'] ?? '') === 'Active' ? 'selected' : '' ?>>Active</option>
                <option value="Settled" <?= ($old['status'] ?? $blotter['status'] ?? '') === 'Settled' ? 'selected' : '' ?>>Settled</option>
            </select>
        </div>

        <div class="form-group">
            <label for="date_filed">Date Filed *</label>
            <input
                type="date"
                id="date_filed"
                name="date_filed"
                class="form-input"
                value="<?= esc($old['date_filed'] ?? substr($blotter['date_filed'] ?? '', 0, 10) ?? '') ?>"
                required
            >
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save Blotter</button>
            <a href="index.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>
