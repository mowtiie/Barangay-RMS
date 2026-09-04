<?php
/**
 * =====================================================================
 * BACKUP & RESTORE — modules/admin/utilities/backup-restore.php
 * =====================================================================
 * Module 2.8.3 (Phase 12B). MODULE_SPEC.md: "Administrator triggers a
 * database export ... and can restore from a backup file if needed.
 * Record each backup event in backup_logs." Both actions POST to
 * backup-controller.php?action=backup|restore, same shape as every
 * other admin module. Admin only, per CLAUDE.md's role table.
 *
 * The one thing this page has that no other admin page needs: a
 * visible "Using: X" badge (includes/backup-helper.php's
 * backup_method()) so it's obvious at a glance which backend — real
 * mysqldump, or the pure-PHP fallback — is actually going to run,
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
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup &amp; Restore — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <span><?= esc($_SESSION['username']) ?></span>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <nav class="sidebar">
                <ul class="sidebar-menu">
                    <li><a href="<?= esc(BASE_URL) ?>/modules/admin/dashboard.php">Dashboard</a></li>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/residents/index.php">Resident Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/resident-verification/index.php">Resident Verification</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY, ROLE_BHW], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/survey-review/index.php">Survey Review</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/officials/index.php">Officials & Staff</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/households/index.php">Household Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/blotters/index.php">Blotter Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/document-requests/index.php">Document Requests</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/court-reservations/index.php">Court Reservations</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/announcements/index.php">Announcements</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/users/index.php">System Users</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/revenue/index.php">Revenue Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/reports/index.php">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/activity-logs/index.php">Activity Logs</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="backup-restore.php" class="active">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="page-header">
                    <h1>Backup &amp; Restore</h1>
                    <p class="text-muted">Database export, import, and restore history.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <div class="card" style="margin-bottom:var(--spacing-24);">
                    <div class="card-body" style="display:flex; align-items:center; gap:var(--spacing-16); flex-wrap:wrap;">
                        <span class="badge" style="background-color:<?= $method === 'mysqldump' ? 'var(--color-success)' : 'var(--color-warning)' ?>; color:white; padding:6px 12px; border-radius:4px; font-size:13px; font-weight:bold;">
                            Using: <?= esc(backup_method_label()) ?>
                        </span>
                        <span class="text-muted">
                            <?php if ($method === 'mysqldump'): ?>
                                <code>shell_exec()</code> and the <code>mysqldump</code>/<code>mysql</code> binaries are available — backups use the standard mysqldump-based flow.
                            <?php else: ?>
                                <code>shell_exec()</code> is unavailable (or the mysqldump/mysql binaries couldn't be found), a common restriction on shared PHP hosting — backups fall back to a pure-PHP export/import via PDO. Everything below works the same either way.
                            <?php endif; ?>
                        </span>
                    </div>
                </div>

                <div style="display:flex; gap:var(--spacing-24); flex-wrap:wrap; margin-bottom:var(--spacing-24);">
                    <div class="card" style="flex:1; min-width:280px;">
                        <div class="card-header"><h2>Create Backup</h2></div>
                        <div class="card-body">
                            <p class="text-muted">Exports the full database to a .sql file stored on the server and listed below.</p>
                            <form method="post" action="backup-controller.php?action=backup">
                                <?= csrf_input() ?>
                                <button type="submit" class="btn btn-primary">Backup Now</button>
                            </form>
                        </div>
                    </div>

                    <div class="card" style="flex:1; min-width:280px;">
                        <div class="card-header"><h2>Restore from Backup</h2></div>
                        <div class="card-body">
                            <p class="alert alert-warning">
                                This OVERWRITES all current data with the contents of the uploaded file.
                                A safety backup of the current database is taken automatically first,
                                but this cannot be undone from within the app once it starts — only from
                                that safety backup.
                            </p>
                            <form method="post" action="backup-controller.php?action=restore" enctype="multipart/form-data">
                                <?= csrf_input() ?>
                                <div class="form-group">
                                    <label for="restore_file">.sql backup file</label>
                                    <input type="file" id="restore_file" name="restore_file" class="form-input" accept=".sql" required>
                                </div>
                                <div class="form-group">
                                    <label style="display:flex; align-items:center; gap:8px; font-weight:normal;">
                                        <input type="checkbox" name="confirm_restore" value="1" required>
                                        I understand this replaces all current data.
                                    </label>
                                </div>
                                <button type="submit" class="btn btn-danger" data-confirm="This will overwrite the entire database with the uploaded file. A safety backup is taken first, but continue?">Restore Now</button>
                            </form>
                        </div>
                    </div>
                </div>

                <p class="text-muted">
                    History below. Note: a restore replaces the ENTIRE database, including this
                    history table itself — after restoring, older entries may reappear or disappear
                    to match the restored snapshot. The restore action is always logged again
                    immediately afterward, and every backup file listed below stays on disk
                    regardless of what this table currently shows.
                </p>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Action</th>
                                <th>Method</th>
                                <th>File</th>
                                <th>By</th>
                                <th>Download</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($history)): ?>
                                <tr><td colspan="6" class="text-center">No backups yet — click "Backup Now" above to create the first one.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($history as $h): ?>
                                <tr>
                                    <td><?= esc(format_date($h['date_created'], 'M d, Y g:i A')) ?></td>
                                    <td>
                                        <span class="badge" style="background-color:<?= $h['action'] === 'Restore' ? 'var(--color-danger)' : 'var(--color-primary)' ?>; color:white; padding:4px 8px; border-radius:4px; font-size:12px; font-weight:bold;">
                                            <?= esc($h['action']) ?>
                                        </span>
                                    </td>
                                    <td><?= esc($h['method']) ?></td>
                                    <td><code><?= esc($h['file_name']) ?></code></td>
                                    <td><?= esc(trim(($h['fname'] ?? '') . ' ' . ($h['lname'] ?? '')) ?: 'Unknown') ?></td>
                                    <td>
                                        <?php if (is_file($backup_dir . '/' . $h['file_name'])): ?>
                                            <a href="backup-download.php?file=<?= urlencode($h['file_name']) ?>" class="btn btn-secondary">Download</a>
                                        <?php else: ?>
                                            <span class="text-muted">file removed</span>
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
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
