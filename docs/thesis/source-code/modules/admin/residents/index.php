<?php
require_once __DIR__ . '/../../../includes/init.php';

require_permission('residents.view');

$search = trim($_GET['q'] ?? '');

$status_options = ['Active', 'Deceased', 'Moved Out', 'All'];
$status_filter = $_GET['status'] ?? 'Active';
if (!in_array($status_filter, $status_options, true)) {
    $status_filter = 'Active';
}

$show_status_col = $status_filter !== 'Active';

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

function residency_status_badge_color(string $status): string {
    return match ($status) {
        'Deceased'  => 'var(--color-text-light)',
        'Moved Out' => 'var(--color-warning)',
        default     => 'var(--color-success)',
    };
}

$where = 'archive IS NULL';
$params = [];
if ($search !== '') {
    $where .= ' AND (firstname LIKE ? OR lastname LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($status_filter !== 'All') {
    $where .= ' AND residency_status = ?';
    $params[] = $status_filter;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM resident_records WHERE $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

$sort = resolve_sort([
    'id'       => 'id',
    'first'    => 'firstname',
    'middle'   => 'midname',
    'last'     => 'lastname',
    'dob'      => 'dob',
    'gender'   => 'gender',
    'contact'  => 'contact_no',
    'status'   => 'residency_status',
], 'last');

$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, dob, gender, contact_no, residency_status
     FROM resident_records
     WHERE $where
     {$sort['sql']}
     LIMIT ? OFFSET ?"
);
$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($param_index++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$residents = $stmt->fetchAll();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resident Records | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">

        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('residents'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Resident Records</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search residents by name…',
                        'label'       => 'Search residents by name',
                    ],
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Active',
                            'options' => [
                                'Active'    => 'Active',
                                'Deceased'  => 'Deceased',
                                'Moved Out' => 'Moved Out',
                                'All'       => 'All statuses',
                            ],
                        ],
                    ],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Resident', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                        ['label' => 'Weed / change status', 'href' => 'status.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'noun'        => 'resident',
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
                                <?= sort_th('first', 'First Name', $sort) ?>
                                <?= sort_th('middle', 'Middle Name', $sort) ?>
                                <?= sort_th('last', 'Last Name', $sort) ?>
                                <?= sort_th('dob', 'DOB', $sort, 'desc') ?>
                                <?= sort_th('gender', 'Gender', $sort) ?>
                                <?= sort_th('contact', 'Contact', $sort) ?>
                                <?php if ($show_status_col): ?><?= sort_th('status', 'Status', $sort) ?><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($residents)): ?>
                                <tr><td colspan="<?= $show_status_col ? 9 : 8 ?>" class="text-center">No residents found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($residents as $r): ?>
                                <?php $rstatus = $r['residency_status'] ?: 'Active'; ?>
                                <tr>
                                    <?= render_select_td((int)$r['id']) ?>
                                    <td><?= (int)$r['id'] ?></td>
                                    <td><?= esc($r['firstname']) ?></td>
                                    <td><?= esc($r['midname'] ?? '') ?></td>
                                    <td><?= esc($r['lastname']) ?></td>
                                    <td><?= esc(format_date($r['dob'])) ?></td>
                                    <td><?= esc($r['gender'] ?? '') ?></td>
                                    <td><?= esc($r['contact_no'] ?? '') ?></td>
                                    <?php if ($show_status_col): ?>
                                        <td>
                                            <span class="badge" style="background-color:<?= residency_status_badge_color($rstatus) ?>;">
                                                <?= esc($rstatus) ?>
                                            </span>
                                        </td>
                                    <?php endif; ?>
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
                            if ($status_filter !== 'Active') {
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
