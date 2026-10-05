<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL  ANNOUNCEMENT DETAIL  announcements-view.php
 * =====================================================================
 * Full view of a single announcement, reached from the grid on
 * announcements.php (MODULE_SPEC.md 1.3). No login required to view.
 *
 * Infographic note: announcements increasingly carry a full infographic
 * image. The grid card crops it to a 16:9 thumbnail; this page shows it
 * at its real aspect ratio (never cropped) and lets the reader click it
 * to zoom (assets/js/ui.js initLightbox()). Image path convention is the
 * same as announcements.php  file_name is relative to /uploads/.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/html-sanitizer.php'; // render_announcement_body()
require_once __DIR__ . '/../../includes/seo.php'; // seo_summary()

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect(BASE_URL . '/modules/resident/announcements.php', 'That announcement could not be found.', 'error');
}

$stmt = $pdo->prepare(
    "SELECT id, announcement_title, announcement_desc, file_name, date_added, date_modified
     FROM announcements
     WHERE id = ? AND archive IS NULL"
);
$stmt->execute([$id]);
$ann = $stmt->fetch();

if (!$ann) {
    redirect(BASE_URL . '/modules/resident/announcements.php', 'That announcement could not be found.', 'error');
}

// Opening an announcement counts as seeing it  same "seen" bump the
// list page and the notification bell make (partials/header.php).
if (IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT)) {
    $seen = $pdo->prepare('UPDATE resident_records SET last_seen_announcements = NOW() WHERE id = ?');
    $seen->execute([(int) $_SESSION['user_id']]);
}

$page_title = $ann['announcement_title'] . ' | Barangay Balibago, Lian, Batangas';
$meta_description = seo_summary((string) ($ann['announcement_desc'] ?? '')) ?: 'An announcement from Barangay Balibago, Lian, Batangas.';
$meta_type = 'article';
$canonical = APP_BASE_URL . '/modules/resident/announcements-view.php?id=' . (int) $ann['id'];
$meta_image = !empty($ann['file_name']) && is_file(__DIR__ . '/../../uploads/' . $ann['file_name'])
    ? APP_BASE_URL . '/uploads/' . implode('/', array_map('rawurlencode', explode('/', $ann['file_name'])))
    : null;
$json_ld = seo_article_json_ld(
    (string) $ann['announcement_title'], $meta_description, $canonical, $meta_image,
    $ann['date_added'] ?? null, $ann['date_modified'] ?? null
);
require __DIR__ . '/partials/header.php';
?>

<p><a href="<?= esc($portal) ?>/announcements.php" class="back-link">&larr; Back to announcements</a></p>

<article class="announcement-detail">
    <?php if (!empty($ann['file_name'])): ?>
        <img
            src="<?= esc(BASE_URL . '/uploads/' . $ann['file_name']) ?>"
            alt="<?= esc($ann['announcement_title']) ?>"
            class="announcement-detail-image"
            data-lightbox
        >
    <?php endif; ?>
    <div class="announcement-detail-body">
        <h1><?= esc($ann['announcement_title']) ?></h1>
        <p class="announcement-meta">
            Posted on <?= esc(format_date($ann['date_added'], 'F d, Y')) ?>
            <?php if (!empty($ann['date_modified'])): ?>
                &middot; Updated <?= esc(format_date($ann['date_modified'], 'F d, Y')) ?>
            <?php endif; ?>
        </p>
        <?php
        // render_announcement_body() is the ONE place a DB column is
        // deliberately printed without esc()  it already guarantees a
        // safe result (sanitizer-produced HTML, or freshly-escaped plain
        // text for a legacy row). See its doc comment in
        // includes/html-sanitizer.php before "fixing" this by adding
        // esc() back  that would print literal <strong> tags to
        // residents instead of bold text.
        ?>
        <div class="announcement-text"><?= render_announcement_body($ann['announcement_desc'] ?? '') ?></div>
    </div>
</article>

<?php require __DIR__ . '/partials/footer.php'; ?>
