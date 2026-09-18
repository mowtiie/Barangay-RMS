<?php
/**
 * =====================================================================
 * BARANGAY SETTINGS — modules/admin/barangay-settings/index.php
 * =====================================================================
 * Module 2.8.5 (docs/MODULE_SPEC.md). Lets the Chairman/Secretary edit
 * the small, fixed list of barangay-wide values in
 * includes/barangay-settings.php's catalog: the public contact block
 * (shown on About/Privacy Policy/Terms/the chatbot) and the court
 * reservation booking window (previously hardcoded constants).
 *
 * require_permission(), not require_role() — an ordinary operational
 * module in the matrix (2.8.4), default: Chairman + Secretary. NOT the
 * System Administrator, same reasoning as 2.6.1 Document Fee Settings:
 * this governs resident-facing service content/rules, not IT
 * infrastructure.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php';

require_permission('barangay_settings.edit');

// This page owns everything EXCEPT the 'Fees' group — that group (the
// court reservation fee, Phase 13) lives on the Fees page
// (modules/admin/document-settings/), which shares this same
// barangay_settings-backed catalog but saves it through its own
// controller. Keep this constant in sync with its twin in controller.php.
//
// 'Registration Verification' (the center point + radius the Resident
// Verification queue uses to badge a pending registration's distance)
// lives here too — it's barangay-wide config, same as the contact block.
const BARANGAY_SETTINGS_PAGE_GROUPS = ['Contact Info', 'Court Reservation', 'Registration Verification'];
$catalog = array_filter(
    barangay_settings_catalog(),
    fn (array $meta): bool => in_array($meta['group'], BARANGAY_SETTINGS_PAGE_GROUPS, true)
);

$values = [];
foreach ($catalog as $key => $meta) {
    $values[$key] = barangay_setting($key);
}

$groups = [];
foreach ($catalog as $key => $meta) {
    $groups[$meta['group']][$key] = $meta;
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barangay Settings — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .settings-group { max-width: 520px; margin-bottom: var(--spacing-24); }
        .settings-group h2 { font-size: var(--font-size-base); margin-bottom: var(--spacing-8); }
    </style>
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span><span></span><span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('barangay_settings'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Barangay Settings</h1>
                    <p class="text-muted">
                        Public contact info (shown on About, Privacy Policy, Terms
                        of Service, and the chatbot) and the court reservation
                        booking window. Changes take effect immediately and are
                        written to the Audit Trail.
                    </p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="controller.php?action=save">
                    <?= csrf_input() ?>

                    <?php foreach ($groups as $groupName => $groupSettings): ?>
                        <div class="settings-group">
                            <h2><?= esc($groupName) ?></h2>
                            <?php if ($groupName === 'Registration Verification'): ?>
                                <p class="form-help">
                                    Used by the Resident Verification queue to flag a pending
                                    registration whose reported location falls outside the
                                    expected radius — a screening aid, not proof; Approve/Reject
                                    stays a manual decision either way. Leave the coordinates
                                    blank to turn this off.
                                </p>
                            <?php endif; ?>
                            <?php foreach ($groupSettings as $key => $meta): ?>
                                <div class="form-group">
                                    <label for="<?= esc($key) ?>"><?= esc($meta['label']) ?></label>
                                    <input type="<?= esc($meta['type']) ?>" id="<?= esc($key) ?>" name="setting[<?= esc($key) ?>]"
                                           class="form-input" value="<?= esc($values[$key]) ?>"
                                           <?= ($meta['required'] ?? true) ? 'required' : '' ?>
                                           <?= $meta['type'] === 'text' && str_starts_with($key, 'verification_center_') ? 'inputmode="decimal"' : '' ?>>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($groupName === 'Registration Verification'): ?>
                                <div class="form-group">
                                    <button type="button" id="capture-center-btn" class="btn btn-secondary">Use My Current Location</button>
                                    <p id="capture-center-status" class="form-help">Stand at the barangay hall (or the point you want as center) before clicking.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        (function () {
            var btn = document.getElementById('capture-center-btn');
            if (!btn) { return; }
            var statusEl = document.getElementById('capture-center-status');
            var latInput = document.getElementById('verification_center_lat');
            var lngInput = document.getElementById('verification_center_lng');

            btn.addEventListener('click', function () {
                if (!('geolocation' in navigator)) {
                    statusEl.textContent = 'Your browser does not support location capture. Enter coordinates manually.';
                    return;
                }
                statusEl.textContent = 'Requesting your location...';
                navigator.geolocation.getCurrentPosition(
                    function (position) {
                        latInput.value = position.coords.latitude;
                        lngInput.value = position.coords.longitude;
                        statusEl.textContent = 'Captured (' + position.coords.latitude.toFixed(5) + ', ' + position.coords.longitude.toFixed(5) + '). Click "Save changes" to apply.';
                    },
                    function () {
                        statusEl.textContent = 'Location access was denied. Enter coordinates manually.';
                    }
                );
            });
        })();
    </script>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
