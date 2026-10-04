<?php
/**
 * =====================================================================
 * DOCUMENT PURPOSE FORM PARTIAL  modules/admin/document-purposes/_form.php
 * =====================================================================
 * Shared by form.php (add + edit). Fields: doc_type, label, sort_order.
 *
 * The document is fixed once a purpose exists (shown read-only on edit):
 * requests already filed under it point at this row, and moving it to
 * another document would pair those requests with the wrong document.
 * To offer the same wording for another document, add a new purpose.
 *
 * Expects: $form_action, $doc_types (id => name), $purpose (row or
 * prefill), $editing, $old, $errors.
 * =====================================================================
 */

$old = $old ?? [];
$errors = $errors ?? [];
$purpose = $purpose ?? [];

$val = fn (string $key) => (string) ($old[$key] ?? $purpose[$key] ?? '');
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

<form method="post" action="<?= esc($form_action) ?>">
    <?= csrf_input() ?>

    <div class="form-group">
        <label for="doc_type">Document *</label>
        <?php if ($editing): ?>
            <input type="text" id="doc_type" class="form-input" value="<?= esc($doc_types[(int) $purpose['doc_type']] ?? '') ?>" disabled>
            <small class="text-muted">Can't be changed once a purpose exists. To offer the same purpose for another document, add it there.</small>
        <?php else: ?>
            <select id="doc_type" name="doc_type" class="form-select" required>
                <option value="">-- Select a document --</option>
                <?php foreach ($doc_types as $id => $name): ?>
                    <option value="<?= (int) $id ?>" <?= $val('doc_type') === (string) $id ? 'selected' : '' ?>><?= esc($name) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label for="label">Purpose *</label>
        <input type="text" id="label" name="label" class="form-input" maxlength="100" required
               value="<?= esc($val('label')) ?>" placeholder="e.g. Employment / Job application">
        <?php if ($editing): ?>
            <small class="text-muted">Renaming only affects new requests. Documents already issued keep the wording they were filed with.</small>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label for="sort_order">Order in the list</label>
        <input type="number" id="sort_order" name="sort_order" class="form-input" min="0" max="9999" step="1"
               value="<?= esc($val('sort_order')) ?>">
        <small class="text-muted">Lower numbers come first. Leave blank to put it at the end. "Other" is always shown last.</small>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Purpose</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>
