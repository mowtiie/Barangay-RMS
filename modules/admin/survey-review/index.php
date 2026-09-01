<?php
/**
 * =====================================================================
 * SURVEY REVIEW QUEUE — modules/admin/survey-review/index.php
 * =====================================================================
 * Every survey_submissions row still verification_status='Pending'
 * (MODULE_SPEC.md 1.1.3), newest-first isn't right here — oldest first,
 * same as Resident Verification, so nothing sits ignored at the bottom.
 * duplicate_flag=1 rows get a visible warning badge so reviewers know
 * to look closer at review.php's side-by-side comparison before deciding.
 *
 * Role check: System Administrator, Barangay Secretary, Barangay
 * Health Worker. Deliberately NOT Chairman, even though CLAUDE.md's
 * role table normally gives Chairman everything Secretary can do —
 * this queue exists to compare a submission against another resident's
 * PII to decide if it's a duplicate, the same category of sensitive
 * lookup Resident Verification narrows to Admin+Secretary only (see
 * that module's index.php comment). BHW is admitted specifically
 * because MODULE_SPEC.md 1.1.3 names BHW as one of the two roles who
 * can verify survey data — this is BHW's one and only admin-side module
 * (CLAUDE.md: BHW gets "data-collection modules only").
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_role([ROLE_ADMIN, ROLE_SECRETARY, ROLE_BHW]);

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$total = (int) $pdo->query(
    "SELECT COUNT(*) FROM survey_submissions WHERE verification_status = 'Pending'"
)->fetchColumn();
$total_pages = max(1, (int) ceil($total / $per_page));

$stmt = $pdo->prepare(
    "SELECT id, submitted_data, submitted_via, duplicate_flag, date_added
     FROM survey_submissions
     WHERE verification_status = 'Pending'
     ORDER BY date_added ASC
     LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$pending = $stmt->fetchAll();

$duplicate_count = (int) $pdo->query(
    "SELECT COUNT(*) FROM survey_submissions WHERE verification_status = 'Pending' AND duplicate_flag = 1"
)->fetchColumn();

$message = get_message();
$is_bhw = $_SESSION['user_access'] === ROLE_BHW;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Survey Review — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .summary-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:var(--spacing-16); margin-bottom:var(--spacing-24); }
        .summary-card { background:var(--color-white); padding:var(--spacing-16) var(--spacing-24); border-radius:var(--border-radius-lg); box-shadow:var(--shadow-sm); }
        .summary-card h3 { font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase; margin-bottom:var(--spacing-8); }
        .summary-card .value { font-size:var(--font-size-2xl); font-weight:var(--font-weight-bold); }
    </style>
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
                        <li><a href="index.php" class="active">Survey Review</a></li>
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
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="page-header">
                    <h1>Survey Review</h1>
                    <p class="text-muted">Survey submissions awaiting duplicate-check review before they're added to Resident Records.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="summary-grid">
                    <div class="summary-card">
                        <h3>Pending</h3>
                        <div class="value"><?= (int) $total ?></div>
                    </div>
                    <div class="summary-card" style="border-left:4px solid var(--color-danger);">
                        <h3>Flagged as possible duplicate</h3>
                        <div class="value"><?= $duplicate_count ?></div>
                    </div>
                </div>

                <div class="toolbar">
                    <div></div>
                    <?php if ($is_bhw): ?>
                        <div class="toolbar-actions">
                            <a href="bhw-intake.php" class="btn btn-primary">+ BHW Intake</a>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Date of Birth</th>
                                <th>Submitted Via</th>
                                <th>Flag</th>
                                <th>Date Submitted</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pending)): ?>
                                <tr><td colspan="6" class="text-center">No pending survey submissions. All caught up.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($pending as $row): ?>
                                <?php $data = json_decode($row['submitted_data'], true) ?: []; ?>
                                <tr>
                                    <td><?= esc(trim(($data['firstname'] ?? '') . ' ' . ($data['midname'] ?? '') . ' ' . ($data['lastname'] ?? ''))) ?></td>
                                    <td><?= esc(!empty($data['dob']) ? format_date($data['dob']) : '—') ?></td>
                                    <td><?= esc($row['submitted_via']) ?></td>
                                    <td>
                                        <?php if ((int) $row['duplicate_flag'] === 1): ?>
                                            <span class="badge" style="background-color:var(--color-danger);">Possible Duplicate</span>
                                        <?php else: ?>
                                            <span class="badge" style="background-color:var(--color-success);">No Match Found</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= esc(format_date($row['date_added'], 'M d, Y h:i A')) ?></td>
                                    <td>
                                        <a href="review.php?id=<?= (int) $row['id'] ?>" class="btn btn-primary">Review</a>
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
                                <a href="index.php?page=<?= $p ?>" class="btn btn-secondary"><?= $p ?></a>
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
