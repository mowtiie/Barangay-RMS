<?php
/**
 * =====================================================================
 * BHW SURVEY INTAKE — modules/admin/survey-review/bhw-intake.php
 * =====================================================================
 * The SAME survey a resident could fill out online (MODULE_SPEC.md
 * 1.1.3, "seniors / non-tech residents can still be surveyed in person
 * by a BHW, who encodes on their behalf"), but filled in by a BHW who
 * just visited someone house-to-house. Submits into the exact same
 * survey_submissions table and review queue as an online submission —
 * only submitted_via differs ('BHW-Assisted' vs 'Online').
 *
 * Role: Barangay Health Worker (per MODULE_SPEC.md) + System
 * Administrator (CLAUDE.md: Admin gets "everything ... all modules") —
 * NOT Secretary or Chairman, who already have direct Resident Records
 * CRUD and don't need a second path to the same data. See
 * controller.php's handle_intake() for the matching enforcement (this
 * page's guard is the display-side half; the write-side check is what
 * actually matters if someone bypasses this page and POSTs directly).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_role([ROLE_ADMIN, ROLE_BHW]);

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];

$val = fn (string $key) => $old[$key] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BHW Survey Intake — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <span><?= esc($_SESSION['username']) ?></span>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <nav class="sidebar">
                <ul class="sidebar-menu">
                    <li><a href="<?= esc(BASE_URL) ?>/modules/admin/dashboard.php">Dashboard</a></li>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/residents/index.php">Resident Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/resident-verification/index.php">Resident Verification</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY, ROLE_BHW], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/survey-review/index.php" class="active">Survey Review</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/officials/index.php">Officials & Staff</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/households/index.php">Household Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/blotters/index.php">Blotter Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/document-requests/index.php">Document Requests</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/court-reservations/index.php">Court Reservations</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/announcements/index.php">Announcements</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/users/index.php">System Users</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/revenue/index.php">Revenue Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/reports/index.php">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/activity-logs/index.php">Activity Logs</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="page-header">
                    <h1>BHW Survey Intake</h1>
                    <p class="text-muted">Encode a survey for a resident you visited in person who can't submit it online themselves.</p>
                </div>
                <p><a href="index.php">&larr; Back to Survey Review</a></p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error">
                        <ul>
                            <?php foreach ($errors as $err): ?>
                                <li><?= esc($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-body">
                        <form method="post" action="controller.php?action=intake" id="intake-form">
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
                                    <input type="text" id="religion" name="religion" class="form-input" value="<?= esc($val('religion')) ?>">
                                </div>
                                <div class="form-group" style="flex:1; min-width:160px;">
                                    <label for="nationality">Nationality</label>
                                    <input type="text" id="nationality" name="nationality" class="form-input" value="<?= esc($val('nationality') ?: 'Filipino') ?>">
                                </div>
                                <div class="form-group" style="flex:1; min-width:160px;">
                                    <label for="pob">Place of birth</label>
                                    <input type="text" id="pob" name="pob" class="form-input" value="<?= esc($val('pob')) ?>">
                                </div>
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

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">Submit Survey</button>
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
