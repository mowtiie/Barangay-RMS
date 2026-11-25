<?php
/**
 * The same survey a resident can fill online (MODULE_SPEC 1.1.3), filled in by a BHW at a house visit,
 * into the same survey_submissions table and review queue (only submitted_via differs:
 * 'BHW-Assisted'). Not for the Secretary or Chairman, who have direct Resident Records access.
 * The page guard is the display half; controller.php's handle_intake() is the write-side check that
 * matters if someone POSTs directly.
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
if (!isset($_SESSION['intake_ctx']) && (int) ($_GET['household_id'] ?? 0) > 0 && has_permission('households.view')) {
    $pin = $pdo->prepare('SELECT id, sitio FROM households WHERE id = ? AND archive IS NULL');
    $pin->execute([(int) $_GET['household_id']]);
    if ($h = $pin->fetch()) {
        $_SESSION['intake_ctx'] = ['household_id' => (int) $h['id'], 'sitio' => $h['sitio'] ?? '', 'house_no' => '', 'added' => 0, 'last' => '', 'fw_round' => (int) ($_GET['round'] ?? 0)];
    }
}
$ctx = $_SESSION['intake_ctx'] ?? null;

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];

// A failed re-submit wins; otherwise the household context pre-fills the fields every member shares.
$ctx_defaults = $ctx ? ['household_id' => $ctx['household_id'] ?? '', 'sitio' => $ctx['sitio'] ?? '', 'house_no' => $ctx['house_no'] ?? ''] : [];
$val = fn (string $key) => $old[$key] ?? $ctx_defaults[$key] ?? '';

// Field Work entry: find the person in the household first, and offer a website account if they have none.
$lookup = false;
$lookup_round = (int) ($ctx['fw_round'] ?? 0);
if ($ctx && empty($_GET['form']) && empty($errors) && empty($old) && $lookup_round > 0 && has_permission('census_account.register')) {
    require_once __DIR__ . '/../../../includes/field-work.php';
    $lookup_household = fieldwork_household($pdo, (int) $ctx['household_id']);
    if ($lookup_household) {
        $lookup = true;
        $lookup_members = fieldwork_members($pdo, (int) $ctx['household_id']);
        $lookup_base = '../survey-rounds/';
        $lookup_q = 'id=' . $lookup_round . '&household=' . (int) $ctx['household_id'];
    }
}

// Which fields a server error is about, so the page can mark them and jump to the list of problems.
$error_fields = [];
foreach ($errors as $msg) {
    foreach ([
        'First name' => 'firstname', 'Middle name' => 'midname', 'Last name' => 'lastname', 'date of birth' => 'dob', 'gender' => 'gender',
        'civil status' => 'civil_status', 'Religion' => 'religion', 'Nationality' => 'nationality', 'Place of Birth' => 'pob_city',
        'Contact number' => 'contact_no', 'ID number' => 'national_id_no', 'sitio' => 'sitio', 'House number' => 'house_no',
        'Postal code' => 'postal_code', 'Voter status' => 'voter_status', 'Precinct' => 'precinct_no', 'Occupation' => 'occupation',
        'employment status' => 'employment_status', 'education' => 'educational_attainment', 'role in the family' => 'position_in_family',
        'family must' => 'family_no',
    ] as $needle => $field_id) {
        if (stripos($msg, $needle) !== false) {
            $error_fields[$field_id] = true;
        }
    }
    if (stripos($msg, 'Place of Birth') !== false) {
        $error_fields['pob_province'] = true;
    }
}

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
    <title>BHW Census Intake | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
                <?php $to_household = $ctx && $lookup_round > 0; ?>
                <p><a href="<?= $to_household ? esc('../survey-rounds/fieldwork.php?id=' . $lookup_round . '&household=' . (int) $ctx['household_id']) : 'index.php' ?>" class="back-link">&larr; <?= $to_household ? 'Back to the household' : 'Back to census review' ?></a></p>
                <div class="page-header">
                    <h1>BHW Census Intake</h1>
                    <p class="text-muted">Encode a census for a resident you visited in person who can't submit it online themselves. Fields marked * are required.</p>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error" id="form-errors" tabindex="-1">
                        <ul>
                            <?php foreach ($errors as $err): ?>
                                <li><?= esc($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($lookup): ?>
                    <style>
                        .lk-search { max-width: 460px; margin-bottom: var(--spacing-12); }
                        .lk-list { list-style: none; margin: 0 0 var(--spacing-16); padding: 0; display: grid; gap: var(--spacing-8); max-width: 640px; }
                        .lk-row { width: 100%; text-align: left; display: flex; justify-content: space-between; align-items: center; gap: var(--spacing-12); padding: var(--spacing-12) var(--spacing-16); min-height: 48px; background: var(--color-surface); color: inherit; border: 1px solid var(--color-border); border-radius: var(--border-radius-md); cursor: pointer; font: inherit; }
                        .lk-row[aria-pressed="true"] { border-color: var(--color-primary); box-shadow: 0 0 0 2px var(--color-primary); }
                        .lk-tag { font-size: var(--font-size-small); padding: 2px var(--spacing-8); border-radius: 999px; border: 1px solid currentColor; white-space: nowrap; }
                        .lk-panel { max-width: 640px; border: 1px solid var(--color-border); border-left: 4px solid var(--color-primary); border-radius: var(--border-radius-md); padding: var(--spacing-16); margin-bottom: var(--spacing-16); }
                        .lk-panel[hidden] { display: none; }
                        .lk-actions { display: flex; flex-wrap: wrap; gap: var(--spacing-8); margin-top: var(--spacing-12); }
                        .lk-actions .btn { min-height: 44px; }
                        @media (max-width: 600px) { .lk-actions .btn { flex: 1 1 100%; text-align: center; } }
                        .lk-new { max-width: 640px; border-top: 1px solid var(--color-border); padding-top: var(--spacing-16); }
                    </style>
                    <h2>Who are you visiting?</h2>
                    <p class="text-muted">Household <?= esc($lookup_household['household_number']) ?>, <?= esc($lookup_household['sitio'] ?: 'No sitio') ?>. Pick the person to see what they still need.</p>
                    <input type="search" id="lk-search" class="form-input lk-search" placeholder="Search this household by name" autocomplete="off" aria-label="Search this household by name">
                    <ul class="lk-list" id="lk-list">
                        <?php foreach ($lookup_members as $m): ?>
                            <?php $mname = trim($m['firstname'] . ' ' . ($m['midname'] ? mb_substr($m['midname'], 0, 1) . '. ' : '') . $m['lastname']); $mage = fieldwork_age($m['dob']); ?>
                            <li data-name="<?= esc(mb_strtolower($mname)) ?>">
                                <button type="button" class="lk-row" data-member="<?= (int) $m['id'] ?>" aria-pressed="false">
                                    <span><strong><?= esc($mname) ?></strong><?= $mage !== null ? ', ' . $mage . ' yrs' : '' ?></span>
                                    <span class="lk-tag"><?= !empty($m['username']) ? 'Has an account' : 'No account' ?></span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                        <?php if (!$lookup_members): ?><li class="text-muted">No members on file for this household yet.</li><?php endif; ?>
                    </ul>
                    <p class="text-muted" id="lk-none" hidden>No one in this household matches that name.</p>

                    <?php foreach ($lookup_members as $m): ?>
                        <?php $mname = trim($m['firstname'] . ' ' . $m['lastname']); ?>
                        <div class="lk-panel" data-panel="<?= (int) $m['id'] ?>" hidden>
                            <?php if (!empty($m['username'])): ?>
                                <strong><?= esc($mname) ?> already has a website account.</strong>
                                <div class="lk-actions"><a class="btn btn-primary" href="<?= esc($lookup_base) ?>fieldwork.php?<?= esc($lookup_q) ?>">Update census details</a></div>
                            <?php else: ?>
                                <strong><?= esc($mname) ?> has no website account yet.</strong>
                                <p class="text-muted" style="margin:var(--spacing-8) 0 0;">Set one up now? They get a temporary password to replace at first login.</p>
                                <div class="lk-actions">
                                    <a class="btn btn-primary" href="<?= esc($lookup_base) ?>account.php?<?= esc($lookup_q) ?>&amp;resident=<?= (int) $m['id'] ?>">Set up account</a>
                                    <a class="btn btn-secondary" href="<?= esc($lookup_base) ?>fieldwork.php?<?= esc($lookup_q) ?>">Just update census details</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="lk-new">
                        <h2>Not in the list?</h2>
                        <p class="text-muted">Add them as a new person.</p>
                        <div class="lk-actions">
                            <a class="btn btn-primary" id="lk-add" href="<?= esc($lookup_base) ?>new-member.php?<?= esc($lookup_q) ?>">Add person and create account</a>
                            <a class="btn btn-secondary" href="bhw-intake.php?form=1">Add through the census form only</a>
                        </div>
                        <p class="text-muted"><small>The first adds them to the records at once with a website account. The second sends them to the Secretary for review, with no account yet.</small></p>
                    </div>

                    <script>
                    (function () {
                        var rows = document.querySelectorAll('.lk-row');
                        var panels = document.querySelectorAll('.lk-panel');
                        rows.forEach(function (r) {
                            r.addEventListener('click', function () {
                                rows.forEach(function (x) { x.setAttribute('aria-pressed', x === r ? 'true' : 'false'); });
                                var add = document.getElementById('lk-add');
                                add.classList.remove('btn-primary');
                                add.classList.add('btn-secondary');
                                panels.forEach(function (p) { p.hidden = p.dataset.panel !== r.dataset.member; });
                                var open = document.querySelector('.lk-panel:not([hidden])');
                                if (open) { open.scrollIntoView({ block: 'nearest' }); }
                            });
                        });
                        var search = document.getElementById('lk-search');
                        var none = document.getElementById('lk-none');
                        search.addEventListener('input', function () {
                            var t = search.value.trim().toLowerCase();
                            var shown = 0;
                            document.querySelectorAll('#lk-list li[data-name]').forEach(function (li) {
                                var ok = t === '' || li.dataset.name.indexOf(t) !== -1;
                                li.hidden = !ok;
                                shown += ok ? 1 : 0;
                            });
                            none.hidden = shown > 0 || t === '';
                        });
                    })();
                    </script>
                <?php else: ?>
                <?php
                $pinned_hh = null;
                if ($ctx && !empty($ctx['household_id'])) {
                    $ph = $pdo->prepare('SELECT household_number, sitio, address FROM households WHERE id = ? AND archive IS NULL');
                    $ph->execute([(int) $ctx['household_id']]);
                    $pinned_hh = $ph->fetch() ?: null;
                }
                ?>
                <style>
                    .in-section { grid-column: 1 / -1; margin: var(--spacing-8) 0 var(--spacing-12); padding-top: var(--spacing-16); border-top: 1px solid var(--color-border); font-size: var(--font-size-large); }
                    .in-section:first-of-type { margin-top: var(--spacing-8); padding-top: 0; border-top: 0; }
                    #form-errors { scroll-margin-top: 84px; }
                    .in-bar { display: flex; gap: var(--spacing-8); flex-wrap: wrap; }
                    .in-bar .btn { min-height: 44px; }
                    @media (max-width: 767.98px) {
                        .in-bar { position: sticky; bottom: 0; z-index: 5; flex-wrap: nowrap; padding: var(--spacing-8) 0; background: var(--color-surface, var(--color-bg, #fff)); border-top: 1px solid var(--color-border); }
                        .in-bar .btn { flex: 1 1 0; min-height: 48px; padding-left: var(--spacing-8); padding-right: var(--spacing-8); }
                        .main-content { overflow: visible; }
                        .form-actions { display: contents; }
                        .in-bar, .form-actions > .btn { grid-column: 1 / -1; }
                    }
                    .in-household { grid-column: 1 / -1; margin-bottom: var(--spacing-12); padding: var(--spacing-12) var(--spacing-16); border: 1px solid var(--color-border); border-left: 4px solid var(--color-primary); border-radius: var(--border-radius-md); }
                </style>
                <form method="post" action="controller.php?action=intake" id="intake-form" class="form-grid" enctype="multipart/form-data" data-warn-unsaved>
                    <?= csrf_input() ?>

                    <?php if ($pinned_hh): ?>
                        <input type="hidden" name="household_id" value="<?= (int) $ctx['household_id'] ?>">
                        <input type="hidden" name="sitio" value="<?= esc($val('sitio')) ?>">
                        <input type="hidden" name="postal_code" value="<?= esc($val('postal_code') ?: DEFAULT_POSTAL_CODE) ?>">
                        <div class="in-household">
                            <strong>Household <?= esc($pinned_hh['household_number']) ?></strong><?= $pinned_hh['sitio'] ? ' &middot; ' . esc($pinned_hh['sitio']) : '' ?><?= $pinned_hh['address'] ? ' &middot; ' . esc($pinned_hh['address']) : '' ?>
                            <br><small class="text-muted">The person is added to this household when the Secretary approves the census.</small>
                            <?php if ((int) ($ctx['added'] ?? 0) > 0): ?>
                                <br><small class="text-muted"><?= (int) $ctx['added'] ?> added this visit<?= !empty($ctx['last']) ? ' (last: ' . esc($ctx['last']) . ')' : '' ?>.</small>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($can_pick_household): ?>
                        <h2 class="in-section">Household</h2>
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label for="household_search">Household (optional)</label>
                            <input type="search" id="household_search" class="form-input" autocomplete="off" placeholder="Find a household">
                            <select id="household_id" name="household_id" class="form-select">
                                <option value="">-- Not linked to a household --</option>
                                <?php foreach ($households as $h): ?>
                                    <?php $label = $h['household_number'] . ($h['sitio'] ? ' · ' . $h['sitio'] : '') . ($h['address'] ? ' · ' . $h['address'] : ''); ?>
                                    <option value="<?= (int) $h['id'] ?>" data-text="<?= esc(mb_strtolower($label)) ?>" data-sitio="<?= esc($h['sitio'] ?? '') ?>" <?= (string) $val('household_id') === (string) $h['id'] ? 'selected' : '' ?>>
                                        <?= esc($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="form-help" id="household_count" aria-live="polite"></span>
                            <span class="form-help">
                                The resident is added to this household when the Secretary approves the census.
                                <?php if (has_permission('households.add')): ?>
                                    Not listed? <a href="../households/form.php" target="_blank" rel="noopener">Create the household</a> (opens a new tab), then reload this page.
                                <?php endif; ?>
                            </span>
                        </div>
                    <?php endif; ?>

                    <h2 class="in-section">Who they are</h2>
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

                    <div class="form-group">
                        <label for="dob">Date of birth *</label>
                        <input type="date" id="dob" name="dob" class="form-input" value="<?= esc($val('dob')) ?>" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="gender">Gender *</label>
                        <select id="gender" name="gender" class="form-select" required>
                            <option value="">-- Select --</option>
                            <?php foreach (GENDERS as $g): ?>
                                <option value="<?= esc($g) ?>" <?= $val('gender') === $g ? 'selected' : '' ?>><?= esc($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="civil_status">Civil status *</label>
                        <select id="civil_status" name="civil_status" class="form-select" required>
                            <option value="">-- Select --</option>
                            <?php foreach (CIVIL_STATUSES as $cs): ?>
                                <option value="<?= esc($cs) ?>" <?= $val('civil_status') === $cs ? 'selected' : '' ?>><?= esc($cs) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="religion">Religion *</label>
                        <?php render_religion_select((string) $val('religion'), (string) $val('religion_other'), 'form-select', true, true); ?>
                    </div>
                    <div class="form-group">
                        <label for="nationality">Nationality *</label>
                        <input type="text" id="nationality" name="nationality" maxlength="50" required class="form-input" value="<?= esc($val('nationality') ?: 'Filipino') ?>">
                    </div>
                    <div class="form-group">
                        <label for="contact_no">Contact number</label>
                        <input type="text" id="contact_no" name="contact_no" maxlength="20" class="form-input" value="<?= esc($val('contact_no')) ?>">
                    </div>
                    <?php render_pob_fields($val('pob_city'), $val('pob_province'), 'style="grid-column: span 2;"', ['required' => true]); ?>

                    <h2 class="in-section">Address</h2>
                    <?php if (!$pinned_hh): ?>
                        <div class="form-group">
                            <label for="sitio">Sitio *</label>
                            <?php render_sitio_field($pdo, 'sitio', 'sitio', $val('sitio'), 'form-select', 'required'); ?>
                        </div>
                    <?php endif; ?>
                    <div class="form-group">
                        <label for="house_no">House number</label>
                        <input type="text" id="house_no" name="house_no" maxlength="50" class="form-input" value="<?= esc($val('house_no')) ?>">
                    </div>
                    <?php if (!$pinned_hh): ?>
                        <div class="form-group">
                            <label for="postal_code">Postal code *</label>
                            <input type="text" id="postal_code" name="postal_code" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" required title="4 digits, for example <?= esc(DEFAULT_POSTAL_CODE) ?>" class="form-input" value="<?= esc($val('postal_code') ?: DEFAULT_POSTAL_CODE) ?>">
                        </div>
                    <?php endif; ?>

                    <h2 class="in-section">Work and education</h2>
                    <div class="form-group">
                        <label for="occupation">Occupation</label>
                        <input type="text" id="occupation" name="occupation" maxlength="255" class="form-input" value="<?= esc($val('occupation')) ?>">
                    </div>
                    <?php render_census_extra_fields($val, '', 'work', ['educational_attainment' => true, 'employment_status' => 15]); // includes/census-fields.php ?>

                    <h2 class="in-section">Family</h2>
                    <?php render_census_extra_fields($val, '', 'family', ['position_in_family' => $pinned_hh ? true : 'household_id']); ?>

                    <h2 class="in-section">Does the resident have any of these?</h2>
                    <?php render_census_extra_fields($val, '', 'sectors'); ?>

                    <h2 class="in-section">Voter and ID</h2>
                    <div class="form-group">
                        <label for="voter_status">Voter status</label>
                        <select id="voter_status" name="voter_status" class="form-select">
                            <option value="">-- Select --</option>
                            <?php foreach (SURVEY_VOTER_STATUSES as $vs): ?>
                                <option value="<?= esc($vs) ?>" <?= $val('voter_status') === $vs ? 'selected' : '' ?>><?= esc($vs) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="precinct_no">Precinct number</label>
                        <input type="text" id="precinct_no" name="precinct_no" maxlength="50" class="form-input" value="<?= esc($val('precinct_no')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="national_id_no">Government ID number</label>
                        <input type="text" id="national_id_no" name="national_id_no" maxlength="50" class="form-input" value="<?= esc($val('national_id_no')) ?>">
                    </div>

                    <?php render_survey_photo_field("the resident's"); // optional, checked by the Secretary on review (includes/survey.php) ?>
                    <div class="form-actions">
                        <div class="in-bar">
                            <?php if ($pinned_hh): ?>
                                <button type="submit" class="btn btn-primary" name="then" value="another">Save and add another member</button>
                                <button type="submit" class="btn btn-secondary" name="then" value="done">Finish household</button>
                            <?php else: ?>
                                <button type="submit" class="btn btn-primary" name="then" value="done">Submit Census</button>
                                <button type="submit" class="btn btn-secondary" name="then" value="another">Save and add another member</button>
                            <?php endif; ?>
                        </div>
                        <a href="index.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <?php if ($error_fields): ?>
    <script>
    (function () {
        var ids = <?= json_encode(array_keys($error_fields)) ?>;
        var first = null;
        ids.forEach(function (id) {
            var el = document.getElementById(id);
            if (!el) { return; }
            el.classList.add('is-invalid');
            el.setAttribute('aria-invalid', 'true');
            el.addEventListener('input', function () { el.classList.remove('is-invalid'); el.removeAttribute('aria-invalid'); });
            el.addEventListener('change', function () { el.classList.remove('is-invalid'); el.removeAttribute('aria-invalid'); });
            if (!first) { first = el; }
        });
        var box = document.getElementById('form-errors');
        if (box) { box.scrollIntoView({ block: 'start' }); box.focus({ preventScroll: true }); }
    })();
    </script>
    <?php endif; ?>
    <script>
    (function () {
        var search = document.getElementById('household_search');
        var select = document.getElementById('household_id');
        if (!search || !select) { return; }
        var count = document.getElementById('household_count');
        var all = Array.prototype.slice.call(select.options).slice(1);

        function render() {
            var term = search.value.trim().toLowerCase();
            var keep = select.value;
            var shown = all.filter(function (o) { return term === '' || o.dataset.text.indexOf(term) !== -1 || o.value === keep; });
            while (select.options.length > 1) { select.remove(1); }
            shown.forEach(function (o) { select.add(o); });
            select.value = keep;
            count.textContent = term === '' ? all.length + ' households' : shown.length + ' of ' + all.length + ' households match';
        }
        search.addEventListener('input', render);
        select.addEventListener('change', function () {
            var picked = select.options[select.selectedIndex];
            var sitio = document.getElementById('sitio');
            if (picked && picked.dataset.sitio && sitio && sitio.value === '') { sitio.value = picked.dataset.sitio; }
        });
        render();
    })();
    </script>
</body>
</html>
