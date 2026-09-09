<?php
/**
 * =====================================================================
 * ANNOUNCEMENT FORM PARTIAL — modules/admin/announcements/_form.php
 * =====================================================================
 * Shared by form.php (add + edit modes). Fields: announcement_title,
 * announcement_desc, file_name (optional JPG/PNG/WebP image — typically
 * an infographic). initImagePreview() in assets/js/ui.js renders a
 * thumbnail of the picked file before the form is saved.
 * =====================================================================
 */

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
        <label for="announcement_desc">Details *</label>
        <textarea
            id="announcement_desc"
            name="announcement_desc"
            class="form-input"
            rows="8"
            required
        ><?= esc($old['announcement_desc'] ?? $announcement['announcement_desc'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
        <label for="file_name">Image / infographic (optional)</label>
        <p class="text-muted"><small>JPG, PNG or WebP, up to <?= (int) (MAX_UPLOAD_SIZE / 1024 / 1024) ?>MB. Residents see it on the announcements grid and full-size when they open the post — a portrait infographic works well.</small></p>
        <?php if (!empty($announcement['file_name'])): ?>
            <div>
                <img src="<?= esc(BASE_URL . '/uploads/' . $announcement['file_name']) ?>" alt="Current image" style="max-width:280px;display:block;margin-bottom:6px;border-radius:6px;">
                <p><small>Uploading a new file will replace this.</small></p>
            </div>
        <?php endif; ?>
        <input type="file" id="file_name" name="file_name" class="form-input" accept="image/jpeg,image/png,image/webp" data-image-preview>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save Announcement</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>
