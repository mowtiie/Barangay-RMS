<?php
/**
 * =====================================================================
 * BLOTTER FORM PARTIAL — modules/admin/blotters/_form.php
 * =====================================================================
 * Shared form for add + edit. Rendered by form.php.
 * Fields: blotter_owner_firstname/_midname/_lastname,
 * blotter_to_firstname/_midname/_lastname, blotter_title, blotter_desc,
 * status, date_filed
 *
 * Only *_firstname is required — neither party is a resident_records FK
 * (a blotter can name someone outside the system entirely), so a
 * non-person entry (a business, "unknown person") just goes in
 * *_firstname with middle/last left blank.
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

<form method="post" action="<?= esc($form_action) ?>" id="blotter-form" class="form-grid">
    <?= csrf_input() ?>

    <div class="form-group">
        <label for="blotter_owner_firstname">Complainant First Name *</label>
        <input
            type="text"
            id="blotter_owner_firstname"
            name="blotter_owner_firstname"
            class="form-input"
            value="<?= esc($old['blotter_owner_firstname'] ?? $blotter['blotter_owner_firstname'] ?? '') ?>"
            required
        >
    </div>

    <div class="form-group">
        <label for="blotter_owner_midname">Complainant Middle Name</label>
        <input
            type="text"
            id="blotter_owner_midname"
            name="blotter_owner_midname"
            class="form-input"
            value="<?= esc($old['blotter_owner_midname'] ?? $blotter['blotter_owner_midname'] ?? '') ?>"
        >
    </div>

    <div class="form-group">
        <label for="blotter_owner_lastname">Complainant Last Name</label>
        <input
            type="text"
            id="blotter_owner_lastname"
            name="blotter_owner_lastname"
            class="form-input"
            value="<?= esc($old['blotter_owner_lastname'] ?? $blotter['blotter_owner_lastname'] ?? '') ?>"
        >
    </div>

    <div class="form-group">
        <label for="blotter_to_firstname">Complainee First Name *</label>
        <input
            type="text"
            id="blotter_to_firstname"
            name="blotter_to_firstname"
            class="form-input"
            value="<?= esc($old['blotter_to_firstname'] ?? $blotter['blotter_to_firstname'] ?? '') ?>"
            required
        >
    </div>

    <div class="form-group">
        <label for="blotter_to_midname">Complainee Middle Name</label>
        <input
            type="text"
            id="blotter_to_midname"
            name="blotter_to_midname"
            class="form-input"
            value="<?= esc($old['blotter_to_midname'] ?? $blotter['blotter_to_midname'] ?? '') ?>"
        >
    </div>

    <div class="form-group">
        <label for="blotter_to_lastname">Complainee Last Name</label>
        <input
            type="text"
            id="blotter_to_lastname"
            name="blotter_to_lastname"
            class="form-input"
            value="<?= esc($old['blotter_to_lastname'] ?? $blotter['blotter_to_lastname'] ?? '') ?>"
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
