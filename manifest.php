<?php
/**
 * =====================================================================
 * PWA MANIFEST  manifest.php
 * =====================================================================
 * Web app manifest for the RESIDENT PORTAL only (scope/start_url below
 * are both under modules/resident/)  the staff Record Management
 * System is login-gated and always needs a live DB session, so there's
 * no case for installing it as a standalone app the way the public
 * portal is.
 *
 * A .php file, not a static manifest.json, because every other link in
 * this app is built from BASE_URL (see includes/init.php's doc
 * comment)  the app's path prefix differs between local XAMPP
 * ('/Barangay-RMS') and a production domain root (''), and a static
 * JSON file can't express that.
 *
 * Icons are PLACEHOLDERS drawn from assets/images/seal-placeholder.svg
 * (icon-192/512 = "any", *-maskable = seal padded on navy). Swap the
 * seal for the real Barangay Balibago seal and re-render all four PNGs
 * (headless Chrome screenshot of the SVG) before deployment/defense.
 * =====================================================================
 */

require_once __DIR__ . '/includes/init.php';

header('Content-Type: application/manifest+json');

echo json_encode([
    'id' => BASE_URL . '/modules/resident/',
    'lang' => 'en-PH',
    'name' => 'Barangay Balibago, Lian Portal',
    'short_name' => 'Barangay Balibago Lian',
    'description' => 'Resident e-services for Barangay Balibago, Lian, Batangas: document requests, court reservation, survey, and announcements.',
    'start_url' => BASE_URL . '/modules/resident/index.php',
    'scope' => BASE_URL . '/modules/resident/',
    'display' => 'standalone',
    'background_color' => '#f3f4f6',
    'theme_color' => '#1e3a8a',
    'icons' => [
        [
            'src' => BASE_URL . '/assets/images/icons/icon-192.png',
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
        [
            'src' => BASE_URL . '/assets/images/icons/icon-512.png',
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
        // Maskable = seal inside the safe zone on a solid background, so
        // Android's circle/squircle crop never clips it.
        [
            'src' => BASE_URL . '/assets/images/icons/icon-192-maskable.png',
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'maskable',
        ],
        [
            'src' => BASE_URL . '/assets/images/icons/icon-512-maskable.png',
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'maskable',
        ],
    ],
], JSON_UNESCAPED_SLASHES);
