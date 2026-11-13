<?php
/**
 * Module 2.8.3, Administrator only. Both actions POST to backup-controller.php. The one thing special
 * here is the visible "Using: X" badge from backup_method(), so it is obvious whether real mysqldump
 * or the PHP fallback will run.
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
    "SELECT b.id, b.file_name, b.action, b.method, b.date_created, u.fname, u.mname, u.lname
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

// The status strip: is the newest backup recent enough, and when is the next one due.
$last = $pdo->query("SELECT file_name, date_created FROM backup_logs WHERE action = 'Backup' ORDER BY date_created DESC, id DESC LIMIT 1")->fetch();
$saved_count = (int) $pdo->query("SELECT COUNT(*) FROM backup_logs WHERE action = 'Backup'")->fetchColumn();
$last_ts = $last ? strtotime((string) $last['date_created']) : null;
$ago = static function (int $ts): string {
    $s = max(0, time() - $ts);
    if ($s < 3600) {
        $n = max(1, (int) round($s / 60));
        return $n . ' minute' . ($n === 1 ? '' : 's') . ' ago';
    }
    if ($s < 86400) {
        $n = (int) round($s / 3600);
        return $n . ' hour' . ($n === 1 ? '' : 's') . ' ago';
    }
    $n = (int) round($s / 86400);
    return $n . ' day' . ($n === 1 ? '' : 's') . ' ago';
};
$stale_after_hours = $auto_interval_hours !== null ? $auto_interval_hours * 1.5 : 168;
if (!$app_key_configured || $last_ts === null) {
    $health = 'bad';
} elseif ((time() - $last_ts) / 3600 > $stale_after_hours) {
    $health = 'warn';
} else {
    $health = 'ok';
}
$last_kind = '';
if ($last) {
    $last_kind = str_starts_with($last['file_name'], 'auto-backup-') ? 'scheduled'
        : (str_starts_with($last['file_name'], 'safety-backup-') ? 'pre-restore safety copy' : 'manual');
}
$next_due = null;
if ($auto_interval_hours !== null && $last_ts !== null) {
    $next_due = $last_ts + (int) round($auto_interval_hours * 3600);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup &amp; Restore | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('backup_restore'); ?>

            <div class="main-content">
                <div class="page-header page-header--with-action">
                    <div>
                        <h1>Backup &amp; Restore</h1>
                        <p class="text-muted">Database export, import, and restore history.</p>
                    </div>
                    <form method="post" action="backup-controller.php?action=backup" id="backup-form">
                        <?= csrf_input() ?>
                        <button type="submit" class="btn btn-primary" <?= $app_key_configured ? '' : 'disabled' ?>>Backup Now</button>
                    </form>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <section class="backup-status backup-status--<?= $health ?>" aria-label="Backup status">
                    <div class="backup-status__head">
                        <span class="backup-status__icon" aria-hidden="true">
                            <?php if ($health === 'ok'): ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg>
                            <?php else: ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path></svg>
                            <?php endif; ?>
                        </span>
                        <div>
                            <?php if (!$app_key_configured): ?>
                                <p class="backup-status__title">Backups are unavailable</p>
                                <p class="backup-status__sub">The built-in key is not configured yet (.env's <code>BACKUP_ENCRYPTION_KEY</code>). Set it, then press Backup Now.</p>
                            <?php elseif ($last_ts === null): ?>
                                <p class="backup-status__title">No backup has been made yet</p>
                                <p class="backup-status__sub">Press Backup Now to make the first one.</p>
                            <?php elseif ($health === 'warn'): ?>
                                <p class="backup-status__title">The last backup is getting old</p>
                                <p class="backup-status__sub">Last backup <?= esc(format_date($last['date_created'], 'M d, Y g:i A')) ?> (<?= esc($ago($last_ts)) ?>, <?= esc($last_kind) ?>). Press Backup Now.</p>
                            <?php else: ?>
                                <p class="backup-status__title">Backups are up to date</p>
                                <p class="backup-status__sub">Last backup <?= esc(format_date($last['date_created'], 'M d, Y g:i A')) ?> (<?= esc($ago($last_ts)) ?>, <?= esc($last_kind) ?>).</p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <dl class="backup-status__facts">
                        <div>
                            <dt>Schedule</dt>
                            <dd><?= $auto_interval_hours !== null ? 'Every ' . esc(rtrim(rtrim(number_format($auto_interval_hours, 1), '0'), '.')) . ' hours' : 'Off' ?></dd>
                        </div>
                        <div>
                            <dt>Next backup</dt>
                            <dd><?php if ($next_due === null): ?>Manual only<?php elseif ($next_due <= time()): ?>Due now<?php else: ?><?= esc(date('M d, g:i A', $next_due)) ?><?php endif; ?></dd>
                        </div>
                        <div>
                            <dt>Backups listed</dt>
                            <dd><?= (int) $saved_count ?></dd>
                        </div>
                        <div>
                            <dt>Method</dt>
                            <dd><?= esc(backup_method_label()) ?></dd>
                        </div>
                    </dl>
                </section>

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
                                        <code>shell_exec()</code> and the <code>mysqldump</code>/<code>mysql</code> binaries are available, so backups use the standard mysqldump-based flow.
                                    <?php else: ?>
                                        <code>shell_exec()</code> is unavailable (or the mysqldump/mysql binaries couldn't be found), a common restriction on shared PHP hosting, so backups fall back to a pure-PHP export/import via PDO. Restore uses the same method automatically.
                                    <?php endif; ?>
                                </span>
                            </div>

                            <div class="backup-method-status">
                                <span class="badge" style="background-color:<?= $auto_interval_hours !== null ? 'var(--color-success)' : 'var(--color-text-light)' ?>;">
                                    Scheduled backups: <?= $auto_interval_hours !== null ? 'On' : 'Off' ?>
                                </span>
                                <span class="text-muted">
                                    <?php if ($auto_interval_hours !== null): ?>
                                        Runs automatically (app's built-in key) when it's been at least <?= esc(rtrim(rtrim(number_format($auto_interval_hours, 1), '0'), '.')) ?> hour(s) since the last backup of any kind &mdash; checked by the server's cron job if one is configured (see the deployment guide), and as a fallback, whenever a staff member logs in. Keeps the most recent <?= (int) backup_auto_retain_count() ?> scheduled backups; older ones are pruned automatically. Manual backups are never affected.
                                    <?php else: ?>
                                        Set .env's <code>BACKUP_AUTO_INTERVAL_HOURS</code> to turn this on &mdash; useful so a backup still happens even if nobody remembers to click "Backup Now."
                                    <?php endif; ?>
                                </span>
                            </div>

                            <p class="text-muted"><small>Backups are encrypted with the system's built-in key. Only this server can open or restore them, so a downloaded copy is unreadable on its own. Press <strong>Backup Now</strong> at the top of the page to make one.</small></p>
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
                                A safety backup of the current database is taken automatically first,
                                but this cannot be undone from within the app once it starts, only
                                from that safety backup. Only backups made by this system can be restored.
                            </p>
                            <form method="post" action="backup-controller.php?action=restore" enctype="multipart/form-data">
                                <?= csrf_input() ?>
                                <div class="form-group">
                                    <label for="restore_file">.sql.enc backup file</label>
                                    <input type="file" id="restore_file" name="restore_file" class="form-input" accept=".sql.enc" required <?= $app_key_configured ? '' : 'disabled' ?>>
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
                    history table itself. After restoring, older entries may reappear or disappear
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
                                <th>By First</th>
                                <th>By Middle</th>
                                <th>By Last</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($history)): ?>
                                <tr><td colspan="9" class="text-center">No backups yet. Click "Backup Now" above to create the first one.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($history as $h): ?>
                                <?php
                                $file_on_disk = is_file($backup_dir . '/' . $h['file_name']);
                                $file_mode = $file_on_disk ? backup_peek_encryption_mode($backup_dir . '/' . $h['file_name']) : null;
                                $key_label = $file_on_disk ? backup_encryption_mode_label($file_mode) : '';
                                $downloadable = $file_mode === BACKUP_ENC_MODE_APP_KEY;
                                $is_automatic = str_starts_with($h['file_name'], 'auto-backup-');
                                $is_safety = str_starts_with($h['file_name'], 'safety-backup-');
                                ?>
                                <tr>
                                    <?= render_select_td($h['file_name'], $downloadable) ?>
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
                                    <td><?= esc($h['fname'] ?? 'Unknown') ?></td>
                                    <td><?= esc($h['mname'] ?? '') ?></td>
                                    <td><?= esc($h['lname'] ?? '') ?></td>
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
</body>
</html>
