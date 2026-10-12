<?php
/**
 * Give out the households of an open round: each person gets one or more ranges of household numbers,
 * optionally within one sitio (includes/round-assignments.php). Shows each person's progress and the
 * households nobody covers yet. Head BHW only; writes go through controller.php.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey-rounds.php';

require_permission('survey_rounds.view');
require_head_bhw($pdo);

$round = survey_round_find($pdo, (int) ($_GET['id'] ?? 0));
if (!$round) {
    http_response_code(404);
    die('Round not found.');
}
$id = (int) $round['id'];
if ($round['status'] !== SURVEY_ROUND_OPEN) {
    redirect('round.php?id=' . $id, 'This round is closed, so its households can no longer be given out.', 'info');
}

$ranges = round_ranges($pdo, $id);
$households = survey_round_households($pdo, $id);
$stats = round_assignment_stats($households, round_coverage($pdo, $id));
$staff = assignable_staff($pdo);
$counts = [];
foreach ($ranges as $r) {
    $counts[(int) $r['id']] = count(array_filter($households, static fn ($h) => range_covers($r, $h)));
}
$message = get_message();
$flash = get_form_errors();
$old = $flash['old'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Give Out Households | Census Rounds | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .as-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .6rem; align-items: end; max-width: 760px; margin-bottom: 1.5rem; }
        .as-form .form-group { margin: 0; }
        .as-form select, .as-form input { width: 100%; min-height: 44px; }
        .as-box { border: 1px solid rgba(127,127,127,.35); border-radius: 12px; padding: 1rem; margin-bottom: 1.25rem; }
        .as-box h2 { margin: 0 0 .5rem; font-size: 1.1rem; }
        .as-chips { display: flex; flex-wrap: wrap; gap: .4rem; }
        .as-chip { border: 1px solid rgba(127,127,127,.4); border-radius: 999px; padding: .15rem .65rem; font-size: .85rem; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('survey_rounds'); ?>

            <div class="main-content">
                <p><a href="round.php?id=<?= $id ?>" class="back-link">&larr; Back to the round</a></p>

                <div class="page-header">
                    <h1>Give Out Households</h1>
                    <p class="text-muted"><?= esc($round['name']) ?>. Give each person a range of household numbers, for example 1 to 50.
                        Add a sitio if household numbers start again in each sitio. It guides who visits which house; nobody is locked out.
                        A household no range covers goes to its sitio's Health Worker<?php if (has_permission('sitio_bhw.view')): ?> (see <a href="<?= esc(BASE_URL) ?>/modules/admin/sitio-bhw/index.php">Sitio Health Workers</a>)<?php endif; ?>.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if ($flash['errors']): ?>
                    <div class="alert alert-error"><ul><?php foreach ($flash['errors'] as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <form method="post" action="controller.php?action=range_add&amp;id=<?= $id ?>" class="as-form">
                    <?= csrf_input() ?>
                    <div class="form-group">
                        <label for="user_id">Who</label>
                        <select id="user_id" name="user_id" class="form-select" required>
                            <option value="">-- Choose --</option>
                            <?php foreach ($staff as $uid => $name): ?>
                                <option value="<?= (int) $uid ?>" <?= (string) ($old['user_id'] ?? '') === (string) $uid ? 'selected' : '' ?>><?= esc($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="sitio">Sitio (optional)</label>
                        <?php render_sitio_field($pdo, 'sitio', 'sitio', $old['sitio'] ?? '', 'form-select'); ?>
                    </div>
                    <div class="form-group">
                        <label for="number_from">From household no.</label>
                        <input type="number" id="number_from" name="number_from" class="form-input" min="1" max="999999" required value="<?= esc($old['number_from'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="number_to">To household no.</label>
                        <input type="number" id="number_to" name="number_to" class="form-input" min="1" max="999999" required value="<?= esc($old['number_to'] ?? '') ?>">
                    </div>
                    <button type="submit" class="btn btn-primary" style="min-height:44px;">Give out</button>
                </form>

                <div class="as-box">
                    <h2>Who has what</h2>
                    <div class="table-container">
                        <table class="table-striped">
                            <thead>
                                <tr>
                                    <th scope="col">First Name</th>
                                    <th scope="col">Middle Name</th>
                                    <th scope="col">Last Name</th>
                                    <th scope="col">Range</th>
                                    <th scope="col">Households</th>
                                    <th scope="col"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$ranges): ?>
                                    <tr><td colspan="6" class="text-center">Nobody has been given households yet. Until then everyone sees every household.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($ranges as $r): ?>
                                    <tr>
                                        <td><?= esc($r['first_name']) ?></td>
                                        <td><?= esc($r['middle_name'] ?? '') ?></td>
                                        <td><?= esc($r['last_name']) ?></td>
                                        <td><?= esc(range_label($r)) ?></td>
                                        <td><?= (int) $counts[(int) $r['id']] ?></td>
                                        <td>
                                            <form method="post" action="controller.php?action=range_delete&amp;id=<?= $id ?>">
                                                <?= csrf_input() ?>
                                                <input type="hidden" name="range_id" value="<?= (int) $r['id'] ?>">
                                                <button type="submit" class="btn btn-secondary" data-confirm="Remove this range? Those households go back to nobody.">Remove</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php if ($stats['people']): ?>
                    <div class="as-box">
                        <h2>Progress</h2>
                        <?php foreach ($stats['people'] as $p): ?>
                            <?php $pct = $p['total'] > 0 ? (int) round($p['done'] * 100 / $p['total']) : 0; ?>
                            <p style="margin:.4rem 0 .1rem;"><strong><?= esc($p['name']) ?></strong>: <?= (int) $p['done'] ?> of <?= (int) $p['total'] ?> households done (<?= $pct ?>%)</p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="as-box">
                    <h2>Nobody covers these <?= count($stats['uncovered']) ?> household<?= count($stats['uncovered']) === 1 ? '' : 's' ?></h2>
                    <?php if (!$stats['uncovered']): ?>
                        <p class="text-muted">Every household in the round has someone.</p>
                    <?php else: ?>
                        <p class="text-muted"><small>Their number is outside every range, or it has no number at the end (for example "HH-DEMO"). Add a range that includes them, or change the household number in Household Records.</small></p>
                        <div class="as-chips">
                            <?php foreach (array_slice($stats['uncovered'], 0, 60) as $h): ?>
                                <span class="as-chip"><?= esc($h['household_number']) ?><?= $h['sitio'] ? ' · ' . esc($h['sitio']) : '' ?></span>
                            <?php endforeach; ?>
                            <?php if (count($stats['uncovered']) > 60): ?><span class="as-chip">and <?= count($stats['uncovered']) - 60 ?> more</span><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
