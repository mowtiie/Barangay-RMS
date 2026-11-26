<?php
/**
 * Settings > Rejection Reasons: the quick reasons offered when rejecting a registration. One permission for every action,
 * rejection_reasons.edit (default Chairman and Secretary), because this is a small settings list, not a record module.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('rejection_reasons.edit');

$search = trim($_GET['q'] ?? '');

$where = 'br.archive IS NULL';
$params = [];
if ($search !== '') {
    $where .= ' AND br.label LIKE ?';
    $params[] = '%' . $search . '%';
}

$sort = resolve_sort([
    'order' => 'br.sort_order',
    'label' => 'br.label',
], 'order', 'asc', 'br.id');

$stmt = $pdo->prepare(
    "SELECT br.id, br.label, br.sort_order
     FROM rejection_reasons br
     WHERE $where
     {$sort['sql']}"
);
$stmt->execute($params);
$reasons = $stmt->fetchAll();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rejection Reasons | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('rejection_reasons'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Rejection Reasons</h1>
                </div>
                <p class="text-muted">
                    The quick reasons shown when rejecting a registration in Resident Verification. Tapping one adds it to the message the
                    resident is sent, and staff can still edit or type their own. Renaming or archiving a reason never changes a decision
                    already made.
                </p>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search' => ['value' => $search, 'placeholder' => 'Search reasons…', 'label' => 'Search reasons'],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Reason', 'href' => 'form.php'],
                    'single' => [['label' => 'Edit', 'href' => 'form.php?id={id}']],
                    'bulk'   => [[
                        'label'       => 'Archive',
                        'form_action' => 'controller.php?action=bulk_archive',
                            'no_confirm'  => true,
                        'noun'        => 'reason',
                        'verb'        => 'Archive',
                    ]],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('label', 'Reason', $sort) ?>
                                <?= sort_th('order', 'Order', $sort) ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reasons)): ?>
                                <tr><td colspan="3" class="text-center">No reasons found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($reasons as $r): ?>
                                <tr>
                                    <?= render_select_td((int) $r['id']) ?>
                                    <td><?= esc($r['label']) ?></td>
                                    <td><?= (int) $r['sort_order'] ?></td>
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
