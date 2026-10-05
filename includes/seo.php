<?php
/**
 * =====================================================================
 * SEO HELPERS  includes/seo.php
 * =====================================================================
 * Used by the public portal header (modules/resident/partials/header.php)
 * to build the meta description, canonical address and the Open Graph /
 * Twitter tags that give a shared link (Facebook, Messenger, Viber) a
 * proper preview card. All absolute URLs come from APP_BASE_URL (.env).
 *
 * A page sets any of these BEFORE including the header; all optional:
 *   $page_title        <title> and the preview title
 *   $meta_description  one or two sentences, ~150 characters
 *   $meta_image        absolute URL of the preview picture
 *   $meta_type         'website' (default) or 'article'
 *   $canonical         absolute URL if it differs from the page's own
 *                      address (e.g. a list page keeps ?page=2)
 *   $robots            'noindex, nofollow' for a page that must stay out
 *                      of search results (then no canonical is printed)
 * =====================================================================
 */

const SEO_SITE_NAME = 'Barangay Balibago';
const SEO_DEFAULT_DESCRIPTION = 'Request barangay documents, reserve the court, take the community survey and read announcements online. Barangay Balibago, Lian, Batangas.';
const SEO_DEFAULT_IMAGE_PATH = '/assets/images/og-default.png'; // 1200x630
const SEO_DEFAULT_IMAGE_SIZE = [1200, 630];

/**
 * Plain-text summary of an announcement body (plain text or the
 * sanitized rich-text HTML): tags removed, whitespace collapsed, cut at
 * a word boundary. Safe to print through esc().
 */
function seo_summary(string $body, int $max = 160): string
{
    $text = preg_replace('~</(p|div|li|h[1-6])>|<br\s*/?>~i', ' ', $body);
    $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if (mb_strlen($text) <= $max) {
        return $text;
    }
    $cut = mb_substr($text, 0, $max - 1);
    $space = mb_strrpos($cut, ' ');
    if ($space !== false && $space > $max * 0.6) {
        $cut = mb_substr($cut, 0, $space);
    }
    return rtrim($cut, ' ,.;:-') . '...';
}

/**
 * The page's own absolute address with the query string dropped (so
 * ?utm_source=... and the like never create a second "page"). Home is
 * always the bare site address, whether it was reached as / or
 * /index.php or /modules/resident/index.php.
 */
function seo_default_canonical(): string
{
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($script === 'index.php') {
        return APP_BASE_URL . '/';
    }
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $base = BASE_URL;
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    return APP_BASE_URL . $path;
}

/** Absolute URL of the preview picture, plus its size when known. */
function seo_image(?string $image): array
{
    if ($image) {
        return ['url' => $image, 'size' => null];
    }
    return ['url' => APP_BASE_URL . SEO_DEFAULT_IMAGE_PATH, 'size' => SEO_DEFAULT_IMAGE_SIZE];
}
