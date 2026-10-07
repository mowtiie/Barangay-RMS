<?php
/**
 * =====================================================================
 * ANNOUNCEMENT FORM PARTIAL  modules/admin/announcements/_form.php
 * =====================================================================
 * Shared by form.php (add + edit modes). Fields: announcement_title,
 * announcement_desc, file_name (optional JPG/PNG/WebP image  typically
 * an infographic). initImagePreview() in assets/js/ui.js renders a
 * thumbnail of the picked file before the form is saved. New announcements
 * (not edits) also get the "Alert residents" email / SMS checkboxes.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/html-sanitizer.php';

$old = $old ?? [];
$errors = $errors ?? [];
$announcement = $announcement ?? [];
?>
<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $err): ?>
                <li><?= esc($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= esc($form_action) ?>" enctype="multipart/form-data" id="announcement-form">
    <?= csrf_input() ?>

    <div class="form-group">
        <label for="announcement_title">Title *</label>
        <input
            type="text"
            id="announcement_title"
            name="announcement_title"
            class="form-input"
            maxlength="100"
            value="<?= esc($old['announcement_title'] ?? $announcement['announcement_title'] ?? '') ?>"
            required
        >
    </div>

    <div class="form-group">
        <label for="announcement-editor">Details *</label>
        <?php
        // The editor's actual content is HTML (bold/italic/underline/
        // lists/link/heading via the toolbar). $old, on a failed-
        // validation resubmit, is the RAW $_POST (flash_form_errors()
        // in controller.php flashes $_POST, not the sanitized $data) 
        // re-running it through sanitize_announcement_html() here is NOT
        // optional: without it, an unsanitized resubmit would be printed
        // straight into the <template> below and then into the live
        // editor's innerHTML by initAnnouncementEditor(), which DOES
        // execute injected event-handler attributes (an onerror= on an
        // <img>, for instance) even though it can't execute <script>
        // tags. Sanitizing an already-sanitized DB value here too is a
        // safe no-op, so this one call covers both sources correctly.
        $desc_html = sanitize_announcement_html($old['announcement_desc'] ?? $announcement['announcement_desc'] ?? '');
        ?>
        <div id="announcement-editor-root" data-rich-editor>
            <div id="announcement-editor" data-rich-editor-canvas></div>
        </div>
        <!-- Starting HTML lives in an inert <template>, not a JS string
             literal (which would need its own escaping/injection
             handling)  initAnnouncementEditor() reads it once via
             .innerHTML. -->
        <template id="announcement-editor-initial"><?= $desc_html ?></template>
        <input type="hidden" id="announcement_desc" name="announcement_desc" value="<?= esc($desc_html) ?>">
        <p class="text-muted" id="announcement-editor-error" hidden><small class="alert alert-error">Details are required.</small></p>
    </div>

    <div class="form-group">
        <label for="file_name">Image / infographic (optional)</label>
        <p class="text-muted"><small>JPG, PNG or WebP, up to <?= (int) (MAX_UPLOAD_SIZE / 1024 / 1024) ?>MB. Residents see it on the announcements grid and full-size when they open the post  a portrait infographic works well.</small></p>
        <?php if (!empty($announcement['file_name'])): ?>
            <div>
                <img src="<?= esc(BASE_URL . '/uploads/' . $announcement['file_name']) ?>" alt="Current image" style="max-width:280px;display:block;margin-bottom:6px;border-radius:6px;">
                <p><small>Uploading a new file will replace this.</small></p>
            </div>
        <?php endif; ?>
        <input type="file" id="file_name" name="file_name" class="form-input" accept="image/jpeg,image/png,image/webp" data-image-preview>
    </div>

    <?php if (empty($editing)): ?>
        <?php
        // New announcements only: editing never re-alerts residents.
        $channel_counts = announcement_channel_counts($pdo);
        $sms_on = sms_enabled();
        ?>
        <fieldset class="form-group announcement-channels">
            <legend>Alert residents</legend>
            <p class="text-muted"><small>It always appears on the portal. Tick below to also alert residents who turned that channel on in their profile.</small></p>

            <label class="check-row">
                <input type="checkbox" name="send_email" value="1" <?= isset($old['send_email']) ? 'checked' : '' ?>>
                <span>
                    <strong>Email</strong> &middot; <?= (int) $channel_counts['email'] ?> resident<?= $channel_counts['email'] === 1 ? '' : 's' ?>
                    <small class="text-muted">Free. Sends the full announcement.</small>
                </span>
            </label>

            <label class="check-row">
                <input type="checkbox" name="send_sms" value="1" <?= isset($old['send_sms']) && $sms_on ? 'checked' : '' ?> <?= $sms_on ? '' : 'disabled' ?>>
                <span>
                    <strong>SMS</strong> &middot; <?= (int) $channel_counts['sms'] ?> resident<?= $channel_counts['sms'] === 1 ? '' : 's' ?>
                    <small class="text-muted"><?= $sms_on ? 'Uses SMS credits. Keep it for urgent notices.' : 'SMS is switched off.' ?></small>
                </span>
            </label>
        </fieldset>
        <style>
            .announcement-channels { border: 1px solid var(--color-border); border-radius: var(--border-radius-md); padding: var(--spacing-16); }
            .announcement-channels legend { font-weight: var(--font-weight-bold); padding: 0 var(--spacing-8); }
            .announcement-channels .check-row { display: flex; gap: var(--spacing-8); align-items: flex-start; font-weight: normal; cursor: pointer; margin-top: var(--spacing-12); }
            .announcement-channels .check-row input { margin-top: 4px; }
            .announcement-channels small { display: block; }
        </style>
    <?php endif; ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Announcement</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>
