<?php
/**
 * =====================================================================
 * RESIDENT REGISTRATION — modules/resident/register.php
 * =====================================================================
 * Creates a resident's portal account (name/contact/email/username/
 * password land in resident_records — see the schema comment on that
 * table for why residents aren't in the staff `users` table).
 *
 * SCOPE NOTE: this is Phase 2 — account creation only. Per
 * docs/MODULE_SPEC.md, a resident must ALSO pass a GPS location check
 * and upload a valid government ID before getting full e-services
 * access; that verification step (and the admin review queue for it)
 * is Phase 6 work and isn't implemented here yet. The account created
 * on this page should be treated as unverified until then.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

$errors = [];
$old = ['firstname' => '', 'lastname' => '', 'email' => '', 'contact_no' => '', 'username' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
    }

    // ---------------------------------------------------------------
    // SERVER-SIDE VALIDATION
    // The registration form also has client-side JS validation (see
    // the <script> below) so users get instant feedback without a
    // round trip — but client-side checks are trivially bypassed
    // (disable JS, use curl, edit the DOM). Every rule enforced here
    // is enforced AGAIN, independently, on the server, because the
    // server is the only copy of this code we actually control.
    // ---------------------------------------------------------------
    $firstname = trim($_POST['firstname'] ?? '');
    $lastname = trim($_POST['lastname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $contact_no = trim($_POST['contact_no'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    $old = compact('firstname', 'lastname', 'email', 'contact_no', 'username');

    if ($firstname === '' || $lastname === '') {
        $errors[] = 'First and last name are required.';
    }
    if (!is_valid_email($email)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($contact_no === '') {
        $errors[] = 'Contact number is required.';
    }
    if (strlen($username) < 4) {
        $errors[] = 'Username must be at least 4 characters.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($password !== $password_confirm) {
        $errors[] = 'Password and confirmation do not match.';
    }

    // Check the username isn't already taken. This is a courtesy check
    // for a friendly error message — the UNIQUE constraint on
    // resident_records.username (see docs/DATABASE_SCHEMA.sql) is the
    // real backstop, since two people could theoretically submit the
    // same username in the split second between this check and the
    // INSERT below (a race condition). We still catch that below.
    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id FROM resident_records WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $errors[] = 'That username is already taken.';
        }
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO resident_records (firstname, lastname, email, contact_no, username, password, date_added)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([
                $firstname,
                $lastname,
                $email,
                $contact_no,
                $username,
                hash_password($password), // never store the plaintext $password itself
            ]);

            // NOTE: can't call log_activity() here — user_logs.user_id
            // is NOT NULL with a foreign key to the STAFF `users` table,
            // and this new account only exists in resident_records.
            // Falling back to PHP's error log until/unless the adviser
            // wants user_logs (or a parallel table) to also track
            // resident-initiated actions. See the GOTCHA note on
            // log_activity() in includes/helpers.php.
            error_log('New resident registration: username=' . $username . ', resident_records.id=' . $pdo->lastInsertId());

            header('Location: register.php?success=1');
            exit;
        } catch (PDOException $e) {
            // Catches the race-condition case above (two simultaneous
            // signups with the same username both pass the SELECT
            // check, then the UNIQUE constraint rejects the second
            // INSERT) plus any other DB-level failure.
            error_log('Resident registration failed: ' . $e->getMessage());
            $errors[] = 'Registration failed. Please try again.';
        }
    }
}

$success = isset($_GET['success']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Resident Registration — Barangay Balibago Portal</title>
</head>
<body>
    <h1>Create Your Resident Account</h1>

    <p><em>Note: after creating your account you'll still need to complete GPS location verification
    and upload a valid government ID before you get full access to e-services. That step is coming soon.</em></p>

    <?php if ($success): ?>
        <p style="color:green;">Account created. You can now log in once the resident login page is available.</p>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <ul style="color:red;">
            <?php foreach ($errors as $err): ?>
                <li><?= esc($err) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" action="register.php" id="register-form">
        <?= csrf_input() ?>

        <label for="firstname">First Name</label>
        <input type="text" id="firstname" name="firstname" value="<?= esc($old['firstname']) ?>" required>

        <label for="lastname">Last Name</label>
        <input type="text" id="lastname" name="lastname" value="<?= esc($old['lastname']) ?>" required>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= esc($old['email']) ?>" required>

        <label for="contact_no">Contact Number</label>
        <input type="text" id="contact_no" name="contact_no" value="<?= esc($old['contact_no']) ?>" required>

        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= esc($old['username']) ?>" minlength="4" required>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" minlength="8" required>

        <label for="password_confirm">Confirm Password</label>
        <input type="password" id="password_confirm" name="password_confirm" minlength="8" required>

        <button type="submit">Register</button>
    </form>

    <script>
        // Client-side check ONLY for instant feedback — the server
        // (register.php above) re-checks everything independently and
        // is the actual source of truth. Never trust this alone.
        document.getElementById('register-form').addEventListener('submit', function (e) {
            var password = document.getElementById('password').value;
            var confirm = document.getElementById('password_confirm').value;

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
</body>
</html>
