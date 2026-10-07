<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL  ANNOUNCEMENT DETAIL  announcements-view.php
 * =====================================================================
 * Full view of a single announcement, reached from the grid on
 * announcements.php (MODULE_SPEC.md 1.3). No login required to view.
 *
 * Infographic note: announcements increasingly carry full infographic
 * images (several, since 2026-10). The grid card crops the cover to a 16:9
 * thumbnail; this page shows each image at its real aspect ratio (never
 * cropped), with Previous / Next and a thumbnail strip when there is more
 * than one, and lets the reader click it to zoom (assets/js/ui.js
 * initLightbox()). Path convention: includes/announcement-images.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/html-sanitizer.php'; // render_announcement_body()
require_once __DIR__ . '/../../includes/seo.php'; // seo_summary()
require_once __DIR__ . '/../../includes/announcement-images.php'; // announcement_image_paths()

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
$images = announcement_image_paths($ann['file_name'] ?? null);
$meta_image = $images && is_file(__DIR__ . '/../../uploads/' . $images[0])
    ? APP_BASE_URL . '/uploads/' . implode('/', array_map('rawurlencode', explode('/', $images[0])))
    : null;
$json_ld = seo_article_json_ld(
    (string) $ann['announcement_title'], $meta_description, $canonical, $meta_image,
    $ann['date_added'] ?? null, $ann['date_modified'] ?? null
);
require __DIR__ . '/partials/header.php';
?>

<p><a href="<?= esc($portal) ?>/announcements.php" class="back-link">&larr; Back to announcements</a></p>

<article class="announcement-detail">
    <?php if ($images): ?>
        <div class="announcement-gallery" id="announcement-gallery">
            <div class="announcement-gallery-stage">
                <img
                    src="<?= esc(announcement_image_url($images[0])) ?>"
                    alt="<?= esc($ann['announcement_title']) ?>"
                    class="announcement-detail-image"
                    id="gallery-main"
                    data-lightbox
                >
                <?php if (count($images) > 1): ?>
                    <button type="button" class="gallery-nav gallery-nav--prev" aria-label="Previous image" data-gallery-step="-1">&lsaquo;</button>
                    <button type="button" class="gallery-nav gallery-nav--next" aria-label="Next image" data-gallery-step="1">&rsaquo;</button>
                    <span class="gallery-count" id="gallery-count" aria-live="polite">1 / <?= count($images) ?></span>
                <?php endif; ?>
            </div>
            <?php if (count($images) > 1): ?>
                <div class="gallery-thumbs">
                    <?php foreach ($images as $i => $img): ?>
                        <button type="button" class="gallery-thumb<?= $i === 0 ? ' is-active' : '' ?>" data-src="<?= esc(announcement_image_url($img)) ?>" aria-label="Show image <?= (int) ($i + 1) ?> of <?= count($images) ?>">
                            <img src="<?= esc(announcement_image_url($img)) ?>" alt="" loading="lazy">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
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

<?php if (count($images) > 1): ?>
<script>
    (function () {
        var main = document.getElementById('gallery-main');
        var count = document.getElementById('gallery-count');
        var thumbs = Array.prototype.slice.call(document.querySelectorAll('.gallery-thumb'));
        var current = 0;

        function show(i) {
            current = (i + thumbs.length) % thumbs.length;
            main.src = thumbs[current].dataset.src;
            count.textContent = (current + 1) + ' / ' + thumbs.length;
            thumbs.forEach(function (t, j) { t.classList.toggle('is-active', j === current); });
        }

        thumbs.forEach(function (t, j) { t.addEventListener('click', function () { show(j); }); });
        document.querySelectorAll('[data-gallery-step]').forEach(function (b) {
            b.addEventListener('click', function () { show(current + parseInt(b.dataset.galleryStep, 10)); });
        });
    })();
</script>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
