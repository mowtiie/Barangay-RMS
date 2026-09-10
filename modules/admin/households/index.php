<?php
/**
 * =====================================================================
 * HOUSEHOLD RECORDS — modules/admin/households/index.php
 * =====================================================================
 * Lists households with member count. Includes "View Members" action.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('households.view');

$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = 'archive IS NULL';
$params = [];
if ($search !== '') {
    $where .= ' AND (household_number LIKE ? OR address LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM households WHERE $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

// Column sort (see resolve_sort() / sort_th() in includes/list-controls.php).
// "Members" is a per-row COUNT subquery, not a column here — not sortable.
$sort = resolve_sort([
    'id'      => 'id',
    'number'  => 'household_number',
    'address' => 'address',
    'sitio'   => 'sitio',
], 'number');

$stmt = $pdo->prepare(
    "SELECT id, household_number, address, sitio FROM households WHERE $where {$sort['sql']} LIMIT ? OFFSET ?"
);
$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($param_index++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$households = $stmt->fetchAll();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Household Records — Barangay Balibago RMS</title>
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
                <span><?= esc($_SESSION['username']) ?></span>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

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

                <div class="toolbar">
                    <form method="get" action="index.php" class="toolbar-search">
                        <input type="text" name="q" placeholder="Search by number or address..." value="<?= esc($search) ?>">
                        <button type="submit" class="btn btn-secondary">Search</button>
                        <?php if ($search !== ''): ?>
                            <a href="index.php" class="btn btn-secondary">Clear</a>
                        <?php endif; ?>
                    </form>
                </div>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Household', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                        ['label' => 'Members', 'href' => 'view-members.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'noun'        => 'household',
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
                                <?= sort_th('number', 'Household Number', $sort) ?>
                                <?= sort_th('address', 'Address', $sort) ?>
                                <?= sort_th('sitio', 'Sitio', $sort) ?>
                                <th>Members</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($households)): ?>
                                <tr><td colspan="6" class="text-center">No households found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($households as $h): ?>
                                <?php
                                $member_count_stmt = $pdo->prepare(
                                    "SELECT COUNT(*) as count FROM resident_records
                                     WHERE household_id = ? AND archive IS NULL AND residency_status = 'Active'"
                                );
                                $member_count_stmt->execute([(int)$h['id']]);
                                $member_count = (int)$member_count_stmt->fetch()['count'];
                                ?>
                                <tr>
                                    <?= render_select_td((int)$h['id']) ?>
                                    <td><?= (int)$h['id'] ?></td>
                                    <td><?= esc($h['household_number']) ?></td>
                                    <td><?= esc($h['address'] ?? '') ?></td>
                                    <td><?= esc($h['sitio'] ?? '') ?></td>
                                    <td><?= $member_count ?></td>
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
