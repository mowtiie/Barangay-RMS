<?php
/**
 * The online census survey (MODULE_SPEC 1.1.3). It feeds survey_submissions, NOT resident_records:
 * every submission stays Pending until staff review it, check it against existing records for
 * duplicates and fraud, and merge it.
 * Access: Resident role only, deliberately NOT gated on verification_status = 'Verified' (unlike
 * Document Request): the survey is how a resident, even a Pending one, helps make their own record
 * accurate. The duplicate/fraud check plus human review before anything touches resident_records is
 * what keeps it safe to leave open.
 * The form pre-fills from the resident's own resident_records row as a convenience only; the duplicate
 * check re-derives its own match from what was submitted. The latest online submission shows as a
 * status card (waiting / approved / not accepted, with the reviewer's reason); while one is pending,
 * the form is pre-filled from it and saving UPDATES it instead of filing a second (controller.php).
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
$my_sub = survey_resident_submissions($pdo, (int) $_SESSION['user_id'], SURVEY_VIA_ONLINE, 1)[0] ?? null;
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

$submitted = isset($_GET['submitted']);
$collapse = $my_sub && $my_sub['verification_status'] === VERIFICATION_VERIFIED && !$errors && !$old;
$submit_label = $is_pending ? 'Update census' : 'Submit census';

$page_title = 'Resident Census | ' . BARANGAY_NAME;
$active = 'survey';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .survey-wrap {
        --p-btn: #047857;
        --p-border: #bcc5d3;
        --p-shadow: 0 1px 3px rgba(15, 23, 42, 0.10), 0 1px 2px rgba(15, 23, 42, 0.06);
        max-width: 920px;
        margin: 0 auto;
    }
    :root[data-theme="dark"] .survey-wrap { --p-border: #3d5073; --p-shadow: 0 1px 3px rgba(0, 0, 0, 0.5); }
    @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]) .survey-wrap { --p-border: #3d5073; --p-shadow: 0 1px 3px rgba(0, 0, 0, 0.5); }
    }
    .survey-wrap .page-header .survey-subtitle { margin: var(--spacing-4) 0 0; font-size: 16px; color: var(--color-text-light); }
    .survey-wrap .page-header { margin-bottom: var(--spacing-24); }
    .survey-wrap .btn-primary { background-color: var(--p-btn); border-color: var(--p-btn); }
    .survey-wrap .btn { min-height: 44px; }

    .survey-status {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: var(--spacing-16);
        margin: 0 0 var(--spacing-24);
        padding: var(--spacing-16) var(--spacing-24);
        border: 1px solid var(--p-border);
        border-left-width: 4px;
        border-radius: var(--border-radius-md);
        background: var(--color-surface);
        box-shadow: var(--p-shadow);
    }
    .survey-status--pending { border-left-color: var(--color-warning); }
    .survey-status--verified { border-left-color: var(--color-success); }
    .survey-status--rejected { border-left-color: var(--color-danger); }
    .survey-status-main { flex: 1 1 320px; min-width: 0; }
    .survey-status-head { display: flex; gap: var(--spacing-12); align-items: center; flex-wrap: wrap; margin-bottom: var(--spacing-4); font-size: 16px; font-weight: var(--font-weight-bold); }
    .survey-status p { margin: 0; font-size: 14px; line-height: 1.5; color: var(--color-text-light); }
    .survey-status p.survey-status-what { margin-bottom: var(--spacing-4); font-size: 16px; color: var(--color-text); }
    .survey-chip { display: inline-flex; align-items: center; padding: 2px 10px; border: 1px solid transparent; border-radius: 999px; font-size: 13px; font-weight: var(--font-weight-bold); }
    .survey-chip--verified { background: var(--alert-success-bg); color: var(--alert-success-text); border-color: var(--color-success); }
    .survey-chip--pending { background: var(--alert-warning-bg); color: var(--alert-warning-text); }
    .survey-chip--rejected { background: var(--alert-error-bg); color: var(--alert-error-text); }

    .survey-required-note { margin: 0 0 var(--spacing-24); font-size: 14px; color: var(--color-text-light); }

    .survey-card {
        margin: 0 0 var(--spacing-16);
        border: 1px solid var(--p-border);
        border-radius: var(--border-radius-md);
        background: var(--color-surface);
        box-shadow: var(--p-shadow);
        overflow: hidden;
    }
    .survey-card-head {
        display: flex;
        align-items: center;
        gap: var(--spacing-12);
        min-height: 52px;
        padding: var(--spacing-8) var(--spacing-16);
        background: var(--color-surface-2);
        border-bottom: 1px solid var(--p-border);
        font-size: 16px;
        font-weight: var(--font-weight-bold);
    }
    .survey-card-head small { font-weight: 400; font-size: 14px; color: var(--color-text-light); }
    .survey-num { flex: 0 0 auto; display: grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; background: var(--p-btn); color: #fff; font-size: 14px; font-weight: var(--font-weight-bold); }
    .survey-card-body { padding: var(--spacing-16) var(--spacing-16) 0; }
    .survey-card-note { margin: 0 0 var(--spacing-16); font-size: 14px; line-height: 1.5; color: var(--color-text-light); }

    .survey-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 var(--spacing-16); }
    .survey-grid--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .survey-wrap .form-input, .survey-wrap .form-select { min-height: 44px; }
    .survey-wrap .form-help, .survey-wrap small.text-muted { font-size: 14px; }
    .survey-wrap input[type="file"] { min-height: 44px; }

    .survey-actions { display: flex; flex-wrap: wrap; align-items: center; gap: var(--spacing-12); margin-top: var(--spacing-24); }

    .survey-done { padding: var(--spacing-32) var(--spacing-24); }
    .survey-done-icon { display: grid; place-items: center; width: 56px; height: 56px; margin: 0 auto var(--spacing-16); border-radius: 50%; background: var(--alert-success-bg); color: var(--alert-success-text); }
    .survey-done h2, .survey-done > p { text-align: center; }
    .survey-done ol { margin: var(--spacing-16) auto; max-width: 460px; line-height: 1.7; }
    .survey-done .form-actions { justify-content: center; }

    @media (max-width: 700px) {
        .survey-grid, .survey-grid--3 { grid-template-columns: minmax(0, 1fr); }
        .survey-status { padding: var(--spacing-16); }
        .survey-actions { position: sticky; bottom: 0; z-index: 5; margin: var(--spacing-8) calc(-1 * var(--spacing-16)) 0; padding: var(--spacing-12) var(--spacing-16); background: var(--color-surface); border-top: 1px solid var(--p-border); box-shadow: 0 -2px 6px rgba(15, 23, 42, 0.12); }
        .survey-actions .btn-primary { flex: 1 1 auto; }
    }
</style>

<div class="survey-wrap">

<div class="page-header">
    <h1>Resident Census</h1>
    <?php if ($my_sub && !$submitted): ?>
        <p class="survey-subtitle">Takes about 3 minutes. Staff review your answers before your record changes.</p>
    <?php endif; ?>
</div>

<?php if ($submitted): ?>
    <div class="section survey-done">
        <div class="survey-done-icon" aria-hidden="true">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
        </div>
        <h2><?= $_GET['submitted'] === 'updated' ? 'Census updated' : 'Census submitted' ?></h2>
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
            <div class="survey-status-main">
                <div class="survey-status-head">
                    Your census
                    <span class="survey-chip survey-chip--<?= $sub_class ?>"><?= esc($sub_label) ?></span>
                </div>
                <?php if ($is_pending): ?>
                    <p class="survey-status-what">We received it on <?= esc(format_date($my_sub['date_added'], 'M j, Y')) ?>. Barangay staff will review it soon.</p>
                    <p>Need to change something? Edit your answers below and save. It replaces this census, so you won't file a second one.</p>
                <?php elseif ($sub_status === VERIFICATION_VERIFIED): ?>
                    <p class="survey-status-what">Approved on <?= esc(format_date($my_sub['verified_date'] ?? $my_sub['date_added'], 'M j, Y')) ?>. Your barangay record has been updated.</p>
                    <p>Only submit it again if your details change.</p>
                <?php else: ?>
                    <p class="survey-status-what">Reviewed on <?= esc(format_date($my_sub['verified_date'] ?? $my_sub['date_added'], 'M j, Y')) ?> and not accepted.</p>
                    <?php if (!empty($my_sub_data['_review_note'])): ?>
                        <p><strong>Reason from the barangay:</strong> <?= esc($my_sub_data['_review_note']) ?></p>
                    <?php endif; ?>
                    <p>Please correct it below and submit again, or visit the barangay hall for help.</p>
                <?php endif; ?>
            </div>
            <?php if ($collapse): ?>
                <button type="button" class="btn btn-secondary" id="survey-reveal" aria-controls="survey-body" aria-expanded="false">My details changed</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div id="survey-body"<?= $collapse ? ' hidden' : '' ?>>
    <p class="survey-required-note">* means required. Everything else is optional.</p>

    <form method="post" action="controller.php" id="survey-form" data-warn-unsaved data-required-blur data-required-submit enctype="multipart/form-data">
        <?= csrf_input() ?>

        <section class="survey-card">
            <div class="survey-card-head"><span class="survey-num">1</span>Personal information</div>
            <div class="survey-card-body">
                <div class="survey-grid survey-grid--3">
                    <div class="form-group">
                        <label for="firstname">First name *</label>
                        <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($val('firstname')) ?>" required data-req-msg="Enter your first name." maxlength="50">
                    </div>
                    <div class="form-group">
                        <label for="midname">Middle name</label>
                        <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($val('midname')) ?>" maxlength="50">
                    </div>
                    <div class="form-group">
                        <label for="lastname">Last name *</label>
                        <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($val('lastname')) ?>" required data-req-msg="Enter your last name." maxlength="50">
                    </div>
                    <div class="form-group">
                        <label for="dob">Date of birth *</label>
                        <input type="date" id="dob" name="dob" class="form-input" value="<?= esc(substr((string) $val('dob'), 0, 10)) ?>" max="<?= date('Y-m-d') ?>" required data-req-msg="Enter your date of birth.">
                    </div>
                    <div class="form-group">
                        <label for="gender">Gender *</label>
                        <select id="gender" name="gender" class="form-select" required data-req-msg="Choose your gender.">
                            <option value="">-- Select --</option>
                            <?php foreach (GENDERS as $g): ?>
                                <option value="<?= esc($g) ?>" <?= $val('gender') === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="civil_status">Civil status *</label>
                        <select id="civil_status" name="civil_status" class="form-select" required data-req-msg="Choose your civil status.">
                            <option value="">-- Select --</option>
                            <?php foreach (CIVIL_STATUSES as $cs): ?>
                                <option value="<?= esc($cs) ?>" <?= $val('civil_status') === $cs ? 'selected' : '' ?>><?= esc($cs) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </section>

        <section class="survey-card">
            <div class="survey-card-head"><span class="survey-num">2</span>Background</div>
            <div class="survey-card-body">
                <div class="survey-grid">
                    <div class="form-group">
                        <label for="religion">Religion *</label>
                        <?php render_religion_select((string) $val('religion'), (string) $val('religion_other')); ?>
                    </div>
                    <div class="form-group">
                        <label for="nationality">Nationality *</label>
                        <?php render_nationality_select((string) $val('nationality'), (string) $val('nationality_other')); ?>
                    </div>
                    <?php render_pob_fields($val('pob_city'), $val('pob_province'), '', [
                        'hint'             => 'Where you were born, not where you live now.',
                        'default_province' => 'Batangas',
                        'home_city'        => 'Lian',
                        'split'            => true,
                    ]); ?>
                    <div class="form-group">
                        <label for="occupation">Occupation</label>
                        <input type="text" id="occupation" name="occupation" maxlength="255" class="form-input" value="<?= esc($val('occupation')) ?>">
                        <span class="form-help">Write "None" or "Student" if it applies.</span>
                    </div>
                </div>
            </div>
        </section>

        <section class="survey-card">
            <div class="survey-card-head"><span class="survey-num">3</span>Contact and address</div>
            <div class="survey-card-body">
                <div class="survey-grid">
                    <div class="form-group">
                        <label for="contact_no">Contact number</label>
                        <input type="text" id="contact_no" name="contact_no" maxlength="20" class="form-input" value="<?= esc($val('contact_no')) ?>" inputmode="tel">
                    </div>
                    <div class="form-group">
                        <label for="national_id_no">Government ID number</label>
                        <input type="text" id="national_id_no" name="national_id_no" maxlength="50" class="form-input" value="<?= esc($val('national_id_no')) ?>">
                        <span class="form-help">Optional. For example your PhilSys, UMID or driver's license number.</span>
                    </div>
                    <div class="form-group">
                        <label for="sitio">Sitio *</label>
                        <?php render_sitio_field($pdo, 'sitio', 'sitio', $val('sitio'), 'form-select', 'required data-req-msg="Choose your sitio."'); ?>
                    </div>
                    <div class="form-group">
                        <label for="house_no">House number</label>
                        <input type="text" id="house_no" name="house_no" maxlength="50" class="form-input" value="<?= esc($val('house_no')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="postal_code">Postal code *</label>
                        <input type="text" id="postal_code" name="postal_code" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" required data-digits data-req-msg="Enter your 4-digit postal code." data-invalid-msg="Use 4 digits, numbers only." title="4 digits, for example <?= esc(DEFAULT_POSTAL_CODE) ?>" class="form-input" value="<?= esc($val('postal_code') ?: DEFAULT_POSTAL_CODE) ?>">
                    </div>
                </div>
            </div>
        </section>

        <section class="survey-card">
            <div class="survey-card-head"><span class="survey-num">4</span>Work, education and sectors</div>
            <div class="survey-card-body">
                <div class="survey-grid">
                    <?php render_census_extra_fields($val); // includes/census-fields.php ?>
                </div>
            </div>
        </section>

        <section class="survey-card">
            <div class="survey-card-head"><span class="survey-num">5</span>Voter information</div>
            <div class="survey-card-body">
                <div class="survey-grid">
                    <div class="form-group">
                        <label for="voter_status">Voter status</label>
                        <select id="voter_status" name="voter_status" class="form-select" data-req-msg="Choose your voter status.">
                            <option value="">-- Select --</option>
                            <?php foreach (SURVEY_VOTER_STATUSES as $vs): ?>
                                <option value="<?= esc($vs) ?>" <?= $val('voter_status') === $vs ? 'selected' : '' ?>><?= esc($vs) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="precinct_no">Precinct number</label>
                        <input type="text" id="precinct_no" name="precinct_no" maxlength="50" class="form-input" value="<?= esc($val('precinct_no')) ?>" data-req-msg="Enter your precinct number.">
                        <span class="form-help">Found on your voter's ID or certification. Required if you are a registered voter.</span>
                    </div>
                </div>
            </div>
        </section>

        <section class="survey-card">
            <div class="survey-card-head"><span class="survey-num">6</span>ID photo <small>(optional)</small></div>
            <div class="survey-card-body">
                <?php render_survey_photo_field('your', true); // optional, checked by barangay staff on review (includes/survey.php) ?>
            </div>
        </section>

        <div class="survey-actions">
            <button type="submit" class="btn btn-primary" id="survey-submit"><?= esc($submit_label) ?></button>
            <a href="<?= esc(resident_landing_url()) ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>

    <script>
        (function () {
            var form = document.getElementById('survey-form');
            var button = document.getElementById('survey-submit');
            form.querySelectorAll('select[data-other-for]').forEach(function (s) {
                var box = document.getElementById(s.dataset.otherFor);
                function sync() {
                    var dual = s.value === 'Dual citizen';
                    var show = dual || s.value === '__other';
                    box.style.display = show ? '' : 'none';
                    box.required = show;
                    box.placeholder = dual ? box.dataset.dualHint : s.dataset.otherHint;
                    box.dataset.reqMsg = dual ? 'Enter your other citizenship.' : s.dataset.otherMsg;
                    box.maxLength = dual ? parseInt(box.dataset.dualMax, 10) : 50;
                    if (!show) { box.value = ''; }
                }
                s.addEventListener('change', function () { sync(); if (box.style.display === '') { box.focus(); } });
                sync();
            });
            form.querySelectorAll('[data-digits]').forEach(function (f) {
                f.addEventListener('input', function () { f.value = f.value.replace(/\D/g, ''); });
            });
            // One click = one submission (a double-click would file two surveys).
            form.addEventListener('submit', function () {
                button.disabled = true;
                button.textContent = 'Submitting…';
            });
            // Back/forward cache can restore the page with the button still disabled.
            window.addEventListener('pageshow', function () {
                button.disabled = false;
                button.textContent = <?= json_encode($submit_label) ?>;
            });
            var reveal = document.getElementById('survey-reveal');
            if (reveal) {
                reveal.addEventListener('click', function () {
                    document.getElementById('survey-body').hidden = false;
                    reveal.hidden = true;
                    reveal.setAttribute('aria-expanded', 'true');
                    document.getElementById('firstname').focus({ preventScroll: true });
                    document.getElementById('survey-body').scrollIntoView({ block: 'start' });
                });
            }
        })();
    </script>
    </div>
<?php endif; ?>
</div>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
