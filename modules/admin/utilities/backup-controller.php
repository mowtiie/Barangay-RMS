<?php
/**
 * =====================================================================
 * BACKUP & RESTORE CONTROLLER  modules/admin/utilities/backup-controller.php
 * =====================================================================
 * Module 2.8.3 (Phase 12B). POST-only, CSRF-checked, Admin-only  same
 * shape as every other admin controller (dispatch on ?action=, one
 * handler function per action).
 *
 * Two actions:
 *   backup   create a fresh dump using whichever backend
 *             includes/backup-helper.php's backup_method() picked.
 *   restore  take an uploaded .sql file, first back up the CURRENT
 *             database as a safety net (so a bad restore is always
 *             recoverable), then overwrite the live database with it.
 *             This is by far the most destructive action anywhere in
 *             this app, so it requires an explicit confirmation
 *             checkbox on top of the usual CSRF+POST+role gate, and
 *             refuses to proceed at all if the safety backup fails.
 *
 * Every run of either action gets a row in backup_logs (file_name,
 * action, method) AND the usual log_activity() row in user_logs 
 * backup_logs is the purpose-built "backup/restore history" view,
 * user_logs is the general audit trail (surfaced through the Audit
 * Trail report) that every state-changing action already writes to.
 *
 * GOTCHA (verified while testing this phase, not a bug): backup_logs is
 * itself a table IN the database being backed up/restored. A backup can
 * never contain the log row describing itself (that row is written
 * AFTER the dump file is already closed), and a restore replaces
 * backup_logs' own contents with whatever the restored snapshot had 
 * so after a restore, the visible history can jump backward to match
 * that snapshot. The restore action's own log row is always inserted
 * fresh immediately after, and every backup FILE stays on disk exactly
 * where it was regardless of what backup_logs currently shows  see the
 * note rendered on backup-restore.php above the history table.
 * =====================================================================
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

    $key_mode = ($_POST['backup_key_mode'] ?? '') === 'passphrase'
        ? BACKUP_ENC_MODE_PASSPHRASE
        : BACKUP_ENC_MODE_APP_KEY;

    if ($key_mode === BACKUP_ENC_MODE_PASSPHRASE) {
        $passphrase = (string) ($_POST['backup_passphrase'] ?? '');
        $passphrase_confirm = (string) ($_POST['backup_passphrase_confirm'] ?? '');

        if (strlen($passphrase) < 8) {
            backup_redirect('Passphrase must be at least 8 characters.', 'error');
        }
        if ($passphrase !== $passphrase_confirm) {
            backup_redirect('Passphrase and confirmation do not match.', 'error');
        }
    } else {
        $passphrase = backup_encryption_key();
        if ($passphrase === null) {
            backup_redirect('No app-wide backup key is configured yet (.env\'s BACKUP_ENCRYPTION_KEY). Set one, or choose "Set a custom passphrase" instead.', 'error');
        }
    }

    $result = backup_run($pdo, $key_mode, $passphrase);

    if (!$result['ok']) {
        log_activity((int) $_SESSION['user_id'], 'Backup attempt FAILED (method: ' . $result['method'] . '): ' . $result['error']);
        backup_redirect('Backup failed: ' . $result['error'], 'error');
    }

    record_backup_log($pdo, 'Backup', $result['method'], $result['file_name']);
    log_activity((int) $_SESSION['user_id'], "Created backup {$result['file_name']} (method: {$result['method']})");

    backup_redirect("Backup created: {$result['file_name']} (using {$result['method']}).", 'success');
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

    // Which key this specific file needs is recorded IN the file (the
    // mode byte backup_encrypt_file() wrote)  peek it before asking for
    // anything, so we know whether a typed passphrase is even required
    // for this particular upload, rather than making the Admin guess or
    // always filling in a field that might not apply.
    $file_mode = backup_peek_encryption_mode($file['tmp_name']);
    if ($file_mode === null) {
        backup_redirect("That file doesn't look like one of this app's encrypted backups  restore cancelled.", 'error');
    }

    if ($file_mode === BACKUP_ENC_MODE_PASSPHRASE) {
        // No confirm field: this is unlocking something that already
        // exists, like a login password, not creating something new. A
        // typo just fails cleanly (see the decrypt precheck below), it
        // can't silently corrupt anything.
        $restore_passphrase = (string) ($_POST['restore_passphrase'] ?? '');
        if ($restore_passphrase === '') {
            backup_redirect('This backup was encrypted with a custom passphrase  enter it to restore.', 'error');
        }
    } else {
        $restore_passphrase = backup_encryption_key();
        if ($restore_passphrase === null) {
            backup_redirect('This backup used the app-wide key, but BACKUP_ENCRYPTION_KEY is not configured on this server. Cannot restore it.', 'error');
        }
    }

    // The automatic pre-restore safety backup (below) always uses the
    // app-wide key  no second passphrase prompt on top of the restore
    // file's own. If that key isn't configured, refuse the whole restore
    // up front rather than proceed with no safety net.
    $safety_key = backup_encryption_key();
    if ($safety_key === null) {
        backup_redirect('Cannot proceed: no app-wide backup key is configured (.env\'s BACKUP_ENCRYPTION_KEY), so the automatic pre-restore safety backup cannot be encrypted. Set that key first.', 'error');
    }

    // Retain the upload under a name WE generate  never trust/reuse
    // the uploader-supplied filename, same rule handle_image_upload()
    // and handle_id_document_upload() already follow in includes/helpers.php.
    $stored_name = backup_new_filename('restore-upload');
    $stored_path = backup_storage_dir() . '/' . $stored_name;
    if (!move_uploaded_file($file['tmp_name'], $stored_path)) {
        backup_redirect('Could not save the uploaded file.', 'error');
    }

    // Decrypt-check EARLY, before touching the live database at all. A
    // wrong passphrase should fail loud and safe right here  not after
    // we've already taken the safety backup and started overwriting data.
    $precheck = backup_decrypt_file($stored_path, $restore_passphrase);
    if (!$precheck['ok']) {
        backup_redirect('Restore cancelled: ' . $precheck['error'], 'error');
    }
    unset($precheck);

    // Safety net: ALWAYS back up the current (about-to-be-overwritten)
    // database first. If this fails, refuse to proceed at all  a
    // restore with no way back is exactly the kind of action worth
    // stopping for rather than pushing through.
    $pre = backup_run($pdo, BACKUP_ENC_MODE_APP_KEY, $safety_key, 'safety-backup');
    if (!$pre['ok']) {
        log_activity((int) $_SESSION['user_id'], 'Pre-restore safety backup FAILED (method: ' . $pre['method'] . '): ' . $pre['error'] . '  restore NOT attempted.');
        backup_redirect('Restore cancelled: could not take a safety backup first (' . $pre['error'] . '). Nothing was changed.', 'error');
    }
    record_backup_log($pdo, 'Backup', $pre['method'], $pre['file_name']);
    log_activity((int) $_SESSION['user_id'], "Automatic pre-restore safety backup: {$pre['file_name']} (method: {$pre['method']})");

    $result = backup_restore($pdo, $stored_path, $restore_passphrase);
    record_backup_log($pdo, 'Restore', $result['method'], $stored_name);

    if (!$result['ok']) {
        log_activity((int) $_SESSION['user_id'], "Restore from {$stored_name} FAILED (method: {$result['method']}): {$result['error']}");
        backup_redirect(
            "Restore failed: {$result['error']} A safety backup of the pre-restore database was saved as {$pre['file_name']} (app key)  restore from that to recover.",
            'error'
        );
    }

    $count_note = $result['statements_run'] !== null ? " ({$result['statements_run']} statements)" : '';
    log_activity((int) $_SESSION['user_id'], "Restored database from {$stored_name} (method: {$result['method']}){$count_note}");

    backup_redirect("Database restored from {$stored_name} using {$result['method']}{$count_note}.", 'success');
}
