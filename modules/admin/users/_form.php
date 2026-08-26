<?php
/**
 * =====================================================================
 * SYSTEM USER FORM PARTIAL — modules/admin/users/_form.php
 * =====================================================================
 * Shared by create.php and edit.php. $roles (id => access_name, from
 * the user_access lookup table) and $is_edit must be set by the caller.
 * =====================================================================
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

<div class="card">
    <form method="post" action="<?= esc($form_action) ?>" class="form-group" id="user-form">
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
            <label for="password">Password <?= $is_edit ? '(leave blank to keep current password)' : '*' ?></label>
            <input
                type="password"
                id="password"
                name="password"
                class="form-input"
                minlength="8"
                <?= $is_edit ? '' : 'required' ?>
            >
        </div>

        <div class="form-group">
            <label for="password_confirm">Confirm Password<?= $is_edit ? '' : ' *' ?></label>
            <input
                type="password"
                id="password_confirm"
                name="password_confirm"
                class="form-input"
                minlength="8"
                <?= $is_edit ? '' : 'required' ?>
            >
        </div>

        <div class="form-group">
            <label for="user_access">Role *</label>
            <select id="user_access" name="user_access" class="form-select" required>
                <option value="">-- Select Role --</option>
                <?php foreach ($roles as $role_id => $role_name): ?>
                    <option value="<?= (int)$role_id ?>" <?= (string)($old['user_access'] ?? $user['user_access'] ?? '') === (string)$role_id ? 'selected' : '' ?>>
                        <?= esc($role_name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save User</button>
            <a href="index.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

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
    if (password.length < 8) {
        e.preventDefault();
        alert('Password must be at least 8 characters.');
    }
});
</script>
