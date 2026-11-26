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

$search = trim((string) ($_GET['q'] ?? ''));
$searching = $search !== '';

// The page shows one month at a time: the one asked for, else the current month, else the newest month with posts.
// A search looks at every month instead.
$months = $pdo->query(
    "SELECT DISTINCT DATE_FORMAT(date_added, '%Y-%m') AS ym FROM announcements WHERE archive IS NULL ORDER BY ym DESC"
)->fetchAll(PDO::FETCH_COLUMN);
$requested = (string) ($_GET['month'] ?? '');
$month = in_array($requested, $months, true) ? $requested
    : (in_array(date('Y-m'), $months, true) ? date('Y-m') : ($months[0] ?? ''));
$month_at = array_search($month, $months, true);
$older_month = $month_at !== false ? ($months[$month_at + 1] ?? null) : null;
$newer_month = ($month_at !== false && $month_at > 0) ? $months[$month_at - 1] : null;
$month_label = static fn (string $ym): string => date('F Y', strtotime($ym . '-01'));

$where = 'archive IS NULL';
$params = [];
if ($searching) {
    $where .= ' AND (announcement_title LIKE ? OR announcement_desc LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
} elseif ($month !== '') {
    $where .= ' AND date_added >= ? AND date_added < ?';
    $params[] = $month . '-01 00:00:00';
    $params[] = date('Y-m-01 00:00:00', strtotime($month . '-01 +1 month'));
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM announcements WHERE $where");
$count_stmt->execute($params);
$total = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int)ceil($total / $per_page));
$page = min($page, $total_pages); // clamp so a stale/typed ?page= doesn't run off the end
$offset = ($page - 1) * $per_page;

$stmt = $pdo->prepare(
    "SELECT id, announcement_title, announcement_desc, file_name, date_added
     FROM announcements
     WHERE $where
     ORDER BY date_added DESC, id DESC
     LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $value) {
    $stmt->bindValue($i++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($i++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($i++, $offset, PDO::PARAM_INT);
$stmt->execute();
$announcements = $stmt->fetchAll();

// "New" means posted since the resident's last visit to this list; a visitor without an account sees the last 7 days.
$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);
$new_since = date('Y-m-d H:i:s', strtotime('-7 days'));
if ($is_resident) {
    $last = $pdo->prepare('SELECT last_seen_announcements FROM resident_records WHERE id = ?');
    $last->execute([(int) $_SESSION['user_id']]);
    $new_since = $last->fetchColumn() ?: $new_since;
}

// Viewing the full list marks everything posted so far as "seen": it clears the unread count on the sidebar item and
// the bell (portal/partials/header.php runs the unread-count query on resident_records.last_seen_announcements).
if ($is_resident) {
    $seen = $pdo->prepare('UPDATE resident_records SET last_seen_announcements = NOW() WHERE id = ?');
    $seen->execute([(int) $_SESSION['user_id']]);
}

$list_query = $searching ? ['q' => $search] : array_filter(['month' => $month]);

$page_title = 'Announcements | Barangay Balibago, Lian, Batangas';
$meta_description = 'The latest news, notices and updates from Barangay Balibago, Lian, Batangas.';
$canonical = APP_BASE_URL . '/modules/resident/announcements.php' . ($page > 1 && !$searching ? '?page=' . $page : '');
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
        class="btn btn-secondary btn-sm announcement-rss"
        title="Follow announcements with an RSS reader"
    >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="5" cy="19" r="1.5" fill="currentColor" stroke="none"/>
            <path d="M4 11a9 9 0 0 1 9 9"/>
            <path d="M4 4a16 16 0 0 1 16 16"/>
        </svg>
        RSS
    </a>
</div>

<?php if ($months || $searching): ?>
    <form method="get" action="announcements.php" class="announcement-filter" data-autosubmit role="search">
        <label class="announcement-search">
            <span class="sr-only">Search announcements</span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m21 21-4.3-4.3"></path></svg>
            <input type="search" name="q" class="form-input" value="<?= esc($search) ?>" placeholder="Search announcements…" autocomplete="off">
        </label>
        <div class="month-stepper<?= $searching ? ' is-disabled' : '' ?>" role="group" aria-label="Browse by month"<?= $searching ? ' title="Clear the search to browse by month"' : '' ?>>
            <?php if (!$searching && $older_month): ?>
                <a class="month-stepper__btn" href="?month=<?= esc($older_month) ?>" aria-label="Older month: <?= esc($month_label($older_month)) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
                </a>
            <?php else: ?>
                <span class="month-stepper__btn" aria-disabled="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
                </span>
            <?php endif; ?>
            <select name="month" class="form-select" aria-label="Month"<?= $searching ? ' disabled' : '' ?>>
                <?php foreach ($months as $ym): ?>
                    <option value="<?= esc($ym) ?>" <?= $ym === $month ? 'selected' : '' ?>><?= esc($month_label($ym)) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!$searching && $newer_month): ?>
                <a class="month-stepper__btn" href="?month=<?= esc($newer_month) ?>" aria-label="Newer month: <?= esc($month_label($newer_month)) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                </a>
            <?php else: ?>
                <span class="month-stepper__btn" aria-disabled="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                </span>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($searching): ?>
        <p class="announcement-filter__note text-muted">Searching every month. <a href="announcements.php">Clear the search</a> to browse by month.</p>
    <?php endif; ?>
<?php endif; ?>

<?php if (empty($announcements)): ?>
    <div class="alert alert-info"><?= $searching ? 'No announcements match your search. <a href="announcements.php">Clear the search</a>.' : 'No announcements have been posted yet. Check back soon.' ?></div>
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
            $is_new = strtotime((string) $ann['date_added']) > strtotime((string) $new_since);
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
                <?php endif; ?>
                <div class="announcement-card-body">
                    <?php if (!$images || $is_new): ?>
                        <div class="announcement-card-top">
                            <?= $images ? '' : announcement_date_chip($ann['date_added']) ?>
                            <?php if ($is_new): ?><span class="announcement-new">New</span><?php endif; ?>
                        </div>
                    <?php endif; ?>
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
        <nav class="pagination pagination--large" aria-label="Announcements pages">
            <?php if ($page > 1): ?>
                <a href="?<?= esc(http_build_query($list_query + ['page' => $page - 1])) ?>" rel="prev">&laquo; Prev</a>
            <?php endif; ?>

            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <?php if ($p === $page): ?>
                    <span class="pagination-current" aria-current="page"><?= $p ?></span>
                <?php else: ?>
                    <a href="?<?= esc(http_build_query($list_query + ['page' => $p])) ?>"><?= $p ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $total_pages): ?>
                <a href="?<?= esc(http_build_query($list_query + ['page' => $page + 1])) ?>" rel="next">Next &raquo;</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . ($in_portal ? '/portal/partials/footer.php' : '/partials/footer.php'); ?>
