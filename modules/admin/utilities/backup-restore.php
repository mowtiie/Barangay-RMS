<?php
/**
 * =====================================================================
 * BACKUP & RESTORE  modules/admin/utilities/backup-restore.php
 * =====================================================================
 * Module 2.8.3 (Phase 12B). MODULE_SPEC.md: "Administrator triggers a
 * database export ... and can restore from a backup file if needed.
 * Record each backup event in backup_logs." Both actions POST to
 * backup-controller.php?action=backup|restore, same shape as every
 * other admin module. Admin only, per CLAUDE.md's role table.
 *
 * The one thing this page has that no other admin page needs: a
 * visible "Using: X" badge (includes/backup-helper.php's
 * backup_method()) so it's obvious at a glance which backend  real
 * mysqldump, or the pure-PHP fallback  is actually going to run,
 * without digging into logs or .env.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/backup-helper.php';

require_role([ROLE_ADMIN]);

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;

$total = (int) $pdo->query('SELECT COUNT(*) FROM backup_logs')->fetchColumn();
$total_pages = max(1, (int) ceil($total / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$stmt = $pdo->prepare(
    "SELECT b.id, b.file_name, b.action, b.method, b.date_created, u.fname, u.lname
     FROM backup_logs b
     LEFT JOIN users u ON b.created_by = u.id
     ORDER BY b.date_created DESC, b.id DESC
     LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$history = $stmt->fetchAll();

$backup_dir = backup_storage_dir();
$method = backup_method();
$app_key_configured = backup_encryption_key() !== null;
$auto_interval_hours = backup_auto_interval_hours();
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup &amp; Restore  Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('backup_restore'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Backup &amp; Restore</h1>
                    <p class="text-muted">Database export, import, and restore history.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <div class="card-row">
                    <div class="card">
                        <div class="card-header"><h2><?= nav_icon('backup_restore') ?>Create Backup</h2></div>
                        <div class="card-body">
                            <p class="text-muted">Exports the full database to an encrypted backup file stored on the server and listed below.</p>

                            <div class="backup-method-status">
                                <span class="badge" style="background-color:<?= $method === 'mysqldump' ? 'var(--color-success)' : 'var(--color-warning)' ?>;">
                                    Using: <?= esc(backup_method_label()) ?>
                                </span>
                                <span class="text-muted">
                                    <?php if ($method === 'mysqldump'): ?>
                                        <code>shell_exec()</code> and the <code>mysqldump</code>/<code>mysql</code> binaries are available  backups use the standard mysqldump-based flow.
                                    <?php else: ?>
                                        <code>shell_exec()</code> is unavailable (or the mysqldump/mysql binaries couldn't be found), a common restriction on shared PHP hosting  backups fall back to a pure-PHP export/import via PDO. Restore uses the same method automatically.
                                    <?php endif; ?>
                                </span>
                            </div>

                            <div class="backup-method-status">
                                <span class="badge" style="background-color:<?= $auto_interval_hours !== null ? 'var(--color-success)' : 'var(--color-text-light)' ?>;">
                                    Scheduled backups: <?= $auto_interval_hours !== null ? 'On' : 'Off' ?>
                                </span>
                                <span class="text-muted">
                                    <?php if ($auto_interval_hours !== null): ?>
                                        Runs automatically (app's built-in key) when it's been at least <?= esc(rtrim(rtrim(number_format($auto_interval_hours, 1), '0'), '.')) ?> hour(s) since the last backup of any kind, checked during staff logins. Keeps the most recent <?= (int) backup_auto_retain_count() ?> scheduled backups; older ones are pruned automatically. Manual backups are never affected.
                                    <?php else: ?>
                                        Set .env's <code>BACKUP_AUTO_INTERVAL_HOURS</code> to turn this on &mdash; useful so a backup still happens even if nobody remembers to click "Backup Now."
                                    <?php endif; ?>
                                </span>
                            </div>

                            <form method="post" action="backup-controller.php?action=backup" id="backup-form">
                                <?= csrf_input() ?>

                                <div class="form-group">
                                    <label class="option-card">
                                        <input type="radio" name="backup_key_mode" value="app_key" id="mode-app-key" <?= $app_key_configured ? 'checked' : 'disabled' ?>>
                                        <span class="option-card-title">Use the app's built-in key<?= $app_key_configured ? '' : ' (not configured &mdash; see .env)' ?></span>
                                        <span class="option-card-desc">No extra step, restorable automatically. Protects the file itself, not against someone with full access to this server.</span>
                                    </label>
                                    <label class="option-card">
                                        <input type="radio" name="backup_key_mode" value="passphrase" id="mode-passphrase" <?= $app_key_configured ? '' : 'checked' ?>>
                                        <span class="option-card-title">Set a custom passphrase for this backup</span>
                                        <span class="option-card-desc">Never stored anywhere in this app &mdash; safe even against a full server compromise, but there is no recovery if it's lost.</span>
                                    </label>
                                </div>

                                <fieldset id="fs-passphrase" style="border:1px solid var(--color-border);padding:var(--spacing-16);margin-bottom:var(--spacing-16);">
                                    <legend>Custom passphrase</legend>
                                    <div class="form-group">
                                        <label for="backup_passphrase">Passphrase *</label>
                                        <p class="text-muted"><small>Encrypts this backup. It is never stored anywhere in this app &mdash; write it down somewhere safe. If it's lost, this backup cannot be recovered, by anyone, ever.</small></p>
                                        <input type="password" id="backup_passphrase" name="backup_passphrase" class="form-input" minlength="8">
                                    </div>
                                    <div class="form-group">
                                        <label for="backup_passphrase_confirm">Confirm Passphrase *</label>
                                        <input type="password" id="backup_passphrase_confirm" name="backup_passphrase_confirm" class="form-input" minlength="8">
                                    </div>
                                </fieldset>

                                <button type="submit" class="btn btn-primary">Backup Now</button>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h2><?= nav_icon('backup_restore') ?>Restore from Backup</h2></div>
                        <div class="card-body">
                            <?php if (!$app_key_configured): ?>
                                <p class="alert alert-error">
                                    <strong>Restore is unavailable.</strong> The app's built-in key isn't configured yet (.env's <code>BACKUP_ENCRYPTION_KEY</code>) &mdash; the automatic pre-restore safety backup needs it. Set that key first.
                                </p>
                            <?php endif; ?>
                            <p class="alert alert-warning">
                                This OVERWRITES all current data with the contents of the uploaded file.
                                A safety backup of the current database is taken automatically first
                                (encrypted with the app's built-in key, so it needs no extra passphrase
                                here), but this cannot be undone from within the app once it starts
                                only from that safety backup.
                            </p>
                            <form method="post" action="backup-controller.php?action=restore" enctype="multipart/form-data">
                                <?= csrf_input() ?>
                                <div class="form-group">
                                    <label for="restore_file">.sql.enc backup file</label>
                                    <input type="file" id="restore_file" name="restore_file" class="form-input" accept=".sql.enc" required <?= $app_key_configured ? '' : 'disabled' ?>>
                                </div>
                                <div class="form-group">
                                    <label for="restore_passphrase">Passphrase</label>
                                    <p class="text-muted"><small>Only needed if this specific backup used a custom passphrase (check the "Key" column in the history table below). Leave blank if it used the app's built-in key.</small></p>
                                    <input type="password" id="restore_passphrase" name="restore_passphrase" class="form-input" <?= $app_key_configured ? '' : 'disabled' ?>>
                                </div>
                                <div class="form-group">
                                    <label style="display:flex; align-items:center; gap:8px; font-weight:normal;">
                                        <input type="checkbox" name="confirm_restore" value="1" required <?= $app_key_configured ? '' : 'disabled' ?>>
                                        I understand this replaces all current data.
                                    </label>
                                </div>
                                <button type="submit" class="btn btn-danger" data-confirm="This will overwrite the entire database with the uploaded file. A safety backup is taken first, but continue?" <?= $app_key_configured ? '' : 'disabled' ?>>Restore Now</button>
                            </form>
                        </div>
                    </div>
                </div>

                <p class="text-muted">
                    History below. Note: a restore replaces the ENTIRE database, including this
                    history table itself  after restoring, older entries may reappear or disappear
                    to match the restored snapshot. The restore action is always logged again
                    immediately afterward, and every backup file listed below stays on disk
                    regardless of what this table currently shows.
                </p>

                <?php render_list_toolbar([
                    'single' => [
                        ['label' => 'Download', 'href' => 'backup-download.php?file={id}', 'class' => 'btn-primary'],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <th>Date</th>
                                <th>Action</th>
                                <th>Method</th>
                                <th>Key</th>
                                <th>File</th>
                                <th>By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($history)): ?>
                                <tr><td colspan="7" class="text-center">No backups yet  click "Backup Now" above to create the first one.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($history as $h): ?>
                                <?php
                                $file_on_disk = is_file($backup_dir . '/' . $h['file_name']);
                                $key_label = $file_on_disk ? backup_encryption_mode_label(backup_peek_encryption_mode($backup_dir . '/' . $h['file_name'])) : '';
                                $is_automatic = str_starts_with($h['file_name'], 'auto-backup-');
                                $is_safety = str_starts_with($h['file_name'], 'safety-backup-');
                                ?>
                                <tr>
                                    <?= render_select_td($h['file_name'], $file_on_disk) ?>
                                    <td><?= esc(format_date($h['date_created'], 'M d, Y g:i A')) ?></td>
                                    <td>
                                        <span class="badge" style="background-color:<?= $h['action'] === 'Restore' ? 'var(--color-danger)' : 'var(--color-primary)' ?>;">
                                            <?= esc($h['action']) ?>
                                        </span>
                                        <?php if ($is_automatic): ?><span class="text-muted"><small>(scheduled)</small></span><?php endif; ?>
                                        <?php if ($is_safety): ?><span class="text-muted"><small>(pre-restore safety copy)</small></span><?php endif; ?>
                                    </td>
                                    <td><?= esc($h['method']) ?></td>
                                    <td><?= esc($key_label) ?></td>
                                    <td>
                                        <code><?= esc($h['file_name']) ?></code>
                                        <?php if (!$file_on_disk): ?><span class="text-muted">  file removed</span><?php endif; ?>
                                    </td>
                                    <td><?= esc(trim(($h['fname'] ?? '') . ' ' . ($h['lname'] ?? '')) ?: 'Unknown') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="text-center mt-24">
                        <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                            <?php if ($p === $page): ?>
                                <strong class="btn btn-secondary" style="cursor:default;"><?= $p ?></strong>
                            <?php else: ?>
                                <a href="?page=<?= $p ?>" class="btn btn-secondary"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <script>
        // Show the custom-passphrase fields only when that mode is chosen.
        // The server (handle_backup) re-validates regardless of this.
        (function () {
            var modePassphrase = document.getElementById('mode-passphrase');
            var modeAppKey = document.getElementById('mode-app-key');
            var fsPassphrase = document.getElementById('fs-passphrase');
            var passField = document.getElementById('backup_passphrase');
            var confirmField = document.getElementById('backup_passphrase_confirm');

            function sync() {
                var usePassphrase = modePassphrase.checked;
                fsPassphrase.hidden = !usePassphrase;
                passField.required = usePassphrase;
                confirmField.required = usePassphrase;
            }
            modePassphrase.addEventListener('change', sync);
            modeAppKey.addEventListener('change', sync);
            sync();

            document.getElementById('backup-form').addEventListener('submit', function (e) {
                if (modePassphrase.checked && passField.value !== confirmField.value) {
                    e.preventDefault();
                    alert('Passphrase and confirmation do not match.');
                }
            });
        })();
    </script>
</body>
</html>
