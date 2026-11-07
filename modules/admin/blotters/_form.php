<?php
/**
 * Only *_firstname is required: neither party is a resident_records FK (a blotter can name someone
 * outside the system), so a non-person entry (a business, "unknown person") goes in *_firstname with
 * the rest blank.
 */

$old = $old ?? [];
$errors = $errors ?? [];
$blotter = $blotter ?? [];
$status_value = $old['status'] ?? $blotter['status'] ?? 'Scheduled';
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

<form method="post" action="<?= esc($form_action) ?>" data-warn-unsaved data-search-url="resident-search.php" id="blotter-form" class="form-grid">
    <?= csrf_input() ?>

    <div class="form-group form-group--full">
        <label for="owner_search">Search Resident Records (complainant)</label>
        <div class="combobox" data-party-search data-prefix="blotter_owner">
            <input type="text" id="owner_search" class="form-input" autocomplete="off" placeholder="Type a name to fill the fields below, or type them in yourself"
                   role="combobox" aria-expanded="false" aria-controls="owner_search_results" aria-autocomplete="list">
            <ul id="owner_search_results" class="combobox-options" role="listbox" hidden></ul>
        </div>
    </div>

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

    <div class="form-group form-group--full">
        <label for="to_search">Search Resident Records (complainee)</label>
        <div class="combobox" data-party-search data-prefix="blotter_to">
            <input type="text" id="to_search" class="form-input" autocomplete="off" placeholder="Type a name to fill the fields below, or type them in yourself"
                   role="combobox" aria-expanded="false" aria-controls="to_search_results" aria-autocomplete="list">
            <ul id="to_search_results" class="combobox-options" role="listbox" hidden></ul>
        </div>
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

    <?php render_blotter_reason_fields($pdo, $old, $blotter); ?>

    <div class="form-group">
        <label for="blotter_desc">Case Description *</label>
        <textarea
            id="blotter_desc"
            name="blotter_desc"
            class="form-input"
            rows="6"
            placeholder="What happened, when and where it happened, who was involved or saw it, and what the complainant is asking for."
            required
        ><?= esc($old['blotter_desc'] ?? $blotter['blotter_desc'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
        <label for="status">Status *</label>
        <select id="status" name="status" class="form-select" required>
            <option value="">-- Select --</option>
            <option value="Scheduled" <?= $status_value === 'Scheduled' ? 'selected' : '' ?>>Scheduled</option>
            <option value="Active" <?= $status_value === 'Active' ? 'selected' : '' ?>>Active</option>
            <option value="Settled" <?= $status_value === 'Settled' ? 'selected' : '' ?>>Settled</option>
        </select>
    </div>

    <div class="form-group">
        <label for="date_filed">Date Filed *</label>
        <input
            type="date"
            id="date_filed"
            name="date_filed"
            class="form-input"
            value="<?= esc($old['date_filed'] ?? ($blotter ? substr($blotter['date_filed'] ?? '', 0, 10) : date('Y-m-d'))) ?>"
            required
        >
    </div>

    <?php
    $fee_existing = $blotter['fee_amount'] ?? null;
    $fee_shown = $fee_existing !== null ? (float) $fee_existing : blotter_fee_centavos() / 100;
    $fee_checked = $old ? !empty($old['fee_paid']) : $fee_existing !== null;
    ?>
    <?php if ($fee_shown > 0): ?>
        <div class="form-group form-group--full">
            <label style="display:flex; gap:var(--spacing-8); align-items:flex-start; cursor:pointer;">
                <input type="checkbox" name="fee_paid" value="1" <?= $fee_checked ? 'checked' : '' ?> style="margin-top:3px;">
                <span>This blotter needed the &#8369;<?= esc(peso_plain($fee_shown)) ?> payment, and the complainant paid it in cash.</span>
            </label>
            <span class="form-help">It is counted in Revenue Records. Leave it unticked when no fee was collected.</span>
        </div>
    <?php endif; ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Blotter</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>
