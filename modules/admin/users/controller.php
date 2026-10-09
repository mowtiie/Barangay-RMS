<?php
/**
 * =====================================================================
 * SYSTEM USERS CONTROLLER  modules/admin/users/controller.php
 * =====================================================================
 * Same dispatch pattern as Residents/Officials/Households/Blotters:
 * add/edit/archive via ?action=. This module manages the STAFF `users`
 * table only (System Administrator, Barangay Chairman, Barangay
 * Secretary, Barangay Health Worker)  Resident accounts live in
 * resident_records and are NOT managed here (see validate_user_input()
 * below for why "Resident" isn't a selectable role in this form).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/input-validation.php'; // shared name / contact rules (2026-10)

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
        // Never archive your own account in a bulk sweep  same guard as
        // handle_archive(), applied by skipping the id before the write.
        bulk_archive_records(
            'users',
            [],
            static fn (array $r) => 'Archived user #' . $r['id'],
            'user',
            BASE_URL . '/modules/admin/users/index.php',
            static fn (int $id) => $id === (int)$_SESSION['user_id']
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/**
 * Validates the fields shared by add and edit. Password rules differ
 * between the two (required on add, optional on edit) so those are
 * checked separately by each handler, not here.
 *
 * @param int|null $exclude_id when editing, this user's own id  so the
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
    if (strlen($data['username']) < 4) {
        $errors[] = 'Username must be at least 4 characters.';
    }

    // user_access must be a real row in the lookup table. That table
    // only holds the 4 STAFF roles (System Administrator, Barangay
    // Chairman, Barangay Secretary, Barangay Health Worker)  it does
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
    // the INSERT/UPDATE below  see the same pattern in register.php).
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
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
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
            'INSERT INTO users (fname, lname, mname, email, username, contact_no, password, user_access, profile_pic, added_by, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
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

        redirect(BASE_URL . '/modules/admin/users/index.php', 'User added successfully.', 'success');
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

    // Password is OPTIONAL on edit: blank means "keep the current hash".
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';
    $new_hash = null;
    if ($password !== '' || $password_confirm !== '') {
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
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
                $by_self ? 'you (in System Users)' : 'the System Administrator');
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
    $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        http_response_code(404);
        die('User not found or already archived.');
    }

    $n = trusted_devices_revoke_all($pdo, 'staff', $id);
    log_activity((int)$_SESSION['user_id'], "Signed out {$n} remembered device(s) of user #$id");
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
    // account  the resulting account has no way to log back in and
    // undo it (there's no other System Administrator session to fix
    // this from), so this is a correctness safeguard, not a policy
    // choice that needs to be optional.
    if ($id === (int)$_SESSION['user_id']) {
        redirect(BASE_URL . '/modules/admin/users/index.php', 'You cannot archive your own account while logged in.', 'error');
    }

    $stmt = $pdo->prepare('SELECT fname, lname FROM users WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    if (!$user) {
        http_response_code(404);
        die('User not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE users SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        "Archived user #$id"
    );

    redirect(BASE_URL . '/modules/admin/users/index.php', 'User archived.', 'success');
}
