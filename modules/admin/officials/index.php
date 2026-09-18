<?php
/**
 * =====================================================================
 * OFFICIALS & STAFF RECORDS — modules/admin/officials/index.php
 * =====================================================================
 * Lists active officials/staff (archive IS NULL) with search + pagination.
 * Same pattern as Resident Records.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('officials.view');

$search = trim($_GET['q'] ?? '');

// Status filter. Defaults to Active (currently serving) so past-term /
// inactive officials don't clutter the working list — same defaulting
// shape as Resident Records' residency-status filter.
$status_options = ['Active', 'Inactive', 'All'];
$status_filter = $_GET['status'] ?? 'Active';
if (!in_array($status_filter, $status_options, true)) {
    $status_filter = 'Active';
}

// The Status column only earns its place when the list can hold more than
// one status. In the default "Active" view every row would read "Active",
// so drop the column there (the filter chip already says as much).
$show_status_col = $status_filter !== 'Active';

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = 'archive IS NULL';
$params = [];
if ($search !== '') {
    $where .= ' AND (firstname LIKE ? OR lastname LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($status_filter === 'Active') {
    $where .= ' AND status = 1';
} elseif ($status_filter === 'Inactive') {
    $where .= ' AND (status = 0 OR status IS NULL)';
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM officials_staffs WHERE $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

// Column sort (see resolve_sort() / sort_th() in includes/list-controls.php).
$sort = resolve_sort([
    'id'       => 'id',
    'first'    => 'firstname',
    'middle'   => 'midname',
    'last'     => 'lastname',
    'position' => 'position',
    'status'   => 'status',
    'start'    => 'start_term',
    'end'      => 'end_term',
], 'last');

$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, position, status, start_term, end_term
     FROM officials_staffs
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
$officials = $stmt->fetchAll();

/**
 * Same badge-color pattern as get_role_badge_color() in users/index.php
 * and get_status_badge_color() in blotters/index.php — each page owns
 * its own color mapping for the statuses it displays.
 */
function get_official_status_badge_color(int $status): string {
    return $status === 1 ? 'var(--color-success)' : 'var(--color-text-light)';
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Officials & Staff Records — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('officials'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Officials & Staff Records</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search by name…',
                        'label'       => 'Search officials and staff',
                    ],
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Active',
                            'options' => [
                                'Active'   => 'Active',
                                'Inactive' => 'Inactive',
                                'All'      => 'All statuses',
                            ],
                        ],
                    ],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Official/Staff', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'noun'        => 'official',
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
                                <?= sort_th('position', 'Position', $sort) ?>
                                <?php if ($show_status_col): ?><?= sort_th('status', 'Status', $sort) ?><?php endif; ?>
                                <?= sort_th('start', 'Start Term', $sort, 'desc') ?>
                                <?= sort_th('end', 'End Term', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($officials)): ?>
                                <tr><td colspan="<?= $show_status_col ? 9 : 8 ?>" class="text-center">No officials found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($officials as $o): ?>
                                <tr>
                                    <?= render_select_td((int)$o['id']) ?>
                                    <td><?= (int)$o['id'] ?></td>
                                    <td><?= esc($o['firstname']) ?></td>
                                    <td><?= esc($o['midname'] ?? '') ?></td>
                                    <td><?= esc($o['lastname']) ?></td>
                                    <td><?= esc($o['position'] ?? '') ?></td>
                                    <?php if ($show_status_col): ?>
                                        <td>
                                            <?php $is_active = ($o['status'] === 1 || $o['status'] === '1'); ?>
                                            <span class="badge" style="background-color:<?= get_official_status_badge_color($is_active ? 1 : 0) ?>;"><?= $is_active ? 'Active' : 'Inactive' ?></span>
                                        </td>
                                    <?php endif; ?>
                                    <td><?= (int)$o['start_term'] ?? '' ?></td>
                                    <td><?= (int)$o['end_term'] ?? '' ?></td>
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
