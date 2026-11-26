<?php
/**
 * Settings > Religions: the drop-down list every religion field uses. One permission for every action,
 * religions.edit (default Chairman and Secretary), because this is a small settings list, not a record module.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('religions.edit');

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
            (SELECT COUNT(*) FROM resident_records r WHERE r.religion = br.label AND r.archive IS NULL) AS used
     FROM religions br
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
    <title>Religions | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('religions'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Religions</h1>
                </div>
                <p class="text-muted">
                    The religions offered in the drop-down on the census and the staff forms. A resident whose religion is not here picks
                    Other and types it; staff can add a common one here later. Renaming one renames it on every record that has it. Archiving one only stops it being
                    offered; records that already have it keep showing it until edited.
                </p>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search' => ['value' => $search, 'placeholder' => 'Search religions…', 'label' => 'Search religions'],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Religion', 'href' => 'form.php'],
                    'single' => [['label' => 'Edit', 'href' => 'form.php?id={id}']],
                    'bulk'   => [[
                        'label'       => 'Archive',
                        'form_action' => 'controller.php?action=bulk_archive',
                            'no_confirm'  => true,
                        'noun'        => 'religion',
                        'verb'        => 'Archive',
                    ]],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('label', 'Religion', $sort) ?>
                                <?= sort_th('order', 'Order', $sort) ?>
                                <?= sort_th('used', 'In use', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reasons)): ?>
                                <tr><td colspan="4" class="text-center">No religions found.</td></tr>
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
