<?php
/**
 * =====================================================================
 * ANNOUNCEMENTS — LIST — modules/admin/announcements/index.php
 * =====================================================================
 * MODULE_SPEC.md 1.3, staff side. Same list/CRUD shape as Blotters etc.
 * Role: System Administrator, Barangay Chairman, Barangay Secretary.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('announcements.view');

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;

$total = (int) $pdo->query('SELECT COUNT(*) FROM announcements WHERE archive IS NULL')->fetchColumn();
$total_pages = max(1, (int) ceil($total / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

// Column sort. Expressions qualified (this query LEFT JOINs users, which
// also has an `id`). See resolve_sort() / sort_th().
$sort = resolve_sort([
    'title'     => 'a.announcement_title',
    'image'     => 'a.file_name',
    'posted_by' => ['u.lname', 'u.fname'],
    'posted'    => 'a.date_added',
    'edited'    => 'a.date_modified',
], 'posted', 'desc', 'a.id');

$stmt = $pdo->prepare(
    "SELECT a.id, a.announcement_title, a.file_name, a.date_added, a.date_modified,
            u.fname, u.lname
     FROM announcements a
     LEFT JOIN users u ON a.posted_by = u.id
     WHERE a.archive IS NULL
     {$sort['sql']}
     LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$announcements = $stmt->fetchAll();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcements — Barangay Balibago RMS</title>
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
            <?php render_admin_sidebar('announcements'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Announcements</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ New Announcement', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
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
                                <?= sort_th('title', 'Title', $sort) ?>
                                <?= sort_th('image', 'Image', $sort) ?>
                                <?= sort_th('posted_by', 'Posted by', $sort) ?>
                                <?= sort_th('posted', 'Posted', $sort, 'desc') ?>
                                <?= sort_th('edited', 'Last edited', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($announcements)): ?>
                                <tr><td colspan="6" class="text-center">No announcements yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($announcements as $a): ?>
                                <tr>
                                    <?= render_select_td((int)$a['id']) ?>
                                    <td><?= esc($a['announcement_title']) ?></td>
                                    <td><?= !empty($a['file_name']) ? 'Yes' : '&mdash;' ?></td>
                                    <td><?= esc(trim(($a['fname'] ?? '') . ' ' . ($a['lname'] ?? '')) ?: 'Unknown') ?></td>
                                    <td><?= esc(format_date($a['date_added'], 'M d, Y')) ?></td>
                                    <td><?= $a['date_modified'] ? esc(format_date($a['date_modified'], 'M d, Y')) : '&mdash;' ?></td>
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
