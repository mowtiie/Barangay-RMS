<?php
/**
 * =====================================================================
 * DOCUMENT REQUEST FORM PARTIAL  modules/admin/document-requests/_form.php
 * =====================================================================
 * Shared by form.php: add-mode = walk-in intake, edit-mode = fix applicant
 * details before the document is released). Rendered inside .main-content.
 *
 * Expects, set by the including page:
 *   $form_action  string  controller.php?action=add | ?action=edit&id=N
 *   $errors       string[] (optional) validation messages
 *   $old          array    (optional) re-fill values from a failed submit
 *   $request      array    (optional) existing row when editing
 *   $doc_types    array    id => name  (the canonical 4)
 *   $payment_types array   id => name
 *   $is_walkin    bool     docs/WALKIN_DOCUMENT_FEE_PLAN.md  true unless
 *                          editing an existing ONLINE (resident_id NOT
 *                          NULL) request; drives the fee shown per
 *                          document option below
 *
 * Walk-in requests are entered for people who don't have a portal
 * account, so this is plain data entry  there's no resident_id link
 * (see MODULE_SPEC.md 2.3: "Walk-in requests can be added manually by
 * the Secretary"). The resident-portal side, built later, pre-fills
 * these fields from the logged-in resident's own record instead.
 * =====================================================================
 */

$old = $old ?? [];
$errors = $errors ?? [];
$request = $request ?? [];

/** current value for a field: submitted value wins, then existing row. */
$val = function (string $key) use ($old, $request) {
    return $old[$key] ?? $request[$key] ?? '';
};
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

<form method="post" action="<?= esc($form_action) ?>" id="docreq-form">
    <?= csrf_input() ?>

    <h3>Applicant</h3>

    <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
        <div class="form-group" style="flex:1; min-width:180px;">
            <label for="firstname">First name *</label>
            <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($val('firstname')) ?>" required maxlength="50">
        </div>
        <div class="form-group" style="flex:1; min-width:180px;">
            <label for="midname">Middle name</label>
            <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($val('midname')) ?>" maxlength="50">
        </div>
        <div class="form-group" style="flex:1; min-width:180px;">
            <label for="lastname">Last name *</label>
            <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($val('lastname')) ?>" required maxlength="50">
        </div>
    </div>

    <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
        <div class="form-group" style="flex:1; min-width:180px;">
            <label for="dob">Date of birth</label>
            <input type="date" id="dob" name="dob" class="form-input" value="<?= esc(substr((string) $val('dob'), 0, 10)) ?>">
        </div>
        <?php render_pob_fields($val('pob_city'), $val('pob_province'), 'style="flex:1; min-width:180px;"'); ?>
    </div>

    <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
        <div class="form-group" style="flex:1; min-width:180px;">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" class="form-input" value="<?= esc($val('email')) ?>" maxlength="50">
        </div>
        <div class="form-group" style="flex:1; min-width:180px;">
            <label for="contactno">Contact number</label>
            <input type="text" id="contactno" name="contactno" class="form-input" value="<?= esc($val('contactno')) ?>" maxlength="50">
        </div>
    </div>

    <h3>Request</h3>

    <div class="form-group">
        <label for="doc_type">Document *</label>
        <select id="doc_type" name="doc_type" class="form-select" required>
            <option value="">-- Select a document --</option>
            <?php foreach ($doc_types as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) $val('doc_type') === (string) $id ? 'selected' : '' ?>>
                    <?= esc($name) ?>  <?= $is_walkin ? 'Free (walk-in)' : '₱' . number_format(docreq_fee((int) $id), 2) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <?php
    // Predefined purposes + "Other" (includes/document-purposes.php). A
    // failed re-submit wins; otherwise an existing request's own purpose.
    $purposes = docreq_purposes_by_doctype($pdo);
    [$purpose_choice, $purpose_other] = array_key_exists('purpose_choice', $old)
        ? [(string) $old['purpose_choice'], (string) ($old['purpose_other'] ?? '')]
        : docreq_purpose_prefill($request, $purposes);
    render_purpose_fields($doc_types, $purposes, $purpose_choice, $purpose_other);
    ?>

    <div class="form-group">
        <label for="payment_type">Payment method</label>
        <select id="payment_type" name="payment_type" class="form-select">
            <option value="">Not specified / cash at counter</option>
            <?php foreach ($payment_types as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) $val('payment_type') === (string) $id ? 'selected' : '' ?>>
                    <?= esc($name) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <small class="text-muted"><?= $is_walkin
            ? 'Walk-in requests are free  no payment is collected, so this field has no effect.'
            : 'This is the method the resident chose when they submitted online (PayMongo, E-Wallet, or Bank Transfer/cash at the counter).' ?></small>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Request</button>
        <a href="<?= isset($request['id']) ? 'view.php?id=' . (int) $request['id'] : 'index.php' ?>" class="btn btn-secondary">Cancel</a>
    </div>
</form>
