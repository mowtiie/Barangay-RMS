<?php

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/html-sanitizer.php'; // render_announcement_body()
require_once __DIR__ . '/../../../includes/announcement-images.php';
require_once __DIR__ . '/../../../includes/announcement-display.php';

require_permission('announcements.view');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT a.*, u.fname, u.mname, u.lname FROM announcements a LEFT JOIN users u ON a.posted_by = u.id
      WHERE a.id = ? AND a.archive IS NULL'
);
$stmt->execute([$id]);
$a = $stmt->fetch();
if ($id <= 0 || !$a) {
    http_response_code(404);
    die('Announcement not found or already archived.');
}

$images = announcement_image_paths($a['file_name']);
$by = trim(implode(' ', array_filter([$a['fname'] ?? '', $a['mname'] ?? '', $a['lname'] ?? ''])));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcement | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
                <p><a href="index.php" class="back-link">&larr; Back to announcements</a></p>

                <div class="page-header page-header--with-action">
                    <div>
                        <h1>Announcement</h1>
                        <p class="text-muted">Read-only. This is how residents see it.</p>
                    </div>
                    <?php if (has_permission('announcements.edit')): ?>
                        <a href="form.php?id=<?= (int) $id ?>" class="btn btn-primary">Edit</a>
                    <?php endif; ?>
                </div>

                <div class="ann-view-layout">
                    <article class="announcement-detail">
                        <header class="announcement-header">
                            <?= announcement_date_badge($a['date_added']) ?>
                            <div class="announcement-header__text">
                                <p class="announcement-kicker">Announcement</p>
                                <h2 class="announcement-view-title"><?= esc($a['announcement_title']) ?></h2>
                            </div>
                        </header>
                        <div class="announcement-detail-body">
                            <div class="announcement-text"><?= render_announcement_body($a['announcement_desc'] ?? '') ?></div>
                        </div>
                        <?php if ($images): ?>
                            <div class="ann-view-images">
                                <?php foreach ($images as $i => $path): ?>
                                    <a href="<?= esc(announcement_image_url($path)) ?>" target="_blank" rel="noopener">
                                        <img src="<?= esc(announcement_image_url($path)) ?>" alt="Photo <?= (int) ($i + 1) ?> of <?= count($images) ?>" loading="lazy">
                                        <?php if ($i === 0): ?><span class="ann-cover-badge">Cover</span><?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>

                    <aside class="ann-view-info" aria-label="Posting details">
                        <h2>Posting</h2>
                        <dl>
                            <dt>Posted by</dt>
                            <dd><?= $by !== '' ? esc($by) : 'Unknown' ?></dd>
                            <dt>Posted</dt>
                            <dd><?= esc(format_date($a['date_added'], 'F j, Y g:i A')) ?></dd>
                            <dt>Last edited</dt>
                            <dd><?= $a['date_modified'] ? esc(format_date($a['date_modified'], 'F j, Y g:i A')) : 'Not edited' ?></dd>
                            <dt>Photos</dt>
                            <dd><?= count($images) ?></dd>
                        </dl>
                    </aside>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
