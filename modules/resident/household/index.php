<?php
/**
 * =====================================================================
 * MY HOUSEHOLD (resident side)  modules/resident/household/index.php
 * =====================================================================
 * A verified resident tells the barangay about the people in their own
 * household, so the roster stays current between survey rounds. Nothing
 * changes in the official record until staff review each report
 * (modules/admin/survey-review/). The rules (who may report, what is asked,
 * what is never asked) are in includes/household-roster.php; controller.php
 * enforces them. Shows the reports this resident has sent and where each one
 * stands, but never lists other residents' details back.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/household-roster.php';

require_resident_login();
require_feature('eservice.survey');  // the same e-service switch as the survey (module 2.8.4)

$stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
$stmt->execute([(int) $_SESSION['user_id']]);
$resident = $stmt->fetch() ?: [];

$check = $resident ? household_reporter_check($pdo, $resident) : ['ok' => false, 'message' => 'Your record could not be found.', 'household' => null, 'reported_by' => ''];

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
$message = get_message();

$val = static fn (string $k): string => (string) ($old[$k] ?? '');

// The reports this resident has sent (older reviewed ones are deleted by the retention schedule).
$reports = [];
if ($resident) {
    $r = $pdo->prepare(
        'SELECT id, verification_status, submitted_data, verified_date, date_added
         FROM survey_submissions WHERE submitted_by_resident_id = ? AND submitted_via = ?
         ORDER BY id DESC LIMIT 30'
    );
    $r->execute([(int) $_SESSION['user_id'], SURVEY_VIA_HOUSEHOLD]);
    $reports = $r->fetchAll();
}

$page_title = 'My Household | ' . BARANGAY_NAME;
$active = 'household';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .hh-wrap { max-width: 760px; margin: 0 auto; }
    .hh-section { border: 1px solid var(--color-border); border-radius: var(--border-radius-md); padding: var(--spacing-16) var(--spacing-24) var(--spacing-8); margin: 0 0 var(--spacing-24); min-width: 0; }
    .hh-section legend { font-weight: var(--font-weight-bold); font-size: var(--font-size-large); padding: 0 var(--spacing-8); }
    .hh-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 var(--spacing-16); }
    .hh-grid--2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .hh-status { border: 1px solid var(--color-border); border-left-width: 4px; border-radius: var(--border-radius-md); background: var(--color-surface); padding: var(--spacing-12) var(--spacing-16); margin: 0 0 var(--spacing-12); }
    .hh-status--pending { border-left-color: var(--color-warning); }
    .hh-status--verified { border-left-color: var(--color-success); }
    .hh-status--rejected { border-left-color: var(--color-danger); }
    .hh-status p { margin: var(--spacing-4) 0 0; }
    @media (max-width: 700px) {
        .hh-grid, .hh-grid--2 { grid-template-columns: minmax(0, 1fr); }
        .hh-section { padding: var(--spacing-16) var(--spacing-16) var(--spacing-8); }
    }
</style>

<div class="page-header">
    <h1>My Household</h1>
    <p class="text-muted">
        Tell the barangay about the people who live in your household, so its records stay accurate.
        Barangay staff review every report before anything in the official record changes.
    </p>
</div>

<div class="hh-wrap">
    <?php if ($message): ?>
        <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?>" role="status"><?= esc($message['text']) ?></div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error" role="alert"><ul>
            <?php foreach ($errors as $err): ?><li><?= esc($err) ?></li><?php endforeach; ?>
        </ul></div>
    <?php endif; ?>

    <?php if (!$check['ok']): ?>
        <div class="alert alert-info"><?= esc($check['message']) ?></div>
    <?php else: ?>
        <div class="alert alert-info">
            Reporting for household <strong><?= esc($check['household']['household_number']) ?></strong><?= $check['household']['address'] ? ' (' . esc($check['household']['address']) . ')' : '' ?>.
            Only give details of people who live with you. A person with their own account registers and answers the
            <a href="<?= esc(BASE_URL) ?>/modules/resident/survey/index.php">survey</a> themselves. To correct someone already on file,
            send their details again here: staff compare them with the record and update it if they agree.
        </div>

        <form method="post" action="controller.php" id="hh-form">
            <?= csrf_input() ?>

            <fieldset class="hh-section">
                <legend>The person</legend>
                <div class="hh-grid">
                    <div class="form-group">
                        <label for="firstname">First name *</label>
                        <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($val('firstname')) ?>" required maxlength="50">
                    </div>
                    <div class="form-group">
                        <label for="midname">Middle name</label>
                        <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($val('midname')) ?>" maxlength="50">
                    </div>
                    <div class="form-group">
                        <label for="lastname">Last name *</label>
                        <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($val('lastname')) ?>" required maxlength="50">
                    </div>
                </div>
                <div class="hh-grid">
                    <div class="form-group">
                        <label for="dob">Date of birth *</label>
                        <input type="date" id="dob" name="dob" class="form-input" value="<?= esc($val('dob')) ?>" required max="<?= esc(date('Y-m-d')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="gender">Gender *</label>
                        <select id="gender" name="gender" class="form-select" required>
                            <option value="">-- Select --</option>
                            <?php foreach (SURVEY_GENDERS as $g): ?>
                                <option value="<?= esc($g) ?>" <?= $val('gender') === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="civil_status">Civil status</label>
                        <select id="civil_status" name="civil_status" class="form-select">
                            <option value="">-- Select --</option>
                            <?php foreach (SURVEY_CIVIL_STATUSES as $c): ?>
                                <option value="<?= esc($c) ?>" <?= $val('civil_status') === $c ? 'selected' : '' ?>><?= esc($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </fieldset>

            <fieldset class="hh-section">
                <legend>In the household</legend>
                <div class="hh-grid hh-grid--2">
                    <div class="form-group">
                        <label for="position_in_family">Position in the family *</label>
                        <select id="position_in_family" name="position_in_family" class="form-select" required>
                            <option value="">-- Select --</option>
                            <?php foreach (POSITION_LEVELS as $p): ?>
                                <option value="<?= esc($p) ?>" <?= $val('position_in_family') === $p ? 'selected' : '' ?>><?= esc($p) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">A household has one Head.</small>
                    </div>
                    <div class="form-group">
                        <label for="family_no">Family number</label>
                        <input type="number" id="family_no" name="family_no" class="form-input" min="1" max="<?= (int) FAMILY_NO_MAX ?>" value="<?= esc($val('family_no') !== '' ? $val('family_no') : '1') ?>">
                        <small class="text-muted">1, unless a second family lives in your household (then 2).</small>
                    </div>
                </div>
            </fieldset>

            <fieldset class="hh-section">
                <legend>Work, education and contact (optional)</legend>
                <div class="hh-grid">
                    <div class="form-group">
                        <label for="occupation">Occupation</label>
                        <input type="text" id="occupation" name="occupation" class="form-input" value="<?= esc($val('occupation')) ?>" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label for="employment_status">Employment status</label>
                        <select id="employment_status" name="employment_status" class="form-select">
                            <option value="">-- Select --</option>
                            <?php foreach (EMPLOYMENT_STATUSES as $s): ?>
                                <option value="<?= esc($s) ?>" <?= $val('employment_status') === $s ? 'selected' : '' ?>><?= esc($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="educational_attainment">Highest education reached</label>
                        <select id="educational_attainment" name="educational_attainment" class="form-select">
                            <option value="">-- Select --</option>
                            <?php foreach (EDUCATION_LEVELS as $s): ?>
                                <option value="<?= esc($s) ?>" <?= $val('educational_attainment') === $s ? 'selected' : '' ?>><?= esc($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group" style="max-width:320px;">
                    <label for="contact_no">Mobile number</label>
                    <input type="tel" id="contact_no" name="contact_no" class="form-input" value="<?= esc($val('contact_no')) ?>" maxlength="20" placeholder="09XXXXXXXXX">
                </div>
            </fieldset>

            <p class="text-muted"><small>
                We do not ask for ID numbers, photos, voter details or health and disability information here. Details of other people are used only
                for barangay records and are deleted from the review queue after staff decide on them, as the Privacy Policy describes.
            </small></p>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary" id="hh-submit">Send for review</button>
                <a href="<?= esc(resident_landing_url()) ?>" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
        <script>
            (function () {
                var form = document.getElementById('hh-form'), button = document.getElementById('hh-submit');
                form.addEventListener('submit', function () { button.disabled = true; button.textContent = 'Sending…'; });
                window.addEventListener('pageshow', function () { button.disabled = false; button.textContent = 'Send for review'; });
            })();
        </script>
    <?php endif; ?>

    <?php if ($reports): ?>
        <h2 style="margin-top:var(--spacing-32);">Reports you have sent</h2>
        <?php foreach ($reports as $rep): ?>
            <?php
            $d = json_decode((string) $rep['submitted_data'], true) ?: [];
            $st = $rep['verification_status'];
            $class = $st === VERIFICATION_VERIFIED ? 'verified' : ($st === VERIFICATION_REJECTED ? 'rejected' : 'pending');
            $label = $st === VERIFICATION_VERIFIED ? 'Approved' : ($st === VERIFICATION_REJECTED ? 'Not accepted' : 'Waiting for review');
            ?>
            <div class="hh-status hh-status--<?= $class ?>">
                <strong><?= esc(trim(($d['firstname'] ?? '') . ' ' . ($d['lastname'] ?? ''))) ?></strong>
                <?php if (!empty($d['position_in_family'])): ?>(<?= esc($d['position_in_family']) ?>)<?php endif; ?>
                <span class="badge" style="background-color:<?= survey_status_badge_color($st) ?>;"><?= esc($label) ?></span>
                <p class="text-muted"><small>
                    Sent <?= esc(format_date($rep['date_added'], 'M j, Y')) ?><?= $st !== VERIFICATION_PENDING && $rep['verified_date'] ? ' &middot; reviewed ' . esc(format_date($rep['verified_date'], 'M j, Y')) : '' ?>
                </small></p>
                <?php if ($st === VERIFICATION_REJECTED && !empty($d['_review_note'])): ?>
                    <p><strong>Reason from the barangay:</strong> <?= esc($d['_review_note']) ?></p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
