<?php
/**
 * Served as /robots.txt by .htaccess. Asks crawlers to index only the public pages (Home,
 * Announcements, Privacy Policy, Terms) and disallows everything else; written as PHP so paths follow
 * BASE_URL and the Sitemap line follows APP_BASE_URL.
 * robots.txt is not access control (every page still gates itself), and a disallowed URL can still be
 * listed without a snippet if another site links to it, so pages with personal data also send noindex
 * (.htaccess, modules/verify-document.php). The QR verify page is deliberately NOT disallowed here so
 * crawlers can read its noindex.
 */

require_once __DIR__ . '/includes/init.php';

header('Content-Type: text/plain; charset=UTF-8');

$b = BASE_URL;
$lines = [
    'User-agent: *',
    // Resident area: closed by default, then the few public pages opened.
    "Disallow: {$b}/modules/resident/",
    "Allow: {$b}/modules/resident/index.php",
    "Allow: {$b}/modules/resident/announcements.php",
    "Allow: {$b}/modules/resident/announcements-view.php",
    "Allow: {$b}/modules/resident/privacy-policy.php",
    "Allow: {$b}/modules/resident/terms-of-service.php",
    "Allow: {$b}/modules/resident/announcements-feed.php",
    // Staff side and machine endpoints.
    "Disallow: {$b}/modules/admin/",
    "Disallow: {$b}/modules/webhooks/",
    "Disallow: {$b}/staff",
    // Uploads hold IDs, photos and backups; only announcement images are public.
    "Disallow: {$b}/uploads/",
    "Allow: {$b}/uploads/announcements/",
    '',
    'Sitemap: ' . APP_BASE_URL . '/sitemap.xml',
];

echo implode("\n", $lines), "\n";
