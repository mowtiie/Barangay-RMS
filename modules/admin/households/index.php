<?php
/**
 * Search matches the household number, the address or a member's full name (so "juan cruz" finds the
 * right household). The member count comes from the main query (LEFT JOIN + GROUP BY), which makes the
 * Members column sortable and the size filter possible via HAVING.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('households.view');

$search = trim($_GET['q'] ?? '');

$status_filter = $_GET['status'] ?? 'Active';
if (!in_array($status_filter, ['Active', 'Archived'], true)) {
    $status_filter = 'Active';
}

$sitio_filter = trim($_GET['sitio'] ?? '');

$size_filter = $_GET['size'] ?? '';
if (!in_array($size_filter, ['small', 'medium', 'large', 'custom'], true)) {
    $size_filter = '';
}
$size_min = ctype_digit((string) ($_GET['size_min'] ?? '')) ? (string) (int) $_GET['size_min'] : '';
$size_max = ctype_digit((string) ($_GET['size_max'] ?? '')) ? (string) (int) $_GET['size_max'] : '';

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

// Sitio options come from what's actually on file (not a fixed list 
// staff can type any sitio name on the household form), built regardless
// of the current Status filter so the dropdown doesn't shift options out
// from under you when you switch Active/Archived/All.
$sitio_options = ['' => 'All sitios'];
foreach ($pdo->query("SELECT DISTINCT sitio FROM households WHERE sitio IS NOT NULL AND sitio <> '' ORDER BY sitio") as $row) {
    $sitio_options[$row['sitio']] = $row['sitio'];
}

$where = '1=1';
$params = [];

if ($status_filter === 'Active') {
    $where .= ' AND h.archive IS NULL';
} elseif ($status_filter === 'Archived') {
    $where .= ' AND h.archive IS NOT NULL';
}

if ($sitio_filter !== '' && isset($sitio_options[$sitio_filter])) {
    $where .= ' AND h.sitio = ?';
    $params[] = $sitio_filter;
}

if ($search !== '') {
    // Two concatenations, not one: "firstname midname lastname" alone
    // would miss a plain "juan dela cruz" search against someone whose
    // middle name sits in between ("Juan Gonzales Dela Cruz"), nobody
    // searches including a middle name they'd have to already know. The
    // first+last (no middle) form catches that common case.
    $where .= ' AND (h.household_number LIKE ? OR h.address LIKE ? OR EXISTS (
        SELECT 1 FROM resident_records rr
        WHERE rr.household_id = h.id
          AND (
              CONCAT_WS(\' \', rr.firstname, rr.midname, rr.lastname) LIKE ?
              OR CONCAT_WS(\' \', rr.firstname, rr.lastname) LIKE ?
          )
    ))';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$having = '';
$having_map = [
    'small'  => 'HAVING COUNT(r.id) BETWEEN 1 AND 3',
    'medium' => 'HAVING COUNT(r.id) BETWEEN 4 AND 6',
    'large'  => 'HAVING COUNT(r.id) >= 7',
];
if ($size_filter === 'custom') {
    $having = 'HAVING COUNT(r.id) BETWEEN ? AND ?';
    $params[] = $size_min !== '' ? (int) $size_min : 0;
    $params[] = $size_max !== '' ? (int) $size_max : 1000000;
} elseif ($size_filter !== '') {
    $having = $having_map[$size_filter];
}

$member_join = 'LEFT JOIN resident_records r ON r.household_id = h.id AND r.archive IS NULL AND r.residency_status = \'Active\'';

$count_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM (
        SELECT h.id FROM households h
        $member_join
        WHERE $where
        GROUP BY h.id
        $having
     ) t"
);
$count_stmt->execute($params);
$total = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total / $per_page));

// Column sort (see resolve_sort() / sort_th() in includes/list-controls.php).
// 'members' sorts by the member_count alias from the SELECT below, GROUP
// BY makes plain "id" ambiguous (both h.id and r.id are in scope), so the
// tiebreak is qualified.
$sort = resolve_sort([
    'id'      => 'h.id',
    'number'  => 'h.household_number',
    'address' => 'h.address',
    'sitio'   => 'h.sitio',
    'members' => 'member_count',
], 'number', 'asc', 'h.id');

$stmt = $pdo->prepare(
    "SELECT h.id, h.household_number, h.address, h.sitio, h.archive, COUNT(r.id) AS member_count
     FROM households h
     $member_join
     WHERE $where
     GROUP BY h.id, h.household_number, h.address, h.sitio, h.archive
     $having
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
$households = $stmt->fetchAll();

// The Status column only matters once the list mixes statuses.
$show_status_col = $status_filter !== 'Active';

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Household Records | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('households'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Household Records</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search by number, address, or member name…',
                        'label'       => 'Search households',
                    ],
                    'filters' => [
                        [
                            'name'    => 'sitio',
                            'chip'    => 'Sitio',
                            'value'   => $sitio_filter,
                            'default' => '',
                            'options' => $sitio_options,
                        ],
                        [
                            'name'    => 'size',
                            'chip'    => 'Household Size',
                            'value'   => $size_filter,
                            'default' => '',
                            'options' => [
                                ''       => 'All sizes',
                                'small'  => 'Small (1–3)',
                                'medium' => 'Medium (4–6)',
                                'large'  => 'Large (7+)',
                                'custom' => 'Custom range',
                            ],
                            'range'   => ['min_name' => 'size_min', 'max_name' => 'size_max', 'min' => $size_min, 'max' => $size_max],
                        ],
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Active',
                            'options' => [
                                'Active'   => 'Active',
                                'Archived' => 'Archived',
                            ],
                        ],
                    ],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Household', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'View', 'href' => 'view.php?id={id}'],
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                        ['label' => 'Members', 'href' => 'view-members.php?id={id}'],
                    ],
                    'bulk'   => has_permission('households.archive') ? [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'no_confirm'  => true,
                            'noun'        => 'household',
                            'verb'        => 'Archive',
                        ],
                    ] : [],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('id', 'ID', $sort) ?>
                                <?= sort_th('number', 'Household Number', $sort) ?>
                                <?= sort_th('address', 'Address', $sort) ?>
                                <?= sort_th('sitio', 'Sitio', $sort) ?>
                                <?= sort_th('members', 'Members', $sort, 'desc') ?>
                                <?php if ($show_status_col): ?><th>Status</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($households)): ?>
                                <tr><td colspan="<?= $show_status_col ? 7 : 6 ?>" class="text-center">No households found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($households as $h): ?>
                                <tr>
                                    <?= render_select_td((int)$h['id']) ?>
                                    <td><?= (int)$h['id'] ?></td>
                                    <td><?= esc($h['household_number']) ?></td>
                                    <td><?= esc($h['address'] ?? '') ?></td>
                                    <td><?= esc($h['sitio'] ?? '') ?></td>
                                    <td><?= (int)$h['member_count'] ?></td>
                                    <?php if ($show_status_col): ?>
                                        <td><span class="badge" style="background-color:<?= $h['archive'] ? 'var(--color-text-light)' : 'var(--color-success)' ?>;"><?= $h['archive'] ? 'Archived' : 'Active' ?></span></td>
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
                            if ($sitio_filter !== '') {
                                $query['sitio'] = $sitio_filter;
                            }
                            if ($size_filter !== '') {
                                $query['size'] = $size_filter;
                            }
                            if ($size_filter === 'custom') {
                                $query['size_min'] = $size_min;
                                $query['size_max'] = $size_max;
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
