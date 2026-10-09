<?php
/**
 * =====================================================================
 * CBMR VIEW / PRINT  modules/admin/cbmr/view.php
 * =====================================================================
 * Read-only page for a quarterly report, laid out like the barangay's form
 * (barangay, municipality, province, quarter, submitted by, then the
 * lines). A submitted report shows the figures frozen at submit; a draft
 * shows the counted lines as they stand today. ?print=1 logs the print
 * and opens the print dialog. A Chairman or Secretary (cbmr.reopen) can
 * reopen a submitted report with a reason.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/cbmr.php';
require_once __DIR__ . '/../../../includes/report-export.php';

require_permission('cbmr.view');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT c.*, CONCAT_WS(' ', u.fname, u.lname) AS submitter
     FROM cbmr_reports c LEFT JOIN users u ON u.id = c.submitted_by
     WHERE c.id = ? AND c.archive IS NULL"
);
$stmt->execute([$id]);
$report = $stmt->fetch();
if (!$report) {
    http_response_code(404);
    die('Report not found.');
}

$year = (int) $report['report_year'];
$quarter = (int) $report['report_quarter'];
$title = 'CBMR ' . cbmr_quarter_label($year, $quarter);
$submitted = $report['status'] === CBMR_STATUS_SUBMITTED;
$due = cbmr_due_date($year, $quarter);

$typed = json_decode((string) $report['typed_data'], true) ?: [];
$frozen = json_decode((string) $report['frozen_data'], true) ?: [];
$derived = $submitted && isset($frozen['derived']) ? $frozen['derived'] : cbmr_derived($pdo);
$as_of = $submitted && !empty($frozen['as_of']) ? $frozen['as_of'] : date('Y-m-d');

$print = !empty($_GET['print']);
if ($print) {
    log_activity((int) $_SESSION['user_id'], "Printed CBMR #$id (" . cbmr_quarter_label($year, $quarter) . ')');
}

$can_reopen = $submitted && has_permission('cbmr.reopen');
$can_edit = !$submitted && has_permission('cbmr.edit');
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title) ?> | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
                <p class="no-print"><a href="index.php" class="back-link">&larr; Back to quarterly reports</a></p>

                <div class="cbmr-letterhead">
                    <?php foreach (report_org_lines() as $line): ?><div><?= esc($line) ?></div><?php endforeach; ?>
                </div>

                <div class="page-header">
                    <h1>Community Based Monitoring Report</h1>
                    <p class="text-muted"><?= esc(cbmr_quarter_label($year, $quarter)) ?></p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?> no-print"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <dl class="cbmr-head">
                    <div><dt>Barangay</dt><dd><?= esc(BARANGAY_NAME) ?></dd></div>
                    <div><dt>Municipality</dt><dd>Lian</dd></div>
                    <div><dt>Province</dt><dd>Batangas</dd></div>
                    <div><dt>Quarter</dt><dd><?= esc(cbmr_quarter_label($year, $quarter)) ?></dd></div>
                    <div><dt>Status</dt><dd>
                        <?= esc($report['status']) ?>
                        <?php if ($submitted && $report['was_late']): ?><span class="cbmr-badge cbmr-badge--late">Late</span><?php endif; ?>
                        <?php if ($submitted && !$report['was_late']): ?><span class="cbmr-badge cbmr-badge--ok">On time</span><?php endif; ?>
                    </dd></div>
                    <div><dt>Submitted by</dt><dd><?= $submitted ? esc(($report['submitter'] ?: 'Unknown') . ', ' . format_date($report['submitted_at'], 'M j, Y')) : 'Not submitted yet' ?></dd></div>
                    <div><dt>Due</dt><dd><?= esc(format_date($due, 'M j, Y')) ?></dd></div>
                    <div><dt>Counted from the roster as of</dt><dd><?= esc(format_date($as_of, 'M j, Y')) ?></dd></div>
                </dl>

                <div class="report-actions no-print" style="margin-bottom:var(--spacing-16);">
                    <a class="btn btn-primary" href="view.php?id=<?= $id ?>&amp;print=1" target="_blank" rel="noopener">Print</a>
                    <?php if ($can_edit): ?>
                        <a class="btn btn-secondary" href="form.php?id=<?= $id ?>">Enter totals</a>
                    <?php endif; ?>
                </div>

                <?php render_cbmr_table($derived, $typed, false); ?>

                <?php if ($can_reopen): ?>
                    <form method="post" action="controller.php?action=reopen&amp;id=<?= $id ?>" class="no-print" style="margin-top:var(--spacing-24); max-width:720px;">
                        <?= csrf_input() ?>
                        <div class="form-group">
                            <label for="reason">Reopen this report to correct it</label>
                            <input type="text" id="reason" name="reason" class="form-input" maxlength="200" required placeholder="Why does it need correcting? (recorded in the Audit Trail)">
                        </div>
                        <button type="submit" class="btn btn-secondary"
                                data-confirm="Reopen this report? It goes back to a draft and must be submitted again; the counted figures will be fixed again on the new submit date.">
                            Reopen report
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <?php if ($print): ?><script>window.addEventListener('load', function () { window.print(); });</script><?php endif; ?>
</body>
</html>
