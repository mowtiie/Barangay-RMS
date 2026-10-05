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
 * Icons are PLACEHOLDERS (scripts/generate-placeholder-pwa-icons.php)
 * — swap assets/images/icons/icon-192.png and icon-512.png for real
 * Barangay Balibago branding before deployment/defense.
 * =====================================================================
 */

require_once __DIR__ . '/includes/init.php';

header('Content-Type: application/manifest+json');

echo json_encode([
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
            'purpose' => 'any maskable',
        ],
        [
            'src' => BASE_URL . '/assets/images/icons/icon-512.png',
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'any maskable',
        ],
    ],
], JSON_UNESCAPED_SLASHES);
