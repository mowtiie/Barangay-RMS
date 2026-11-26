<?php

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/announcement-images.php';

require_permission('announcements.view');

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;

$search = trim((string) ($_GET['q'] ?? ''));
$period_options = ['' => 'All time', '7' => 'Last 7 days', '30' => 'Last 30 days', 'year' => 'This year'];
$period = array_key_exists((string) ($_GET['period'] ?? ''), $period_options) ? (string) $_GET['period'] : '';

$where = 'a.archive IS NULL';
$params = [];
if ($search !== '') {
    $where .= ' AND (a.announcement_title LIKE ? OR a.announcement_desc LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($period === '7' || $period === '30') {
    $where .= ' AND a.date_added >= ?';
    $params[] = date('Y-m-d 00:00:00', strtotime('-' . (int) $period . ' days'));
} elseif ($period === 'year') {
    $where .= ' AND a.date_added >= ?';
    $params[] = date('Y-01-01 00:00:00');
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM announcements a WHERE $where");
$count_stmt->execute($params);
$total = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

// Column sort. Expressions qualified (this query LEFT JOINs users, which
// also has an `id`). See resolve_sort() / sort_th().
$sort = resolve_sort([
    'title'     => 'a.announcement_title',
    'posted_by' => ['u.lname', 'u.fname', 'u.mname'],
    'posted'    => 'a.date_added',
], 'posted', 'desc', 'a.id');

$stmt = $pdo->prepare(
    "SELECT a.id, a.announcement_title, a.announcement_desc, a.file_name, a.date_added, a.date_modified,
            u.fname, u.mname, u.lname
     FROM announcements a
     LEFT JOIN users u ON a.posted_by = u.id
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
$announcements = $stmt->fetchAll();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcements | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('announcements'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Announcements</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search by title or text…',
                        'label'       => 'Search announcements',
                    ],
                    'filters' => [
                        [
                            'name'    => 'period',
                            'chip'    => 'Posted',
                            'value'   => $period,
                            'default' => '',
                            'options' => $period_options,
                        ],
                    ],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ New Announcement', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'View', 'href' => 'view.php?id={id}'],
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'no_confirm'  => true,
                            'noun'        => 'announcement',
                            'verb'        => 'Archive',
                        ],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('title', 'Announcement', $sort) ?>
                                <?= sort_th('posted_by', 'Posted by', $sort) ?>
                                <?= sort_th('posted', 'Posted', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($announcements)): ?>
                                <tr><td colspan="4" class="text-center"><?= $search !== '' || $period !== '' ? 'No announcements match the current filters.' : 'No announcements yet.' ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($announcements as $a): ?>
                                <?php
                                $images = announcement_image_paths($a['file_name'] ?? null);
                                $plain = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($a['announcement_desc'] ?? ''))));
                                $excerpt = mb_strlen($plain) > 90 ? mb_substr($plain, 0, 90) . '…' : $plain;
                                $by = trim(implode(' ', array_filter([$a['fname'] ?? '', $a['mname'] ?? '', $a['lname'] ?? ''])));
                                ?>
                                <tr>
                                    <?= render_select_td((int)$a['id']) ?>
                                    <td class="ann-list-cell">
                                        <div class="ann-list-title">
                                            <?php if ($images): ?>
                                                <img class="ann-list-thumb" src="<?= esc(announcement_image_url($images[0])) ?>" alt="" loading="lazy">
                                            <?php else: ?>
                                                <span class="ann-list-thumb ann-list-thumb--empty" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <div>
                                                <strong><?= esc($a['announcement_title']) ?></strong>
                                                <?php if (count($images) > 0): ?><span class="ann-list-photos"><?= count($images) ?> photo<?= count($images) === 1 ? '' : 's' ?></span><?php endif; ?>
                                                <?php if ($excerpt !== ''): ?><small class="ann-list-excerpt"><?= esc($excerpt) ?></small><?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?= $by !== '' ? esc($by) : 'Unknown' ?></td>
                                    <td>
                                        <?= esc(format_date($a['date_added'], 'M d, Y')) ?>
                                        <?php if ($a['date_modified']): ?><small class="ann-list-edited">Edited <?= esc(format_date($a['date_modified'], 'M d, Y')) ?></small><?php endif; ?>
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
                            if ($period !== '') {
                                $query['period'] = $period;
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
