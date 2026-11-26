<?php
/**
 * Manages the STAFF `users` table only. Resident accounts live in resident_records and are not managed
 * here, which is why "Resident" is not a selectable role (see validate_user_input()).
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/input-validation.php'; // shared name / contact rules (2026-10)
require_once __DIR__ . '/../../../includes/staff-accounts.php';  // last-admin count, Chairman notices, password setup (2026-10)

require_role([ROLE_ADMIN]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/users/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        handle_add();
        break;
    case 'edit':
        handle_edit();
        break;
    case 'archive':
        handle_archive();
        break;
    case 'revoke_devices':
        handle_revoke_devices();
        break;
    case 'bulk_archive':
        handle_bulk_archive();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function role_name_of(int $role_id): string {
    global $pdo;
    $stmt = $pdo->prepare('SELECT access_name FROM user_access WHERE id = ?');
    $stmt->execute([$role_id]);
    return (string) $stmt->fetchColumn();
}

/**
 * Archive the ticked accounts, except yourself and the last active administrator, and tell the Chairman.
 */
function handle_bulk_archive(): void {
    global $pdo;
    $me = (int)$_SESSION['user_id'];
    $remaining_admins = staff_active_admin_count($pdo);
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), static fn ($n) => $n > 0)));

    $targets = [];
    if ($ids) {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.fname, u.lname, a.access_name FROM users u JOIN user_access a ON a.id = u.user_access
             WHERE u.archive IS NULL AND u.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY u.id'
        );
        $stmt->execute($ids);
        $targets = $stmt->fetchAll();
    }

    $skip = [];
    foreach ($targets as $t) {
        if ((int)$t['id'] === $me) {
            $skip[(int)$t['id']] = true;
        } elseif ($t['access_name'] === ROLE_ADMIN) {
            if ($remaining_admins <= 1) {
                $skip[(int)$t['id']] = true;
            } else {
                $remaining_admins--;
            }
        }
    }

    $archived = array_values(array_filter($targets, static fn ($t) => !isset($skip[(int)$t['id']])));
    if ($archived) {
        staff_notify_chairmen($pdo, $me, 'archived ' . count($archived) . ' staff account' . (count($archived) === 1 ? '' : 's'),
            implode(', ', array_map('staff_account_label', $archived)));
    }

    bulk_archive_records(
        'users',
        [],
        static fn (array $r) => 'Archived user #' . $r['id'],
        'user',
        BASE_URL . '/modules/admin/users/index.php',
        static fn (int $id) => isset($skip[$id])
    );
}

/**
 * Validates the fields shared by add and edit. Password rules differ
 * between the two (required on add, optional on edit) so those are
 * checked separately by each handler, not here.
 *
 * @param int|null $exclude_id when editing, this user's own id, so the
 *        username/email uniqueness check doesn't flag the user against
 *        themselves.
 * @return array{0: string[], 1: array} [errors, cleaned $data]
 */
function validate_user_input(array $post, ?int $exclude_id = null): array {
    global $pdo;
    $errors = [];
    $data = [];

    $data['fname'] = trim($post['fname'] ?? '');
    $data['mname'] = trim($post['mname'] ?? '') ?: null;
    $data['lname'] = trim($post['lname'] ?? '');
    $data['email'] = trim($post['email'] ?? '');
    $data['username'] = trim($post['username'] ?? '');
    $data['contact_no'] = trim($post['contact_no'] ?? '') ?: null;
    $data['user_access'] = ($post['user_access'] ?? '') !== '' ? (int)$post['user_access'] : null;

    // Same shared rules the Resident Records form uses (includes/input-validation.php).
    foreach ([
        input_name_error('First name', $data['fname']),
        input_name_error('Middle name', $data['mname'], false),
        input_name_error('Last name', $data['lname']),
    ] as $problem) {
        if ($problem !== null) {
            $errors[] = $problem;
        }
    }
    [$contact_error, $contact] = input_contact_check($data['contact_no']);
    if ($contact_error !== null) {
        $errors[] = $contact_error;
    } else {
        $data['contact_no'] = $contact;
    }
    if (!is_valid_email($data['email'])) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($username_problem = input_username_error($data['username'])) {
        $errors[] = $username_problem;
    }

    // user_access must be a real row in the lookup table. That table
    // only holds the 4 STAFF roles (System Administrator, Barangay
    // Chairman, Barangay Secretary, Barangay Health Worker), it does
    // NOT include 'Resident'. Residents get their own portal account in
    // resident_records (see Phase 2), not a row in this staff `users`
    // table, so "Resident" is intentionally not a selectable role here.
    if ($data['user_access'] === null) {
        $errors[] = 'Please select a role.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM user_access WHERE id = ?');
        $stmt->execute([$data['user_access']]);
        if (!$stmt->fetch()) {
            $errors[] = 'Invalid role selected.';
        }
    }

    // Friendly uniqueness checks (UNIQUE constraints in the schema are
    // the real backstop against a race condition between this check and
    // the INSERT/UPDATE below, see the same pattern in register.php).
    if ($data['username'] !== '') {
        $sql = 'SELECT id FROM users WHERE username = ?';
        $params = [$data['username']];
        if ($exclude_id !== null) {
            $sql .= ' AND id != ?';
            $params[] = $exclude_id;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->fetch()) {
            $errors[] = 'That username is already taken.';
        }
    }

    if ($data['email'] !== '') {
        $sql = 'SELECT id FROM users WHERE email = ?';
        $params = [$data['email']];
        if ($exclude_id !== null) {
            $sql .= ' AND id != ?';
            $params[] = $exclude_id;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->fetch()) {
            $errors[] = 'That email is already in use.';
        }
    }

    return [$errors, $data];
}

function handle_add(): void {
    global $pdo;

    [$errors, $data] = validate_user_input($_POST);

    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';
    // A temporary password: the person must choose their own at their first login (users.must_change_password).
    if ($password_problem = input_password_error($password, trim($_POST['username'] ?? ''))) {
        $errors[] = $password_problem;
    }
    if ($password !== $password_confirm) {
        $errors[] = 'Password and confirmation do not match.';
    }

    // Optional, same pattern as the officials/announcements image fields:
    // handle_image_upload() already treats "no file chosen" as ok=true,
    // path=null, so this is a no-op when the field is left blank.
    $profile_pic = null;
    if (!empty($_FILES['profile_pic']['name'])) {
        $upload = handle_image_upload($_FILES['profile_pic'], 'user-pics', ['image/jpeg', 'image/png', 'image/webp']);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $profile_pic = $upload['path'];
        }
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/users/form.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (fname, lname, mname, email, username, contact_no, password, user_access, must_change_password, profile_pic, added_by, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['fname'],
            $data['lname'],
            $data['mname'],
            $data['email'],
            $data['username'],
            $data['contact_no'],
            hash_password($password),
            $data['user_access'],
            $profile_pic,
            (int)$_SESSION['user_id'],
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            "Added user #$new_id"
        );

        $new_user = ['fname' => $data['fname'], 'lname' => $data['lname'], 'access_name' => role_name_of((int)$data['user_access'])];
        staff_notify_chairmen($pdo, (int)$_SESSION['user_id'], 'created a staff account with a temporary password', staff_account_label($new_user), $data['email']);

        redirect(BASE_URL . '/modules/admin/users/index.php', 'User added. They must choose their own password at first login, so hand over the temporary one privately.', 'success');
    } catch (PDOException $e) {
        error_log('Add user failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/users/form.php');
    }
}

function handle_edit(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing user id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('User not found or already archived.');
    }

    [$errors, $data] = validate_user_input($_POST, $id);

    // The system must always keep an administrator, and nobody changes their own role.
    $old_role_name = role_name_of((int)$existing['user_access']);
    $new_role_name = role_name_of((int)$data['user_access']);
    if ($old_role_name !== $new_role_name) {
        if ($id === (int)$_SESSION['user_id']) {
            $errors[] = 'You cannot change your own role. Ask another System Administrator.';
        } elseif ($old_role_name === ROLE_ADMIN && staff_active_admin_count($pdo, $id) === 0) {
            $errors[] = 'This is the last active System Administrator, so its role cannot be changed. Keep or add another administrator first.';
        }
    }

    // Password is OPTIONAL on edit: blank means "keep the current hash".
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';
    $new_hash = null;
    if ($password !== '' || $password_confirm !== '') {
        if ($password_problem = input_password_error($password, trim($_POST['username'] ?? ''))) {
            $errors[] = $password_problem;
        }
        if ($password !== $password_confirm) {
            $errors[] = 'Password and confirmation do not match.';
        }
        if (empty($errors)) {
            $new_hash = hash_password($password);
        }
    }

    // Same "blank keeps the current file" rule as the password above.
    $profile_pic = $existing['profile_pic'];
    if (!empty($_FILES['profile_pic']['name'])) {
        $upload = handle_image_upload($_FILES['profile_pic'], 'user-pics', ['image/jpeg', 'image/png', 'image/webp']);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $profile_pic = $upload['path'];
        }
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/users/form.php?id=' . $id);
    }

    $password_to_store = $new_hash ?? $existing['password'];
    $role_changed = (int)$existing['user_access'] !== (int)$data['user_access'];

    try {
        $stmt = $pdo->prepare(
            'UPDATE users SET fname = ?, lname = ?, mname = ?, email = ?, username = ?, contact_no = ?,
                password = ?, user_access = ?, profile_pic = ?, modified_by = ?, date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $data['fname'],
            $data['lname'],
            $data['mname'],
            $data['email'],
            $data['username'],
            $data['contact_no'],
            $password_to_store,
            $data['user_access'],
            $profile_pic,
            (int)$_SESSION['user_id'],
            $id,
        ]);

        // A password the administrator typed is temporary, except on your own account (you chose it).
        if ($new_hash !== null && $id !== (int)$_SESSION['user_id']) {
            $pdo->prepare('UPDATE users SET must_change_password = 1 WHERE id = ?')->execute([$id]);
        }

        log_activity(
            (int)$_SESSION['user_id'],
            "Edited user #$id"
        );

        // docs/plans/OTP_PLAN.md §8a: changing someone's email / number /
        // password would otherwise let the System Administrator redirect
        // that person's login codes to themselves. So: tell the OLD email,
        // sign out their remembered devices, and log it plainly for the
        // Chairman's Audit Trail review.
        $email_changed = strcasecmp((string) $existing['email'], (string) $data['email']) !== 0;
        $changed = array_keys(array_filter([
            'email address' => $email_changed,
            'mobile number' => (string) $existing['contact_no'] !== (string) $data['contact_no'],
            'password'      => $new_hash !== null,
        ]));
        if ($changed) {
            $by_self = $id === (int) $_SESSION['user_id'];
            otp_login_details_changed($pdo, 'staff', $id, $existing['email'], $email_changed, $changed,
                $by_self ? 'you (in Staff Accounts)' : 'the System Administrator');
            log_activity(
                (int)$_SESSION['user_id'],
                'Changed login details (' . implode(', ', $changed) . ") of user #$id; remembered devices signed out"
            );
        }

        if ($role_changed) {
            $stmt = $pdo->prepare('SELECT access_name FROM user_access WHERE id = ?');
            $stmt->execute([$data['user_access']]);
            $new_role_name = $stmt->fetchColumn();
            log_activity(
                (int)$_SESSION['user_id'],
                "Changed role to $new_role_name for user #$id"
            );
        }

        $label = staff_account_label(['fname' => $data['fname'], 'lname' => $data['lname'], 'access_name' => $new_role_name]);
        if ($role_changed) {
            staff_notify_chairmen($pdo, (int)$_SESSION['user_id'], 'changed the role of a staff account', $label . ', was ' . $old_role_name, $existing['email']);
        }
        if ($new_hash !== null) {
            staff_notify_chairmen($pdo, (int)$_SESSION['user_id'], 'set a temporary password for a staff account', $label, $existing['email']);
        }
        if ($email_changed) {
            staff_notify_chairmen($pdo, (int)$_SESSION['user_id'], 'changed the email address of a staff account', $label, $existing['email']);
        }

        redirect(BASE_URL . '/modules/admin/users/index.php', 'User updated successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Edit user failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/users/form.php?id=' . $id);
    }
}

/** Sign out every remembered device of a staff account (docs/plans/OTP_PLAN.md). */
function handle_revoke_devices(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT u.fname, u.lname, a.access_name FROM users u JOIN user_access a ON a.id = u.user_access WHERE u.id = ? AND u.archive IS NULL');
    $stmt->execute([$id]);
    $account = $stmt->fetch();
    if (!$account) {
        http_response_code(404);
        die('User not found or already archived.');
    }

    $n = trusted_devices_revoke_all($pdo, 'staff', $id);
    log_activity((int)$_SESSION['user_id'], "Logged out {$n} remembered device(s) of user #$id");
    staff_notify_chairmen($pdo, (int)$_SESSION['user_id'], 'signed out the remembered devices of a staff account', staff_account_label($account));
    redirect(BASE_URL . '/modules/admin/users/index.php', "Signed out {$n} remembered device" . ($n === 1 ? '' : 's') . '.', 'success');
}


function handle_archive(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing user id.');
    }

    // Guard against the sole logged-in admin archiving their own
    // account, the resulting account has no way to log back in and
    // undo it (there's no other System Administrator session to fix
    // this from), so this is a correctness safeguard, not a policy
    // choice that needs to be optional.
    if ($id === (int)$_SESSION['user_id']) {
        redirect(BASE_URL . '/modules/admin/users/index.php', 'You cannot archive your own account while logged in.', 'error');
    }

    $stmt = $pdo->prepare('SELECT u.fname, u.lname, a.access_name FROM users u JOIN user_access a ON a.id = u.user_access WHERE u.id = ? AND u.archive IS NULL');
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    if (!$user) {
        http_response_code(404);
        die('User not found or already archived.');
    }
    if ($user['access_name'] === ROLE_ADMIN && staff_active_admin_count($pdo, $id) === 0) {
        redirect(BASE_URL . '/modules/admin/users/index.php', 'This is the last active System Administrator, so it cannot be archived. Keep or add another administrator first.', 'error');
    }

    $stmt = $pdo->prepare('UPDATE users SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        "Archived user #$id"
    );
    staff_notify_chairmen($pdo, (int)$_SESSION['user_id'], 'archived a staff account', staff_account_label($user));

    redirect(BASE_URL . '/modules/admin/users/index.php', 'User archived.', 'success');
}
