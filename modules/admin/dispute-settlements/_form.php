<?php
/**
 * Only *_firstname is required: neither party is a resident_records FK (a dispute can name someone
 * outside the system), so a non-person entry (a business, "unknown person") goes in *_firstname with
 * the rest blank.
 */

$old = $old ?? [];
$errors = $errors ?? [];
$dispute = $dispute ?? [];
$status_value = $old['status'] ?? $dispute['status'] ?? 'Scheduled';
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

<form method="post" action="<?= esc($form_action) ?>" data-warn-unsaved data-search-url="../blotters/resident-search.php" id="dispute-form" class="form-grid">
    <?= csrf_input() ?>

    <div class="form-group form-group--full">
        <label for="complainant_search">Search Resident Records (complainant)</label>
        <div class="combobox" data-party-search data-prefix="complainant">
            <input type="text" id="complainant_search" class="form-input" autocomplete="off" placeholder="Type a name to fill the fields below, or type them in yourself"
                   role="combobox" aria-expanded="false" aria-controls="complainant_search_results" aria-autocomplete="list">
            <ul id="complainant_search_results" class="combobox-options" role="listbox" hidden></ul>
        </div>
    </div>

    <div class="form-group">
        <label for="complainant_firstname">Complainant First Name *</label>
        <input
            type="text"
            id="complainant_firstname"
            name="complainant_firstname"
            class="form-input"
            value="<?= esc($old['complainant_firstname'] ?? $dispute['complainant_firstname'] ?? '') ?>"
            required
        >
    </div>

    <div class="form-group">
        <label for="complainant_midname">Complainant Middle Name</label>
        <input
            type="text"
            id="complainant_midname"
            name="complainant_midname"
            class="form-input"
            value="<?= esc($old['complainant_midname'] ?? $dispute['complainant_midname'] ?? '') ?>"
        >
    </div>

    <div class="form-group">
        <label for="complainant_lastname">Complainant Last Name</label>
        <input
            type="text"
            id="complainant_lastname"
            name="complainant_lastname"
            class="form-input"
            value="<?= esc($old['complainant_lastname'] ?? $dispute['complainant_lastname'] ?? '') ?>"
        >
    </div>

    <div class="form-group form-group--full">
        <label for="complainee_search">Search Resident Records (complainee)</label>
        <div class="combobox" data-party-search data-prefix="complainee">
            <input type="text" id="complainee_search" class="form-input" autocomplete="off" placeholder="Type a name to fill the fields below, or type them in yourself"
                   role="combobox" aria-expanded="false" aria-controls="complainee_search_results" aria-autocomplete="list">
            <ul id="complainee_search_results" class="combobox-options" role="listbox" hidden></ul>
        </div>
    </div>

    <div class="form-group">
        <label for="complainee_firstname">Complainee First Name *</label>
        <input
            type="text"
            id="complainee_firstname"
            name="complainee_firstname"
            class="form-input"
            value="<?= esc($old['complainee_firstname'] ?? $dispute['complainee_firstname'] ?? '') ?>"
            required
        >
    </div>

    <div class="form-group">
        <label for="complainee_midname">Complainee Middle Name</label>
        <input
            type="text"
            id="complainee_midname"
            name="complainee_midname"
            class="form-input"
            value="<?= esc($old['complainee_midname'] ?? $dispute['complainee_midname'] ?? '') ?>"
        >
    </div>

    <div class="form-group">
        <label for="complainee_lastname">Complainee Last Name</label>
        <input
            type="text"
            id="complainee_lastname"
            name="complainee_lastname"
            class="form-input"
            value="<?= esc($old['complainee_lastname'] ?? $dispute['complainee_lastname'] ?? '') ?>"
        >
    </div>

    <div class="form-group">
        <label for="dispute_title">Title/Subject *</label>
        <input
            type="text"
            id="dispute_title"
            name="dispute_title"
            class="form-input"
            value="<?= esc($old['dispute_title'] ?? $dispute['dispute_title'] ?? '') ?>"
            required
        >
    </div>

    <div class="form-group">
        <label for="dispute_desc">Description *</label>
        <textarea
            id="dispute_desc"
            name="dispute_desc"
            class="form-input"
            rows="6"
            required
        ><?= esc($old['dispute_desc'] ?? $dispute['dispute_desc'] ?? '') ?></textarea>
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
            value="<?= esc($old['date_filed'] ?? ($dispute ? substr($dispute['date_filed'] ?? '', 0, 10) : date('Y-m-d'))) ?>"
            required
        >
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Dispute Settlement</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>
