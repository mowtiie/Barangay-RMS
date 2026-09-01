<?php
/**
 * =====================================================================
 * REVENUE RECORDS — modules/admin/revenue/index.php
 * =====================================================================
 * READ-ONLY view of transactions (from document request fees). No add/
 * edit/archive — transactions are created automatically by Phase 5A's
 * document release flow.
 *
 * Role check: System Administrator, Barangay Chairman, and Barangay
 * Secretary (Chairman gets everything Secretary can do, per CLAUDE.md's
 * role table).
 * Features:
 *   - Search by resident_name or ref_code
 *   - Date range filter (from/to date pickers)
 *   - Summary cards: Total Revenue, Transaction Count, Breakdown by Doc Type
 *   - Table: Transaction ID, Ref Code, Resident Name, Document Type,
 *     Payment Type, Amount, Transaction Date
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

$search = trim($_GET['q'] ?? '');
$from_date = $_GET['from'] ?? '';
$to_date = $_GET['to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = '';
$params = [];

if ($search !== '') {
    $where .= ' AND (t.resident_name LIKE ? OR dr.ref_code LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

if ($from_date !== '') {
    $where .= ' AND DATE(t.transac_date) >= ?';
    $params[] = $from_date;
}

if ($to_date !== '') {
    $where .= ' AND DATE(t.transac_date) <= ?';
    $params[] = $to_date;
}

if ($where !== '') {
    $where = 'WHERE 1=1 ' . $where;
} else {
    $where = 'WHERE 1=1';
}

$count_stmt = $pdo->prepare(
    "SELECT COUNT(*) AS c FROM transactions t
     JOIN document_request dr ON t.docreq_id = dr.id
     $where"
);
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

$stmt = $pdo->prepare(
    "SELECT t.id, t.resident_name, t.amount, t.transac_date,
            dr.ref_code, dt.doctype_name, pt.type_name, drs.status_name AS docreq_status_name
     FROM transactions t
     JOIN document_request dr ON t.docreq_id = dr.id
     LEFT JOIN document_type dt ON dr.doc_type = dt.id
     LEFT JOIN payment_type pt ON t.payment_type = pt.id
     LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
     $where
     ORDER BY t.transac_date DESC
     LIMIT ? OFFSET ?"
);
$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($param_index++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$transactions = $stmt->fetchAll();

$total_revenue_stmt = $pdo->prepare(
    "SELECT SUM(t.amount) AS total FROM transactions t
     JOIN document_request dr ON t.docreq_id = dr.id
     $where"
);
$total_revenue_stmt->execute($params);
$total_revenue_row = $total_revenue_stmt->fetch();
$total_revenue = $total_revenue_row['total'] ?? 0;

$breakdown_params = $params;
$breakdown_stmt = $pdo->prepare(
    "SELECT dt.doctype_name, COUNT(*) AS transaction_count, SUM(t.amount) AS subtotal
     FROM transactions t
     JOIN document_request dr ON t.docreq_id = dr.id
     LEFT JOIN document_type dt ON dr.doc_type = dt.id
     $where
     GROUP BY dt.id, dt.doctype_name
     ORDER BY subtotal DESC"
);
$breakdown_stmt->execute($breakdown_params);
$breakdown = $breakdown_stmt->fetchAll();

/**
 * Same badge-color pattern as get_role_badge_color() in users/index.php
 * and get_status_badge_color() in blotters/index.php.
 */
function get_docreq_status_badge_color(?string $status): string {
    return match ($status) {
        'Submitted' => 'var(--color-warning)',
        'Evaluation' => 'var(--color-primary-light)',
        'Completed' => 'var(--color-success)',
        default => 'var(--color-text-light)',
    };
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revenue Records — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: var(--spacing-16);
            margin-bottom: var(--spacing-24);
        }
        .summary-card {
            background-color: var(--color-white);
            padding: var(--spacing-24);
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-sm);
        }
        .summary-card h3 {
            font-size: var(--font-size-small);
            color: var(--color-text-light);
            text-transform: uppercase;
            margin-bottom: var(--spacing-8);
        }
        .summary-card .value {
            font-size: var(--font-size-2xl);
            font-weight: var(--font-weight-bold);
            color: var(--color-primary);
        }
        .breakdown-table {
            width: 100%;
            margin-top: var(--spacing-24);
            background-color: var(--color-white);
            padding: var(--spacing-24);
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-sm);
        }
        .breakdown-table h3 {
            margin-bottom: var(--spacing-16);
        }
        .breakdown-table table {
            width: 100%;
            box-shadow: none;
        }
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
                        <li><a href="index.php" class="active">Revenue Records</a></li>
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
                    <h1>Revenue Records</h1>
                    <p class="text-muted">Document request fees collected</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <!-- SUMMARY CARDS -->
                <div class="summary-grid">
                    <div class="summary-card">
                        <h3>Total Revenue</h3>
                        <div class="value">₱<?= number_format($total_revenue, 2) ?></div>
                    </div>
                    <div class="summary-card">
                        <h3>Total Transactions</h3>
                        <div class="value"><?= (int)$total ?></div>
                    </div>
                </div>

                <!-- FILTERS -->
                <div class="toolbar">
                    <form method="get" action="index.php" class="toolbar-search">
                        <input type="text" name="q" placeholder="Search by resident name or ref code..." value="<?= esc($search) ?>">
                        <button type="submit" class="btn btn-secondary">Search</button>
                        <?php if ($search !== ''): ?>
                            <a href="index.php" class="btn btn-secondary">Clear</a>
                        <?php endif; ?>
                    </form>
                </div>

                <!-- DATE RANGE FILTER -->
                <form method="get" action="index.php" style="background: var(--color-white); padding: var(--spacing-16); border-radius: var(--border-radius-md); margin-bottom: var(--spacing-24); box-shadow: var(--shadow-sm); display: flex; gap: var(--spacing-16); flex-wrap: wrap; align-items: flex-end;">
                    <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 150px;">
                        <label for="from" style="margin-bottom: var(--spacing-4);">From Date</label>
                        <input type="date" id="from" name="from" class="form-input" value="<?= esc($from_date) ?>" style="margin-bottom: 0;">
                    </div>
                    <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 150px;">
                        <label for="to" style="margin-bottom: var(--spacing-4);">To Date</label>
                        <input type="date" id="to" name="to" class="form-input" value="<?= esc($to_date) ?>" style="margin-bottom: 0;">
                    </div>
                    <?php if ($search !== ''): ?>
                        <input type="hidden" name="q" value="<?= esc($search) ?>">
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary" style="white-space: nowrap;">Filter</button>
                    <?php if ($from_date !== '' || $to_date !== ''): ?>
                        <a href="index.php<?= $search !== '' ? '?q=' . esc(urlencode($search)) : '' ?>" class="btn btn-secondary" style="white-space: nowrap;">Reset Dates</a>
                    <?php endif; ?>
                </form>

                <!-- BREAKDOWN BY DOCUMENT TYPE -->
                <?php if (!empty($breakdown)): ?>
                    <div class="breakdown-table">
                        <h3>Collections by Document Type</h3>
                        <table class="table-striped">
                            <thead>
                                <tr>
                                    <th>Document Type</th>
                                    <th>Transactions</th>
                                    <th>Total Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($breakdown as $row): ?>
                                    <tr>
                                        <td><?= esc($row['doctype_name'] ?? 'Unknown') ?></td>
                                        <td><?= (int)$row['transaction_count'] ?></td>
                                        <td>₱<?= number_format($row['subtotal'] ?? 0, 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <!-- TRANSACTIONS TABLE -->
                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>Transaction ID</th>
                                <th>Ref Code</th>
                                <th>Resident Name</th>
                                <th>Document Type</th>
                                <th>Payment Type</th>
                                <th>Amount</th>
                                <th>Transaction Date</th>
                                <th>Request Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transactions)): ?>
                                <tr><td colspan="8" class="text-center">No transactions found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($transactions as $t): ?>
                                <tr>
                                    <td><?= (int)$t['id'] ?></td>
                                    <td><strong><?= esc($t['ref_code']) ?></strong></td>
                                    <td><?= esc($t['resident_name'] ?? '') ?></td>
                                    <td><?= esc($t['doctype_name'] ?? 'Unknown') ?></td>
                                    <td><?= esc($t['type_name'] ?? '') ?></td>
                                    <td style="text-align: right;">₱<?= number_format($t['amount'] ?? 0, 2) ?></td>
                                    <td><?= esc(format_date($t['transac_date'])) ?></td>
                                    <td><span class="badge" style="background-color:<?= get_docreq_status_badge_color($t['docreq_status_name']) ?>;"><?= esc($t['docreq_status_name'] ?? 'Unknown') ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- PAGINATION -->
                <?php if ($total_pages > 1): ?>
                    <div class="text-center mt-24">
                        <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                            <?php
                            $query = ['page' => $p];
                            if ($search !== '') {
                                $query['q'] = $search;
                            }
                            if ($from_date !== '') {
                                $query['from'] = $from_date;
                            }
                            if ($to_date !== '') {
                                $query['to'] = $to_date;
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
