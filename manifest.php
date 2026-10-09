<?php
/**
 * Web app manifest for the RESIDENT PORTAL only (the staff system needs a live session, so there is no
 * case for installing it). A .php file so it can build paths from BASE_URL, which differs between
 * local XAMPP ('/Barangay-RMS') and a production domain root (''); a static JSON cannot.
 * The icons are PLACEHOLDERS from assets/images/seal-placeholder.svg: swap in the real Barangay
 * Balibago seal and re-render the four PNGs before deployment or the defense.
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
