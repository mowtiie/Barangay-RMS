<?php
/**
 * =====================================================================
 * CBMR (QUARTERLY REPORT)  modules/admin/cbmr/index.php
 * =====================================================================
 * Every quarter's report with its status and due date, and a box to start
 * the next one. The report itself: form.php (enter totals while it is a
 * draft) and view.php (read and print). See includes/cbmr.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/cbmr.php';

require_permission('cbmr.view');

$can_edit = has_permission('cbmr.edit');

$reports = $pdo->query(
    "SELECT c.*, CONCAT_WS(' ', u.fname, u.lname) AS submitter
     FROM cbmr_reports c
     LEFT JOIN users u ON u.id = c.submitted_by
     WHERE c.archive IS NULL
     ORDER BY c.report_year DESC, c.report_quarter DESC"
)->fetchAll();

$existing = [];
foreach ($reports as $r) {
    $existing[$r['report_year'] . '-' . $r['report_quarter']] = true;
}

// Quarters that can still be started: already begun, no report yet, the last eight.
$startable = [];
[$y, $q] = cbmr_period_of();
for ($i = 0; $i < 8; $i++) {
    if (!isset($existing[$y . '-' . $q])) {
        $startable[] = [$y, $q];
    }
    [$y, $q] = cbmr_previous_period($y, $q);
}

$pending = cbmr_pending_report($pdo);

$flash = get_form_errors();
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CBMR (Quarterly Report) | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style><?= cbmr_page_styles() ?></style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('cbmr'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>CBMR (Quarterly Report)</h1>
                    <p class="text-muted">The Community Based Monitoring Report, one per quarter for the whole barangay. Totals only: no resident is named against a health condition.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <?php if ($pending): ?>
                    <div class="alert alert-<?= $pending['overdue'] ? 'error' : 'info' ?>">
                        <?= esc(cbmr_quarter_label($pending['year'], $pending['quarter'])) ?> has not been submitted yet.
                        It is due <?= esc(format_date($pending['due'], 'M j, Y')) ?><?= $pending['overdue'] ? ' and is now overdue' : '' ?>.
                    </div>
                <?php endif; ?>

                <?php if ($can_edit && $startable): ?>
                    <form method="post" action="controller.php?action=create" class="report-toolbar" style="margin-bottom:var(--spacing-16);">
                        <?= csrf_input() ?>
                        <div class="form-group">
                            <label for="period">Start a report for</label>
                            <select id="period" name="period" class="form-select" onchange="var p=this.value.split('-');document.getElementById('year').value=p[0];document.getElementById('quarter').value=p[1];">
                                <?php foreach ($startable as [$sy, $sq]): ?>
                                    <option value="<?= (int) $sy ?>-<?= (int) $sq ?>"><?= esc(cbmr_quarter_label($sy, $sq)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" id="year" name="year" value="<?= (int) $startable[0][0] ?>">
                            <input type="hidden" id="quarter" name="quarter" value="<?= (int) $startable[0][1] ?>">
                        </div>
                        <button type="submit" class="btn btn-primary">Start report</button>
                    </form>
                <?php endif; ?>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th scope="col">Quarter</th>
                                <th scope="col">Status</th>
                                <th scope="col">Due</th>
                                <th scope="col">Submitted</th>
                                <th scope="col"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$reports): ?>
                                <tr><td colspan="5" class="text-center">No quarterly report has been started yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($reports as $r): ?>
                                <?php
                                $due = cbmr_due_date((int) $r['report_year'], (int) $r['report_quarter']);
                                $draft = $r['status'] === CBMR_STATUS_DRAFT;
                                ?>
                                <tr>
                                    <td><?= esc(cbmr_quarter_label((int) $r['report_year'], (int) $r['report_quarter'])) ?></td>
                                    <td>
                                        <?= esc($r['status']) ?>
                                        <?php if (!$draft && $r['was_late']): ?><span class="cbmr-badge cbmr-badge--late">Late</span><?php endif; ?>
                                        <?php if ($draft && date('Y-m-d') > $due): ?><span class="cbmr-badge cbmr-badge--late">Overdue</span><?php endif; ?>
                                    </td>
                                    <td class="nowrap"><?= esc(format_date($due, 'M j, Y')) ?></td>
                                    <td><?= $draft ? '' : esc(format_date($r['submitted_at'], 'M j, Y') . ($r['submitter'] ? ' by ' . $r['submitter'] : '')) ?></td>
                                    <td class="nowrap">
                                        <?php if ($draft && $can_edit): ?>
                                            <a class="btn btn-secondary" href="form.php?id=<?= (int) $r['id'] ?>">Enter totals</a>
                                        <?php else: ?>
                                            <a class="btn btn-secondary" href="view.php?id=<?= (int) $r['id'] ?>">Open</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <p class="text-muted"><small>A report is due <?= (int) cbmr_due_days() ?> days after its quarter ends (Barangay Settings). A later one is marked late, not blocked.</small></p>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
