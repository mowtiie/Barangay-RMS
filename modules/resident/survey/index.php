<?php
/**
 * =====================================================================
 * SURVEY (resident side)  modules/resident/survey/index.php
 * =====================================================================
 * MODULE_SPEC.md 1.1.3  the same census survey a BHW would normally
 * collect house-to-house, available online. Feeds `survey_submissions`,
 * NOT `resident_records` directly  every submission sits as
 * verification_status='Pending' until a Secretary/BHW reviews it
 * (modules/admin/survey-review/), checks it against existing records
 * for duplicates/fraud, and merges it in.
 *
 * ACCESS: 'Resident' role only  deliberately NOT gated on
 * verification_status = 'Verified' the way Document Request is
 * (modules/resident/document-request/). Document requests need a
 * trusted, already-confirmed identity because they release an official
 * document; the survey is the OPPOSITE direction  it's how a resident
 * (including one still Pending, or even one the portal never finished
 * verifying) helps get their own census record accurate/complete in
 * the first place. Gating it behind verification would make it
 * useless for exactly the residents it's most likely to help. The
 * duplicate/fraud check + human review before anything touches
 * resident_records is what keeps this safe to leave open.
 *
 * Pre-fills from the resident's own resident_records row (same lookup
 * as Document Request  see that module's header comment: a resident's
 * portal account IS their resident_records row, there's no separate
 * link to chase). Purely a convenience default; every field stays
 * editable, and the duplicate check re-derives its own match from
 * whatever was actually submitted, not from this pre-fill.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_resident_login();
require_feature('eservice.survey');  // System Administrator can switch this e-service off (module 2.8.4)

$stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
$stmt->execute([(int) $_SESSION['user_id']]);
$resident = $stmt->fetch() ?: [];

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];

/** current value for a field: a failed re-submit wins, then the resident's own record. */
$val = function (string $key) use ($old, $resident) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    return $resident[$key] ?? '';
};

$page_title = 'Resident Survey  Barangay Balibago Portal';
$active = 'survey';
require __DIR__ . '/../portal/partials/header.php';
?>

<div class="page-header">
    <h1>Resident Survey</h1>
    <p class="text-muted">Help us keep barangay records accurate and up to date. Barangay staff review every submission before it's added to the official record.</p>
</div>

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

    <form method="post" action="controller.php" id="survey-form" enctype="multipart/form-data">
        <?= csrf_input() ?>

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
                <label for="dob">Date of birth *</label>
                <input type="date" id="dob" name="dob" class="form-input" value="<?= esc(substr((string) $val('dob'), 0, 10)) ?>" max="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="gender">Gender</label>
                <select id="gender" name="gender" class="form-select">
                    <option value="">-- Select --</option>
                    <?php foreach (SURVEY_GENDERS as $g): ?>
                        <option value="<?= esc($g) ?>" <?= $val('gender') === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="civil_status">Civil status</label>
                <select id="civil_status" name="civil_status" class="form-select">
                    <option value="">-- Select --</option>
                    <?php foreach (SURVEY_CIVIL_STATUSES as $cs): ?>
                        <option value="<?= esc($cs) ?>" <?= $val('civil_status') === $cs ? 'selected' : '' ?>><?= esc($cs) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="religion">Religion</label>
                <input type="text" id="religion" name="religion" class="form-input" value="<?= esc($val('religion')) ?>">
            </div>
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="nationality">Nationality</label>
                <input type="text" id="nationality" name="nationality" class="form-input" value="<?= esc($val('nationality') ?: 'Filipino') ?>">
            </div>
            <?php render_pob_fields($val('pob_city'), $val('pob_province'), 'style="flex:1; min-width:160px;"'); ?>
        </div>

        <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="contact_no">Contact number</label>
                <input type="text" id="contact_no" name="contact_no" class="form-input" value="<?= esc($val('contact_no')) ?>">
            </div>
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="national_id_no">Government ID number</label>
                <input type="text" id="national_id_no" name="national_id_no" class="form-input" value="<?= esc($val('national_id_no')) ?>">
            </div>
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="sitio">Sitio</label>
                <input type="text" id="sitio" name="sitio" class="form-input" value="<?= esc($val('sitio')) ?>">
            </div>
        </div>

        <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="occupation">Occupation</label>
                <input type="text" id="occupation" name="occupation" class="form-input" value="<?= esc($val('occupation')) ?>">
            </div>
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="house_no">House number</label>
                <input type="text" id="house_no" name="house_no" class="form-input" value="<?= esc($val('house_no')) ?>">
            </div>
        </div>

        <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="voter_status">Voter status</label>
                <select id="voter_status" name="voter_status" class="form-select">
                    <option value="">-- Select --</option>
                    <?php foreach (SURVEY_VOTER_STATUSES as $vs): ?>
                        <option value="<?= esc($vs) ?>" <?= $val('voter_status') === $vs ? 'selected' : '' ?>><?= esc($vs) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex:1; min-width:160px;">
                <label for="precinct_no">Precinct number</label>
                <input type="text" id="precinct_no" name="precinct_no" class="form-input" value="<?= esc($val('precinct_no')) ?>">
            </div>
        </div>

        <?php render_survey_photo_field(); // optional, checked by barangay staff on review (includes/survey.php) ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Submit Survey</button>
            <a href="<?= esc(resident_landing_url()) ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
