<?php
/**
 * =====================================================================
 * DOCUMENT REQUESTS (staff side) — modules/admin/document-requests/index.php
 * =====================================================================
 * Module 2.3. The Secretary's work queue: every document request that
 * has come in — from the resident portal (Online) or entered at the
 * counter (Walk-in) — with search, a status filter, and a channel
 * filter. This page only READS; every write goes through controller.php
 * (add walk-in / edit applicant details / advance status / reject /
 * archive), same pattern as Resident Records.
 *
 * Role: System Administrator, Barangay Chairman, Barangay Secretary
 * (CLAUDE.md role table — "document records" is Secretary's, and
 * Chairman does everything the Secretary can). NOT the BHW (data
 * collection only) and obviously not a Resident.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

$search = trim($_GET['q'] ?? '');
$status_filter = trim($_GET['status'] ?? '');
$channel_filter = trim($_GET['channel'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

// WHERE text is assembled from fixed strings only; every user value
// goes through a ? placeholder.
$where = 'dr.archive IS NULL';
$params = [];

if ($search !== '') {
    $where .= ' AND (dr.ref_code LIKE ? OR dr.firstname LIKE ? OR dr.lastname LIKE ? OR dr.email LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if (in_array($status_filter, DOCREQ_STATUSES, true)) {
    $where .= ' AND dr.docreq_status = ?';
    $params[] = docreq_status_id($pdo, $status_filter);
}

if ($channel_filter === 'online') {
    $where .= ' AND dr.resident_id IS NOT NULL';
} elseif ($channel_filter === 'walkin') {
    $where .= ' AND dr.resident_id IS NULL';
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM document_request dr WHERE $where");
$count_stmt->execute($params);
$total = (int) $count_stmt->fetch()['c'];
$total_pages = max(1, (int) ceil($total / $per_page));

$stmt = $pdo->prepare(
    "SELECT dr.id, dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.resident_id,
            dr.transac_status, dr.date_added,
            dt.doctype_name,
            drs.status_name AS status_name,
            pt.type_name AS payment_name
     FROM document_request dr
     LEFT JOIN document_type dt ON dr.doc_type = dt.id
     LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
     LEFT JOIN payment_type pt ON dr.payment_type = pt.id
     WHERE $where
     ORDER BY dr.date_added DESC
     LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $value) {
    $stmt->bindValue($i++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($i++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($i++, $offset, PDO::PARAM_INT);
$stmt->execute();
$requests = $stmt->fetchAll();

// Small status tally for the cards at the top — respects the current
// search/channel filter but not the status filter (so the cards still
// show every bucket while you're filtered into one).
$card_where = 'dr.archive IS NULL';
$card_params = [];
if ($search !== '') {
    $card_where .= ' AND (dr.ref_code LIKE ? OR dr.firstname LIKE ? OR dr.lastname LIKE ? OR dr.email LIKE ?)';
    $like = '%' . $search . '%';
    array_push($card_params, $like, $like, $like, $like);
}
if ($channel_filter === 'online') {
    $card_where .= ' AND dr.resident_id IS NOT NULL';
} elseif ($channel_filter === 'walkin') {
    $card_where .= ' AND dr.resident_id IS NULL';
}
$tally_stmt = $pdo->prepare(
    "SELECT drs.status_name, COUNT(*) AS c
     FROM document_request dr
     JOIN document_request_status drs ON dr.docreq_status = drs.id
     WHERE $card_where
     GROUP BY drs.status_name"
);
$tally_stmt->execute($card_params);
$tally = ['Submitted' => 0, 'Evaluation' => 0, 'Completed' => 0];
foreach ($tally_stmt->fetchAll() as $row) {
    $tally[$row['status_name']] = (int) $row['c'];
}

$message = get_message();

/** Preserve the current filters when building pagination / card links. */
function dr_query(array $overrides = []): string
{
    $merged = array_merge([
        'q' => $_GET['q'] ?? '',
        'status' => $_GET['status'] ?? '',
        'channel' => $_GET['channel'] ?? '',
    ], $overrides);
    return http_build_query(array_filter($merged, fn ($v) => $v !== '' && $v !== null));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Requests — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .dr-cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:var(--spacing-16); margin-bottom:var(--spacing-24); }
        .dr-card { background:var(--color-white); padding:var(--spacing-16) var(--spacing-24); border-radius:var(--border-radius-lg); box-shadow:var(--shadow-sm); border-left:4px solid var(--color-text-light); }
        .dr-card.is-active { outline:2px solid var(--color-primary); }
        .dr-card h3 { font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase; margin-bottom:var(--spacing-8); }
        .dr-card .value { font-size:var(--font-size-2xl); font-weight:var(--font-weight-bold); }
        .dr-card--submitted { border-left-color:var(--color-warning); }
        .dr-card--evaluation { border-left-color:var(--color-primary-light); }
        .dr-card--completed { border-left-color:var(--color-success); }
        .badge { color:#fff; padding:4px 8px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .channel-tag { font-size:12px; padding:2px 8px; border-radius:10px; background:var(--color-bg); border:1px solid var(--color-border); }
        tr.clickable-row { cursor:pointer; }
        tr.clickable-row:hover td { background:var(--color-bg); }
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
                        <li><a href="index.php" class="active">Document Requests</a></li>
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
                    <h1>Document Requests</h1>
                    <p class="text-muted">Review, evaluate, and release the four barangay documents</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="dr-cards">
                    <a class="dr-card dr-card--submitted <?= $status_filter === 'Submitted' ? 'is-active' : '' ?>" href="index.php?<?= esc(dr_query(['status' => 'Submitted', 'page' => ''])) ?>">
                        <h3>Submitted</h3>
                        <div class="value"><?= $tally['Submitted'] ?></div>
                    </a>
                    <a class="dr-card dr-card--evaluation <?= $status_filter === 'Evaluation' ? 'is-active' : '' ?>" href="index.php?<?= esc(dr_query(['status' => 'Evaluation', 'page' => ''])) ?>">
                        <h3>In Evaluation</h3>
                        <div class="value"><?= $tally['Evaluation'] ?></div>
                    </a>
                    <a class="dr-card dr-card--completed <?= $status_filter === 'Completed' ? 'is-active' : '' ?>" href="index.php?<?= esc(dr_query(['status' => 'Completed', 'page' => ''])) ?>">
                        <h3>Completed</h3>
                        <div class="value"><?= $tally['Completed'] ?></div>
                    </a>
                </div>

                <div class="toolbar">
                    <form method="get" action="index.php" class="toolbar-search">
                        <input type="text" name="q" placeholder="Search ref code, name, or email..." value="<?= esc($search) ?>">
                        <select name="status" class="form-select" style="width:auto;">
                            <option value="">All statuses</option>
                            <?php foreach (DOCREQ_STATUSES as $s): ?>
                                <option value="<?= esc($s) ?>" <?= $status_filter === $s ? 'selected' : '' ?>><?= esc($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="channel" class="form-select" style="width:auto;">
                            <option value="">All channels</option>
                            <option value="online" <?= $channel_filter === 'online' ? 'selected' : '' ?>>Online</option>
                            <option value="walkin" <?= $channel_filter === 'walkin' ? 'selected' : '' ?>>Walk-in</option>
                        </select>
                        <button type="submit" class="btn btn-secondary">Search</button>
                        <?php if ($search !== '' || $status_filter !== '' || $channel_filter !== ''): ?>
                            <a href="index.php" class="btn btn-secondary">Clear</a>
                        <?php endif; ?>
                    </form>
                    <div class="toolbar-actions">
                        <a href="create.php" class="btn btn-primary">+ Add Walk-in Request</a>
                    </div>
                </div>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>Ref Code</th>
                                <th>Applicant</th>
                                <th>Document</th>
                                <th>Channel</th>
                                <th>Payment</th>
                                <th>Status</th>
                                <th>Requested</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($requests)): ?>
                                <tr><td colspan="8" class="text-center">No document requests found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($requests as $r): ?>
                                <?php $view_url = 'view.php?id=' . (int) $r['id']; ?>
                                <tr class="clickable-row" data-href="<?= esc($view_url) ?>">
                                    <td><strong><?= esc($r['ref_code']) ?></strong></td>
                                    <td><?= esc(trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname'])) ?></td>
                                    <td><?= esc($r['doctype_name'] ?? 'Unknown') ?></td>
                                    <td><span class="channel-tag"><?= $r['resident_id'] ? 'Online' : 'Walk-in' ?></span></td>
                                    <td><?= esc($r['payment_name'] ?? '—') ?></td>
                                    <td>
                                        <span class="badge" style="background-color:<?= docreq_status_badge_color($r['status_name']) ?>;">
                                            <?= esc($r['status_name'] ?? 'Unknown') ?>
                                        </span>
                                    </td>
                                    <td><?= esc(format_date($r['date_added'], 'M d, Y')) ?></td>
                                    <td><a href="<?= esc($view_url) ?>" class="btn btn-secondary">View</a></td>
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
                                <a href="index.php?<?= esc(dr_query(['page' => $p])) ?>" class="btn btn-secondary"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <script>
        // Whole-row click → view page (the explicit "View" button still
        // works for keyboard users and middle-click).
        document.querySelectorAll('tr.clickable-row').forEach(function (row) {
            row.addEventListener('click', function (e) {
                if (e.target.closest('a')) return;
                window.location = row.dataset.href;
            });
        });
    </script>
</body>
</html>
