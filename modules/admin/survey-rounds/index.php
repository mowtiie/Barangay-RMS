<?php

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey-rounds.php';

require_permission('survey_rounds.view');

$can_manage = has_permission('survey_rounds.manage');
$can_assign = is_head_bhw($pdo, (int) $_SESSION['user_id']);

$rounds = $pdo->query(
    "SELECT r.*, CONCAT_WS(' ', u.fname, u.lname) AS closer
     FROM survey_rounds r LEFT JOIN users u ON u.id = r.closed_by
     WHERE r.archive IS NULL ORDER BY r.id DESC"
)->fetchAll();

$open = survey_round_open($pdo);
$open_progress = null;
if ($open) {
    $open_progress = survey_round_snapshot($pdo, (int) $open['id'])['total'];
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Census Rounds | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .round-badge { display: inline-block; padding: .1rem .55rem; border-radius: 999px; font-size: .8rem; font-weight: 600; border: 1px solid currentColor; }
        .round-badge--late { color: var(--color-danger, #b91c1c); }
        .sr-actions { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: .75rem; }
        .sr-actions .btn { min-height: 44px; }
        @media (max-width: 520px) { .sr-actions .btn { width: 100%; text-align: center; } }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('survey_rounds'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Census Rounds</h1>
                    <p class="text-muted">The one-time household sweep, scheduled when DILG asks for it. A round covers every household; mark each one as its roster is confirmed, then close the round to fix the totals.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <?php if ($open): ?>
                    <div class="alert alert-info">
                        <strong><?= esc($open['name']) ?></strong> is scheduled:
                        <?= esc(survey_round_progress_text((int) $open_progress['surveyed'], (int) $open_progress['households'])) ?> counted.
                        <div class="sr-actions">
                            <a class="btn btn-primary" href="fieldwork.php?id=<?= (int) $open['id'] ?>">Start field work</a>
                            <a class="btn btn-secondary" href="round.php?id=<?= (int) $open['id'] ?>">Round totals</a>
                            <?php if ($can_assign): ?><a class="btn btn-secondary" href="assign.php?id=<?= (int) $open['id'] ?>">Give out households</a><?php endif; ?>
                        </div>
                    </div>
                <?php elseif ($can_manage): ?>
                    <form method="post" action="controller.php?action=open" class="settings-card" style="max-width:560px; margin-bottom:var(--spacing-24);">
                        <?= csrf_input() ?>
                        <h2>Schedule a round</h2>
                        <div class="form-group">
                            <label for="name">Name</label>
                            <input type="text" id="name" name="name" class="form-input" maxlength="100" required placeholder="e.g. DILG request 2026">
                        </div>
                        <div class="form-group">
                            <label for="start_date">Start date</label>
                            <input type="date" id="start_date" name="start_date" class="form-input" value="<?= esc(date('Y-m-d')) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="target_end_date">Target end date</label>
                            <input type="date" id="target_end_date" name="target_end_date" class="form-input" value="<?= esc(date('Y-m-d', strtotime('+30 days'))) ?>" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Schedule round</button>
                    </form>
                <?php endif; ?>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th scope="col">Round</th>
                                <th scope="col">Dates</th>
                                <th scope="col">Status</th>
                                <th scope="col">Households counted</th>
                                <th scope="col"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$rounds): ?>
                                <tr><td colspan="5" class="text-center">No round has been scheduled yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($rounds as $r): ?>
                                <?php
                                $is_open = $r['status'] === SURVEY_ROUND_OPEN;
                                $frozen = json_decode((string) $r['frozen_data'], true);
                                $t = $is_open ? $open_progress : ($frozen['total'] ?? null);
                                ?>
                                <tr>
                                    <td><?= esc($r['name']) ?></td>
                                    <td class="nowrap"><?= esc(format_date($r['start_date'], 'M j, Y')) ?> to <?= esc(format_date($r['target_end_date'], 'M j, Y')) ?></td>
                                    <td>
                                        <?= esc(survey_round_status_label($r['status'])) ?>
                                        <?php if ($is_open && date('Y-m-d') > $r['target_end_date']): ?><span class="round-badge round-badge--late">Past target date</span><?php endif; ?>
                                    </td>
                                    <td><?= $t ? esc(survey_round_progress_text((int) $t['surveyed'], (int) $t['households'])) : '' ?></td>
                                    <td class="nowrap"><a class="btn btn-secondary" href="round.php?id=<?= (int) $r['id'] ?>"><?= $is_open ? 'View' : 'View results' ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
