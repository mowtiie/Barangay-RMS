<?php
/**
 * Public grid of posted announcements (MODULE_SPEC 1.3), read-only; each card links to
 * announcements-view.php. file_name is one path under /uploads/ or a JSON array of them
 * (includes/announcement-images.php): the card shows the first (the cover) cropped to 16:9, with an "N
 * photos" badge when there are more.
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/announcement-images.php'; // announcement_image_paths()
require_once __DIR__ . '/../../includes/announcement-display.php'; // announcement_date_badge()

// ---------------------------------------------------------------------
// Pagination
// ---------------------------------------------------------------------
$per_page = ITEMS_PER_PAGE;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $per_page;

$total = (int)$pdo->query(
    'SELECT COUNT(*) FROM announcements WHERE archive IS NULL'
)->fetchColumn();
$total_pages = max(1, (int)ceil($total / $per_page));
$page = min($page, $total_pages); // clamp so a stale/typed ?page= doesn't run off the end
$offset = ($page - 1) * $per_page;

$stmt = $pdo->prepare(
    "SELECT id, announcement_title, announcement_desc, file_name, date_added
     FROM announcements
     WHERE archive IS NULL
     ORDER BY date_added DESC
     LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$announcements = $stmt->fetchAll();

// Viewing the full list marks everything posted so far as "seen": it clears the unread count on the sidebar item and
// the bell (portal/partials/header.php runs the unread-count query on resident_records.last_seen_announcements).
if (IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT)) {
    $seen = $pdo->prepare('UPDATE resident_records SET last_seen_announcements = NOW() WHERE id = ?');
    $seen->execute([(int) $_SESSION['user_id']]);
}

$page_title = 'Announcements | Barangay Balibago, Lian, Batangas';
$meta_description = 'The latest news, notices and updates from Barangay Balibago, Lian, Batangas.';
$canonical = APP_BASE_URL . '/modules/resident/announcements.php' . ($page > 1 ? '?page=' . $page : '');
// A signed-in resident reads this inside the portal (sidebar and bell stay); visitors get the public shell.
$in_portal = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);
if ($in_portal) {
    $active = 'announcements';
}
require __DIR__ . ($in_portal ? '/portal/partials/header.php' : '/partials/header.php');
?>

<div class="page-header page-header--with-action">
    <div>
        <h1>Announcements</h1>
        <p class="text-muted">News and updates from <?= esc(BARANGAY_NAME) ?>.</p>
    </div>
    <a
        href="<?= esc(BASE_URL) ?>/modules/resident/announcements-feed.php"
        class="btn btn-secondary btn-icon btn-sm"
        aria-label="RSS feed"
        title="RSS feed"
    >
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="5" cy="19" r="1.5" fill="currentColor" stroke="none"/>
            <path d="M4 11a9 9 0 0 1 9 9"/>
            <path d="M4 4a16 16 0 0 1 16 16"/>
        </svg>
    </a>
</div>

<?php if (empty($announcements)): ?>
    <div class="alert alert-info">No announcements have been posted yet. Check back soon.</div>
<?php else: ?>
    <div class="announcement-grid">
        <?php foreach ($announcements as $ann): ?>
            <?php
            $view_url = $portal . '/announcements-view.php?id=' . (int) $ann['id'];
            // strip_tags() first: announcement_desc is now rich-text HTML
            // (includes/html-sanitizer.php) for any post made after this
            // feature shipped, without this, a <strong>/<li> etc. would
            // show up as literal tag text in the card excerpt. A no-op
            // for a legacy plain-text row (there's nothing to strip).
            $plain = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($ann['announcement_desc'] ?? ''))));
            $excerpt = mb_strlen($plain) > 160 ? mb_substr($plain, 0, 160) . '…' : $plain;
            $images = announcement_image_paths($ann['file_name'] ?? null);
            ?>
            <a href="<?= esc($view_url) ?>" class="announcement-card">
                <?php if ($images): ?>
                    <div class="announcement-card-mediawrap">
                        <img
                            src="<?= esc(announcement_image_url($images[0])) ?>"
                            alt="<?= esc($ann['announcement_title']) ?>"
                            class="announcement-card-media"
                            loading="lazy"
                        >
                        <?= announcement_date_badge($ann['date_added']) ?>
                        <?php if (count($images) > 1): ?>
                            <span class="announcement-card-count"><?= count($images) ?> photos</span>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="announcement-card-strip">
                        <?= announcement_date_badge($ann['date_added']) ?>
                        <svg class="announcement-card-strip__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/></svg>
                    </div>
                <?php endif; ?>
                <div class="announcement-card-body">
                    <h2><?= esc($ann['announcement_title']) ?></h2>
                    <?php if ($excerpt !== ''): ?>
                        <p class="announcement-card-excerpt"><?= esc($excerpt) ?></p>
                    <?php endif; ?>
                    <span class="announcement-card-more" aria-hidden="true">Read more &rarr;</span>
                </div>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($total_pages > 1): ?>
        <nav class="pagination" aria-label="Announcements pages">
            <?php if ($page > 1): ?>
                <a href="?page=<?= $page - 1 ?>">&laquo; Prev</a>
            <?php endif; ?>

            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <?php if ($p === $page): ?>
                    <span class="pagination-current"><?= $p ?></span>
                <?php else: ?>
                    <a href="?page=<?= $p ?>"><?= $p ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $total_pages): ?>
                <a href="?page=<?= $page + 1 ?>">Next &raquo;</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . ($in_portal ? '/portal/partials/footer.php' : '/partials/footer.php'); ?>
