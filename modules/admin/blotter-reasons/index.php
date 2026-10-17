<?php
/**
 * Settings > Blotter Reasons: the predefined reasons a blotter is filed under. One permission for every action,
 * blotter_reasons.edit (default Chairman and Secretary), because this is a small settings list, not a record module.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('blotter_reasons.edit');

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
    'used'  => 'used',
], 'order', 'asc', 'br.id');

$stmt = $pdo->prepare(
    "SELECT br.id, br.label, br.sort_order,
            (SELECT COUNT(*) FROM blotters b WHERE b.reason_id = br.id) AS used
     FROM blotter_reasons br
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
    <title>Blotter Reasons | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('blotter_reasons'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Blotter Reasons</h1>
                </div>
                <p class="text-muted">
                    The reasons staff pick from when filing a blotter. Every blotter also offers <strong>Other</strong>, where the reason is
                    typed in. Renaming or archiving a reason never changes a blotter already filed: each keeps the reason it was filed with.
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
                                <?= sort_th('used', 'Used by Blotters', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reasons)): ?>
                                <tr><td colspan="4" class="text-center">No reasons found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($reasons as $r): ?>
                                <tr>
                                    <?= render_select_td((int) $r['id']) ?>
                                    <td><?= esc($r['label']) ?></td>
                                    <td><?= (int) $r['sort_order'] ?></td>
                                    <td><?= (int) $r['used'] ?></td>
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
