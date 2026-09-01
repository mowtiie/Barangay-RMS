<?php
/**
 * =====================================================================
 * BLOTTER RECORDS — modules/admin/blotters/index.php
 * =====================================================================
 * Lists blotters with search by complainant/complainee/title.
 * Status filter dropdown for quick filtering.
 * Status badges: Scheduled (gray), Active (red), Settled (green).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

$search = trim($_GET['q'] ?? '');
$status_filter = trim($_GET['status'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = 'archive IS NULL';
$params = [];

if ($search !== '') {
    $where .= ' AND (blotter_owner LIKE ? OR blotter_to LIKE ? OR blotter_title LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($status_filter !== '') {
    $where .= ' AND status = ?';
    $params[] = $status_filter;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM blotters WHERE $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

$stmt = $pdo->prepare(
    "SELECT id, blotter_owner, blotter_to, blotter_title, status, date_filed FROM blotters WHERE $where ORDER BY date_filed DESC LIMIT ? OFFSET ?"
);
$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($param_index++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$blotters = $stmt->fetchAll();

$message = get_message();

function get_status_badge_color(string $status): string {
    return match ($status) {
        'Scheduled' => 'var(--color-text-light)',
        'Active' => 'var(--color-danger)',
        'Settled' => 'var(--color-success)',
        default => 'var(--color-text-light)',
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blotter Records — Barangay Balibago RMS</title>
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
                        <li><a href="index.php" class="active">Blotter Records</a></li>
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
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="page-header">
                    <h1>Blotter Records</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="toolbar">
                    <form method="get" action="index.php" class="toolbar-search">
                        <input type="text" name="q" placeholder="Search by complainant, complainee, or title..." value="<?= esc($search) ?>">
                        <select name="status" class="form-select" style="width:auto;">
                            <option value="">All Statuses</option>
                            <option value="Scheduled" <?= $status_filter === 'Scheduled' ? 'selected' : '' ?>>Scheduled</option>
                            <option value="Active" <?= $status_filter === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Settled" <?= $status_filter === 'Settled' ? 'selected' : '' ?>>Settled</option>
                        </select>
                        <button type="submit" class="btn btn-secondary">Search</button>
                        <?php if ($search !== '' || $status_filter !== ''): ?>
                            <a href="index.php" class="btn btn-secondary">Clear</a>
                        <?php endif; ?>
                    </form>
                    <div class="toolbar-actions">
                        <a href="create.php" class="btn btn-primary">+ Add Blotter</a>
                    </div>
                </div>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Complainant</th>
                                <th>Complainee</th>
                                <th>Title</th>
                                <th>Status</th>
                                <th>Date Filed</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($blotters)): ?>
                                <tr><td colspan="7" class="text-center">No blotters found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($blotters as $b): ?>
                                <tr>
                                    <td><?= (int)$b['id'] ?></td>
                                    <td><?= esc($b['blotter_owner']) ?></td>
                                    <td><?= esc($b['blotter_to']) ?></td>
                                    <td><?= esc($b['blotter_title']) ?></td>
                                    <td>
                                        <span class="badge" style="background-color:<?= get_status_badge_color($b['status']) ?>; color:white; padding:4px 8px; border-radius:4px; font-size:12px; font-weight:bold;">
                                            <?= esc($b['status']) ?>
                                        </span>
                                    </td>
                                    <td><?= esc(format_date($b['date_filed'])) ?></td>
                                    <td>
                                        <a href="edit.php?id=<?= (int)$b['id'] ?>" class="btn btn-secondary">Edit</a>
                                        <form method="post" action="controller.php?action=archive&id=<?= (int)$b['id'] ?>" style="display:inline">
                                            <?= csrf_input() ?>
                                            <button type="submit" class="btn btn-danger">Archive</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="text-center mt-24">
                        <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                            <?php
                            $query = ['page' => $p];
                            if ($search !== '') {
                                $query['q'] = $search;
                            }
                            if ($status_filter !== '') {
                                $query['status'] = $status_filter;
                            }
                            ?>
                            <?php if ($p === $page): ?>
                                <strong class="btn btn-secondary" style="cursor:default;"><?= $p ?></strong>
                            <?php else: ?>
                                <a href="index.php?<?= esc(http_build_query($query)) ?>" class="btn btn-secondary"><?= $p ?></a>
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
