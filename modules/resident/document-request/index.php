<?php
/**
 * =====================================================================
 * DOCUMENT REQUEST (resident side) — modules/resident/document-request/index.php
 * =====================================================================
 * MODULE_SPEC.md 1.1.1. Feeds the exact same `document_request` table
 * and status flow as the staff side (modules/admin/document-requests/,
 * Phase 5A) — this just sets resident_id instead of leaving it NULL.
 *
 * ACCESS: only role 'Resident', and only once verification_status =
 * 'Verified' (Phase 6B). A resident account only gets a session at all
 * once Verified (see modules/resident/login.php), so an unverified
 * visitor here would have to be a Pending/Rejected account whose status
 * changed mid-session — re-checked against the live row below rather
 * than trusted from login time.
 *
 * A resident's portal account IS their resident_records row (there is
 * no separate accounts table for residents — see the schema comment on
 * resident_records.username/password, and modules/resident/login.php,
 * which sets $_SESSION['user_id'] = resident_records.id). So "pre-fill
 * from the resident's own resident_records row" and "the logged-in
 * resident" are the same lookup: WHERE id = $_SESSION['user_id'].
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

require_resident_login();
require_feature('eservice.document_request');  // System Administrator can switch this e-service off (module 2.8.4)

$stmt = $pdo->prepare(
    'SELECT firstname, midname, lastname, dob, pob, email, contact_no, verification_status
     FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$resident = $stmt->fetch();

// Shouldn't happen (the session itself came from this row), but a
// staff member could have archived the resident record after login —
// treat a missing/archived row the same as "not verified" below rather
// than crashing on null array access.
$is_verified = $resident && $resident['verification_status'] === VERIFICATION_VERIFIED;

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];

$doc_types = [];
foreach ($pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id') as $row) {
    $doc_types[(int) $row['id']] = $row['doctype_name'];
}
$payment_types = [];
foreach ($pdo->query('SELECT id, type_name FROM payment_type ORDER BY id') as $row) {
    $payment_types[(int) $row['id']] = $row['type_name'];
}

/** current value for a field: a failed re-submit wins, then the resident record. */
$val = function (string $key, string $residentKey = null) use ($old, $resident) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    return $resident[$residentKey ?? $key] ?? '';
};

$page_title = 'Document Request — Barangay Balibago Portal';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-header">
    <h1>Document Request</h1>
    <p class="text-muted">Apply online for a Barangay Clearance, Certificate of Indigency, Certificate of Residency, or Barangay ID.</p>
</div>

<?php if (!$is_verified): ?>
    <div class="section text-center" style="max-width:560px;margin:0 auto;">
        <div class="feature-card-icon">&#9203;</div>
        <?php if (!$resident): ?>
            <h2>We couldn't load your resident profile</h2>
            <p class="text-muted">Please visit the barangay hall for assistance.</p>
        <?php elseif ($resident['verification_status'] === VERIFICATION_REJECTED): ?>
            <h2>Your registration was not approved</h2>
            <p class="text-muted">Document requests need a verified resident profile. Please visit the barangay hall to resolve this before applying.</p>
        <?php else: ?>
            <h2>Your account is pending verification</h2>
            <p class="text-muted">
                Document requests open up once barangay staff verify your registration
                (government ID + address check). You'll be able to apply here as soon as
                that's done — no need to submit anything again in the meantime.
            </p>
        <?php endif; ?>
        <a href="<?= esc(BASE_URL) ?>/modules/resident/services.php" class="btn btn-secondary">Back to Services</a>
    </div>
<?php else: ?>

    <div class="section" style="max-width:640px;margin:0 auto;">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= esc($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="controller.php" id="docreq-form">
            <?= csrf_input() ?>

            <h3>Your details</h3>
            <p class="text-muted" style="margin-top:-8px;">Pre-filled from your resident profile — fix anything that's out of date.</p>

            <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
                <div class="form-group" style="flex:1; min-width:160px;">
                    <label for="firstname">First name *</label>
                    <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($val('firstname')) ?>" required maxlength="50">
                </div>
                <div class="form-group" style="flex:1; min-width:160px;">
                    <label for="midname">Middle name</label>
                    <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($val('midname')) ?>" maxlength="50">
                </div>
                <div class="form-group" style="flex:1; min-width:160px;">
                    <label for="lastname">Last name *</label>
                    <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($val('lastname')) ?>" required maxlength="50">
                </div>
            </div>

            <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
                <div class="form-group" style="flex:1; min-width:160px;">
                    <label for="dob">Date of birth</label>
                    <input type="date" id="dob" name="dob" class="form-input" value="<?= esc(substr((string) $val('dob'), 0, 10)) ?>">
                </div>
                <div class="form-group" style="flex:2; min-width:220px;">
                    <label for="pob">Place of birth</label>
                    <input type="text" id="pob" name="pob" class="form-input" value="<?= esc($val('pob')) ?>">
                </div>
            </div>

            <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
                <div class="form-group" style="flex:1; min-width:160px;">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" class="form-input" value="<?= esc($val('email')) ?>" maxlength="50">
                </div>
                <div class="form-group" style="flex:1; min-width:160px;">
                    <label for="contactno">Contact number</label>
                    <input type="text" id="contactno" name="contactno" class="form-input" value="<?= esc($val('contactno', 'contact_no')) ?>" maxlength="50">
                </div>
            </div>

            <h3>Request</h3>

            <div class="form-group">
                <label for="doc_type">Document *</label>
                <select id="doc_type" name="doc_type" class="form-select" required>
                    <option value="">-- Select a document --</option>
                    <?php foreach ($doc_types as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= (string) $val('doc_type') === (string) $id ? 'selected' : '' ?>>
                            <?= esc($name) ?> — ₱<?= number_format(DOCREQ_FEES[$id] ?? 0, 2) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="docreq_purpose">Purpose *</label>
                <textarea id="docreq_purpose" name="docreq_purpose" class="form-input" rows="4" required><?= esc($val('docreq_purpose')) ?></textarea>
            </div>

            <div class="form-group">
                <label for="payment_type">Payment method *</label>
                <select id="payment_type" name="payment_type" class="form-select" required>
                    <option value="">-- Select how you'll pay --</option>
                    <?php foreach ($payment_types as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= (string) $val('payment_type') === (string) $id ? 'selected' : '' ?>>
                            <?= esc($name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">Choose <strong>PayMongo (Test Mode)</strong> to pay online now — you'll be taken to a secure checkout page right after submitting, and staff start processing once payment clears. For E-Wallet or Bank Transfer, staff confirm your payment when the document is released.</small>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Submit Request</button>
                <a href="<?= esc(BASE_URL) ?>/modules/resident/services.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>

<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php'; ?>
