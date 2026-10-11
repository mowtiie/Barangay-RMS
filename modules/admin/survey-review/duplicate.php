<?php
/**
 * One possible duplicate (survey_duplicates), side by side with the resident it matched. survey_review.view opens the page; only
 * survey_review.decide sees the decision form. The three decisions go to controller.php (dup_release, dup_merge, dup_reject).
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_permission('survey_review.view');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM survey_duplicates WHERE id = ?');
$stmt->execute([$id]);
$dup = $stmt->fetch();
if ($id <= 0 || !$dup) {
    redirect('duplicates.php', 'That entry was not found.', 'error');
}
if ($dup['status'] !== 'Waiting') {
    redirect('duplicates.php', 'That entry was already decided.', 'error');
}

$data = json_decode((string) $dup['submitted_data'], true) ?: [];
$exact = find_matching_resident($pdo, $data);
$matched = null;
if ($dup['match_resident_id']) {
    $m = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
    $m->execute([(int) $dup['match_resident_id']]);
    $matched = $m->fetch() ?: null;
}
$compare = $matched ?: $exact;
$labels = survey_field_labels();
$can_decide = has_permission('survey_review.decide');
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Possible Duplicate | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .compare-table { width:100%; border-collapse:collapse; }
        .compare-table th, .compare-table td { padding:var(--spacing-8) var(--spacing-12); border-bottom:1px solid var(--color-border); text-align:left; vertical-align:top; }
        .compare-table th { color:var(--color-text-light); font-size:var(--font-size-small); text-transform:uppercase; }
        .compare-table tr.diff td.submitted, .compare-table tr.diff td.existing { background:var(--alert-warning-bg); }
        .dup-decision { display:grid; gap:var(--spacing-16); }
        .dup-decision form { border:1px solid var(--color-border); border-radius:var(--border-radius-md); padding:var(--spacing-12) var(--spacing-16); }
        .dup-decision p { margin:0 0 var(--spacing-8); }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('survey_review'); ?>

            <div class="main-content">
                <p><a href="duplicates.php" class="back-link">&larr; Back to possible duplicates</a></p>
                <div class="page-header">
                    <h1>Review Possible Duplicate</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="card" style="margin-bottom:var(--spacing-24);">
                    <div class="card-header">
                        <h2>
                            Submitted <?= esc(survey_via_label((string) $dup['submitted_via'])) ?> &bull; <?= esc(format_date($dup['date_added'], 'M d, Y h:i A')) ?>
                            <span class="badge" style="background-color:<?= $dup['match_kind'] === 'Exact' ? 'var(--color-danger)' : 'var(--color-warning)' ?>;"><?= esc($dup['match_kind']) ?> match</span>
                        </h2>
                    </div>
                    <div class="card-body">
                        <p class="text-muted"><?= esc((string) $dup['match_note']) ?></p>

                        <div class="table-container">
                            <table class="compare-table">
                                <thead>
                                    <tr>
                                        <th>Field</th>
                                        <th>Submitted</th>
                                        <th><?= $compare ? 'Resident on file (#' . (int) $compare['id'] . ')' : 'Resident on file' ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($labels as $key => $label): ?>
                                        <?php
                                        $submitted_val = $data[$key] ?? null;
                                        $existing_val = $compare[$key] ?? null;
                                        $submitted_display = $key === 'dob' && $submitted_val ? format_date($submitted_val) : census_display_value($key, $submitted_val);
                                        $existing_display = $compare ? (($key === 'dob' && $existing_val) ? format_date($existing_val) : census_display_value($key, $existing_val)) : '';
                                        $differs = $compare && (string) $submitted_val !== (string) $existing_val;
                                        ?>
                                        <tr class="<?= $differs ? 'diff' : '' ?>">
                                            <td><?= esc($label) ?></td>
                                            <td class="submitted"><?= esc((string) $submitted_display) ?></td>
                                            <td class="existing"><?= esc((string) $existing_display) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <?php if ($can_decide): ?>
                    <div class="card">
                        <div class="card-header"><h2>Decision</h2></div>
                        <div class="card-body dup-decision">
                            <form method="post" action="controller.php?action=dup_release">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= $id ?>">
                                <p><strong>Not a duplicate.</strong> Move it to the Census Review queue, where you add it as a new resident like any other entry.</p>
                                <button type="submit" class="btn btn-primary">Not a duplicate: send to the review queue</button>
                            </form>

                            <?php if ($exact): ?>
                                <form method="post" action="controller.php?action=dup_merge">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="id" value="<?= $id ?>">
                                    <p><strong>Same person.</strong> Update the resident on file (#<?= (int) $exact['id'] ?>) with the submitted details.</p>
                                    <button type="submit" class="btn btn-secondary" data-confirm="Merge this into resident #<?= (int) $exact['id'] ?>?">Merge into the existing resident</button>
                                </form>
                            <?php endif; ?>

                            <form method="post" action="controller.php?action=dup_reject">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= $id ?>">
                                <p><strong>Duplicate.</strong> Reject it. The reason is shown to an online submitter.</p>
                                <div class="form-group">
                                    <label for="reason">Reason *</label>
                                    <input type="text" id="reason" name="reason" class="form-input" maxlength="500" required placeholder="e.g. duplicate of a resident already on file">
                                </div>
                                <button type="submit" class="btn btn-danger">Reject as a duplicate</button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
