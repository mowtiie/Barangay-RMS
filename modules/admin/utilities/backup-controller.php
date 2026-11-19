<?php
/**
 * Module 2.8.3. POST-only, CSRF-checked, System Administrator only (require_role). Backup and restore use only the built-in key
 * (.env BACKUP_ENCRYPTION_KEY), never a passphrase the Administrator knows. Two actions: backup
 * (a fresh dump using the backend backup_method() picked) and restore (an uploaded .sql.enc file: it first
 * backs up the CURRENT database as a safety net and refuses to proceed if that fails, then overwrites
 * the live database). Restore is the most destructive action in the app, so it also needs an explicit
 * confirmation checkbox.
 * The schedule action saves the interval and retention to barangay_settings (not in the approved data dictionary, confirm with adviser).
 * Each run gets a backup_logs row (file_name, action, method) and the usual log_activity() row.
 * GOTCHA (expected, not a bug): backup_logs is itself a table in the database being backed up or
 * restored. A backup can never contain its own log row (written after the dump closes), and a restore
 * replaces backup_logs with the snapshot's, so after a restore the visible history can jump backward.
 * The restore's own row is inserted fresh right after, and every backup FILE stays on disk regardless;
 * backup-restore.php renders a note about this.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/backup-helper.php';

require_role([ROLE_ADMIN]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/utilities/backup-restore.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'backup':
        handle_backup();
        break;
    case 'restore':
        handle_restore();
        break;
    case 'schedule':
        handle_schedule();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function backup_redirect(string $message, string $type): void
{
    redirect(BASE_URL . '/modules/admin/utilities/backup-restore.php', $message, $type);
}

function record_backup_log(PDO $pdo, string $action, string $method, string $file_name): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO backup_logs (file_name, action, method, created_by, date_created) VALUES (?, ?, ?, ?, NOW())'
    );
    $stmt->execute([$file_name, $action, $method, (int) $_SESSION['user_id']]);
}

function handle_backup(): void
{
    global $pdo;

    // App key only: a passphrase the Administrator chose would let them decrypt every resident record offline, which the
    // IT-only role must not reach (CLAUDE.md, RA 10173).
    $key = backup_encryption_key();
    if ($key === null) {
        backup_redirect('No backup key is configured yet (.env\'s BACKUP_ENCRYPTION_KEY). Set one first.', 'error');
    }

    $result = backup_run($pdo, BACKUP_ENC_MODE_APP_KEY, $key);

    if (!$result['ok']) {
        log_activity((int) $_SESSION['user_id'], 'Backup attempt FAILED (method: ' . $result['method'] . '): ' . $result['error']);
        backup_redirect('Backup failed: ' . $result['error'], 'error');
    }

    record_backup_log($pdo, 'Backup', $result['method'], $result['file_name']);
    log_activity((int) $_SESSION['user_id'], "Created backup {$result['file_name']} (method: {$result['method']})");

    backup_redirect("Backup created: {$result['file_name']} (using {$result['method']}).", 'success');
}

function handle_schedule(): void
{
    global $pdo;

    $interval = (string) ($_POST['interval_hours'] ?? '');
    $retain = (string) ($_POST['retain_count'] ?? '');
    $current_hours = backup_auto_interval_hours();
    $current_choice = $current_hours === null ? '0' : rtrim(rtrim(number_format($current_hours, 1, '.', ''), '0'), '.');

    // The current value is always accepted back (it may come from .env and not be in the list), so saving only
    // the retention does not force a change to the interval.
    if (!isset(BACKUP_SCHEDULE_CHOICES[$interval]) && $interval !== $current_choice) {
        backup_redirect('Choose how often backups should run from the list.', 'error');
    }
    if (!ctype_digit($retain) || (int) $retain < BACKUP_RETAIN_MIN || (int) $retain > BACKUP_RETAIN_MAX) {
        backup_redirect('Keep between ' . BACKUP_RETAIN_MIN . ' and ' . BACKUP_RETAIN_MAX . ' scheduled backups.', 'error');
    }

    $old_label = backup_schedule_label($current_hours);
    $old_retain = backup_auto_retain_count();
    $new_hours = (float) $interval > 0 ? (float) $interval : null;
    $new_label = backup_schedule_label($new_hours);

    $upsert = $pdo->prepare(
        'INSERT INTO barangay_settings (setting_key, setting_value, date_modified, modified_by)
         VALUES (?, ?, NOW(), ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), date_modified = NOW(), modified_by = VALUES(modified_by)'
    );
    $staff_id = (int) $_SESSION['user_id'];
    $changes = [];

    $pdo->beginTransaction();
    try {
        if ($new_label !== $old_label) {
            $upsert->execute(['backup_interval_hours', $interval, $staff_id]);
            $changes[] = "how often from \"{$old_label}\" to \"{$new_label}\"";
        }
        if ((int) $retain !== $old_retain) {
            $upsert->execute(['backup_retain_count', (string) (int) $retain, $staff_id]);
            $changes[] = "scheduled backups to keep from {$old_retain} to " . (int) $retain;
        }
        foreach ($changes as $c) {
            log_activity($staff_id, 'Backup schedule changed: ' . $c);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('Backup schedule save failed: ' . $e->getMessage());
        backup_redirect('The schedule could not be saved. Try again.', 'error');
    }

    backup_redirect($changes === [] ? 'The schedule is unchanged.' : 'Backup schedule saved.', 'success');
}

function handle_restore(): void
{
    global $pdo;

    if (($_POST['confirm_restore'] ?? '') !== '1') {
        backup_redirect('Please check the confirmation box to proceed with a restore.', 'error');
    }

    $file = $_FILES['restore_file'] ?? null;
    if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        backup_redirect('Choose an encrypted backup file to restore from.', 'error');
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        backup_redirect('Upload failed (error code ' . $file['error'] . ').', 'error');
    }
    if ($file['size'] > BACKUP_MAX_UPLOAD_SIZE) {
        backup_redirect('File is too large (max ' . (int) (BACKUP_MAX_UPLOAD_SIZE / 1024 / 1024) . 'MB).', 'error');
    }
    if (!str_ends_with(strtolower($file['name']), '.sql.enc')) {
        backup_redirect('Only .sql.enc encrypted backup files can be restored.', 'error');
    }

    // Only a file encrypted under this server's key: the GCM tag proves the server wrote it. A passphrase file could be built
    // by hand with any SQL in it, and restoring it would run that SQL against the live database.
    if (backup_peek_encryption_mode($file['tmp_name']) !== BACKUP_ENC_MODE_APP_KEY) {
        backup_redirect('Only backups made by this system with its built-in key can be restored. Restore cancelled.', 'error');
    }
    $restore_passphrase = backup_encryption_key();
    if ($restore_passphrase === null) {
        backup_redirect('BACKUP_ENCRYPTION_KEY is not configured on this server, so this backup cannot be restored.', 'error');
    }

    // The automatic pre-restore safety backup (below) always uses the
    // app-wide key, no second passphrase prompt on top of the restore
    // file's own. If that key isn't configured, refuse the whole restore
    // up front rather than proceed with no safety net.
    $safety_key = backup_encryption_key();
    if ($safety_key === null) {
        backup_redirect('Cannot proceed: no app-wide backup key is configured (.env\'s BACKUP_ENCRYPTION_KEY), so the automatic pre-restore safety backup cannot be encrypted. Set that key first.', 'error');
    }

    // Retain the upload under a name WE generate, never trust/reuse
    // the uploader-supplied filename, same rule handle_image_upload()
    // and handle_id_document_upload() already follow in includes/helpers.php.
    $stored_name = backup_new_filename('restore-upload');
    $stored_path = backup_storage_dir() . '/' . $stored_name;
    if (!move_uploaded_file($file['tmp_name'], $stored_path)) {
        backup_redirect('Could not save the uploaded file.', 'error');
    }

    // Decrypt-check EARLY, before touching the live database at all. A
    // wrong passphrase should fail loud and safe right here, not after
    // we've already taken the safety backup and started overwriting data.
    $precheck = backup_decrypt_file($stored_path, $restore_passphrase);
    if (!$precheck['ok']) {
        backup_redirect('Restore cancelled: ' . $precheck['error'], 'error');
    }
    unset($precheck);

    // Safety net: ALWAYS back up the current (about-to-be-overwritten)
    // database first. If this fails, refuse to proceed at all, a
    // restore with no way back is exactly the kind of action worth
    // stopping for rather than pushing through.
    $pre = backup_run($pdo, BACKUP_ENC_MODE_APP_KEY, $safety_key, 'safety-backup');
    if (!$pre['ok']) {
        log_activity((int) $_SESSION['user_id'], 'Pre-restore safety backup FAILED (method: ' . $pre['method'] . '): ' . $pre['error'] . '. Restore NOT attempted.');
        backup_redirect('Restore cancelled: could not take a safety backup first (' . $pre['error'] . '). Nothing was changed.', 'error');
    }
    record_backup_log($pdo, 'Backup', $pre['method'], $pre['file_name']);
    log_activity((int) $_SESSION['user_id'], "Automatic pre-restore safety backup: {$pre['file_name']} (method: {$pre['method']})");

    $result = backup_restore($pdo, $stored_path, $restore_passphrase);
    record_backup_log($pdo, 'Restore', $result['method'], $stored_name);

    if (!$result['ok']) {
        log_activity((int) $_SESSION['user_id'], "Restore from {$stored_name} FAILED (method: {$result['method']}): {$result['error']}");
        backup_redirect(
            "Restore failed: {$result['error']} A safety backup of the pre-restore database was saved as {$pre['file_name']} (app key). Restore from that to recover.",
            'error'
        );
    }

    $count_note = $result['statements_run'] !== null ? " ({$result['statements_run']} statements)" : '';
    log_activity((int) $_SESSION['user_id'], "Restored database from {$stored_name} (method: {$result['method']}){$count_note}");

    backup_redirect("Database restored from {$stored_name} using {$result['method']}{$count_note}.", 'success');
}
