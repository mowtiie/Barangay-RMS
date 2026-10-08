<?php
/**
 * =====================================================================
 * BHW SURVEY INTAKE  modules/admin/survey-review/bhw-intake.php
 * =====================================================================
 * The SAME survey a resident could fill out online (MODULE_SPEC.md
 * 1.1.3, "seniors / non-tech residents can still be surveyed in person
 * by a BHW, who encodes on their behalf"), but filled in by a BHW who
 * just visited someone house-to-house. Submits into the exact same
 * survey_submissions table and review queue as an online submission 
 * only submitted_via differs ('BHW-Assisted' vs 'Online').
 *
 * Role: Barangay Health Worker (per MODULE_SPEC.md) + System
 * Administrator (CLAUDE.md: Admin gets "everything ... all modules") 
 * NOT Secretary or Chairman, who already have direct Resident Records
 * CRUD and don't need a second path to the same data. See
 * controller.php's handle_intake() for the matching enforcement (this
 * page's guard is the display-side half; the write-side check is what
 * actually matters if someone bypasses this page and POSTs directly).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_permission('survey_review.intake');

// Household-linked entry (2026-10): the BHW can pin a household and add its
// members one after another ("Save and add another member"). The context
// (household, sitio, house number, how many were added) lives in the session
// until they press Finish or save a member the normal way.
if (isset($_GET['finish'])) {
    unset($_SESSION['intake_ctx']);
    redirect('index.php');
}
$ctx = $_SESSION['intake_ctx'] ?? null;

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];

// A failed re-submit wins; otherwise the household context pre-fills the fields every member shares.
$ctx_defaults = $ctx ? ['household_id' => $ctx['household_id'] ?? '', 'sitio' => $ctx['sitio'] ?? '', 'house_no' => $ctx['house_no'] ?? ''] : [];
$val = fn (string $key) => $old[$key] ?? $ctx_defaults[$key] ?? '';

$can_pick_household = has_permission('households.view');
$households = $can_pick_household
    ? $pdo->query('SELECT id, household_number, address, sitio FROM households WHERE archive IS NULL ORDER BY household_number')->fetchAll()
    : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BHW Survey Intake | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('survey_review'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to survey review</a></p>
                <div class="page-header">
                    <h1>BHW Survey Intake</h1>
                    <p class="text-muted">Encode a survey for a resident you visited in person who can't submit it online themselves.</p>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error">
                        <ul>
                            <?php foreach ($errors as $err): ?>
                                <li><?= esc($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($ctx): ?>
                    <div class="alert alert-info">
                        <strong>Adding members of one household.</strong>
                        <?= (int) $ctx['added'] ?> added so far<?= !empty($ctx['last']) ? ' (last: ' . esc($ctx['last']) . ')' : '' ?>.
                        Sitio, house number and household stay filled in for the next member.
                        <a href="bhw-intake.php?finish=1">Finish this household</a>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-body">
                        <form method="post" action="controller.php?action=intake" id="intake-form" enctype="multipart/form-data">
                            <?= csrf_input() ?>

                            <?php if ($can_pick_household): ?>
                                <div class="form-group">
                                    <label for="household_id">Household (optional)</label>
                                    <select id="household_id" name="household_id" class="form-select">
                                        <option value="">-- Not linked to a household --</option>
                                        <?php foreach ($households as $h): ?>
                                            <option value="<?= (int) $h['id'] ?>" <?= (string) $val('household_id') === (string) $h['id'] ? 'selected' : '' ?>>
                                                <?= esc($h['household_number'] . ($h['sitio'] ? ' · ' . $h['sitio'] : '') . ($h['address'] ? ' · ' . $h['address'] : '')) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="form-help">
                                        The resident is added to this household when the Secretary approves the survey.
                                        <?php if (has_permission('households.add')): ?>
                                            Not listed? <a href="../households/form.php" target="_blank" rel="noopener">Create the household</a> (opens a new tab), then reload this page.
                                        <?php endif; ?>
                                    </span>
                                </div>
                            <?php endif; ?>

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
                                    <input type="date" id="dob" name="dob" class="form-input" value="<?= esc($val('dob')) ?>" max="<?= date('Y-m-d') ?>" required>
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
                                    <input type="text" id="religion" name="religion" maxlength="50" class="form-input" value="<?= esc($val('religion')) ?>">
                                </div>
                                <div class="form-group" style="flex:1; min-width:160px;">
                                    <label for="nationality">Nationality</label>
                                    <input type="text" id="nationality" name="nationality" maxlength="50" class="form-input" value="<?= esc($val('nationality') ?: 'Filipino') ?>">
                                </div>
                                <?php render_pob_fields($val('pob_city'), $val('pob_province'), 'style="flex:1; min-width:160px;"'); ?>
                            </div>

                            <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
                                <div class="form-group" style="flex:1; min-width:160px;">
                                    <label for="contact_no">Contact number</label>
                                    <input type="text" id="contact_no" name="contact_no" maxlength="20" class="form-input" value="<?= esc($val('contact_no')) ?>">
                                </div>
                                <div class="form-group" style="flex:1; min-width:160px;">
                                    <label for="national_id_no">Government ID number</label>
                                    <input type="text" id="national_id_no" name="national_id_no" maxlength="50" class="form-input" value="<?= esc($val('national_id_no')) ?>">
                                </div>
                                <div class="form-group" style="flex:1; min-width:160px;">
                                    <label for="sitio">Sitio</label>
                                    <input type="text" id="sitio" name="sitio" maxlength="50" class="form-input" value="<?= esc($val('sitio')) ?>">
                                </div>
                            </div>

                            <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
                                <div class="form-group" style="flex:1; min-width:160px;">
                                    <label for="occupation">Occupation</label>
                                    <input type="text" id="occupation" name="occupation" maxlength="255" class="form-input" value="<?= esc($val('occupation')) ?>">
                                </div>
                                <div class="form-group" style="flex:1; min-width:160px;">
                                    <label for="house_no">House number</label>
                                    <input type="text" id="house_no" name="house_no" maxlength="50" class="form-input" value="<?= esc($val('house_no')) ?>">
                                </div>
                            </div>

                            <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap;">
                                <?php render_census_extra_fields($val, 'style="flex:1; min-width:160px;"'); // includes/census-fields.php ?>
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
                                    <input type="text" id="precinct_no" name="precinct_no" maxlength="50" class="form-input" value="<?= esc($val('precinct_no')) ?>">
                                </div>
                            </div>

                            <?php render_survey_photo_field("the resident's"); // optional, checked by the Secretary on review (includes/survey.php) ?>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary" name="then" value="done">Submit Survey</button>
                                <button type="submit" class="btn btn-secondary" name="then" value="another">Save and add another member</button>
                                <a href="index.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
