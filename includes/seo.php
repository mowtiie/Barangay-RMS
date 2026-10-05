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
 *   $json_ld          structured data array (see seo_office_json_ld())
 * =====================================================================
 */

require_once __DIR__ . '/constants.php'; // BARANGAY_NAME

const SEO_SITE_NAME = BARANGAY_NAME;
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

/**
 * .env GOOGLE_SITE_VERIFICATION: the token from Google Search Console's
 * "HTML tag" ownership method. Blank = no tag. Anything other than the
 * token characters is ignored, so a pasted <meta ...> line can't inject.
 */
function seo_google_verification(): string
{
    global $env;
    $token = trim((string) ($env['GOOGLE_SITE_VERIFICATION'] ?? ''));
    return preg_match('/^[A-Za-z0-9_-]{10,100}$/', $token) ? $token : '';
}

/**
 * Office hours text -> schema.org OpeningHoursSpecification, or [] when
 * the text isn't in the simple "Monday to Friday, 8:00 AM to 5:00 PM"
 * shape (a single day or a range; one time range). Office Hours is free
 * text in Barangay Settings, so anything else is left out rather than
 * guessed.
 */
function seo_opening_hours(string $text): array
{
    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $day = '(Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day';
    $time = '(\d{1,2})(?::(\d{2}))?\s*(AM|PM)';
    $re = "/^\s*{$day}(?:\s*(?:to|-)\s*{$day})?\s*[,:]?\s*{$time}\s*(?:to|-)\s*{$time}\s*\.?\s*$/i";
    if (!preg_match($re, $text, $m)) {
        return [];
    }
    $find = fn (string $stem) => array_search(ucfirst(strtolower($stem)) . 'day', $days, true);
    $from = $find($m[1]);
    $to = $m[2] !== '' ? $find($m[2]) : $from;
    if ($from === false || $to === false) {
        return [];
    }
    $list = [];
    for ($i = $from; ; $i = ($i + 1) % 7) {
        $list[] = $days[$i];
        if ($i === $to) {
            break;
        }
    }
    $clock = function (string $h, string $min, string $ampm): string {
        $h = (int) $h % 12 + (strtoupper($ampm) === 'PM' ? 12 : 0);
        return sprintf('%02d:%02d', $h, $min === '' ? 0 : (int) $min);
    };
    return [[
        '@type'     => 'OpeningHoursSpecification',
        'dayOfWeek' => $list,
        'opens'     => $clock($m[3], $m[4], $m[5]),
        'closes'    => $clock($m[6], $m[7], $m[8]),
    ]];
}

/**
 * Structured data for the Home page: the barangay hall as a local
 * government office, plus the website. Everything comes from Barangay
 * Settings (the same values the footer and About page show), so it
 * can't drift from them. A field still at its placeholder default (the
 * 000 phone number) is left out rather than published.
 */
function seo_office_json_ld(): array
{
    require_once __DIR__ . '/barangay-settings.php';
    $catalog = barangay_settings_catalog();

    $office = [
        '@type'       => 'GovernmentOffice',
        '@id'         => APP_BASE_URL . '/#office',
        'name'        => BARANGAY_NAME,
        'description' => 'Barangay hall of Barangay Balibago, Lian, Batangas, Philippines.',
        'url'         => APP_BASE_URL . '/',
        'image'       => APP_BASE_URL . SEO_DEFAULT_IMAGE_PATH,
        'address'     => [
            '@type'           => 'PostalAddress',
            'streetAddress'   => barangay_setting('contact_address'),
            'addressLocality' => 'Lian',
            'addressRegion'   => 'Batangas',
            'addressCountry'  => 'PH',
        ],
        'areaServed'  => ['@type' => 'AdministrativeArea', 'name' => 'Barangay Balibago, Lian, Batangas'],
    ];

    $phone = trim(barangay_setting('contact_phone'));
    if ($phone !== '' && $phone !== ($catalog['contact_phone']['default'] ?? '')) {
        $office['telephone'] = $phone;
    }
    $email = trim(barangay_setting('contact_email'));
    if ($email !== '') {
        $office['email'] = $email;
    }
    $hours = seo_opening_hours(trim(barangay_setting('office_hours')));
    if ($hours) {
        $office['openingHoursSpecification'] = $hours;
    }

    return [
        '@context' => 'https://schema.org',
        '@graph'   => [
            $office,
            [
                '@type'     => 'WebSite',
                '@id'       => APP_BASE_URL . '/#website',
                'url'       => APP_BASE_URL . '/',
                'name'      => 'Barangay Balibago, Lian, Batangas',
                'inLanguage' => 'en-PH',
                'publisher' => ['@id' => APP_BASE_URL . '/#office'],
            ],
        ],
    ];
}

/** Structured data for one announcement page. */
function seo_article_json_ld(string $headline, string $description, string $url, ?string $image, ?string $published, ?string $modified): array
{
    $article = [
        '@context'         => 'https://schema.org',
        '@type'            => 'Article',
        'headline'         => mb_substr($headline, 0, 110),
        'description'      => $description,
        'mainEntityOfPage' => $url,
        'image'            => $image ?? (APP_BASE_URL . SEO_DEFAULT_IMAGE_PATH),
        'inLanguage'       => 'en-PH',
        'author'           => ['@type' => 'GovernmentOffice', 'name' => BARANGAY_NAME],
        'publisher'        => ['@type' => 'GovernmentOffice', 'name' => BARANGAY_NAME, 'url' => APP_BASE_URL . '/'],
    ];
    if ($published) {
        $article['datePublished'] = date('c', strtotime($published));
    }
    if ($modified || $published) {
        $article['dateModified'] = date('c', strtotime($modified ?: $published));
    }
    return $article;
}

/** The <script> tag for a structured-data array. JSON_HEX_* keeps "</script>" and "&" out of the page. */
function seo_json_ld_tag(array $data): string
{
    return '<script type="application/ld+json">'
        . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
        . '</script>';
}
