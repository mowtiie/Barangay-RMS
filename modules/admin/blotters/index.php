<?php

require_once __DIR__ . '/../../../includes/init.php';

require_permission('blotters.view');

$search = trim($_GET['q'] ?? '');

// "Unsettled" (Scheduled + Active) is the default so the list shows the cases still needing attention.
$status_options = ['Active', 'Scheduled', 'Settled', 'Unsettled'];
$status_filter = $_GET['status'] ?? 'Unsettled';
if (!in_array($status_filter, $status_options, true)) {
    $status_filter = 'Unsettled';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = 'archive IS NULL';
$params = [];

if ($search !== '') {
    // Two concatenations per party (full, and first+last skipping the
    // middle name), same reasoning as Household Records: a plain "juan
    // dela cruz" search shouldn't miss someone whose middle name sits in
    // between ("Juan Gonzales Dela Cruz").
    $where .= ' AND (
        CONCAT_WS(\' \', blotter_owner_firstname, blotter_owner_midname, blotter_owner_lastname) LIKE ?
        OR CONCAT_WS(\' \', blotter_owner_firstname, blotter_owner_lastname) LIKE ?
        OR CONCAT_WS(\' \', blotter_to_firstname, blotter_to_midname, blotter_to_lastname) LIKE ?
        OR CONCAT_WS(\' \', blotter_to_firstname, blotter_to_lastname) LIKE ?
        OR blotter_title LIKE ?
    )';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($status_filter === 'Unsettled') {
    $where .= " AND status IN ('Scheduled', 'Active')";
} else {
    $where .= ' AND status = ?';
    $params[] = $status_filter;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM blotters WHERE $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

// Column sort (see resolve_sort() / sort_th() in includes/list-controls.php).
$sort = resolve_sort([
    'id'               => 'id',
    'owner'            => "CONCAT_WS(' ', blotter_owner_lastname, blotter_owner_firstname, blotter_owner_midname)",
    'to'               => "CONCAT_WS(' ', blotter_to_lastname, blotter_to_firstname, blotter_to_midname)",
    'title'            => 'blotter_title',
    'status'           => 'status',
    'filed'            => 'date_filed',
], 'filed', 'desc');

$stmt = $pdo->prepare(
    "SELECT id,
            blotter_owner_firstname, blotter_owner_midname, blotter_owner_lastname,
            blotter_to_firstname, blotter_to_midname, blotter_to_lastname,
            blotter_title, status, date_filed
     FROM blotters WHERE $where {$sort['sql']} LIMIT ? OFFSET ?"
);
$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($param_index++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$blotters = $stmt->fetchAll();

$message = get_message();

function get_status_badge_color(string $status): string {
    return match ($status) {
        'Scheduled' => 'var(--color-text-light)',
        'Active' => 'var(--color-danger)',
        'Settled' => 'var(--color-success)',
        default => 'var(--color-text-light)',
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blotter Records | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('blotters'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Blotter Records</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search by complainant, complainee, or reason…',
                        'label'       => 'Search blotters',
                    ],
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Unsettled',
                            'options' => [
                                'Active'    => 'Active',
                                'Scheduled' => 'Scheduled',
                                'Settled'   => 'Settled',
                                'Unsettled' => 'Unsettled',
                            ],
                        ],
                    ],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Blotter', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'View', 'href' => 'view.php?id={id}'],
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'no_confirm'  => true,
                            'noun'        => 'blotter',
                            'verb'        => 'Archive',
                        ],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('id', 'ID', $sort) ?>
                                <?= sort_th('status', 'Status', $sort) ?>
                                <?= sort_th('filed', 'Date Filed', $sort, 'desc') ?>
                                <?= sort_th('owner', 'Complainant', $sort) ?>
                                <?= sort_th('to', 'Complainee', $sort) ?>
                                <?= sort_th('title', 'Reason', $sort) ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($blotters)): ?>
                                <tr><td colspan="7" class="text-center">No blotters found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($blotters as $b): ?>
                                <tr>
                                    <?= render_select_td((int)$b['id']) ?>
                                    <td><?= (int)$b['id'] ?></td>
                                    <td>
                                        <span class="badge" style="background-color:<?= get_status_badge_color($b['status']) ?>; color:white; padding:4px 8px; border-radius:4px; font-size:12px; font-weight:bold;">
                                            <?= esc($b['status']) ?>
                                        </span>
                                    </td>
                                    <td><?= esc(format_date($b['date_filed'])) ?></td>
                                    <td><?= esc(trim(implode(' ', array_filter([$b['blotter_owner_firstname'], $b['blotter_owner_midname'], $b['blotter_owner_lastname']])))) ?></td>
                                    <td><?= esc(trim(implode(' ', array_filter([$b['blotter_to_firstname'], $b['blotter_to_midname'], $b['blotter_to_lastname']])))) ?></td>
                                    <td><?= esc($b['blotter_title']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="text-center mt-24">
                        <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                            <?php
                            $query = ['page' => $p];
                            if ($search !== '') {
                                $query['q'] = $search;
                            }
                            if ($status_filter !== 'Unsettled') {
                                $query['status'] = $status_filter;
                            }
                            if (isset($_GET['sort'])) {
                                $query['sort'] = $sort['key'];
                                $query['dir'] = $sort['dir'];
                            }
                            ?>
                            <?php if ($p === $page): ?>
                                <strong class="btn btn-secondary" style="cursor:default;"><?= $p ?></strong>
                            <?php else: ?>
                                <a href="index.php?<?= esc(http_build_query($query)) ?>" class="btn btn-secondary"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
