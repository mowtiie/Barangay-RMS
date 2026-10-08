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
 *
 * Layout (2026-10 revamp): the form is split into short sections
 * (Personal, Background, Contact & address, Voter info & ID photo), fields
 * that came from the resident's own record are marked with a blue edge so
 * they know what to check, and a successful submit shows a confirmation
 * card (?submitted=1) instead of the form again. The submit button
 * disables itself on click so a double-click can't file two surveys.
 *
 * Status + one pending survey (2026-10): the resident's latest online
 * submission (survey_submissions.submitted_by_resident_id) shows as a status
 * card (waiting / approved / not accepted, with the reviewer's reason). While
 * one is pending, the form is pre-filled from it and saving UPDATES that
 * submission instead of filing a second (see controller.php).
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

// Latest online survey this resident filed, if any (older ones are deleted by the retention schedule).
$sub_stmt = $pdo->prepare(
    'SELECT id, verification_status, submitted_data, verified_date, date_added
     FROM survey_submissions WHERE submitted_by_resident_id = ? AND submitted_via = ?
     ORDER BY id DESC LIMIT 1'
);
$sub_stmt->execute([(int) $_SESSION['user_id'], SURVEY_VIA_ONLINE]);
$my_sub = $sub_stmt->fetch() ?: null;
$my_sub_data = $my_sub ? (json_decode((string) $my_sub['submitted_data'], true) ?: []) : [];
$is_pending = $my_sub && $my_sub['verification_status'] === VERIFICATION_PENDING;

/** current value for a field: a failed re-submit wins, then the pending survey being edited, then the resident's own record. */
$val = function (string $key) use ($old, $resident, $is_pending, $my_sub_data) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($is_pending && array_key_exists($key, $my_sub_data)) {
        return $my_sub_data[$key] ?? '';
    }
    return $resident[$key] ?? '';
};

/** ' is-prefilled' when the field is showing the resident's own saved value (not a failed re-submit). */
$pf = function (string $key) use ($old, $resident, $is_pending): string {
    return !$is_pending && !array_key_exists($key, $old) && trim((string) ($resident[$key] ?? '')) !== '' ? ' is-prefilled' : '';
};

$submitted = isset($_GET['submitted']);
$has_prefill = !$is_pending && !array_key_exists('firstname', $old) && trim((string) ($resident['firstname'] ?? '')) !== '';

$page_title = 'Resident Survey | ' . BARANGAY_NAME;
$active = 'survey';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .survey-wrap { max-width: 760px; margin: 0 auto; }
    .survey-section { border: 1px solid var(--color-border); border-radius: var(--border-radius-md); padding: var(--spacing-16) var(--spacing-24) var(--spacing-8); margin: 0 0 var(--spacing-24); min-width: 0; }
    .survey-section legend { font-weight: var(--font-weight-bold); font-size: var(--font-size-large); padding: 0 var(--spacing-8); }
    .survey-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 var(--spacing-16); }
    .survey-grid--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .survey-wrap .form-input.is-prefilled,
    .survey-wrap .form-select.is-prefilled { border-left: 3px solid var(--color-primary); }
    .survey-status { border: 1px solid var(--color-border); border-left-width: 4px; border-radius: var(--border-radius-md); background: var(--color-surface); padding: var(--spacing-16); margin: 0 0 var(--spacing-24); }
    .survey-status--pending { border-left-color: var(--color-warning); }
    .survey-status--verified { border-left-color: var(--color-success); }
    .survey-status--rejected { border-left-color: var(--color-danger); }
    .survey-status-head { display: flex; gap: var(--spacing-12); align-items: center; flex-wrap: wrap; margin-bottom: var(--spacing-8); }
    .survey-status p { margin: 0 0 var(--spacing-8); }
    .survey-status p:last-child { margin-bottom: 0; }
    .survey-done { text-align: center; padding: var(--spacing-48) var(--spacing-24); }
    .survey-done-icon { font-size: 48px; margin-bottom: var(--spacing-16); }
    .survey-done ol { text-align: left; display: inline-block; margin: var(--spacing-16) 0; line-height: 1.7; }
    .survey-done .form-actions { justify-content: center; }
    @media (max-width: 700px) {
        .survey-grid, .survey-grid--3 { grid-template-columns: minmax(0, 1fr); }
        .survey-section { padding: var(--spacing-16) var(--spacing-16) var(--spacing-8); }
    }
</style>

<div class="page-header">
    <h1>Resident Survey</h1>
    <?php if (!$submitted): ?>
        <p class="text-muted">
            Takes about 3 minutes. It keeps your barangay record accurate and up to date.
            Barangay staff review every answer before anything in the official record changes,
            and your details are used only for barangay records.
            <?php if ($has_prefill): ?>Fields with a blue edge are already on file; please correct anything out of date.<?php endif; ?>
        </p>
    <?php endif; ?>
</div>

<div class="survey-wrap">
<?php if ($submitted): ?>
    <div class="section survey-done">
        <div class="survey-done-icon" aria-hidden="true">&#9989;</div>
        <h2><?= $_GET['submitted'] === 'updated' ? 'Survey updated' : 'Survey submitted' ?></h2>
        <p class="text-muted"><?= $_GET['submitted'] === 'updated' ? 'Your changes replaced your earlier answers, which were still waiting for review.' : 'Thank you.' ?> Here's what happens next:</p>
        <ol>
            <li>Barangay staff check your answers against the existing records.</li>
            <li>Once approved, your record is updated. If something doesn't match, they may contact you.</li>
            <li>Come back to this page any time to see where it stands.</li>
        </ol>
        <div class="form-actions">
            <a href="<?= esc(resident_landing_url()) ?>" class="btn btn-primary">Back to Home</a>
            <a href="index.php" class="btn btn-secondary">View status</a>
        </div>
    </div>
<?php else: ?>
    <?php if (!empty($errors)): ?>
        <div class="alert alert-error" role="alert">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= esc($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($my_sub): ?>
        <?php
        $sub_status = $my_sub['verification_status'];
        $sub_class = $sub_status === VERIFICATION_VERIFIED ? 'verified' : ($sub_status === VERIFICATION_REJECTED ? 'rejected' : 'pending');
        $sub_label = $sub_status === VERIFICATION_VERIFIED ? 'Approved' : ($sub_status === VERIFICATION_REJECTED ? 'Not accepted' : 'Waiting for review');
        ?>
        <div class="survey-status survey-status--<?= $sub_class ?>">
            <div class="survey-status-head">
                <strong>Your survey</strong>
                <span class="badge" style="background-color:<?= survey_status_badge_color($sub_status) ?>;"><?= esc($sub_label) ?></span>
            </div>
            <?php if ($is_pending): ?>
                <p>We received it on <?= esc(format_date($my_sub['date_added'], 'M j, Y')) ?>. Barangay staff will review it soon.</p>
                <p class="text-muted">Need to change something? Edit the answers below and save: it replaces this survey, so you won't file a second one.</p>
            <?php elseif ($sub_status === VERIFICATION_VERIFIED): ?>
                <p>Approved on <?= esc(format_date($my_sub['verified_date'] ?? $my_sub['date_added'], 'M j, Y')) ?>. Your barangay record has been updated.</p>
                <p class="text-muted">Submit again below only if your details change.</p>
            <?php else: ?>
                <p>Reviewed on <?= esc(format_date($my_sub['verified_date'] ?? $my_sub['date_added'], 'M j, Y')) ?> and not accepted.</p>
                <?php if (!empty($my_sub_data['_review_note'])): ?>
                    <p><strong>Reason from the barangay:</strong> <?= esc($my_sub_data['_review_note']) ?></p>
                <?php endif; ?>
                <p class="text-muted">Please correct it below and submit again, or visit the barangay hall for help.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="controller.php" id="survey-form" enctype="multipart/form-data">
        <?= csrf_input() ?>

        <fieldset class="survey-section">
            <legend>Personal information</legend>
            <div class="survey-grid survey-grid--3">
                <div class="form-group">
                    <label for="firstname">First name *</label>
                    <input type="text" id="firstname" name="firstname" class="form-input<?= $pf('firstname') ?>" value="<?= esc($val('firstname')) ?>" required maxlength="50">
                </div>
                <div class="form-group">
                    <label for="midname">Middle name</label>
                    <input type="text" id="midname" name="midname" class="form-input<?= $pf('midname') ?>" value="<?= esc($val('midname')) ?>" maxlength="50">
                </div>
                <div class="form-group">
                    <label for="lastname">Last name *</label>
                    <input type="text" id="lastname" name="lastname" class="form-input<?= $pf('lastname') ?>" value="<?= esc($val('lastname')) ?>" required maxlength="50">
                </div>
                <div class="form-group">
                    <label for="dob">Date of birth *</label>
                    <input type="date" id="dob" name="dob" class="form-input<?= $pf('dob') ?>" value="<?= esc(substr((string) $val('dob'), 0, 10)) ?>" max="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select id="gender" name="gender" class="form-select<?= $pf('gender') ?>">
                        <option value="">-- Select --</option>
                        <?php foreach (SURVEY_GENDERS as $g): ?>
                            <option value="<?= esc($g) ?>" <?= $val('gender') === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="civil_status">Civil status</label>
                    <select id="civil_status" name="civil_status" class="form-select<?= $pf('civil_status') ?>">
                        <option value="">-- Select --</option>
                        <?php foreach (SURVEY_CIVIL_STATUSES as $cs): ?>
                            <option value="<?= esc($cs) ?>" <?= $val('civil_status') === $cs ? 'selected' : '' ?>><?= esc($cs) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </fieldset>

        <fieldset class="survey-section">
            <legend>Background</legend>
            <div class="survey-grid">
                <div class="form-group">
                    <label for="religion">Religion</label>
                    <input type="text" id="religion" name="religion" maxlength="50" class="form-input<?= $pf('religion') ?>" value="<?= esc($val('religion')) ?>">
                </div>
                <div class="form-group">
                    <label for="nationality">Nationality</label>
                    <input type="text" id="nationality" name="nationality" maxlength="50" class="form-input<?= $pf('nationality') ?>" value="<?= esc($val('nationality') ?: 'Filipino') ?>">
                </div>
                <?php render_pob_fields($val('pob_city'), $val('pob_province'), '', [
                    'hint'             => 'Where you were born, not where you live now.',
                    'default_province' => 'Batangas',
                    'home_city'        => 'Lian',
                ]); ?>
                <div class="form-group">
                    <label for="occupation">Occupation</label>
                    <input type="text" id="occupation" name="occupation" maxlength="255" class="form-input<?= $pf('occupation') ?>" value="<?= esc($val('occupation')) ?>">
                    <span class="form-help">Write "None" or "Student" if it applies.</span>
                </div>
            </div>
        </fieldset>

        <fieldset class="survey-section">
            <legend>Contact and address</legend>
            <div class="survey-grid">
                <div class="form-group">
                    <label for="contact_no">Contact number</label>
                    <input type="text" id="contact_no" name="contact_no" maxlength="20" class="form-input<?= $pf('contact_no') ?>" value="<?= esc($val('contact_no')) ?>" inputmode="tel">
                    <span class="form-help">Optional. Used if the barangay needs to reach you.</span>
                </div>
                <div class="form-group">
                    <label for="national_id_no">Government ID number</label>
                    <input type="text" id="national_id_no" name="national_id_no" maxlength="50" class="form-input<?= $pf('national_id_no') ?>" value="<?= esc($val('national_id_no')) ?>">
                    <span class="form-help">Optional. For example your PhilSys, UMID or driver's license number.</span>
                </div>
                <div class="form-group">
                    <label for="sitio">Sitio</label>
                    <input type="text" id="sitio" name="sitio" maxlength="50" class="form-input<?= $pf('sitio') ?>" value="<?= esc($val('sitio')) ?>">
                    <span class="form-help">The part of the barangay where you live.</span>
                </div>
                <div class="form-group">
                    <label for="house_no">House number</label>
                    <input type="text" id="house_no" name="house_no" maxlength="50" class="form-input<?= $pf('house_no') ?>" value="<?= esc($val('house_no')) ?>">
                </div>
            </div>
        </fieldset>

        <fieldset class="survey-section">
            <legend>Work, education and sectors</legend>
            <div class="survey-grid">
                <?php render_census_extra_fields($val); // includes/census-fields.php ?>
            </div>
        </fieldset>

        <fieldset class="survey-section">
            <legend>Voter information and ID photo</legend>
            <div class="survey-grid">
                <div class="form-group">
                    <label for="voter_status">Voter status</label>
                    <select id="voter_status" name="voter_status" class="form-select<?= $pf('voter_status') ?>">
                        <option value="">-- Select --</option>
                        <?php foreach (SURVEY_VOTER_STATUSES as $vs): ?>
                            <option value="<?= esc($vs) ?>" <?= $val('voter_status') === $vs ? 'selected' : '' ?>><?= esc($vs) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="precinct_no">Precinct number</label>
                    <input type="text" id="precinct_no" name="precinct_no" maxlength="50" class="form-input<?= $pf('precinct_no') ?>" value="<?= esc($val('precinct_no')) ?>">
                    <span class="form-help">Found on your voter's ID or certification. Leave blank if unsure.</span>
                </div>
            </div>
            <?php render_survey_photo_field(); // optional, checked by barangay staff on review (includes/survey.php) ?>
        </fieldset>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary" id="survey-submit"><?= $is_pending ? 'Update My Survey' : 'Submit Survey' ?></button>
            <a href="<?= esc(resident_landing_url()) ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>

    <script>
        (function () {
            var form = document.getElementById('survey-form');
            var button = document.getElementById('survey-submit');
            // One click = one submission (a double-click would file two surveys).
            form.addEventListener('submit', function () {
                button.disabled = true;
                button.textContent = 'Submitting…';
            });
            // Back/forward cache can restore the page with the button still disabled.
            window.addEventListener('pageshow', function () {
                button.disabled = false;
                button.textContent = <?= json_encode($is_pending ? 'Update My Survey' : 'Submit Survey') ?>;
            });
        })();
    </script>
<?php endif; ?>
</div>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
