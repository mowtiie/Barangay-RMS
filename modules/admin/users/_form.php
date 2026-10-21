<?php
/**
 * Shared by form.php (add and edit). The caller sets $roles (id => access_name from the user_access
 * table) and $is_edit.
 */

$old = $old ?? [];
$errors = $errors ?? [];
$user = $user ?? [];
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

<form method="post" action="<?= esc($form_action) ?>" data-warn-unsaved enctype="multipart/form-data" id="user-form" class="form-grid">
    <?= csrf_input() ?>

    <div class="form-group">
        <label for="fname">First Name *</label>
        <input
            type="text"
            id="fname"
            name="fname"
            class="form-input"
            value="<?= esc($old['fname'] ?? $user['fname'] ?? '') ?>"
            required
        >
    </div>

    <div class="form-group">
        <label for="mname">Middle Name</label>
        <input
            type="text"
            id="mname"
            name="mname"
            class="form-input"
            value="<?= esc($old['mname'] ?? $user['mname'] ?? '') ?>"
        >
    </div>

    <div class="form-group">
        <label for="lname">Last Name *</label>
        <input
            type="text"
            id="lname"
            name="lname"
            class="form-input"
            value="<?= esc($old['lname'] ?? $user['lname'] ?? '') ?>"
            required
        >
    </div>

    <div class="form-group">
        <label for="email">Email *</label>
        <input
            type="email"
            id="email"
            name="email"
            class="form-input"
            value="<?= esc($old['email'] ?? $user['email'] ?? '') ?>"
            required
        >
    </div>

    <div class="form-group">
        <label for="username">Username *</label>
        <input
            type="text"
            id="username"
            name="username"
            class="form-input"
            value="<?= esc($old['username'] ?? $user['username'] ?? '') ?>"
            minlength="4"
            required
        >
        <small class="text-muted">At least 4 characters.</small>
    </div>

    <div class="form-group">
        <label for="contact_no">Contact Number</label>
        <input
            type="text"
            id="contact_no"
            name="contact_no"
            class="form-input"
            value="<?= esc($old['contact_no'] ?? $user['contact_no'] ?? '') ?>"
        >
    </div>

    <div class="form-group">
        <label for="profile_pic">Photo</label>
        <?php if (!empty($user['profile_pic'])): ?>
            <div><img src="<?= esc(BASE_URL . '/uploads/' . $user['profile_pic']) ?>" alt="Current photo" style="max-width:150px;display:block;border-radius:6px;margin-bottom:6px;"></div>
            <p><small>Uploading a new file will replace this.</small></p>
        <?php endif; ?>
        <input type="file" id="profile_pic" name="profile_pic" class="form-input" accept="image/jpeg,image/png,image/webp" data-image-preview>
        <small class="text-muted">JPG, PNG or WebP, up to <?= (int) (MAX_UPLOAD_SIZE / 1024 / 1024) ?>MB. Shown on this account's navbar chip and profile page.</small>
    </div>

    <div class="form-group">
        <label for="password"><?= $is_edit ? 'Reset password (optional)' : 'Temporary password *' ?></label>
        <input
            type="password"
            id="password"
            name="password"
            class="form-input"
            minlength="<?= INPUT_PASSWORD_MIN ?>"
            autocomplete="new-password"
            <?= $is_edit ? '' : 'required' ?>
        >
        <small class="text-muted"><?= $is_edit
            ? 'Leave blank to keep the current password. A new one is temporary: the person must change it at their next login.'
            : INPUT_PASSWORD_MIN . ' to ' . INPUT_PASSWORD_MAX . ' characters, with an uppercase letter, a lowercase letter, a number and a symbol. The person must choose their own at first login. Hand it over privately, never in a group chat.' ?></small>
    </div>

    <div class="form-group">
        <label for="password_confirm">Confirm Password<?= $is_edit ? '' : ' *' ?></label>
        <input
            type="password"
            id="password_confirm"
            name="password_confirm"
            class="form-input"
            minlength="<?= INPUT_PASSWORD_MIN ?>"
            autocomplete="new-password"
            <?= $is_edit ? '' : 'required' ?>
        >
    </div>

    <?php $is_self = $is_edit && (int) ($user['id'] ?? 0) === (int) $_SESSION['user_id']; ?>
    <div class="form-group">
        <label for="user_access">Role *</label>
        <?php if ($is_self): ?>
            <input type="hidden" name="user_access" value="<?= (int) $user['user_access'] ?>">
        <?php endif; ?>
        <select id="user_access" <?= $is_self ? 'disabled' : 'name="user_access"' ?> class="form-select" required>
            <option value="">-- Select Role --</option>
            <?php foreach ($roles as $role_id => $role_name): ?>
                <option value="<?= (int)$role_id ?>" <?= (string)($old['user_access'] ?? $user['user_access'] ?? '') === (string)$role_id ? 'selected' : '' ?>>
                    <?= esc($role_name) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if ($is_self): ?>
            <small class="text-muted">You cannot change your own role. Another System Administrator can.</small>
        <?php endif; ?>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save User</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<script>
document.getElementById('user-form').addEventListener('submit', function (e) {
    var password = document.getElementById('password').value;
    var confirm = document.getElementById('password_confirm').value;

    // Blank + blank is allowed on edit (means "keep current password").
    if (password === '' && confirm === '') {
        return;
    }
    if (password !== confirm) {
        e.preventDefault();
        alert('Password and confirmation do not match.');
        return;
    }
    if (password.length < <?= INPUT_PASSWORD_MIN ?>) {
        e.preventDefault();
        alert('Password must be at least <?= INPUT_PASSWORD_MIN ?> characters.');
    }
});
</script>
