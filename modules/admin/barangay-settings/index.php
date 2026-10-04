<?php
/**
 * =====================================================================
 * BARANGAY SETTINGS  modules/admin/barangay-settings/index.php
 * =====================================================================
 * Module 2.8.5 (docs/MODULE_SPEC.md). Lets the Chairman/Secretary edit
 * the small, fixed list of barangay-wide values in
 * includes/barangay-settings.php's catalog: the public contact block
 * (shown on About/Privacy Policy/Terms/the chatbot) and the court
 * reservation booking window (previously hardcoded constants).
 *
 * require_permission(), not require_role()  an ordinary operational
 * module in the matrix (2.8.4), default: Chairman + Secretary. NOT the
 * System Administrator, same reasoning as 2.6.1 Document Fee Settings:
 * this governs resident-facing service content/rules, not IT
 * infrastructure.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php';

require_permission('barangay_settings.edit');

// This page owns everything EXCEPT the 'Fees' group  that group (the
// court reservation fee, Phase 13) lives on the Fees page
// (modules/admin/document-settings/), which shares this same
// barangay_settings-backed catalog but saves it through its own
// controller. Keep this constant in sync with its twin in controller.php.
const BARANGAY_SETTINGS_PAGE_GROUPS = ['Contact Info', 'Document Signatory', 'Document Requests', 'Court Reservation'];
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
    <title>Barangay Settings  Barangay Balibago RMS</title>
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
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('barangay_settings'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Barangay Settings</h1>
                    <p class="text-muted">
                        Public contact info and office hours (shown on About, Privacy
                        Policy, Terms of Service, and the chatbot), the name printed on
                        released documents, and the court reservation rules. Changes
                        take effect immediately and are written to the Audit Trail.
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
                            <?php foreach ($groupSettings as $key => $meta): ?>
                                <div class="form-group">
                                    <label for="<?= esc($key) ?>"><?= esc($meta['label']) ?></label>
                                    <input type="<?= esc($meta['type']) ?>" id="<?= esc($key) ?>" name="setting[<?= esc($key) ?>]"
                                           class="form-input" value="<?= esc($values[$key]) ?>"
                                           <?= ($meta['required'] ?? true) ? 'required' : '' ?>
                                           <?= isset($meta['min']) ? 'min="' . (int) $meta['min'] . '" step="1"' : '' ?>
                                           <?= isset($meta['max']) ? 'max="' . (int) $meta['max'] . '"' : '' ?>>
                                    <?php if (!empty($meta['help'])): ?>
                                        <p class="form-help"><?= esc($meta['help']) ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
