<?php
/**
 * =====================================================================
 * BARANGAY SETTINGS  modules/admin/barangay-settings/index.php
 * =====================================================================
 * Module 2.8.5 (docs/MODULE_SPEC.md). Lets the Chairman/Secretary edit
 * the small, fixed list of barangay-wide values in
 * includes/barangay-settings.php's catalog: the public contact block
 * (shown on About/Privacy Policy/Terms/the chatbot), the document
 * letterhead seals, and the court reservation rules (previously
 * hardcoded constants)  plus, since the 2026-10 revamp, the Punong
 * Barangay's name and uploaded signature on issued documents
 * (includes/document-signatory.php, versioned per document).
 *
 * ACCESS: barangay_settings.edit (default Chairman + Secretary) for the
 * catalog settings; barangay_settings.signature (default Chairman only)
 * for the signatory card. Either opens the page; each card shows only
 * what the user may change (the signatory card is read-only without
 * .signature). The controller re-checks both. NOT the System
 * Administrator, same reasoning as 2.6.1 Document Fee Settings: this
 * governs resident-facing service content/rules, not IT infrastructure.
 *
 * 2026-10 revamp (same pattern as Fees & Validity): cards that say where
 * each value shows up, live previews (footer contact block, letterhead,
 * signature block, court hours), preset dropdowns with "Custom…" for the
 * two court numbers, changed fields highlighted, a sticky save bar with
 * a change count, a leave-page warning, and an old → new summary to
 * confirm (initSettingsForm() in ui.js). A failed save keeps what was
 * typed and marks the field.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php';
require_once __DIR__ . '/../../../includes/document-signatory.php';
require_once __DIR__ . '/../../../includes/report-export.php'; // report_org_lines(): the letterhead text

require_any_permission(['barangay_settings.edit', 'barangay_settings.signature']);
$can_edit = has_permission('barangay_settings.edit');
$can_sign = has_permission('barangay_settings.signature');

// This page owns everything EXCEPT the 'Fees' group  that group (the
// court reservation fee, Phase 13, and the printable-copies limit) lives
// on the Fees & Validity page (modules/admin/document-settings/), which
// shares this same barangay_settings-backed catalog but saves it through
// its own controller. Keep this constant in sync with its twin in
// controller.php.
const BARANGAY_SETTINGS_PAGE_GROUPS = ['Contact Info', 'Letterhead', 'Court Reservation', 'CBMR'];
$catalog = array_filter(
    barangay_settings_catalog(),
    fn (array $meta): bool => in_array($meta['group'], BARANGAY_SETTINGS_PAGE_GROUPS, true)
);

$flash = get_form_errors();
$errors = $flash['errors'];   // field key => message ('_' for a general one)
$old = $flash['old'];
$message = get_message();

$saved = [];
foreach ($catalog as $key => $meta) {
    $saved[$key] = barangay_setting($key);
}
/** What a text field shows: the re-submitted value after a failed save, else the saved one. */
$shown = fn (string $key): string => isset($old['setting'][$key]) ? (string) $old['setting'][$key] : $saved[$key];

$signer = current_signatory($pdo);
$signature_uri = document_image_data_uri($signer['signature_path']);
$org = report_org_lines();

/** One text/email/time field, with its field error. */
$field = function (string $key, string $extra = '') use ($catalog, $saved, $shown, $errors): void {
    $meta = $catalog[$key];
    $err = $errors[$key] ?? null; ?>
    <div class="form-group">
        <label for="<?= esc($key) ?>"><?= esc($meta['label']) ?></label>
        <input type="<?= esc($meta['type']) ?>" id="<?= esc($key) ?>" name="setting[<?= esc($key) ?>]"
               class="form-input<?= $err ? ' is-invalid' : '' ?>" value="<?= esc($shown($key)) ?>"
               data-track="<?= esc($meta['label']) ?>" data-initial="<?= esc($saved[$key]) ?>"
               <?= ($meta['required'] ?? true) ? 'required' : '' ?> <?= $extra ?>>
        <?php if ($err): ?><p class="field-error"><?= esc($err) ?></p><?php endif; ?>
        <?php if (!empty($meta['help'])): ?><p class="form-help"><?= esc($meta['help']) ?></p><?php endif; ?>
    </div>
<?php };

/** A number setting with presets: dropdown + "Custom…" box. */
$preset_field = function (string $key) use ($catalog, $saved, $old, $errors): void {
    $meta = $catalog[$key];
    $err = $errors[$key] ?? null;
    $value = $saved[$key];
    $choice = $old['setting'][$key] ?? (array_key_exists($value, $meta['presets']) ? $value : 'custom');
    $custom = $old['setting_custom'][$key] ?? (array_key_exists($value, $meta['presets']) ? '' : $value); ?>
    <div class="form-group">
        <label for="<?= esc($key) ?>"><?= esc(preg_replace('/\s*\(.*\)$/', '', $meta['label'])) ?></label>
        <div class="preset-cell">
            <select id="<?= esc($key) ?>" name="setting[<?= esc($key) ?>]" class="form-select<?= $err ? ' is-invalid' : '' ?>"
                    data-preset-select data-track="<?= esc(preg_replace('/\s*\(.*\)$/', '', $meta['label'])) ?>"
                    data-initial="<?= esc(array_key_exists($value, $meta['presets']) ? $value : 'custom') ?>"
                    data-initial-custom="<?= esc(array_key_exists($value, $meta['presets']) ? '' : $value) ?>"
                    data-unit="<?= esc($meta['unit']) ?>">
                <?php foreach ($meta['presets'] as $v => $label): ?>
                    <option value="<?= esc((string) $v) ?>" <?= (string) $choice === (string) $v ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
                <option value="custom" <?= $choice === 'custom' ? 'selected' : '' ?>>Custom…</option>
            </select>
            <span class="input-affix" data-preset-custom-wrap <?= $choice === 'custom' ? '' : 'hidden' ?>>
                <input type="number" class="form-input" name="setting_custom[<?= esc($key) ?>]" step="1"
                       min="<?= (int) $meta['min'] ?>" max="<?= (int) $meta['max'] ?>"
                       value="<?= esc((string) $custom) ?>" aria-label="<?= esc($meta['label']) ?>" data-preset-custom>
                <span><?= esc($meta['unit']) ?></span>
            </span>
        </div>
        <?php if ($err): ?><p class="field-error"><?= esc($err) ?></p><?php endif; ?>
        <p class="form-help"><?= esc($meta['help']) ?> Custom: <?= (int) $meta['min'] ?>–<?= (int) $meta['max'] ?> <?= esc($meta['unit']) ?>.</p>
    </div>
<?php };

/** An image slot (seal): current preview, choose a file, or remove. */
$image_field = function (string $key) use ($catalog, $saved, $errors): void {
    $meta = $catalog[$key];
    $uri = document_image_data_uri($saved[$key]);
    $err = $errors[$key] ?? null; ?>
    <div class="image-slot" data-image-slot="<?= esc($key) ?>">
        <div class="image-slot__preview">
            <img src="<?= $uri ? $uri : '' ?>" alt="" data-image-preview data-original="<?= $uri ? $uri : '' ?>" <?= $uri ? '' : 'hidden' ?>>
            <span class="image-slot__empty" <?= $uri ? 'hidden' : '' ?>>No image</span>
        </div>
        <div class="image-slot__body">
            <strong><?= esc($meta['label']) ?></strong>
            <p class="form-help" style="margin-top:2px;"><?= esc($meta['help']) ?></p>
            <input type="file" name="image[<?= esc($key) ?>]" accept="image/png,image/jpeg,image/webp"
                   aria-label="<?= esc($meta['label']) ?>" data-image-input data-track="<?= esc($meta['label']) ?>">
            <?php if ($uri): ?>
                <label class="checkbox-inline"><input type="checkbox" name="remove_image[<?= esc($key) ?>]" value="1" data-image-remove data-track="<?= esc($meta['label']) ?>"> Remove</label>
            <?php endif; ?>
            <?php if ($err): ?><p class="field-error"><?= esc($err) ?></p><?php endif; ?>
        </div>
    </div>
<?php };
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barangay Settings | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .settings-wrap { max-width: 980px; }
        .settings-card { background: var(--color-surface); border: 1px solid var(--color-border); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); padding: var(--spacing-24); margin-bottom: var(--spacing-24); }
        .settings-card > h2 { font-size: var(--font-size-large); margin: 0; }
        .settings-card__where { margin: 2px 0 var(--spacing-16); font-size: var(--font-size-small); color: var(--color-text-light); }
        .settings-card h3 { font-size: var(--font-size-base); margin: var(--spacing-24) 0 var(--spacing-8); }
        .settings-card h3:first-of-type { margin-top: 0; }

        .settings-split { display: grid; grid-template-columns: minmax(0, 1fr) minmax(220px, 300px); gap: var(--spacing-24); align-items: start; }
        .settings-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); column-gap: var(--spacing-16); }
        .settings-fields .wide { grid-column: 1 / -1; }

        .preview { border: 1px dashed var(--color-border); border-radius: var(--border-radius-md); padding: var(--spacing-16); background: var(--color-surface-2); font-size: var(--font-size-small); }
        .preview__label { display: block; margin-bottom: var(--spacing-8); font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: var(--color-text-light); }
        .preview--footer div + div { margin-top: 4px; }

        /* Paper-coloured previews, like the printout, in light and dark mode. */
        .paper { background: #fff; color: #111; font-family: 'Times New Roman', Georgia, serif; border-radius: var(--border-radius-md); padding: var(--spacing-16); border: 1px solid var(--color-border); }
        .paper-letterhead { display: flex; align-items: center; justify-content: center; gap: 12px; text-align: center; border-bottom: 3px double #111; padding-bottom: 10px; }
        .paper-letterhead img { width: 52px; height: 52px; object-fit: contain; }
        .paper-letterhead .rep { font-size: 9px; text-transform: uppercase; letter-spacing: .5px; }
        .paper-letterhead .name { font-size: 15px; font-weight: bold; }
        .paper-letterhead .office { font-size: 10px; }
        .paper-sign { text-align: center; padding-top: 8px; }
        .paper-sign img { display: block; max-width: 200px; max-height: 64px; margin: 0 auto -16px; object-fit: contain; position: relative; }
        .paper-sign .sign-name { font-weight: bold; font-size: 14px; letter-spacing: .5px; min-height: 1.2em; }
        .paper-sign .sign-line { border-top: 1px solid #111; margin: 2px auto 0; padding-top: 3px; font-size: 12px; max-width: 240px; }

        .image-slot { display: flex; gap: var(--spacing-16); align-items: flex-start; padding: var(--spacing-12) 0; }
        .image-slot + .image-slot { border-top: 1px solid var(--color-border); }
        .image-slot__preview { width: 96px; height: 96px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; background: #fff; border: 1px solid var(--color-border); border-radius: var(--border-radius-md); overflow: hidden; }
        .image-slot__preview img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .image-slot__preview img[hidden], .image-slot__empty[hidden] { display: none; }
        .image-slot__empty { font-size: 11px; color: #888; }
        .image-slot__body { flex: 1; min-width: 0; }
        .image-slot__body input[type=file] { margin-top: var(--spacing-8); }
        .checkbox-inline { display: inline-flex; gap: 6px; align-items: center; margin: var(--spacing-8) 0 0; font-size: var(--font-size-small); font-weight: normal; }

        .preset-cell { display: flex; gap: var(--spacing-8); flex-wrap: wrap; }
        .preset-cell select { width: auto; min-width: 160px; }
        .input-affix { display: inline-flex; align-items: stretch; }
        .input-affix[hidden] { display: none; }
        .input-affix > input { width: 100px; border-radius: var(--border-radius-md) 0 0 var(--border-radius-md); }
        .input-affix > span { display: inline-flex; align-items: center; padding: 0 var(--spacing-8); border: 1px solid var(--color-border); border-left: 0; border-radius: 0 var(--border-radius-md) var(--border-radius-md) 0; background: var(--color-surface-2); color: var(--color-text-light); font-size: var(--font-size-small); }

        .hours-row { display: flex; gap: var(--spacing-16); flex-wrap: wrap; align-items: flex-start; }
        .hours-row .form-group { flex: 0 1 200px; }
        .hours-summary { margin: calc(-1 * var(--spacing-8)) 0 var(--spacing-16); font-size: var(--font-size-small); font-weight: var(--font-weight-bold); }
        .hours-summary.is-bad { color: var(--color-danger); }

        .field-error { margin: 4px 0 0; font-size: var(--font-size-small); color: var(--color-danger); }
        .is-invalid { border-color: var(--color-danger) !important; }
        .is-changed { outline: 2px solid var(--color-accent); outline-offset: 1px; }
        .readonly-note { font-size: var(--font-size-small); color: var(--color-text-light); margin: var(--spacing-12) 0 0; }

        .settings-savebar {
            position: sticky; bottom: 0; z-index: 5;
            display: flex; justify-content: space-between; align-items: center; gap: var(--spacing-12); flex-wrap: wrap;
            padding: var(--spacing-12) var(--spacing-16); background: var(--color-surface);
            border: 1px solid var(--color-border); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm);
        }
        .settings-savebar__count { color: var(--color-text-light); font-size: var(--font-size-small); }
        .settings-savebar.has-changes .settings-savebar__count { color: var(--color-text); font-weight: var(--font-weight-bold); }
        .settings-confirm-list { margin: 0; padding-left: var(--spacing-24); }
        .settings-confirm-list li + li { margin-top: var(--spacing-4); }

        @media (max-width: 760px) {
            .settings-split { grid-template-columns: 1fr; }
            .settings-card { padding: var(--spacing-16); }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('barangay_settings'); ?>

            <div class="main-content settings-wrap">
                <div class="page-header">
                    <h1>Barangay Settings</h1>
                    <p class="text-muted">Barangay-wide details residents see, what's printed on issued documents, and the court reservation rules. Changes apply right away and are recorded in the Audit Trail.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : ($message['type'] === 'info' ? 'info' : 'error') ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if ($errors): ?>
                    <div class="alert alert-error">Nothing was saved. Please fix the marked field<?= count($errors) === 1 ? '' : 's' ?> below.<?= isset($errors['_']) ? ' ' . esc($errors['_']) : '' ?></div>
                <?php endif; ?>

                <form method="post" action="controller.php?action=save" enctype="multipart/form-data" data-settings-form>
                    <?= csrf_input() ?>

                    <?php if ($can_edit): ?>
                        <section class="settings-card">
                            <h2>Contact Info</h2>
                            <p class="settings-card__where">Shown on: the site footer, About, Privacy Policy, Terms of Service, and the chatbot.</p>
                            <div class="settings-split">
                                <div class="settings-fields">
                                    <?php $field('contact_phone', 'data-preview-target="phone"'); ?>
                                    <?php $field('contact_email', 'data-preview-target="email"'); ?>
                                    <div class="wide"><?php $field('contact_address', 'data-preview-target="address"'); ?></div>
                                    <div class="wide"><?php $field('office_hours', 'data-preview-target="hours"'); ?></div>
                                </div>
                                <div class="preview preview--footer" aria-hidden="true">
                                    <span class="preview__label">Footer preview</span>
                                    <div>&#128205; <span data-preview="address"><?= esc($shown('contact_address')) ?></span></div>
                                    <div>&#128222; <span data-preview="phone"><?= esc($shown('contact_phone')) ?></span></div>
                                    <div>&#9993;&#65039; <span data-preview="email"><?= esc($shown('contact_email')) ?></span></div>
                                    <div>&#128339; <span data-preview="hours"><?= esc($shown('office_hours')) ?></span></div>
                                </div>
                            </div>
                        </section>
                    <?php endif; ?>

                    <section class="settings-card">
                        <h2>Issued Documents</h2>
                        <p class="settings-card__where">Printed on all four documents: online copies and walk-in printouts.</p>

                        <h3>Punong Barangay signature</h3>
                        <div class="settings-split">
                            <div>
                                <?php if ($can_sign): ?>
                                    <div class="form-group">
                                        <label for="signatory_name">Punong Barangay name</label>
                                        <input type="text" id="signatory_name" name="signatory_name" maxlength="150"
                                               class="form-input<?= isset($errors['signatory_name']) ? ' is-invalid' : '' ?>"
                                               value="<?= esc((string) ($old['signatory_name'] ?? $signer['signatory_name'])) ?>"
                                               placeholder="e.g. Juan Dela Cruz"
                                               data-track="Punong Barangay name" data-initial="<?= esc($signer['signatory_name']) ?>" data-sign-name>
                                        <?php if (isset($errors['signatory_name'])): ?><p class="field-error"><?= esc($errors['signatory_name']) ?></p><?php endif; ?>
                                        <p class="form-help">Printed as "HON. NAME" above the signature line. Update it after each election.</p>
                                    </div>
                                    <div class="form-group">
                                        <label for="signature">Signature image</label>
                                        <input type="file" id="signature" name="signature" accept="image/png,image/jpeg,image/webp"
                                               data-track="Signature image" data-sign-input>
                                        <?php if ($signature_uri): ?>
                                            <label class="checkbox-inline"><input type="checkbox" name="remove_signature" value="1" data-track="Signature image" data-sign-remove> Remove the signature (print the name only)</label>
                                        <?php endif; ?>
                                        <?php if (isset($errors['signature'])): ?><p class="field-error"><?= esc($errors['signature']) ?></p><?php endif; ?>
                                        <p class="form-help">Sign in black ink on plain white paper, then scan or photograph it. A PNG with a transparent background looks best. PNG, JPG, or WebP, up to 2 MB.</p>
                                    </div>
                                    <p class="readonly-note">Documents already issued keep the name and signature they were issued with. Only new documents use a change.</p>
                                <?php else: ?>
                                    <p class="readonly-note" style="margin-top:0;">Only someone with the "Change the Punong Barangay name &amp; signature" permission (by default, the Barangay Chairman) can change this.</p>
                                <?php endif; ?>
                            </div>
                            <div class="paper" aria-label="Signature preview">
                                <span class="preview__label" style="color:#666;">As printed</span>
                                <div class="paper-sign">
                                    <img src="<?= $signature_uri ?: '' ?>" alt="" data-sign-preview data-original="<?= $signature_uri ?: '' ?>" <?= $signature_uri ? '' : 'hidden' ?>>
                                    <div class="sign-name" data-sign-name-preview><?= $signer['signatory_name'] !== '' ? 'HON. ' . esc(mb_strtoupper($signer['signatory_name'])) : '' ?></div>
                                    <div class="sign-line">Punong Barangay</div>
                                </div>
                            </div>
                        </div>

                        <?php if ($can_edit): ?>
                            <h3>Letterhead seals</h3>
                            <div class="settings-split">
                                <div>
                                    <?php $image_field('seal_barangay'); ?>
                                    <?php $image_field('seal_municipal'); ?>
                                    <p class="form-help">PNG, JPG, or WebP, up to 2 MB. A square image with a transparent background looks best. Seals apply to every printout, including documents issued earlier.</p>
                                </div>
                                <div class="paper" aria-label="Letterhead preview">
                                    <span class="preview__label" style="color:#666;">As printed</span>
                                    <div class="paper-letterhead">
                                        <img alt="" data-letterhead-seal="seal_barangay" hidden>
                                        <div>
                                            <div class="rep"><?= esc($org[0]) ?></div>
                                            <div class="rep"><?= esc($org[1]) ?></div>
                                            <div class="name"><?= esc($org[2]) ?></div>
                                            <div class="office">Office of the Punong Barangay</div>
                                        </div>
                                        <img alt="" data-letterhead-seal="seal_municipal" hidden>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>

                    <?php if ($can_edit): ?>
                        <section class="settings-card">
                            <h2>Court Reservation</h2>
                            <p class="settings-card__where">Used by: the resident booking calendar. The fee is on <a href="<?= esc(BASE_URL) ?>/modules/admin/document-settings/index.php">Fees &amp; Validity</a>.</p>
                            <div class="hours-row">
                                <?php $field('court_hour_open', 'data-hours="open"'); ?>
                                <?php $field('court_hour_close', 'data-hours="close"'); ?>
                            </div>
                            <p class="hours-summary" data-hours-summary></p>
                            <div class="settings-fields">
                                <?php $preset_field('court_booking_horizon_days'); ?>
                                <?php $preset_field('court_payment_window_minutes'); ?>
                            </div>
                            <h3>Reservation policy</h3>
                            <p class="settings-card__where">Shown to residents before they pay, in My Reservations and in the Terms of Service. A resident's reschedule request outside these limits needs a staff exception.</p>
                            <div class="settings-fields">
                                <?php $preset_field('court_reschedule_notice_days'); ?>
                                <?php $preset_field('court_resident_reschedule_limit'); ?>
                            </div>
                        </section>

                        <section class="settings-card">
                            <h2>Quarterly Report (CBMR)</h2>
                            <p class="settings-card__where">Used by: the CBMR page and the notification bell. A report is marked late, never blocked, after this deadline.</p>
                            <div class="settings-fields">
                                <?php $preset_field('cbmr_due_days'); ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <div class="settings-savebar" data-savebar>
                        <span class="settings-savebar__count" data-change-count>No unsaved changes</span>
                        <div style="display:flex; gap:var(--spacing-8);">
                            <button type="button" class="btn btn-secondary" data-reset disabled>Discard</button>
                            <button type="submit" class="btn btn-primary" data-save disabled>Save changes</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
