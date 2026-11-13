<?php
/**
 * One announcement (public, no login). Each image is shown at its real aspect ratio, never cropped,
 * with Previous / Next and a thumbnail strip when there are several, and click-to-zoom (initLightbox()
 * in assets/js/ui.js); the grid card, by contrast, crops the cover to 16:9. Path convention:
 * includes/announcement-images.php.
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/html-sanitizer.php'; // render_announcement_body()
require_once __DIR__ . '/../../includes/seo.php'; // seo_summary()
require_once __DIR__ . '/../../includes/announcement-images.php'; // announcement_image_paths()
require_once __DIR__ . '/../../includes/announcement-display.php'; // announcement_date_badge()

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

// Opening an announcement counts as seeing it and everything posted before it, never anything newer.
if (IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT)) {
    $seen = $pdo->prepare(
        "UPDATE resident_records
            SET last_seen_announcements = GREATEST(COALESCE(last_seen_announcements, '1970-01-01 00:00:00'), ?)
          WHERE id = ?"
    );
    $seen->execute([$ann['date_added'], (int) $_SESSION['user_id']]);
}

$page_title = $ann['announcement_title'] . ' | Barangay Balibago, Lian, Batangas';
$meta_description = seo_summary((string) ($ann['announcement_desc'] ?? '')) ?: 'An announcement from Barangay Balibago, Lian, Batangas.';
$meta_type = 'article';
$canonical = APP_BASE_URL . '/modules/resident/announcements-view.php?id=' . (int) $ann['id'];
$images = announcement_image_paths($ann['file_name'] ?? null);
$meta_image_file = $images ? __DIR__ . '/../../uploads/' . $images[0] : null;
$meta_image = $meta_image_file && is_file($meta_image_file)
    ? APP_BASE_URL . '/uploads/' . implode('/', array_map('rawurlencode', explode('/', $images[0])))
    : null;
$meta_image_alt = $ann['announcement_title'];
$json_ld = seo_article_json_ld(
    (string) $ann['announcement_title'], $meta_description, $canonical, $meta_image,
    $ann['date_added'] ?? null, $ann['date_modified'] ?? null
);
$in_portal = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);
if ($in_portal) {
    $active = 'announcements';
}
require __DIR__ . ($in_portal ? '/portal/partials/header.php' : '/partials/header.php');
?>

<div class="announcement-detail-wrap">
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
    <header class="announcement-header<?= $images ? ' announcement-header--plain' : '' ?>">
        <?= announcement_date_badge($ann['date_added']) ?>
        <div class="announcement-header__text">
            <p class="announcement-kicker">Announcement</p>
            <h1><?= esc($ann['announcement_title']) ?></h1>
            <?php if (!empty($ann['date_modified'])): ?>
                <p class="announcement-meta">Updated <?= esc(format_date($ann['date_modified'], 'F d, Y')) ?></p>
            <?php endif; ?>
        </div>
    </header>
    <div class="announcement-detail-body">
        <?php
        // render_announcement_body() is the ONE place a DB column is
        // deliberately printed without esc(), it already guarantees a
        // safe result (sanitizer-produced HTML, or freshly-escaped plain
        // text for a legacy row). See its doc comment in
        // includes/html-sanitizer.php before "fixing" this by adding
        // esc() back, that would print literal <strong> tags to
        // residents instead of bold text.
        ?>
        <div class="announcement-text"><?= render_announcement_body($ann['announcement_desc'] ?? '') ?></div>
    </div>
</article>
</div>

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

<?php require __DIR__ . ($in_portal ? '/portal/partials/footer.php' : '/partials/footer.php'); ?>
