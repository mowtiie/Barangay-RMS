# SEO plan: Barangay Balibago portal

Goal: people searching "Barangay Balibago Lian" find the portal, and a
link shared on Facebook / Messenger shows a proper preview. No new
tables, no new modules.

Only the public pages are indexed: **Home, Announcements (and each
announcement), Privacy Policy, Terms of Service.** Everything else is
kept out of search results.

## Status

| Phase | What | Status |
|---|---|---|
| 1 | `robots.txt`, `sitemap.xml`, `noindex` for private pages | done 2026-10-05 |
| 2 | Titles, descriptions, canonical, Open Graph share previews | done 2026-10-06 |
| 3 | Structured data, Search Console token, off-site steps | code done 2026-10-06; off-site + History text pending |
| 4 | Speed: compress the hero photo, gzip + browser caching | done 2026-10-06 |

## What the code does

- **`robots.php` / `sitemap.php`** (served as `/robots.txt`, `/sitemap.xml`
  by `.htaccess`): paths follow `BASE_URL`, absolute URLs follow
  `APP_BASE_URL`. Archived announcements drop out of the sitemap.
- **`noindex`**: the QR verify page (it shows a resident's name) sends
  a meta tag and an `X-Robots-Tag` header; `.htaccess` also sends the
  header for the admin and webhook paths, `/staff` and private uploads.
  The verify page is deliberately *not* disallowed in `robots.txt`, so
  crawlers can read its `noindex`.
- **`includes/seo.php`** + the shared header
  (`modules/resident/partials/header.php`): meta description, canonical
  (query string dropped), Open Graph / Twitter tags. A page sets
  `$meta_description`, `$meta_image`, `$meta_type`, `$canonical`,
  `$robots` or `$json_ld` before including the header.
- **Structured data (JSON-LD):** Home describes the barangay hall as a
  `GovernmentOffice` (address, phone, email, office hours) plus the
  `WebSite`; each announcement is an `Article`. The office values come
  from Barangay Settings, so they match the footer. A phone still at its
  `(043) 000-0000` placeholder is left out; office hours are included
  only when they read like "Monday to Friday, 8:00 AM to 5:00 PM".
- **Search Console tag:** `.env` `GOOGLE_SITE_VERIFICATION` (docs/guides/ENV.md §4.9).

## Before / after going live (only the barangay can do these)

1. Set `APP_BASE_URL` in the live `.env` to the real domain: every
   canonical, share preview and sitemap link comes from it.
2. **Google Search Console** (search.google.com/search-console): add the
   domain, choose the **HTML tag** method, put the token in
   `GOOGLE_SITE_VERIFICATION`, verify, then submit
   `https://<domain>/sitemap.xml`.
3. **Google Business Profile** (business.google.com): create or claim
   "Barangay Hall, Balibago, Lian" with the same address, phone and
   hours as Barangay Settings, and the portal as the website. For
   "barangay hall near me" this matters more than anything on the site.
   Keep the profile and Barangay Settings in sync.
4. Run a shared link (Home and one announcement) through Facebook's
   **Sharing Debugger** (developers.facebook.com/tools/debug) to check
   the preview and clear its cache.
5. Check Home and an announcement with Google's **Rich Results Test**.
6. Fill in the real Office Hours and phone in Barangay Settings, so the
   structured data and footer are complete.

## Content still needed

- **History** (Home → About): the text is a generic placeholder (see the
  TODO in `modules/resident/index.php`). Real founding history and
  milestones from the barangay would help search more than any tag.
- A real **logo / seal** for the share-preview image and the tab icon
  (`assets/images/icons/icon-192.png` is a placeholder).
- Optional: the hall's map coordinates, to add `geo` to the structured
  data and help the Business Profile.

## Phase 4: speed (done)

- **Hero photo:** `hero-photo.jpg` went from 396 KB to 79 KB (960 px wide,
  progressive JPEG), plus a 75 KB `hero-photo.webp`. The photo is shown
  blurred under a blue overlay, so the lower quality isn't visible.
  Home, the staff login and the staff code screen use the WebP where the
  browser supports it (`image-set()`) and the JPEG otherwise; Home also
  preloads it (`$preload_image` in the portal header). It is a CSS
  background, so there is no `<img>` width/height to set.
- **`.htaccess` compression:** HTML, CSS, JS, JSON, XML/RSS and SVG are
  gzipped (about 75% smaller: the Home page 34 KB to 8 KB, `ui.js` 113 KB
  to 31 KB). Images are not recompressed.
- **`.htaccess` caching:** static images and fonts are kept by the
  browser for 30 days, matched by **file extension** (never by content
  type, so PHP scripts that output images, like the private ID photo
  viewer, are not cached). CSS/JS keep "revalidate every time" until
  their URLs are versioned. If an image is replaced under the same file
  name, give it a new name.
- Both blocks sit inside `<IfModule>` guards (compression needs both
  `mod_deflate` and `mod_filter`), so a host missing a module skips them
  instead of returning a 500. Local XAMPP loads none of them by default,
  so the effect shows only on the live host (or after enabling the
  modules in `httpd.conf`).
- On the live host, check it with a "page speed" test (PageSpeed
  Insights) or `curl -sI -H "Accept-Encoding: gzip" <url>` and look for
  `Content-Encoding: gzip`.

## Licence reminder

`assets/images/hero-photo.jpg` is a placeholder from Wikimedia Commons,
**CC BY-SA 4.0** (see `hero-photo-CREDIT.txt`). It needs a visible credit
on the site, or a real, properly licensed photo of the barangay, before
launch. The compressed files are derivatives of it.