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
$schedule_choices = BACKUP_SCHEDULE_CHOICES;
$schedule_selected = $auto_interval_hours === null ? '0' : rtrim(rtrim(number_format($auto_interval_hours, 1, '.', ''), '0'), '.');
if (!isset($schedule_choices[$schedule_selected])) {
    $schedule_choices[$schedule_selected] = backup_schedule_label($auto_interval_hours);
}
$schedule_from_env = backup_saved_setting('backup_interval_hours') === null;
$scheduled_on_disk = count(glob($backup_dir . '/auto-backup-*.sql.enc') ?: []);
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
                            <dt>Next backup</dt>
                            <dd><?php if ($next_due === null): ?>Manual only<?php elseif ($next_due <= time()): ?>Due now<?php else: ?><?= esc(date('M d, g:i A', $next_due)) ?><?php endif; ?></dd>
                        </div>
                    </dl>
                </section>

                <h2 class="backup-history-title">Backup history</h2>
                <div class="table-container">
                    <table class="table-striped backup-history">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Backup</th>
                                <th>File</th>
                                <th>Made by</th>
                                <th><span class="sr-only">Download</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($history)): ?>
                                <tr><td colspan="5" class="text-center">No backups yet. Press "Backup Now" at the top to make the first one.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($history as $h): ?>
                                <?php
                                $file_on_disk = is_file($backup_dir . '/' . $h['file_name']);
                                $file_mode = $file_on_disk ? backup_peek_encryption_mode($backup_dir . '/' . $h['file_name']) : null;
                                $downloadable = $file_mode === BACKUP_ENC_MODE_APP_KEY;
                                $is_automatic = str_starts_with($h['file_name'], 'auto-backup-');
                                $is_safety = str_starts_with($h['file_name'], 'safety-backup-');
                                $by = trim(implode(' ', array_filter([$h['fname'] ?? '', $h['mname'] ?? '', $h['lname'] ?? ''])));
                                ?>
                                <tr>
                                    <td class="nowrap backup-date"><?= esc(format_date($h['date_created'], 'M d, Y g:i A')) ?></td>
                                    <td class="nowrap backup-type" title="Method: <?= esc($h['method']) ?>">
                                        <span class="badge" style="background-color:<?= $h['action'] === 'Restore' ? '#b91c1c' : 'var(--color-primary)' ?>;">
                                            <?= esc($h['action']) ?>
                                        </span>
                                        <?php if ($is_automatic): ?><span class="text-muted"><small>scheduled</small></span><?php endif; ?>
                                        <?php if ($is_safety): ?><span class="text-muted"><small>pre-restore safety copy</small></span><?php endif; ?>
                                    </td>
                                    <td class="backup-file"><code><?= esc($h['file_name']) ?></code></td>
                                    <td class="backup-by"><?= $by !== '' ? esc($by) : 'Unknown' ?></td>
                                    <td class="nowrap backup-download">
                                        <?php if ($downloadable): ?>
                                            <a href="backup-download.php?file=<?= esc(rawurlencode($h['file_name'])) ?>" class="btn btn-secondary btn-sm">Download</a>
                                        <?php elseif (!$file_on_disk): ?>
                                            <span class="text-muted"><small>File removed</small></span>
                                        <?php else: ?>
                                            <span class="text-muted" title="This file is not encrypted with the built-in key, so it cannot be downloaded."><small>Not downloadable</small></span>
                                        <?php endif; ?>
                                    </td>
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

                <section class="backup-schedule" aria-labelledby="schedule-title">
                    <h2 id="schedule-title">Automatic backups</h2>
                    <form method="post" action="backup-controller.php?action=schedule" class="backup-schedule__form" id="schedule-form" data-scheduled-on-disk="<?= (int) $scheduled_on_disk ?>">
                        <?= csrf_input() ?>
                        <div class="form-group">
                            <label for="interval_hours">How often</label>
                            <select id="interval_hours" name="interval_hours" class="form-input">
                                <?php foreach ($schedule_choices as $value => $label): ?>
                                    <option value="<?= esc((string) $value) ?>" <?= (string) $value === $schedule_selected ? 'selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="retain_count">Scheduled backups to keep</label>
                            <input type="number" id="retain_count" name="retain_count" class="form-input" min="<?= BACKUP_RETAIN_MIN ?>" max="<?= BACKUP_RETAIN_MAX ?>" value="<?= (int) backup_auto_retain_count() ?>" required>
                        </div>
                        <button type="submit" class="btn btn-secondary" id="schedule-save" data-confirm="" data-confirm-when="[data-keep-lower]" data-confirm-title="Delete older backups?" data-confirm-label="Save and delete older backups">Save schedule</button>
                    </form>
                    <p class="backup-schedule__off text-muted" id="schedule-off-hint" <?= $schedule_selected === '0' ? '' : 'hidden' ?>>Off means a backup is made only when someone presses Backup Now.</p>
                    <p class="text-muted"><small>Older scheduled backups are deleted automatically. Manual and pre-restore backups are never deleted.<?= $schedule_from_env ? ' No schedule has been saved yet, so the default applies: ' . esc(backup_schedule_label($auto_interval_hours)) . ', keeping ' . (int) backup_auto_retain_count() . '.' : '' ?></small></p>
                </section>

                <section class="danger-zone" aria-labelledby="restore-title">
                    <p class="danger-zone__kicker">Danger zone</p>
                    <h2 id="restore-title">Restore from a backup</h2>
                    <p class="text-muted">Use this only to bring back an earlier copy of the database. Only backups made by this system can be restored.</p>

                    <?php if (!$app_key_configured): ?>
                        <p class="alert alert-error">
                            <strong>Restore is unavailable.</strong> The app's built-in key isn't configured yet (.env's <code>BACKUP_ENCRYPTION_KEY</code>). The automatic pre-restore safety backup needs it. Set that key first.
                        </p>
                    <?php endif; ?>

                    <form method="post" action="backup-controller.php?action=restore" enctype="multipart/form-data">
                        <?= csrf_input() ?>
                        <ol class="restore-steps">
                            <li>
                                <span class="restore-steps__n" aria-hidden="true">1</span>
                                <div class="restore-steps__body">
                                    <label for="restore_file">Choose the backup file (.sql.enc)</label>
                                    <input type="file" id="restore_file" name="restore_file" class="form-input" accept=".sql.enc" required <?= $app_key_configured ? '' : 'disabled' ?>>
                                </div>
                            </li>
                            <li>
                                <span class="restore-steps__n" aria-hidden="true">2</span>
                                <div class="restore-steps__body">
                                    <label class="restore-steps__check">
                                        <input type="checkbox" name="confirm_restore" value="1" required <?= $app_key_configured ? '' : 'disabled' ?>>
                                        I understand this replaces all current data.
                                    </label>
                                </div>
                            </li>
                            <li>
                                <span class="restore-steps__n" aria-hidden="true">3</span>
                                <div class="restore-steps__body">
                                    <p class="alert alert-warning">
                                        This OVERWRITES all current data with the contents of the uploaded file.
                                        A safety backup of the current database is taken automatically first,
                                        but this cannot be undone from within the app once it starts, only
                                        from that safety backup.
                                    </p>
                                    <button type="submit" class="btn btn-danger" data-confirm="This will overwrite the entire database with the uploaded file. A safety backup is taken first, but continue?" <?= $app_key_configured ? '' : 'disabled' ?>>Restore Now</button>
                                </div>
                            </li>
                        </ol>
                    </form>
                </section>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <script>
        (function () {
            var form = document.getElementById('schedule-form');
            if (form) {
                var select = document.getElementById('interval_hours');
                var keep = document.getElementById('retain_count');
                var save = document.getElementById('schedule-save');
                var hint = document.getElementById('schedule-off-hint');
                var onDisk = parseInt(form.getAttribute('data-scheduled-on-disk'), 10) || 0;
                var sync = function () {
                    hint.hidden = select.value !== '0';
                    var n = onDisk + 1 - (parseInt(keep.value, 10) || 0);
                    if (select.value !== '0' && n > 0) {
                        form.setAttribute('data-keep-lower', '');
                        save.setAttribute('data-confirm', 'Keeping fewer backups means the next scheduled backup deletes ' + n + ' older scheduled backup' + (n === 1 ? '' : 's') + ' for good. Continue?');
                    } else {
                        form.removeAttribute('data-keep-lower');
                    }
                };
                select.addEventListener('change', sync);
                keep.addEventListener('input', sync);
                sync();
            }

            var tick = document.querySelector('.danger-zone input[name="confirm_restore"]');
            var restore = document.querySelector('.danger-zone .btn-danger');
            if (tick && restore && !tick.disabled) {
                restore.disabled = !tick.checked;
                tick.addEventListener('change', function () { restore.disabled = !tick.checked; });
            }
        })();
    </script>
</body>
</html>
