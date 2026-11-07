<?php
/**
 * Settings > Civil Statuses: the drop-down list every civil status field uses. One permission for every action,
 * civil_statuses.edit (default Chairman and Secretary), because this is a small settings list, not a record module.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('civil_statuses.edit');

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
            (SELECT COUNT(*) FROM resident_records r WHERE r.civil_status = br.label AND r.archive IS NULL) AS used
     FROM civil_statuses br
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
    <title>Civil Statuses | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('civil_statuses'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Civil Statuses</h1>
                </div>
                <p class="text-muted">
                    The civil statuses offered on every form and filter (Resident Records, the census, My Household, walk-in documents,
                    Barangay Employee and the reports). Renaming one renames it on every record that has it. Archiving one only stops it being
                    offered; records that already have it keep showing it until edited.
                </p>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search' => ['value' => $search, 'placeholder' => 'Search civil statuses…', 'label' => 'Search civil statuses'],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Civil Status', 'href' => 'form.php'],
                    'single' => [['label' => 'Edit', 'href' => 'form.php?id={id}']],
                    'bulk'   => [[
                        'label'       => 'Archive',
                        'form_action' => 'controller.php?action=bulk_archive',
                            'no_confirm'  => true,
                        'noun'        => 'civil status',
                        'verb'        => 'Archive',
                    ]],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('label', 'Civil status', $sort) ?>
                                <?= sort_th('order', 'Order', $sort) ?>
                                <?= sort_th('used', 'Residents', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reasons)): ?>
                                <tr><td colspan="4" class="text-center">No civil statuses found.</td></tr>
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
