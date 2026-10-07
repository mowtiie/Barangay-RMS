<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL  ANNOUNCEMENTS RSS FEED  announcements-feed.php
 * =====================================================================
 * RSS 2.0 version of announcements.php (MODULE_SPEC.md 1.3), same query
 * and archive/visibility rules, just XML instead of the HTML grid. No
 * login required  RSS readers can't carry a session, and this exposes
 * nothing the public announcements page doesn't already show.
 *
 * Not paginated  a feed reader wants "what's new," not a page browser,
 * so this just returns the most recent ANNOUNCEMENTS_FEED_LIMIT items.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/html-sanitizer.php'; // render_announcement_body()
require_once __DIR__ . '/../../includes/announcement-images.php'; // announcement_image_paths()

const ANNOUNCEMENTS_FEED_LIMIT = 20;

$stmt = $pdo->prepare(
    "SELECT id, announcement_title, announcement_desc, file_name, date_added
     FROM announcements
     WHERE archive IS NULL
     ORDER BY date_added DESC
     LIMIT :limit"
);
$stmt->bindValue(':limit', ANNOUNCEMENTS_FEED_LIMIT, PDO::PARAM_INT);
$stmt->execute();
$announcements = $stmt->fetchAll();

$channel_link = APP_BASE_URL . '/modules/resident/announcements.php';
$feed_link = APP_BASE_URL . '/modules/resident/announcements-feed.php';

// RFC 822, the date format RSS <pubDate>/<lastBuildDate> requires.
$last_build = !empty($announcements) ? $announcements[0]['date_added'] : 'now';

header('Content-Type: application/rss+xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title><?= esc(BARANGAY_NAME) ?> Announcements</title>
    <link><?= esc($channel_link) ?></link>
    <atom:link href="<?= esc($feed_link) ?>" rel="self" type="application/rss+xml" />
    <description>News and updates from Barangay Balibago, Lian, Batangas.</description>
    <language>en-PH</language>
    <lastBuildDate><?= esc(date('r', strtotime($last_build))) ?></lastBuildDate>
    <ttl>60</ttl>

    <?php foreach ($announcements as $ann): ?>
    <item>
        <title><?= esc($ann['announcement_title']) ?></title>
        <link><?= esc(APP_BASE_URL . '/modules/resident/announcements-view.php?id=' . (int) $ann['id']) ?></link>
        <guid isPermaLink="true"><?= esc(APP_BASE_URL . '/modules/resident/announcements-view.php?id=' . (int) $ann['id']) ?></guid>
        <pubDate><?= esc(date('r', strtotime($ann['date_added']))) ?></pubDate>
        <description><![CDATA[<?= render_announcement_body($ann['announcement_desc'] ?? '') ?>]]></description>
        <?php // RSS 2.0 allows one <enclosure> per item: the cover image. ?>
        <?php $cover = announcement_image_paths($ann['file_name'] ?? null)[0] ?? null; ?>
        <?php if ($cover):
            $image_path = __DIR__ . '/../../uploads/' . $cover;
            $mime = @getimagesize($image_path)['mime'] ?? 'image/jpeg';
            $size = @filesize($image_path) ?: 0;
        ?>
        <enclosure url="<?= esc(APP_BASE_URL . '/uploads/' . implode('/', array_map('rawurlencode', explode('/', $cover)))) ?>" length="<?= (int) $size ?>" type="<?= esc($mime) ?>" />
        <?php endif; ?>
    </item>
    <?php endforeach; ?>
</channel>
</rss>
