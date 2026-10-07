<?php
/**
 * =====================================================================
 * ANNOUNCEMENTS CONTROLLER  modules/admin/announcements/controller.php
 * =====================================================================
 * MODULE_SPEC.md 1.3  "Barangay Chairman/Secretary post announcements,
 * shown on the resident page." Same CRUD shape as Residents / Officials
 * / Households / Blotters: this is the ONLY file that writes to the
 * `announcements` table, dispatched by ?action= (add / edit / archive),
 * POST-only, CSRF-checked, role-guarded, soft-delete via `archive`.
 *
 * Role: System Administrator (everything), Barangay Chairman, Barangay
 * Secretary. Not BHW (data-collection only).
 *
 * ALERT CHANNELS (2026-10): a new announcement always shows on the portal.
 * The staff member can also tick "Email residents" and/or "SMS residents"
 * on the form; each only reaches residents who turned that channel on
 * in My Profile. Email is queued (includes/announcement-notify.php),
 * SMS goes through send_sms_broadcast_to_residents() in
 * includes/sms-helper.php (logs to `sms_log`). Editing never re-alerts.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/sms-helper.php';
require_once __DIR__ . '/../../../includes/announcement-notify.php';
require_once __DIR__ . '/../../../includes/announcement-images.php';
require_once __DIR__ . '/../../../includes/payment-acknowledgement.php'; // email_process_queue()
require_once __DIR__ . '/../../../includes/html-sanitizer.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/announcements/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('announcements.add');
        handle_add();
        break;
    case 'edit':
        require_permission('announcements.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('announcements.archive');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('announcements.archive');
        bulk_archive_records(
            'announcements',
            ['announcement_title'],
            static fn (array $r) => 'Archived announcement: ' . $r['announcement_title'] . ' (#' . $r['id'] . ')',
            'announcement',
            BASE_URL . '/modules/admin/announcements/index.php'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function validate_announcement_input(array $post): array
{
    $errors = [];
    $data = [];

    $data['announcement_title'] = trim($post['announcement_title'] ?? '');
    // The editor posts HTML (docs/ANNOUNCEMENTS_FORMATTING_PLAN.md)  this
    // is the security boundary: whatever the browser sent is re-parsed and
    // whitelisted here BEFORE it's treated as trusted, storable markup. Never
    // move this sanitize call, and never skip it for any caller of this
    // function.
    $data['announcement_desc'] = sanitize_announcement_html(trim($post['announcement_desc'] ?? ''));

    if ($data['announcement_title'] === '') {
        $errors[] = 'Title is required.';
    } elseif (mb_strlen($data['announcement_title']) > 100) {
        $errors[] = 'Title must be 100 characters or fewer.';
    }

    // An empty editor still posts markup like "<p><br></p>"  check the
    // plain-text content, not the raw (sanitized) HTML string.
    if (trim(strip_tags($data['announcement_desc'])) === '') {
        $errors[] = 'Details are required.';
    } elseif (mb_strlen(strip_tags($data['announcement_desc'])) > 5000) {
        $errors[] = 'Details must be 5000 characters or fewer.';
    }

    return [$errors, $data];
}

function handle_add(): void
{
    global $pdo;

    [$errors, $data] = validate_announcement_input($_POST);

    // Optional images (up to ANNOUNCEMENT_IMAGE_MAX, the first is the
    // cover)  same validation every other upload in this project uses:
    // extension is derived from the real MIME finfo reads out of the
    // bytes, the browser filename is thrown away, /uploads blocks script
    // execution as a second layer. See includes/announcement-images.php.
    $new_paths = [];
    $upload = announcement_images_upload($_FILES['images'] ?? null);
    if (!$upload['ok']) {
        $errors[] = $upload['error'];
    } else {
        $new_paths = $upload['paths'];
        if (count($new_paths) > ANNOUNCEMENT_IMAGE_MAX) {
            $errors[] = 'An announcement can have at most ' . ANNOUNCEMENT_IMAGE_MAX . ' images.';
        }
    }

    if (!empty($errors)) {
        foreach ($new_paths as $p) {
            announcement_image_delete($p); // don't leave this request's uploads orphaned
        }
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/announcements/form.php');
    }
    $image_path = announcement_images_encode($new_paths);

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO announcements (announcement_title, announcement_desc, file_name, posted_by, date_added)
             VALUES (?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['announcement_title'],
            $data['announcement_desc'],
            $image_path,
            (int) $_SESSION['user_id'],
        ]);

        $new_id = (int) $pdo->lastInsertId();

        // Extra alert channels, chosen on the form (the portal is always on).
        // Both are off unless ticked: SMS costs credits, and email is queued
        // for the outbox sender (see includes/announcement-notify.php).
        $send_email = isset($_POST['send_email']);
        $send_sms = isset($_POST['send_sms']) && sms_enabled();

        $channels = ['portal'];
        $notes = [];
        if ($send_email) {
            // The announcement is already saved: an email problem must not
            // report the whole post as failed.
            try {
                $emails_queued = announcement_queue_emails($pdo, $new_id, (int) $_SESSION['user_id']);
                $channels[] = 'email';
                $notes[] = "email queued for $emails_queued resident(s)";
                // Send a first small batch now; cron / page loads send the rest.
                email_process_queue($pdo, 10);
            } catch (PDOException $e) {
                error_log('Queue announcement emails failed: ' . $e->getMessage());
                $notes[] = 'email could not be queued';
            }
        }
        if ($send_sms) {
            $sms_count = send_sms_broadcast_to_residents(
                $pdo,
                BARANGAY_NAME . ' announcement: ' . $data['announcement_title']
            );
            $channels[] = 'SMS';
            $notes[] = "SMS sent to $sms_count resident(s)";
        } elseif (isset($_POST['send_sms'])) {
            $notes[] = 'no SMS sent (SMS is switched off)';
        }

        log_activity(
            (int) $_SESSION['user_id'],
            'Posted announcement: ' . $data['announcement_title'] . " (#$new_id) via " . implode(' + ', $channels)
        );

        redirect(
            BASE_URL . '/modules/admin/announcements/index.php',
            'Announcement posted' . ($notes ? ': ' . implode('; ', $notes) . '.' : ' on the portal.'),
            'success'
        );
    } catch (PDOException $e) {
        foreach ($new_paths as $p) {
            announcement_image_delete($p);
        }
        error_log('Add announcement failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/announcements/form.php');
    }
}

function handle_edit(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing announcement id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM announcements WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Announcement not found or already archived.');
    }

    [$errors, $data] = validate_announcement_input($_POST);

    // Images: start from what is stored (never from posted paths), drop the
    // ones ticked Remove, move the chosen cover to the front, then append any
    // newly uploaded ones.
    $current = announcement_image_paths($existing['file_name']);
    $remove = array_values(array_intersect($current, array_map('strval', (array) ($_POST['remove'] ?? []))));
    $kept = array_values(array_diff($current, $remove));
    $cover = (string) ($_POST['cover'] ?? '');
    if ($cover !== '' && in_array($cover, $kept, true)) {
        $kept = array_merge([$cover], array_values(array_diff($kept, [$cover])));
    }

    $new_paths = [];
    $upload = announcement_images_upload($_FILES['images'] ?? null);
    if (!$upload['ok']) {
        $errors[] = $upload['error'];
    } else {
        $new_paths = $upload['paths'];
        if (count($kept) + count($new_paths) > ANNOUNCEMENT_IMAGE_MAX) {
            $errors[] = 'An announcement can have at most ' . ANNOUNCEMENT_IMAGE_MAX . ' images. Remove some, or pick fewer new ones.';
        }
    }

    if (!empty($errors)) {
        foreach ($new_paths as $p) {
            announcement_image_delete($p);
        }
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/announcements/form.php?id=' . $id);
    }
    $image_path = announcement_images_encode(array_merge($kept, $new_paths));

    try {
        $stmt = $pdo->prepare(
            'UPDATE announcements
             SET announcement_title = ?, announcement_desc = ?, file_name = ?, date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $data['announcement_title'],
            $data['announcement_desc'],
            $image_path,
            $id,
        ]);

        // Removed images are deleted only once the row no longer points at them.
        foreach ($remove as $p) {
            announcement_image_delete($p);
        }

        log_activity(
            (int) $_SESSION['user_id'],
            'Edited announcement: ' . $data['announcement_title'] . " (#$id)"
        );

        redirect(BASE_URL . '/modules/admin/announcements/index.php', 'Announcement updated.', 'success');
    } catch (PDOException $e) {
        foreach ($new_paths as $p) {
            announcement_image_delete($p);
        }
        error_log('Edit announcement failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/announcements/form.php?id=' . $id);
    }
}

function handle_archive(): void
{
    global $pdo;

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing announcement id.');
    }

    $stmt = $pdo->prepare('SELECT announcement_title FROM announcements WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $ann = $stmt->fetch();

    if (!$ann) {
        http_response_code(404);
        die('Announcement not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE announcements SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int) $_SESSION['user_id'],
        'Archived announcement: ' . $ann['announcement_title'] . " (#$id)"
    );

    redirect(BASE_URL . '/modules/admin/announcements/index.php', 'Announcement archived.', 'success');
}
