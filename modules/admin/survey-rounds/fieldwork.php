<?php
/**
 * BHW Field Work: the open round as a list of households to visit, and one screen per visit
 * (facilities, members, "what is left", save and mark surveyed). Writes go through controller.php.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/field-work.php';

require_permission('survey_rounds.view');

$round = survey_round_find($pdo, (int) ($_GET['id'] ?? 0));
if (!$round) {
    http_response_code(404);
    die('Round not found.');
}
$round_id = (int) $round['id'];
if ($round['status'] !== SURVEY_ROUND_OPEN) {
    redirect('round.php?id=' . $round_id, 'This round is closed. Its results are shown here.', 'info');
}

$can_facilities = has_permission('households.edit');
$can_members = has_permission('survey_review.intake');
$can_mark = has_permission('survey_rounds.mark');
$message = get_message();
$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];

$household_id = (int) ($_GET['household'] ?? 0);
if (!$can_mark && ($household_id <= 0 || !has_permission('survey_review.decide'))) {
    redirect('round.php?id=' . $round_id, 'Field work is done by the Health Workers.', 'info');
}
$household = $household_id > 0 ? fieldwork_household($pdo, $household_id) : null;
if ($household_id > 0 && !$household) {
    redirect('fieldwork.php?id=' . $round_id, 'That household is not part of this round.', 'error');
}

$all = survey_round_households($pdo, $round_id);
$done_count = count(array_filter($all, static fn ($h) => $h['surveyed_at'] !== null));
$pct = $all ? (int) round($done_count * 100 / count($all)) : 0;

// ---- Who covers what --------------------------------------------------------
$me = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT CONCAT_WS(' ', fname, lname) FROM users WHERE id = ?");
$stmt->execute([$me]);
$my_name = (string) $stmt->fetchColumn();
$coverage = sitio_coverage($pdo);
$my_sitios = array_values(array_map(static fn ($c) => $c['sitio'], array_filter($coverage, static fn ($c) => (int) $c['user_id'] === $me)));
$whose = in_array(($_GET['whose'] ?? ''), ['mine', 'all', 'none'], true) ? $_GET['whose'] : ($my_sitios ? 'mine' : 'all');
$whose_q = ($coverage && isset($_GET['whose'])) ? '&whose=' . $whose : '';

// ---- The list ---------------------------------------------------------------
$sitio = trim((string) ($_GET['sitio'] ?? ''));
$show = in_array(($_GET['show'] ?? ''), ['pending', 'done', 'all'], true) ? $_GET['show'] : 'pending';
$q = trim((string) ($_GET['q'] ?? ''));
$sitios = array_values(array_unique(array_filter(array_map(static fn ($h) => (string) $h['sitio'], $all))));
sort($sitios, SORT_NATURAL | SORT_FLAG_CASE);

$cards = [];
if (!$household) {
    foreach ($all as $h) {
        if ($sitio !== '' && (string) $h['sitio'] !== $sitio) { continue; }
        $is_done = $h['surveyed_at'] !== null;
        if (($whose === 'mine' && (int) $h['owner_user_id'] !== $me) || ($whose === 'none' && $h['owner_user_id'] !== null)) { continue; }
        if (($show === 'pending' && $is_done) || ($show === 'done' && !$is_done)) { continue; }
        if ($q !== '' && stripos($h['household_number'] . ' ' . $h['address'], $q) === false) { continue; }
        $cards[(string) ($h['sitio'] ?: 'No sitio')][] = $h;
    }
}

// ---- One visit --------------------------------------------------------------
$members = $waiting = $checklist = [];
$open_items = 0;
if ($household) {
    $members = fieldwork_members($pdo, $household_id);
    $waiting = fieldwork_waiting_ids($pdo, $members);
    $checklist = fieldwork_checklist($household, $members, count($waiting));
    $open_items = fieldwork_open_items($checklist);
    $can_decide = has_permission('survey_review.decide');
    $visit_changes = $can_decide ? fieldwork_pending_changes($pdo, $household_id) : [];
    $already_done = (bool) array_filter($all, static fn ($h) => (int) $h['id'] === $household_id && $h['surveyed_at'] !== null);
}
$val = static fn (array $src, string $path, $fallback) => $src[$path] ?? $fallback;
$self = 'fieldwork.php?id=' . $round_id;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Field Work | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .fw-meter { height: .7rem; border-radius: 999px; background: rgba(127,127,127,.25); overflow: hidden; max-width: 460px; margin: .35rem 0 1rem; }
        .fw-meter > span { display: block; height: 100%; background: var(--color-success, #15803d); }
        .fw-group { margin: 1.25rem 0 .5rem; font-size: 1.05rem; }
        .fw-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: .75rem; }
        .fw-card { border: 1px solid rgba(127,127,127,.35); border-radius: 12px; padding: .9rem 1rem; display: flex; flex-direction: column; gap: .35rem; }
        .fw-card h3 { margin: 0; font-size: 1.05rem; }
        .fw-card .btn { margin-top: .4rem; text-align: center; min-height: 44px; }
        .fw-done { color: var(--color-success, #15803d); font-weight: 600; }
        .fw-box { border: 1px solid rgba(127,127,127,.35); border-radius: 12px; padding: 1rem; margin-bottom: 1rem; }
        .fw-box h2 { margin: 0 0 .6rem; font-size: 1.1rem; }
        .fw-check { list-style: none; margin: 0; padding: 0; }
        .fw-check li { padding: .3rem 0; display: flex; gap: .55rem; align-items: baseline; }
        .fw-check .mark { font-weight: 700; width: 1.2rem; flex: none; }
        .fw-check .ok .mark { color: var(--color-success, #15803d); }
        .fw-check .todo .mark { color: var(--color-danger, #b91c1c); }
        .fw-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; }
        .fw-grid label { display: block; font-size: .85rem; margin-bottom: .15rem; }
        .fw-grid select, .fw-box select { width: 100%; min-height: 44px; }
        .fw-wide { grid-column: 1 / -1; }
        .fw-member h3 { margin: 0 0 .15rem; font-size: 1.05rem; }
        .fw-account { display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; margin-top: .9rem; padding-top: .75rem; border-top: 1px solid rgba(127,127,127,.35); }
        .fw-account .btn { min-height: 44px; }
        .fw-badge { display: inline-block; padding: .05rem .5rem; border-radius: 999px; font-size: .75rem; border: 1px solid currentColor; }
        .fw-bar { position: sticky; bottom: 0; background: var(--color-surface, var(--color-bg, #fff)); border-top: 1px solid rgba(127,127,127,.35); padding: .75rem 0; display: flex; gap: .6rem; flex-wrap: wrap; z-index: 5; }
        .fw-bar .btn { min-height: 46px; flex: 1 1 180px; text-align: center; }
        @media (max-width: 359px) { .fw-grid { grid-template-columns: 1fr; } }
        @media (max-width: 767.98px) { .main-content { overflow: visible; } }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('survey_rounds'); ?>

            <div class="main-content">
                <?php if ($household && !$can_mark): ?>
                    <p><a href="round.php?id=<?= $round_id ?>" class="back-link">&larr; Round totals and results</a></p>
                <?php elseif ($household): ?>
                    <p><a href="<?= esc($self . ($sitio !== '' ? '&sitio=' . urlencode($sitio) : '') . $whose_q) ?>" class="back-link">&larr; Back to the household list</a></p>
                <?php else: ?>
                    <p><a href="round.php?id=<?= $round_id ?>" class="back-link">&larr; Round totals and results</a></p>
                <?php endif; ?>

                <div class="page-header">
                    <h1><?= $household ? esc('Household ' . $household['household_number']) : 'Field Work' ?></h1>
                    <p class="text-muted">
                        <?= $household ? esc(($household['sitio'] ?: 'No sitio') . ($household['address'] ? ' · ' . $household['address'] : '')) : esc($round['name']) ?>
                    </p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if ($errors): ?>
                    <div class="alert alert-error"><ul><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <?php if (!$household): ?>
                    <p><strong><?= esc(survey_round_progress_text($done_count, count($all))) ?></strong> visited.</p>
                    <div class="fw-meter" role="img" aria-label="<?= $pct ?> percent visited"><span style="width:<?= $pct ?>%"></span></div>

                    <?php if ($coverage): ?>
                        <p class="text-muted">
                            <?php if ($my_sitios): ?>You cover: <strong><?= esc(implode('; ', $my_sitios)) ?></strong>.<?php else: ?>You have no sitio of your own yet. The Head BHW assigns one<?php if (has_permission('sitio_bhw.view')): ?> under <a href="../sitio-bhw/index.php">Sitio Health Workers</a><?php endif; ?>.<?php endif; ?>
                        </p>
                    <?php endif; ?>

                    <form method="get" class="report-toolbar" data-autosubmit>
                        <input type="hidden" name="id" value="<?= $round_id ?>">
                        <?php if ($coverage): ?>
                            <div class="form-group">
                                <label for="whose">Assigned fieldwork</label>
                                <select id="whose" name="whose" class="form-select">
                                    <option value="mine" <?= $whose === 'mine' ? 'selected' : '' ?>>Mine<?= $my_name !== '' ? ' (' . esc($my_name) . ')' : '' ?></option>
                                    <option value="all" <?= $whose === 'all' ? 'selected' : '' ?>>Everyone</option>
                                    <option value="none" <?= $whose === 'none' ? 'selected' : '' ?>>Unassigned</option>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="form-group">
                            <label for="show">Show</label>
                            <select id="show" name="show" class="form-select">
                                <option value="pending" <?= $show === 'pending' ? 'selected' : '' ?>>Not completed</option>
                                <option value="done" <?= $show === 'done' ? 'selected' : '' ?>>Completed</option>
                                <option value="all" <?= $show === 'all' ? 'selected' : '' ?>>All</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="sitio">Sitio</label>
                            <select id="sitio" name="sitio" class="form-select">
                                <option value="">All</option>
                                <?php foreach ($sitios as $s): ?>
                                    <option value="<?= esc($s) ?>" <?= $sitio === $s ? 'selected' : '' ?>><?= esc($s) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="q">House number or address</label>
                            <input type="search" id="q" name="q" class="form-input" value="<?= esc($q) ?>" placeholder="Search">
                        </div>
                    </form>

                    <?php if (!$cards): ?>
                        <div class="alert alert-info"><?= $show === 'pending' && $q === '' ? 'Every household here has been visited.' : 'No households match.' ?></div>
                    <?php endif; ?>
                    <?php foreach ($cards as $group => $rows): ?>
                        <h2 class="fw-group"><?= esc($group) ?> <span class="text-muted">(<?= count($rows) ?>)</span></h2>
                        <div class="fw-cards">
                            <?php foreach ($rows as $h): ?>
                                <div class="fw-card">
                                    <h3><?= esc($h['household_number']) ?></h3>
                                    <span class="text-muted"><?= esc($h['address'] ?? '') ?></span>
                                    <span><?= (int) $h['members'] ?> member<?= (int) $h['members'] === 1 ? '' : 's' ?>
                                        <?php if ($coverage): ?><span class="fw-badge"><?= $h['owner_user_id'] === null ? 'Nobody yet' : ((int) $h['owner_user_id'] === $me ? 'Mine' : esc($h['owner_name'])) ?></span><?php endif; ?></span>
                                    <?php if ($h['surveyed_at'] !== null): ?>
                                        <span class="fw-done">Done <?= esc(format_date($h['surveyed_at'], 'M j') . ($h['surveyed_by_name'] ? ' by ' . $h['surveyed_by_name'] : '')) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted"><?= esc(fieldwork_card_hint($h)) ?></span>
                                    <?php endif; ?>
                                    <a class="btn <?= $h['surveyed_at'] !== null ? 'btn-secondary' : 'btn-primary' ?>"
                                       href="<?= esc($self . '&household=' . (int) $h['id'] . ($sitio !== '' ? '&sitio=' . urlencode($sitio) : '') . $whose_q) ?>">
                                        <?= $h['surveyed_at'] !== null ? 'Visit again' : 'Visit' ?>
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>

                <?php else: ?>
                    <?php $owner_id = null; $owner_name = null; foreach ($all as $one) { if ((int) $one['id'] === $household_id) { $owner_id = $one['owner_user_id']; $owner_name = $one['owner_name']; $owner_sitio = $one['owner_sitio']; } } ?>
                    <?php if (!$can_mark): ?>
                    <?php elseif ($owner_id !== null && (int) $owner_id !== $me): ?>
                        <div class="alert alert-info">This household is in <strong><?= esc($owner_name) ?></strong>'s sitio (<?= esc($owner_sitio) ?>). Check with them before you change it, so two people do not fill it in.</div>
                    <?php elseif ($owner_id === null && $coverage): ?>
                        <div class="alert alert-info">No Health Worker has been given this household's sitio yet.</div>
                    <?php endif; ?>
                    <?php if ($already_done && $can_mark): ?>
                        <div class="alert alert-info">
                            This household is already marked as counted. You can still update it.
                            <form method="post" action="controller.php?action=unmark&amp;id=<?= $round_id ?>">
                                <?= csrf_input() ?>
                                <input type="hidden" name="ids[]" value="<?= $household_id ?>">
                                <button type="submit" class="btn btn-secondary btn-sm">Remove counted mark</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <div class="fw-box">
                        <h2><?= $open_items === 0 ? 'Nothing left to fill in' : $open_items . ' thing' . ($open_items === 1 ? '' : 's') . ' left to fill in' ?></h2>
                        <ul class="fw-check">
                            <?php foreach ($checklist as $item): ?>
                                <li class="<?= $item['done'] ? 'ok' : 'todo' ?>"><span class="mark" aria-hidden="true"><?= $item['done'] ? '✓' : '•' ?></span><span><?= esc($item['text']) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <?php if ($visit_changes): ?>
                        <div class="fw-box">
                            <h2><?= count($visit_changes) ?> change<?= count($visit_changes) === 1 ? '' : 's' ?> from visits waiting for you</h2>
                            <ul class="fw-check">
                                <?php foreach ($visit_changes as $c): ?>
                                    <li class="<?= $c['safe'] ? 'ok' : 'todo' ?>"><span class="mark" aria-hidden="true"><?= $c['safe'] ? '✓' : '•' ?></span><span>
                                        <strong><?= esc($c['name']) ?></strong>:
                                        <?php $parts = []; foreach ($c['changes'] as $label => [$from, $to]) { $parts[] = esc($label) . ': ' . ($from !== '' ? esc($from) . ' to ' : '') . '<strong>' . esc($to) . '</strong>'; } echo implode('; ', $parts); ?>
                                        <?php if (!$c['safe']): ?><br><small class="text-muted"><?= esc($c['problem']) ?> Review it in Census Review.</small><?php endif; ?>
                                    </span></li>
                                <?php endforeach; ?>
                            </ul>
                            <form method="post" action="../survey-review/controller.php?action=approve_visit">
                                <?= csrf_input() ?>
                                <input type="hidden" name="household_id" value="<?= $household_id ?>">
                                <input type="hidden" name="round_id" value="<?= $round_id ?>">
                                <button type="submit" class="btn btn-primary">Approve the changes that are ready</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if ($can_mark): ?>
                    <form method="post" action="controller.php?action=fw_save&amp;id=<?= $round_id ?>" data-warn-unsaved>
                        <?= csrf_input() ?>
                        <input type="hidden" name="household_id" value="<?= $household_id ?>">
                        <input type="hidden" name="sitio" value="<?= esc($sitio) ?>">
                        <input type="hidden" name="base_fac" value="<?= esc(json_encode(array_intersect_key($household, FIELDWORK_FACILITY_COLUMNS))) ?>">

                        <div class="fw-box">
                            <h2>Toilet, water and garbage</h2>
                            <div class="fw-grid">
                                <?php foreach ([
                                    ['toilet_type', 'Toilet', HOUSEHOLD_TOILET_TYPES],
                                    ['water_source', 'Water source', HOUSEHOLD_WATER_SOURCES],
                                    ['garbage_disposal', 'Garbage disposal', HOUSEHOLD_GARBAGE_DISPOSALS],
                                ] as [$name, $label, $choices]): ?>
                                    <?php $current = $val($old, $name, $household[$name] ?? ''); ?>
                                    <div>
                                        <label for="<?= $name ?>"><?= esc($label) ?></label>
                                        <select id="<?= $name ?>" name="<?= $name ?>" class="form-select" <?= $can_facilities ? '' : 'disabled' ?>>
                                            <option value="">Not recorded</option>
                                            <?php foreach ($choices as $c): ?>
                                                <option value="<?= esc($c) ?>" <?= $current === $c ? 'selected' : '' ?>><?= esc($c) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if (!$can_facilities): ?><p class="text-muted"><small>Your role cannot change these.</small></p><?php endif; ?>
                        </div>

                        <div class="fw-box">
                            <h2>Household counts</h2>
                            <ul>
                                <?php foreach (SECTOR_FLAGS as $flag => $flag_label): ?>
                                    <li><?= esc($flag_label) ?>: <strong><?= esc(sector_count_label(household_sector_count($pdo, $household_id, $flag))) ?></strong></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <h2 class="fw-group">Members (<?= count($members) ?>)</h2>
                        <p class="text-muted"><small>A household has one head. Choose Family 2 only when a second family lives in the same house. For education, choose &ldquo;undergraduate&rdquo; if the level was not finished.</small></p>
                        <?php foreach ($members as $m): ?>
                            <?php
                            $rid = (int) $m['id'];
                            $is_waiting = isset($waiting[$rid]);
                            $locked = !$can_members || $is_waiting;
                            $age = fieldwork_age($m['dob']);
                            $cur = static fn (string $f) => $old['m'][$rid][$f] ?? ($m[$f] ?? '');
                            ?>
                            <div class="fw-box fw-member">
                                <h3><?= esc(trim($m['firstname'] . ' ' . ($m['midname'] ? mb_substr($m['midname'], 0, 1) . '. ' : '') . $m['lastname'])) ?></h3>
                                <p class="text-muted">
                                    <?= $age !== null ? $age . ' yrs' : '' ?><?= $m['gender'] ? ' · ' . esc($m['gender']) : '' ?>
                                    <?php if ($is_waiting): ?><span class="fw-badge">Change waiting for review</span><?php endif; ?>
                                </p>
                                <div class="fw-grid">
                                    <div>
                                        <label for="pos-<?= $rid ?>">Role in the family</label>
                                        <select id="pos-<?= $rid ?>" name="m[<?= $rid ?>][position_in_family]" class="form-select" <?= $locked ? 'disabled' : '' ?>>
                                            <option value="">Not recorded</option>
                                            <?php foreach (POSITION_LEVELS as $p): ?>
                                                <option value="<?= esc($p) ?>" <?= $cur('position_in_family') === $p ? 'selected' : '' ?>><?= esc($p) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="fam-<?= $rid ?>">Which family</label>
                                        <select id="fam-<?= $rid ?>" name="m[<?= $rid ?>][family_no]" class="form-select" <?= $locked ? 'disabled' : '' ?>>
                                            <?php for ($n = 1; $n <= FAMILY_NO_MAX; $n++): ?>
                                                <option value="<?= $n ?>" <?= (int) $cur('family_no') === $n ? 'selected' : '' ?>>Family <?= $n ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                    <div class="fw-wide">
                                        <label for="edu-<?= $rid ?>">Highest education</label>
                                        <select id="edu-<?= $rid ?>" name="m[<?= $rid ?>][educational_attainment]" class="form-select" <?= $locked ? 'disabled' : '' ?>>
                                            <option value="">Not recorded</option>
                                            <?php foreach (census_education_options($m['educational_attainment']) as $level): ?>
                                                <option value="<?= esc($level) ?>" <?= $cur('educational_attainment') === $level ? 'selected' : '' ?>><?= esc(census_education_label($level)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="emp-<?= $rid ?>">Work</label>
                                        <select id="emp-<?= $rid ?>" name="m[<?= $rid ?>][employment_status]" class="form-select" <?= $locked ? 'disabled' : '' ?>>
                                            <option value="">Not recorded</option>
                                            <?php foreach (EMPLOYMENT_STATUSES as $s): ?>
                                                <option value="<?= esc($s) ?>" <?= $cur('employment_status') === $s ? 'selected' : '' ?>><?= esc($s) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="fw-account">
                                    <strong>Website account</strong>
                                    <?php if (!empty($m['username'])): ?>
                                        <span class="fw-done">Has an account</span>
                                    <?php elseif (has_permission('census_account.register')): ?>
                                        <a class="btn btn-secondary" href="account.php?id=<?= $round_id ?>&amp;household=<?= $household_id ?>&amp;resident=<?= $rid ?>">Set up account</a>
                                    <?php else: ?>
                                        <span class="text-muted">None yet</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php if ($can_members): ?>
                            <p>
                                <a class="btn btn-secondary" href="../survey-review/bhw-intake.php?household_id=<?= $household_id ?>&amp;round=<?= $round_id ?>">Add a member who is not listed</a>
                            </p>
                            <p class="text-muted"><small>Changes to members go to the Secretary for review before they appear in the records. Facilities are saved right away.</small></p>
                        <?php endif; ?>

                        <div class="fw-bar">
                            <button type="submit" class="btn btn-secondary">Save</button>
                            <?php if ($can_mark): ?>
                                <?php $confirm = $open_items . ' thing' . ($open_items === 1 ? ' is' : 's are') . ' still not filled in. Mark this household as counted anyway?'; ?>
                                <button type="submit" class="btn btn-primary" name="mark" value="1"<?= $open_items > 0 ? ' data-confirm="' . esc($confirm) . '"' : '' ?>>
                                    Save and mark counted
                                </button>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
