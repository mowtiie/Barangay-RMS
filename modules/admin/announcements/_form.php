<?php
/**
 * =====================================================================
 * ANNOUNCEMENT FORM PARTIAL  modules/admin/announcements/_form.php
 * =====================================================================
 * Shared by form.php (add + edit modes). Fields: announcement_title,
 * announcement_desc, and up to 6 optional JPG/PNG/WebP images (images[]),
 * stored in announcements.file_name  see includes/announcement-images.php.
 * On edit, existing images can be removed or made the cover; the page's
 * own script previews the newly picked files. New announcements (not
 * edits) also get the "Alert residents" email / SMS checkboxes.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/html-sanitizer.php';
require_once __DIR__ . '/../../../includes/announcement-images.php';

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

    <?php
    $current_images = announcement_image_paths($announcement['file_name'] ?? null);
    $post_max_mb = max(1, (int) floor(announcement_post_max_bytes() / 1024 / 1024));
    ?>
    <div class="form-group" id="announcement-images" data-max="<?= (int) ANNOUNCEMENT_IMAGE_MAX ?>" data-post-max="<?= (int) announcement_post_max_bytes() ?>">
        <label for="images">Images / infographics (optional)</label>
        <p class="text-muted"><small>
            Up to <?= (int) ANNOUNCEMENT_IMAGE_MAX ?> JPG, PNG or WebP images, <?= (int) (MAX_UPLOAD_SIZE / 1024 / 1024) ?>MB each
            (<?= (int) $post_max_mb ?>MB in total per save). The first image is the cover on the announcements grid;
            residents see them all, full-size, when they open the post.
        </small></p>

        <?php if ($current_images): ?>
            <div class="ann-images">
                <?php foreach ($current_images as $i => $img): ?>
                    <div class="ann-image">
                        <img src="<?= esc(announcement_image_url($img)) ?>" alt="Image <?= (int) ($i + 1) ?>">
                        <label class="ann-image-opt"><input type="radio" name="cover" value="<?= esc($img) ?>" <?= $i === 0 ? 'checked' : '' ?>> Cover</label>
                        <label class="ann-image-opt ann-image-remove"><input type="checkbox" name="remove[]" value="<?= esc($img) ?>" data-ann-remove> Remove</label>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <input type="file" id="images" name="images[]" class="form-input" multiple accept="image/jpeg,image/png,image/webp">
        <div class="ann-image-previews" id="ann-image-previews"></div>
        <p class="form-help" id="ann-image-msg" role="status" hidden></p>
    </div>
    <style>
        .ann-images, .ann-image-previews { display: flex; flex-wrap: wrap; gap: var(--spacing-12); margin-bottom: var(--spacing-12); }
        .ann-image { width: 140px; }
        .ann-image img, .ann-image-previews img { width: 140px; height: 100px; object-fit: cover; border-radius: var(--border-radius-md); border: 1px solid var(--color-border); display: block; margin-bottom: 4px; }
        .ann-image-opt { display: flex; gap: 6px; align-items: center; font-weight: normal; font-size: var(--font-size-small); cursor: pointer; margin: 0; }
        .ann-image.is-removed img { opacity: 0.35; }
        .ann-image-msg-bad { color: var(--color-danger); }
    </style>
    <script>
        (function () {
            var box = document.getElementById('announcement-images');
            var input = document.getElementById('images');
            var previews = document.getElementById('ann-image-previews');
            var msg = document.getElementById('ann-image-msg');
            var max = parseInt(box.dataset.max, 10);
            var postMax = parseInt(box.dataset.postMax, 10);

            function keptCount() {
                var total = box.querySelectorAll('.ann-image').length;
                var removed = box.querySelectorAll('[data-ann-remove]:checked').length;
                return total - removed;
            }

            // Thumbnails of the newly chosen files + a count / size warning.
            // UX only: controller.php enforces the real limits.
            function refresh() {
                previews.innerHTML = '';
                var files = Array.prototype.slice.call(input.files || []);
                var bytes = 0;
                files.forEach(function (f) {
                    bytes += f.size;
                    if (!f.type || f.type.indexOf('image/') !== 0) { return; }
                    var img = document.createElement('img');
                    img.alt = 'New image';
                    img.src = URL.createObjectURL(f);
                    previews.appendChild(img);
                });
                var problems = [];
                if (keptCount() + files.length > max) {
                    problems.push('That is more than ' + max + ' images in total. Remove some or pick fewer.');
                }
                if (bytes > postMax) {
                    problems.push('The selected files are too large to save in one go (' + Math.floor(postMax / 1048576) + 'MB total).');
                }
                msg.hidden = problems.length === 0;
                msg.className = 'form-help ann-image-msg-bad';
                msg.textContent = problems.join(' ');
            }

            input.addEventListener('change', refresh);
            box.addEventListener('change', function (e) {
                if (e.target.matches && e.target.matches('[data-ann-remove]')) {
                    e.target.closest('.ann-image').classList.toggle('is-removed', e.target.checked);
                    refresh();
                }
            });
        })();
    </script>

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
