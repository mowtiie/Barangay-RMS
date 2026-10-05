<?php
/**
 * =====================================================================
 * sitemap.xml  sitemap.php  (served as /sitemap.xml by .htaccess)
 * =====================================================================
 * Lists only the public pages a search engine should index: Home,
 * Announcements, every published (not archived) announcement, the
 * Privacy Policy and the Terms. Same visibility rule as the public
 * Announcements page (archive IS NULL), so an archived announcement
 * drops out of the sitemap by itself. Absolute URLs come from
 * APP_BASE_URL (.env), the same address the QR codes use.
 *
 * Public, no login; it contains nothing the public pages don't show.
 * Submit it in Google Search Console once the live domain is set.
 * =====================================================================
 */

require_once __DIR__ . '/includes/init.php';

const SITEMAP_MAX_ANNOUNCEMENTS = 5000; // the protocol allows 50,000 URLs per file

$portal = APP_BASE_URL . '/modules/resident';

$pages = [
    ['loc' => APP_BASE_URL . '/',                          'lastmod' => null],
    ['loc' => $portal . '/announcements.php',              'lastmod' => null],
    ['loc' => $portal . '/privacy-policy.php',             'lastmod' => null],
    ['loc' => $portal . '/terms-of-service.php',           'lastmod' => null],
];

$stmt = $pdo->prepare(
    'SELECT id, date_added, date_modified FROM announcements
      WHERE archive IS NULL
      ORDER BY date_added DESC
      LIMIT :limit'
);
$stmt->bindValue(':limit', SITEMAP_MAX_ANNOUNCEMENTS, PDO::PARAM_INT);
$stmt->execute();
foreach ($stmt as $a) {
    $when = $a['date_modified'] ?: $a['date_added'];
    $pages[] = [
        'loc'     => $portal . '/announcements-view.php?id=' . (int) $a['id'],
        'lastmod' => $when ? date('c', strtotime($when)) : null,
    ];
}
// The announcements list changes whenever the newest announcement does.
if (count($pages) > 4) {
    $pages[1]['lastmod'] = $pages[4]['lastmod'];
}

header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($pages as $p): ?>
    <url>
        <loc><?= esc($p['loc']) ?></loc>
<?php if ($p['lastmod']): ?>
        <lastmod><?= esc($p['lastmod']) ?></lastmod>
<?php endif; ?>
    </url>
<?php endforeach; ?>
</urlset>
