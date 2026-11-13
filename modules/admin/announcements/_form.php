<?php
/**
 * Shared by form.php (add and edit). Up to 6 optional JPG/PNG/WebP images, stored in
 * announcements.file_name (includes/announcement-images.php). On edit, existing images can be removed
 * or made the cover. A new announcement also gets the "Alert residents" email / SMS checkboxes;
 * editing never re-alerts.
 */

require_once __DIR__ . '/../../../includes/html-sanitizer.php';
require_once __DIR__ . '/../../../includes/announcement-images.php';
require_once __DIR__ . '/../../../includes/announcement-display.php';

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

<div class="ann-form-layout">
<form method="post" action="<?= esc($form_action) ?>" data-warn-unsaved enctype="multipart/form-data" id="announcement-form">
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
             handling), initAnnouncementEditor() reads it once via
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

        <label class="ann-drop" for="images" id="ann-drop">
            <strong>Drag photos here, or choose files</strong>
            <small>JPG, PNG or WebP. The first one is the cover.</small>
        </label>
        <input type="file" id="images" name="images[]" class="ann-drop__input" multiple accept="image/jpeg,image/png,image/webp">
        <div class="ann-image-previews" id="ann-image-previews"></div>
        <p class="form-help" id="ann-image-msg" role="status" hidden></p>
    </div>
    <style>
        .ann-images, .ann-image-previews { display: flex; flex-wrap: wrap; gap: var(--spacing-12); margin-bottom: var(--spacing-12); }
        .ann-image, .ann-new { width: 140px; position: relative; }
        .ann-image img, .ann-image-previews img { width: 140px; height: 100px; object-fit: cover; border-radius: var(--border-radius-md); border: 1px solid var(--color-border); display: block; margin-bottom: 4px; }
        .ann-cover-badge { position: absolute; top: 6px; left: 6px; padding: 1px 8px; border-radius: 999px; background: rgba(0, 0, 0, 0.7); color: #fff; font-size: 12px; font-weight: var(--font-weight-bold); }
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
                var firstIsCover = keptCount() === 0;
                files.forEach(function (f, i) {
                    bytes += f.size;
                    if (!f.type || f.type.indexOf('image/') !== 0) { return; }
                    var tile = document.createElement('div');
                    tile.className = 'ann-new';
                    var img = document.createElement('img');
                    img.alt = 'New image';
                    img.src = URL.createObjectURL(f);
                    tile.appendChild(img);
                    if (i === 0 && firstIsCover) {
                        var badge = document.createElement('span');
                        badge.className = 'ann-cover-badge';
                        badge.textContent = 'Cover';
                        tile.appendChild(badge);
                    }
                    previews.appendChild(tile);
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

            var drop = document.getElementById('ann-drop');
            ['dragenter', 'dragover'].forEach(function (name) {
                drop.addEventListener(name, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
            });
            ['dragleave', 'drop'].forEach(function (name) {
                drop.addEventListener(name, function () { drop.classList.remove('is-over'); });
            });
            drop.addEventListener('drop', function (e) {
                e.preventDefault();
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                    input.files = e.dataTransfer.files;
                    refresh();
                }
            });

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
                <input type="checkbox" name="send_email" value="1" data-ann-channel="email" data-count="<?= (int) $channel_counts['email'] ?>" <?= isset($old['send_email']) ? 'checked' : '' ?>>
                <span>
                    <strong>Email</strong> &middot; <?= (int) $channel_counts['email'] ?> resident<?= $channel_counts['email'] === 1 ? '' : 's' ?>
                    <small class="text-muted">Free. Sends the full announcement.</small>
                </span>
            </label>

            <label class="check-row">
                <input type="checkbox" name="send_sms" value="1" data-ann-channel="text message" data-count="<?= (int) $channel_counts['sms'] ?>" <?= isset($old['send_sms']) && $sms_on ? 'checked' : '' ?> <?= $sms_on ? '' : 'disabled' ?>>
                <span>
                    <strong>SMS</strong> &middot; <?= (int) $channel_counts['sms'] ?> resident<?= $channel_counts['sms'] === 1 ? '' : 's' ?>
                    <small class="text-muted"><?= $sms_on ? 'Uses SMS credits. Keep it for urgent notices.' : 'SMS is switched off.' ?></small>
                </span>
            </label>
        </fieldset>
        <style>
            .announcement-channels { border: 1px solid var(--color-border); border-radius: var(--border-radius-md); padding: var(--spacing-16); }
            .announcement-channels legend { font-size: var(--font-size-large); font-weight: var(--font-weight-bold); padding: 0 var(--spacing-8); }
            .announcement-channels .check-row { display: flex; gap: var(--spacing-8); align-items: flex-start; font-weight: normal; cursor: pointer; margin-top: var(--spacing-12); }
            .announcement-channels .check-row input { margin-top: 4px; }
            .announcement-channels small { display: block; }
        </style>
    <?php endif; ?>

    <div class="form-actions">
        <?php if (empty($editing)): ?>
            <button type="submit" class="btn btn-primary" id="ann-save" data-confirm="" data-confirm-when="[data-ann-confirm]" data-confirm-title="Alert residents?" data-confirm-label="Post and alert residents">Save Announcement</button>
        <?php else: ?>
            <button type="submit" class="btn btn-primary" id="ann-save">Save Announcement</button>
        <?php endif; ?>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<aside class="ann-preview" aria-label="Preview of the announcement card">
    <h2 class="ann-preview__title">How residents will see it</h2>
    <div class="announcement-card">
        <div class="announcement-card-mediawrap" id="pv-media" hidden>
            <img class="announcement-card-media" id="pv-img" src="" alt="">
            <?= announcement_date_badge($announcement['date_added'] ?? date('Y-m-d')) ?>
        </div>
        <div class="announcement-card-strip" id="pv-strip">
            <?= announcement_date_badge($announcement['date_added'] ?? date('Y-m-d')) ?>
            <svg class="announcement-card-strip__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/></svg>
        </div>
        <div class="announcement-card-body">
            <h2 id="pv-title" class="is-placeholder">Your title</h2>
            <p class="announcement-card-excerpt" id="pv-excerpt">What you write appears here.</p>
            <span class="announcement-card-more" aria-hidden="true">Read more &rarr;</span>
        </div>
    </div>
    <p class="text-muted"><small>This is the card on the announcements page. Opening it shows the full text and every photo.</small></p>
</aside>
</div>

<script>
    (function () {
        var form = document.getElementById('announcement-form');
        var title = document.getElementById('announcement_title');
        var pvTitle = document.getElementById('pv-title');
        var pvExcerpt = document.getElementById('pv-excerpt');
        var pvMedia = document.getElementById('pv-media');
        var pvStrip = document.getElementById('pv-strip');
        var pvImg = document.getElementById('pv-img');
        var box = document.getElementById('announcement-images');
        var input = document.getElementById('images');
        var save = document.getElementById('ann-save');
        var boxes = Array.prototype.slice.call(form.querySelectorAll('[data-ann-channel]'));
        var lastFile = null;
        var lastUrl = '';

        function editorText() {
            var ed = document.querySelector('#announcement-editor .ql-editor');
            return ed ? (ed.innerText || ed.textContent || '').replace(/\s+/g, ' ').trim() : '';
        }

        function coverSrc() {
            var kept = Array.prototype.slice.call(box.querySelectorAll('.ann-image')).filter(function (t) {
                return !t.querySelector('[data-ann-remove]').checked;
            });
            if (kept.length) {
                var chosen = kept.filter(function (t) { return t.querySelector('input[name="cover"]').checked; })[0] || kept[0];
                return chosen.querySelector('img').src;
            }
            var f = input.files && input.files[0];
            if (f && f.type && f.type.indexOf('image/') === 0) {
                if (f !== lastFile) {
                    lastFile = f;
                    lastUrl = URL.createObjectURL(f);
                }
                return lastUrl;
            }
            return '';
        }

        function confirmText() {
            var parts = boxes.filter(function (b) { return b.checked && (parseInt(b.dataset.count, 10) || 0) > 0; }).map(function (b) {
                var n = parseInt(b.dataset.count, 10);
                return (b.dataset.annChannel === 'email' ? 'email ' : 'text ') + n + ' resident' + (n === 1 ? '' : 's');
            });
            return parts.length ? 'Saving will post this announcement and ' + parts.join(' and ') + ' who turned that channel on. Messages that are sent cannot be taken back.' : '';
        }

        function update() {
            var t = title.value.trim();
            pvTitle.textContent = t !== '' ? t : 'Your title';
            pvTitle.classList.toggle('is-placeholder', t === '');
            var text = editorText();
            pvExcerpt.textContent = text === '' ? 'What you write appears here.' : (text.length > 160 ? text.slice(0, 160) + '…' : text);
            var src = coverSrc();
            pvMedia.hidden = src === '';
            pvStrip.hidden = src !== '';
            if (src !== '' && pvImg.getAttribute('src') !== src) { pvImg.src = src; }

            var msg = confirmText();
            if (save && save.hasAttribute('data-confirm-when')) {
                if (msg !== '' && t !== '' && text !== '') {
                    form.setAttribute('data-ann-confirm', '');
                    save.setAttribute('data-confirm', msg);
                } else {
                    form.removeAttribute('data-ann-confirm');
                }
            }
        }

        title.addEventListener('input', update);
        form.addEventListener('change', update);
        setInterval(update, 400);
        update();
    })();
</script>
