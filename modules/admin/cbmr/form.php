<?php
/**
 * =====================================================================
 * CBMR ENTRY FORM  modules/admin/cbmr/form.php
 * =====================================================================
 * Enter the totals for one quarter while its report is a Draft. The counted
 * lines (population, houses, facilities, age and sex counts) are shown as
 * they stand TODAY and cannot be typed; they are frozen when the report is
 * submitted. A submitted report goes to view.php instead. Writes go through
 * controller.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/cbmr.php';

require_permission('cbmr.edit');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM cbmr_reports WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$report = $stmt->fetch();
if (!$report) {
    http_response_code(404);
    die('Report not found.');
}
if ($report['status'] !== CBMR_STATUS_DRAFT) {
    header('Location: ' . BASE_URL . '/modules/admin/cbmr/view.php?id=' . $id);
    exit;
}

$year = (int) $report['report_year'];
$quarter = (int) $report['report_quarter'];
$title = 'CBMR ' . cbmr_quarter_label($year, $quarter);
$due = cbmr_due_date($year, $quarter);

$typed = json_decode((string) $report['typed_data'], true) ?: [];
$derived = cbmr_derived($pdo);
$notes = cbmr_consistency_notes($typed, $derived);

$flash = get_form_errors();
$errors = $flash['errors'];
$old = is_array($flash['old']['typed'] ?? null) ? $flash['old']['typed'] : [];
$message = get_message();
$can_submit = has_permission('cbmr.submit');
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
                <p><a href="index.php" class="back-link">&larr; Back to quarterly reports</a></p>

                <div class="page-header">
                    <h1><?= esc($title) ?></h1>
                    <p class="text-muted">Draft. Due <?= esc(format_date($due, 'M j, Y')) ?><?= date('Y-m-d') > $due ? ' (overdue)' : '' ?>.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <?php if ($errors): ?>
                    <div class="alert alert-error"><ul>
                        <?php foreach ($errors as $err): ?><li><?= esc($err) ?></li><?php endforeach; ?>
                    </ul></div>
                <?php endif; ?>

                <div class="alert alert-info">
                    Lines with a number already filled in are counted from the household roster as of today and are fixed when you submit.
                    Type the totals for the rest, taken from your own logbook. <strong>Totals only</strong>: do not record anyone&rsquo;s name or condition here.
                    Enter 0 where there are none; every total is needed before the report can be submitted.
                </div>

                <?php if ($notes): ?>
                    <div class="alert alert-info"><strong>Please recheck:</strong><ul>
                        <?php foreach ($notes as $n): ?><li><?= esc($n) ?></li><?php endforeach; ?>
                    </ul><small>These are only reminders. They do not stop you from saving or submitting.</small></div>
                <?php endif; ?>

                <form method="post" action="controller.php?action=save&amp;id=<?= $id ?>">
                    <?= csrf_input() ?>
                    <?php render_cbmr_table($derived, $typed, true, $old); ?>

                    <div class="form-actions" style="margin-top:var(--spacing-16);">
                        <button type="submit" class="btn btn-secondary">Save draft</button>
                        <?php if ($can_submit): ?>
                            <button type="submit" class="btn btn-primary" formaction="controller.php?action=submit&amp;id=<?= $id ?>"
                                    data-confirm="Submit this report? It will be locked, and the counted figures are fixed as of today. A Chairman or Secretary can reopen it if it needs correcting.">
                                Submit report
                            </button>
                        <?php endif; ?>
                        <a href="index.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
