<?php
/**
 * One round. Open: overall and per-sitio progress and the household list to tick and mark (opens on
 * "Not yet surveyed"); each row shows the member count and whether a Head and everyone's position are
 * recorded, so the BHW sees what is missing before the composition report can count it. Closed: the
 * totals frozen at close (aggregates only), printable; editing residents afterwards cannot change
 * them.
 * Writes go through controller.php.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey-rounds.php';
require_once __DIR__ . '/../../../includes/report-export.php';   // report_org_lines(), report_paginate(), render_report_pagination()

require_permission('survey_rounds.view');

$id = (int) ($_GET['id'] ?? 0);
$round = survey_round_find($pdo, $id);
if (!$round) {
    http_response_code(404);
    die('Round not found.');
}

$is_open = $round['status'] === SURVEY_ROUND_OPEN;
$can_mark = $is_open && has_permission('survey_rounds.mark');
$can_manage = $is_open && (has_permission('survey_rounds.manage') || is_head_bhw($pdo, (int) $_SESSION['user_id']));
$message = get_message();

if ($is_open) {
    $snapshot = survey_round_snapshot($pdo, $id);
} else {
    $snapshot = json_decode((string) $round['frozen_data'], true) ?: ['as_of' => '', 'total' => [], 'sitios' => []];
}
$total = $snapshot['total'];

// ---- Open round: the household checklist -----------------------------------
$sitio_filter = trim((string) ($_GET['sitio'] ?? ''));
$status_filter = in_array(($_GET['status'] ?? ''), ['pending', 'surveyed', 'all'], true) ? $_GET['status'] : 'pending';
$rows = [];
$pagination = null;
if ($is_open) {
    $sitio_options = array_keys($snapshot['sitios']);
    if ($sitio_filter !== '' && !in_array($sitio_filter, $sitio_options, true)) {
        $sitio_filter = '';
    }
    $rows = array_values(array_filter(
        survey_round_households($pdo, $id, $sitio_filter === '(No sitio)' ? '' : $sitio_filter),
        static function (array $h) use ($status_filter, $sitio_filter): bool {
            if ($sitio_filter === '(No sitio)' && ($h['sitio'] ?? '') !== '') {
                return false;
            }
            return $status_filter === 'all' || ($status_filter === 'surveyed') === ($h['surveyed_at'] !== null);
        }
    ));

    $sort = resolve_sort([
        'household' => 'household_number',
        'sitio'     => 'sitio',
        'address'   => 'address',
        'members'   => 'members',
        'head'      => 'has_head',
        'positions' => 'positions_complete',
        'owner'     => 'owner_name',
        'counted'   => 'surveyed_at',
    ], 'household', 'asc', null);
    $sort_value = static fn (array $h) => match ($sort['key']) {
        'household' => (string) $h['household_number'],
        'sitio'     => mb_strtolower((string) ($h['sitio'] ?? '')),
        'address'   => mb_strtolower((string) ($h['address'] ?? '')),
        'members'   => (int) $h['members'],
        'head'      => (int) $h['has_head'],
        'positions' => (int) $h['positions_complete'],
        'owner'     => mb_strtolower((string) ($h['owner_name'] ?? '')),
        'counted'   => (string) ($h['surveyed_at'] ?? ''),
    };
    usort($rows, static function (array $a, array $b) use ($sort, $sort_value): int {
        $cmp = is_int($sort_value($a)) ? $sort_value($a) <=> $sort_value($b) : strnatcasecmp((string) $sort_value($a), (string) $sort_value($b));
        $cmp = $cmp ?: strnatcasecmp((string) $a['household_number'], (string) $b['household_number']);
        return $sort['dir'] === 'desc' ? -$cmp : $cmp;
    });
    $without_worker = count(array_filter($rows, static fn ($h) => $h['owner_user_id'] === null));
    $pagination = report_paginate($rows);
}

$overdue = $is_open && date('Y-m-d') > $round['target_end_date'];
$not_yet = (int) ($total['households'] ?? 0) - (int) ($total['surveyed'] ?? 0);
$cols = household_composition_columns();
$category_keys = ['no_female_guardian', 'no_female_guardian_girls', 'no_female_guardian_girls_companion', 'no_female_guardian_boys', 'no_female_guardian_boys_companion'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($round['name']) ?> | Census Rounds | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .round-badge { display: inline-block; padding: .1rem .55rem; border-radius: 999px; font-size: .8rem; font-weight: 600; border: 1px solid currentColor; }
        .round-badge--late { color: var(--color-danger, #b91c1c); }
        .round-badge--ok { color: var(--color-success, #15803d); }
        .round-actions { display: flex; flex-wrap: wrap; gap: .6rem; align-items: center; margin: 0 0 1.25rem; }
        .round-actions .btn { min-height: 44px; }
        .round-actions__end { margin-left: auto; }
        @media (max-width: 520px) { .round-actions .btn, .round-actions__end { width: 100%; text-align: center; } .round-actions__end { margin-left: 0; } }
        .round-meter { height: .6rem; border-radius: 999px; background: rgba(127,127,127,.25); overflow: hidden; max-width: 420px; margin: .4rem 0 1rem; }
        .round-meter > span { display: block; height: 100%; background: var(--color-success, #15803d); }
        .round-table tfoot th { text-align: left; font-weight: 700; border-top: 2px solid currentColor; }
        .round-letterhead { text-align: center; margin-bottom: 1rem; display: none; }
        @media print {
            .navbar, .sidebar, .hamburger, .no-print { display: none !important; }
            body { background: #fff !important; color: #000 !important; }
            .admin-container, .admin-layout, .main-content { display: block !important; padding: 0 !important; margin: 0 !important; background: #fff !important; overflow: visible !important; }
            .round-letterhead { display: block; }
            table { font-size: 11px; border: 1px solid #000; }
            thead { background: #e5e7eb !important; color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            @page { margin: 1.5cm; size: landscape; }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('survey_rounds'); ?>

            <div class="main-content">
                <p class="no-print"><a href="index.php" class="back-link">&larr; Back to census rounds</a></p>

                <div class="round-letterhead">
                    <?php foreach (report_org_lines() as $line): ?><div><?= esc($line) ?></div><?php endforeach; ?>
                </div>

                <div class="page-header">
                    <h1><?= esc($round['name']) ?></h1>
                    <p class="text-muted">
                        <?= esc(format_date($round['start_date'], 'M j, Y')) ?> to <?= esc(format_date($round['target_end_date'], 'M j, Y')) ?>
                        &middot; <?= esc(survey_round_status_label($round['status'])) ?>
                        <?php if ($overdue): ?><span class="round-badge round-badge--late">Past target date</span><?php endif; ?>
                        <?php if (!$is_open): ?>&middot; closed <?= esc(format_date($round['closed_at'], 'M j, Y')) ?>; totals as of <?= esc(format_date($snapshot['as_of'], 'M j, Y')) ?><?php endif; ?>
                    </p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?> no-print"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <p><strong><?= esc(survey_round_progress_text((int) ($total['surveyed'] ?? 0), (int) ($total['households'] ?? 0))) ?></strong> counted.</p>
                <?php $pct = ($total['households'] ?? 0) > 0 ? (int) round($total['surveyed'] * 100 / $total['households']) : 0; ?>
                <div class="round-meter" role="img" aria-label="<?= $pct ?> percent of households counted"><span style="width:<?= $pct ?>%"></span></div>

                <?php if ($is_open): ?>
                    <div class="round-actions no-print">
                        <?php if ($can_mark): ?><a class="btn btn-primary" href="fieldwork.php?id=<?= $id ?>">Start field work</a><?php endif; ?>
                        <?php if ($can_manage): ?>
                            <form method="post" action="controller.php?action=close&amp;id=<?= $id ?>" class="round-actions__end">
                            <?= csrf_input() ?>
                            <button type="submit" class="btn btn-secondary"
                                    data-confirm="Close this round? The totals are fixed as of today and cannot be changed afterwards.<?= $not_yet > 0 ? ' ' . $not_yet . ' household' . ($not_yet === 1 ? ' has' : 's have') . ' not been marked counted and will be counted as not counted.' : '' ?>">
                                Close round
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <h2>Coverage and household composition by sitio</h2>
                <div class="table-container">
                    <table class="table-striped round-table">
                        <thead>
                            <tr>
                                <th scope="col">Sitio</th>
                                <th scope="col">Households</th>
                                <th scope="col">Counted</th>
                                <?php foreach ($category_keys as $k): ?><th scope="col"><?= esc($cols[$k]) ?></th><?php endforeach; ?>
                                <th scope="col">Families</th>
                                <th scope="col">Not Yet Classified</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$snapshot['sitios']): ?>
                                <tr><td colspan="<?= 5 + count($category_keys) ?>" class="text-center">No households have residents yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($snapshot['sitios'] as $name => $t): ?>
                                <tr>
                                    <td><?= esc($name) ?></td>
                                    <td><?= (int) $t['households'] ?></td>
                                    <td><?= (int) $t['surveyed'] ?></td>
                                    <?php foreach ($category_keys as $k): ?><td><?= (int) $t[$k] ?></td><?php endforeach; ?>
                                    <td><?= (int) $t['families'] ?></td>
                                    <td><?= (int) $t['unclassified'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if ($snapshot['sitios']): ?>
                            <tfoot>
                                <tr>
                                    <th scope="row">Total</th>
                                    <th><?= (int) $total['households'] ?></th>
                                    <th><?= (int) $total['surveyed'] ?></th>
                                    <?php foreach ($category_keys as $k): ?><th><?= (int) $total[$k] ?></th><?php endforeach; ?>
                                    <th><?= (int) $total['families'] ?></th>
                                    <th><?= (int) $total['unclassified'] ?></th>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
                <p class="text-muted"><small>
                    The composition columns count households without a mother or female guardian, as on page 2 of the barangay's Data of Household form
                    (see the Household Composition report for the exact rules).
                    <?= $is_open ? 'These figures are live and become fixed when the round is closed.' : 'These figures were fixed when the round was closed and no longer change.' ?>
                </small></p>

                <?php if (!$is_open): ?>
                    <div class="report-actions no-print" style="margin:var(--spacing-16) 0;">
                        <button type="button" class="btn btn-primary" onclick="window.print()">Print</button>
                    </div>
                <?php endif; ?>

                <?php if ($is_open): ?>
                    <h2 class="no-print">Households</h2>

                    <?php if ($without_worker > 0): ?>
                        <div class="alert alert-info no-print">
                            <?= $without_worker ?> household<?= $without_worker === 1 ? ' is' : 's are' ?> in a sitio with no Health Worker yet.
                            <?php if (has_permission('sitio_bhw.view')): ?>The Head BHW assigns one under <a href="../sitio-bhw/index.php">Sitio Health Workers</a>.<?php else: ?>Ask the Head BHW to assign one.<?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php
                    $sitio_choices = ['' => 'All sitios'];
                    foreach ($sitio_options as $s) {
                        $sitio_choices[$s] = $s;
                    }
                    render_filter_bar([
                        'base'    => 'round.php',
                        'hidden'  => ['id' => $id],
                        'filters' => [
                            [
                                'name'    => 'status',
                                'chip'    => 'Show',
                                'value'   => $status_filter,
                                'default' => 'pending',
                                'options' => ['pending' => 'Not yet counted', 'surveyed' => 'Counted', 'all' => 'All'],
                            ],
                            [
                                'name'    => 'sitio',
                                'chip'    => 'Sitio',
                                'value'   => $sitio_filter,
                                'default' => '',
                                'options' => $sitio_choices,
                            ],
                        ],
                    ]);

                    if ($can_mark) {
                        $mark_query = '&id=' . $id . '&f_sitio=' . urlencode($sitio_filter) . '&f_status=' . urlencode($status_filter);
                        render_list_toolbar([
                            'single' => [
                                ['label' => 'Visit', 'href' => 'fieldwork.php?id=' . $id . '&household={id}', 'class' => 'btn-primary'],
                            ],
                            'bulk' => [
                                ['label' => 'Mark as counted', 'class' => 'btn-primary', 'no_confirm' => true, 'verb' => 'Mark', 'noun' => 'household', 'noun_plural' => 'households', 'form_action' => 'controller.php?action=mark' . $mark_query],
                                ['label' => 'Remove mark', 'class' => 'btn-secondary', 'no_confirm' => true, 'verb' => 'Remove the counted mark from', 'noun' => 'household', 'noun_plural' => 'households', 'form_action' => 'controller.php?action=unmark' . $mark_query],
                            ],
                        ]);
                    }
                    ?>

                    <div class="table-container">
                        <table class="table-striped"<?= $can_mark ? ' data-selectable' : '' ?>>
                            <thead>
                                <tr>
                                    <?php if ($can_mark): ?><?= render_select_th() ?><?php endif; ?>
                                    <?= sort_th('household', 'Household No.', $sort) ?>
                                    <?= sort_th('sitio', 'Sitio', $sort) ?>
                                    <?= sort_th('address', 'Address', $sort) ?>
                                    <?= sort_th('members', 'Members', $sort, 'desc') ?>
                                    <?= sort_th('head', 'Head recorded', $sort) ?>
                                    <?= sort_th('positions', 'Positions recorded', $sort) ?>
                                    <?= sort_th('owner', 'Health Worker', $sort) ?>
                                    <?= sort_th('counted', 'Counted', $sort, 'desc') ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$pagination['rows']): ?>
                                    <tr><td colspan="<?= $can_mark ? 9 : 8 ?>" class="text-center"><?= $status_filter === 'pending' ? 'Every household here has been counted.' : 'No households match.' ?></td></tr>
                                <?php endif; ?>
                                <?php foreach ($pagination['rows'] as $h): ?>
                                    <tr>
                                        <?php if ($can_mark): ?><?= render_select_td((int) $h['id']) ?><?php endif; ?>
                                        <td><?= esc($h['household_number']) ?></td>
                                        <td><?= esc($h['sitio'] ?? '') ?></td>
                                        <td><?= esc($h['address'] ?? '') ?></td>
                                        <td><?= (int) $h['members'] ?></td>
                                        <td><?= $h['has_head'] ? 'Yes' : '<span class="text-muted">No</span>' ?></td>
                                        <td><?= $h['positions_complete'] ? 'Yes' : '<span class="text-muted">' . (int) $h['positioned'] . ' of ' . (int) $h['members'] . '</span>' ?></td>
                                        <td><?= $h['owner_name'] ? esc($h['owner_name']) : '<span class="text-muted">Nobody yet</span>' ?></td>
                                        <td><?= $h['surveyed_at'] !== null
                                            ? esc(format_date($h['surveyed_at'], 'M j') . ($h['surveyed_by_name'] ? ' by ' . $h['surveyed_by_name'] : ''))
                                            : '<span class="text-muted">Not yet</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php render_report_pagination($pagination); ?>
                    <p class="text-muted no-print"><small>Mark a household once its roster is complete and confirmed. Marks only record coverage; the household's records are edited in Household and Resident Records or through BHW intake.</small></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
