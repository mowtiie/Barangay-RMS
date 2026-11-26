<?php
/**
 * A verified resident reports the people in their own household. The rules, and what is and is not
 * asked, are in includes/household-roster.php; controller.php enforces them. Shows the reports this
 * resident has sent and their status, never other residents' details.
 * Two tabs (?tab=report|sent). A resident who cannot report gets one notice and no tabs.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/household-roster.php';

require_resident_login();
require_feature('eservice.survey');  // the same e-service switch as the census (module 2.8.4)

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
    $reports = survey_resident_submissions($pdo, (int) $_SESSION['user_id'], SURVEY_VIA_HOUSEHOLD, 30);
}

$tab = ($_GET['tab'] ?? 'report') === 'sent' ? 'sent' : 'report';

// "Send again": open the form filled with one of this resident's own not-accepted reports.
$again = false;
$again_id = (int) ($_GET['again'] ?? 0);
if ($again_id > 0 && !$old) {
    foreach ($reports as $rep) {
        if ((int) $rep['id'] === $again_id && $rep['verification_status'] === VERIFICATION_REJECTED) {
            $d = json_decode((string) $rep['submitted_data'], true) ?: [];
            foreach (['firstname', 'midname', 'lastname', 'dob', 'gender', 'civil_status', 'position_in_family', 'family_no', 'occupation', 'employment_status', 'educational_attainment', 'contact_no'] as $field) {
                $old[$field] = (string) ($d[$field] ?? '');
            }
            $again = true;
            $tab = 'report';
            break;
        }
    }
}
$self = BASE_URL . '/modules/resident/household/index.php';

$page_title = 'My Household | ' . BARANGAY_NAME;
$active = 'household';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .hh-wrap {
        --p-btn: #047857;
        --p-border: #bcc5d3;
        --p-shadow: 0 1px 3px rgba(15, 23, 42, 0.10), 0 1px 2px rgba(15, 23, 42, 0.06);
        max-width: 920px;
        margin: 0 auto;
    }
    :root[data-theme="dark"] .hh-wrap { --p-border: #3d5073; --p-shadow: 0 1px 3px rgba(0, 0, 0, 0.5); }
    @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]) .hh-wrap { --p-border: #3d5073; --p-shadow: 0 1px 3px rgba(0, 0, 0, 0.5); }
    }
    .hh-wrap .btn-primary { background-color: var(--p-btn); border-color: var(--p-btn); }
    .hh-wrap .btn { min-height: 44px; }
    .hh-again { margin-top: var(--spacing-12); }
    .hh-wrap .page-tabs { margin-bottom: var(--spacing-16); }
    .hh-wrap .page-tab { display: inline-flex; align-items: center; gap: var(--spacing-8); min-height: 44px; }
    .hh-count { display: inline-grid; place-items: center; min-width: 22px; height: 22px; padding: 0 6px; border: 1px solid var(--p-border); border-radius: 999px; background: var(--color-surface-2); font-size: 13px; font-weight: var(--font-weight-bold); color: var(--color-text-light); }
    .page-tab.is-active .hh-count { background: var(--alert-info-bg); color: var(--alert-info-text); border-color: transparent; }
    .hh-wrap .page-header { margin-bottom: var(--spacing-24); }
    .hh-wrap .page-header p.hh-subtitle { margin: var(--spacing-4) 0 0; font-size: 16px; color: var(--color-text-light); }

    .hh-where { margin: 0 0 var(--spacing-24); padding: var(--spacing-12) var(--spacing-16); border: 1px solid var(--p-border); border-left: 4px solid var(--color-primary); border-radius: var(--border-radius-md); background: var(--color-surface); box-shadow: var(--p-shadow); font-size: 15px; }
    .hh-required-note { margin: 0 0 var(--spacing-24); font-size: 14px; color: var(--color-text-light); }

    .hh-card { margin: 0 0 var(--spacing-16); border: 1px solid var(--p-border); border-radius: var(--border-radius-md); background: var(--color-surface); box-shadow: var(--p-shadow); overflow: hidden; }
    .hh-card-head { display: flex; align-items: center; gap: var(--spacing-12); min-height: 52px; padding: var(--spacing-8) var(--spacing-16); background: var(--color-surface-2); border-bottom: 1px solid var(--p-border); font-size: 16px; font-weight: var(--font-weight-bold); }
    .hh-card-head small { font-weight: 400; font-size: 14px; color: var(--color-text-light); }
    .hh-num { flex: 0 0 auto; display: grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; background: var(--p-btn); color: #fff; font-size: 14px; font-weight: var(--font-weight-bold); }
    .hh-card-body { padding: var(--spacing-16) var(--spacing-16) 0; }
    .hh-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 var(--spacing-16); }
    .hh-grid--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .hh-wrap .form-input, .hh-wrap .form-select { min-height: 44px; }
    .hh-wrap .form-help { font-size: 14px; }

    .hh-actions { display: flex; flex-wrap: wrap; align-items: center; gap: var(--spacing-12); margin-top: var(--spacing-24); }

    .hh-status { margin: 0 0 var(--spacing-12); padding: var(--spacing-16); border: 1px solid var(--p-border); border-left-width: 4px; border-radius: var(--border-radius-md); background: var(--color-surface); box-shadow: var(--p-shadow); }
    .hh-status--pending { border-left-color: var(--color-warning); }
    .hh-status--verified { border-left-color: var(--color-success); }
    .hh-status--rejected { border-left-color: var(--color-danger); }
    .hh-status-top { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--spacing-12); }
    .hh-status-name { font-size: 16px; font-weight: var(--font-weight-bold); line-height: 1.3; }
    .hh-status-role { font-size: 14px; color: var(--color-text-light); }
    .hh-status-date { margin-top: var(--spacing-8); font-size: 14px; color: var(--color-text-light); }
    .hh-chip { display: inline-flex; align-items: center; padding: 2px 10px; border: 1px solid transparent; border-radius: 999px; font-size: 13px; font-weight: var(--font-weight-bold); white-space: nowrap; }
    .hh-chip--verified { background: var(--alert-success-bg); color: var(--alert-success-text); border-color: var(--color-success); }
    .hh-chip--pending { background: var(--alert-warning-bg); color: var(--alert-warning-text); }
    .hh-chip--rejected { background: var(--alert-error-bg); color: var(--alert-error-text); }
    .hh-reason { margin-top: var(--spacing-12); padding: var(--spacing-12) var(--spacing-16); border-radius: var(--border-radius-md); background: var(--alert-error-bg); color: var(--alert-error-text); font-size: 14px; line-height: 1.5; }
    .hh-reason strong { display: block; margin-bottom: 2px; }

    @media (max-width: 700px) {
        .hh-grid, .hh-grid--3 { grid-template-columns: minmax(0, 1fr); }
        .hh-actions { position: sticky; bottom: 0; z-index: 5; margin: var(--spacing-8) calc(-1 * var(--spacing-16)) 0; padding: var(--spacing-12) var(--spacing-16); background: var(--color-surface); border-top: 1px solid var(--p-border); box-shadow: 0 -2px 6px rgba(15, 23, 42, 0.12); }
        .hh-actions .btn-primary { flex: 1 1 auto; }
    }
</style>

<div class="hh-wrap">

    <?php if ($check['ok']): ?>
        <nav class="page-tabs" aria-label="My Household">
            <a href="<?= esc($self) ?>?tab=report" class="page-tab<?= $tab === 'report' ? ' is-active" aria-current="page' : '' ?>">Report a person</a>
            <a href="<?= esc($self) ?>?tab=sent" class="page-tab<?= $tab === 'sent' ? ' is-active" aria-current="page' : '' ?>">Reports sent <span class="hh-count"><?= count($reports) ?></span></a>
        </nav>
    <?php endif; ?>

    <div class="page-header">
        <h1>My Household</h1>
        <p class="hh-subtitle">Report the people who live with you. Staff review every report before anything changes.</p>
    </div>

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
    <?php elseif ($tab === 'report'): ?>
        <?php if ($again): ?>
            <div class="alert alert-info" role="status">This is your earlier report, filled in again. Fix what the barangay mentioned, then send it.</div>
        <?php endif; ?>
        <p class="hh-where">
            Reporting for household <strong><?= esc($check['household']['household_number']) ?></strong><?= $check['household']['address'] ? ' (' . esc($check['household']['address']) . ')' : '' ?>.
        </p>
        <p class="hh-required-note">* means required. Everything else is optional.</p>

        <form method="post" action="controller.php" id="hh-form" data-warn-unsaved data-required-blur data-required-submit>
            <?= csrf_input() ?>

            <section class="hh-card">
                <div class="hh-card-head"><span class="hh-num">1</span>The person</div>
                <div class="hh-card-body">
                    <div class="hh-grid hh-grid--3">
                        <div class="form-group">
                            <label for="firstname">First name *</label>
                            <input type="text" id="firstname" name="firstname" class="form-input" value="<?= esc($val('firstname')) ?>" required data-req-msg="Enter their first name." maxlength="50">
                        </div>
                        <div class="form-group">
                            <label for="midname">Middle name</label>
                            <input type="text" id="midname" name="midname" class="form-input" value="<?= esc($val('midname')) ?>" maxlength="50">
                        </div>
                        <div class="form-group">
                            <label for="lastname">Last name *</label>
                            <input type="text" id="lastname" name="lastname" class="form-input" value="<?= esc($val('lastname')) ?>" required data-req-msg="Enter their last name." maxlength="50">
                        </div>
                        <div class="form-group">
                            <label for="dob">Date of birth *</label>
                            <input type="date" id="dob" name="dob" class="form-input" value="<?= esc($val('dob')) ?>" required data-req-msg="Enter their date of birth." max="<?= esc(date('Y-m-d')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="gender">Gender *</label>
                            <select id="gender" name="gender" class="form-select" required data-req-msg="Choose their gender.">
                                <option value="">-- Select --</option>
                                <?php foreach (GENDERS as $g): ?>
                                    <option value="<?= esc($g) ?>" <?= $val('gender') === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="civil_status">Civil status *</label>
                            <select id="civil_status" name="civil_status" class="form-select" required data-req-msg="Choose their civil status.">
                                <option value="">-- Select --</option>
                                <?php foreach (CIVIL_STATUSES as $c): ?>
                                    <option value="<?= esc($c) ?>" <?= $val('civil_status') === $c ? 'selected' : '' ?>><?= esc($c) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <section class="hh-card">
                <div class="hh-card-head"><span class="hh-num">2</span>In the household</div>
                <div class="hh-card-body">
                    <div class="hh-grid">
                        <div class="form-group">
                            <label for="position_in_family">Role in the family *</label>
                            <select id="position_in_family" name="position_in_family" class="form-select" required data-req-msg="Choose their role in the family.">
                                <option value="">-- Select --</option>
                                <?php foreach (POSITION_LEVELS as $p): ?>
                                    <option value="<?= esc($p) ?>" <?= $val('position_in_family') === $p ? 'selected' : '' ?>><?= esc($p) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="family_no">Family number in the household</label>
                            <input type="number" id="family_no" name="family_no" class="form-input" min="1" max="<?= (int) FAMILY_NO_MAX ?>" value="<?= esc($val('family_no') !== '' ? $val('family_no') : '1') ?>">
                            <span class="form-help">1 unless a second family lives in your household (then 2).</span>
                        </div>
                    </div>
                </div>
            </section>

            <section class="hh-card">
                <div class="hh-card-head"><span class="hh-num">3</span>Work and education <small>(optional)</small></div>
                <div class="hh-card-body">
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
                        <div class="form-group">
                            <label for="contact_no">Mobile number</label>
                            <input type="tel" id="contact_no" name="contact_no" class="form-input" value="<?= esc($val('contact_no')) ?>" maxlength="20" placeholder="09XXXXXXXXX">
                        </div>
                    </div>
                </div>
            </section>

            <div class="hh-actions">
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

    <?php if ($reports && (!$check['ok'] || $tab === 'sent')): ?>
        <?php foreach ($reports as $rep): ?>
            <?php
            $d = json_decode((string) $rep['submitted_data'], true) ?: [];
            $st = $rep['verification_status'];
            $class = $st === VERIFICATION_VERIFIED ? 'verified' : ($st === VERIFICATION_REJECTED ? 'rejected' : 'pending');
            $label = $st === VERIFICATION_VERIFIED ? 'Approved' : ($st === VERIFICATION_REJECTED ? 'Not accepted' : 'Waiting for review');
            ?>
            <div class="hh-status hh-status--<?= $class ?>">
                <div class="hh-status-top">
                    <div>
                        <div class="hh-status-name"><?= esc(trim(($d['firstname'] ?? '') . ' ' . ($d['lastname'] ?? ''))) ?></div>
                        <?php if (!empty($d['position_in_family'])): ?><div class="hh-status-role"><?= esc($d['position_in_family']) ?></div><?php endif; ?>
                    </div>
                    <span class="hh-chip hh-chip--<?= $class ?>"><?= esc($label) ?></span>
                </div>
                <div class="hh-status-date">
                    Sent <?= esc(format_date($rep['date_added'], 'M j, Y')) ?><?= $st !== VERIFICATION_PENDING && $rep['verified_date'] ? ' &middot; reviewed ' . esc(format_date($rep['verified_date'], 'M j, Y')) : '' ?>
                </div>
                <?php if ($st === VERIFICATION_REJECTED && !empty($d['_review_note'])): ?>
                    <div class="hh-reason"><strong>Reason from the barangay</strong><?= esc($d['_review_note']) ?></div>
                <?php endif; ?>
                <?php if ($st === VERIFICATION_REJECTED && $check['ok']): ?>
                    <a href="<?= esc($self) ?>?tab=report&amp;again=<?= (int) $rep['id'] ?>" class="btn btn-secondary btn-sm hh-again">Send again</a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php elseif ($check['ok'] && $tab === 'sent'): ?>
        <p class="hh-required-note">You have not sent any reports yet.</p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
