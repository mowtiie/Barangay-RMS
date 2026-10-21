<?php

require_once __DIR__ . '/../../../includes/init.php';

require_permission('dispute_settlements.view');

$search = trim($_GET['q'] ?? '');

// Status filter. Defaults to "Open" (Scheduled + Active) so the list is
// the cases still needing attention, settled cases are history, reached
// on purpose via the dropdown. Same defaulting shape as Resident Records.
$status_options = ['Open', 'Scheduled', 'Active', 'Settled', 'All'];
$status_filter = $_GET['status'] ?? 'Open';
if (!in_array($status_filter, $status_options, true)) {
    $status_filter = 'Open';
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
        CONCAT_WS(\' \', complainant_firstname, complainant_midname, complainant_lastname) LIKE ?
        OR CONCAT_WS(\' \', complainant_firstname, complainant_lastname) LIKE ?
        OR CONCAT_WS(\' \', complainee_firstname, complainee_midname, complainee_lastname) LIKE ?
        OR CONCAT_WS(\' \', complainee_firstname, complainee_lastname) LIKE ?
        OR dispute_title LIKE ?
    )';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($status_filter === 'Open') {
    $where .= " AND status IN ('Scheduled', 'Active')";
} elseif ($status_filter !== 'All') {
    $where .= ' AND status = ?';
    $params[] = $status_filter;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM dispute_settlements WHERE $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

// Column sort (see resolve_sort() / sort_th() in includes/list-controls.php).
$sort = resolve_sort([
    'id'               => 'id',
    'owner_first'      => 'complainant_firstname',
    'owner_middle'     => 'complainant_midname',
    'owner_last'       => 'complainant_lastname',
    'to_first'         => 'complainee_firstname',
    'to_middle'        => 'complainee_midname',
    'to_last'          => 'complainee_lastname',
    'title'            => 'dispute_title',
    'status'           => 'status',
    'filed'            => 'date_filed',
], 'filed', 'desc');

$stmt = $pdo->prepare(
    "SELECT id,
            complainant_firstname, complainant_midname, complainant_lastname,
            complainee_firstname, complainee_midname, complainee_lastname,
            dispute_title, status, date_filed
     FROM dispute_settlements WHERE $where {$sort['sql']} LIMIT ? OFFSET ?"
);
$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($param_index++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$disputes = $stmt->fetchAll();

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
    <title>Dispute Settlement | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('dispute_settlements'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Dispute Settlement</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search by complainant, complainee, or title…',
                        'label'       => 'Search dispute settlements',
                    ],
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Open',
                            'options' => [
                                'Open'      => 'Open (Scheduled + Active)',
                                'Scheduled' => 'Scheduled',
                                'Active'    => 'Active',
                                'Settled'   => 'Settled',
                                'All'       => 'All statuses',
                            ],
                        ],
                    ],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Dispute Settlement', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'View', 'href' => 'view.php?id={id}'],
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'no_confirm'  => true,
                            'noun'        => 'dispute settlement',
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
                                <?= sort_th('filed', 'Date Filed', $sort, 'desc') ?>
                                <?= sort_th('owner_first', 'Complainant First', $sort) ?>
                                <?= sort_th('owner_middle', 'Complainant Middle', $sort) ?>
                                <?= sort_th('owner_last', 'Complainant Last', $sort) ?>
                                <?= sort_th('to_first', 'Complainee First', $sort) ?>
                                <?= sort_th('to_middle', 'Complainee Middle', $sort) ?>
                                <?= sort_th('to_last', 'Complainee Last', $sort) ?>
                                <?= sort_th('title', 'Title', $sort) ?>
                                <?= sort_th('status', 'Status', $sort) ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($disputes)): ?>
                                <tr><td colspan="11" class="text-center">No dispute settlements found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($disputes as $b): ?>
                                <tr>
                                    <?= render_select_td((int)$b['id']) ?>
                                    <td><?= (int)$b['id'] ?></td>
                                    <td><?= esc(format_date($b['date_filed'])) ?></td>
                                    <td><?= esc($b['complainant_firstname']) ?></td>
                                    <td><?= esc($b['complainant_midname'] ?? '') ?></td>
                                    <td><?= esc($b['complainant_lastname'] ?? '') ?></td>
                                    <td><?= esc($b['complainee_firstname']) ?></td>
                                    <td><?= esc($b['complainee_midname'] ?? '') ?></td>
                                    <td><?= esc($b['complainee_lastname'] ?? '') ?></td>
                                    <td><?= esc($b['dispute_title']) ?></td>
                                    <td>
                                        <span class="badge" style="background-color:<?= get_status_badge_color($b['status']) ?>; color:white; padding:4px 8px; border-radius:4px; font-size:12px; font-weight:bold;">
                                            <?= esc($b['status']) ?>
                                        </span>
                                    </td>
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
                            if ($status_filter !== 'Open') {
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
