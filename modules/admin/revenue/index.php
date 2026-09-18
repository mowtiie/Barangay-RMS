<?php
/**
 * =====================================================================
 * REVENUE RECORDS — modules/admin/revenue/index.php
 * =====================================================================
 * READ-ONLY view of collected fees. No add/edit/archive — rows are
 * created automatically by Phase 5A's document release flow, and (Phase
 * 13) by the PayMongo webhook on a paid court reservation.
 *
 * Two sources, UNIONed into one normalized shape (REVENUE_UNION_SQL
 * below) so search/date-range/pagination/totals stay one set of logic
 * instead of two:
 *   - `transactions` (document fees, FROM THESIS) joined to
 *     document_request/document_type/payment_type/document_request_status
 *   - `court_reservation_transactions` (Phase 13, PROPOSED ADDITION —
 *     see docs/DATABASE_SCHEMA.sql) joined to court_reservations/payment_type
 * Each side already produces the same columns (source_type, txn_id,
 * ref_code, name parts, a "detail" column, payment_type_name, amount,
 * transac_date, status_label), so the UNION needs no reshaping outside
 * itself — the existing search/filter/pagination logic below just reads
 * from the derived table `u` instead of `transactions t` directly.
 *
 * Role check: System Administrator, Barangay Chairman, and Barangay
 * Secretary (Chairman gets everything Secretary can do, per CLAUDE.md's
 * role table).
 * Features:
 *   - Search by resident name or ref_code — matches firstname/midname/
 *     lastname the same two-concatenation way as Household Records (full
 *     name, and first+last skipping the middle name), so "juan dela
 *     cruz" still finds someone whose middle name sits in between.
 *   - Date range filter (from/to date pickers)
 *   - One table: Source, Transaction ID, Ref Code, First/Middle/Last
 *     Name, Detail, Payment Type, Amount, Transaction Date — with a
 *     totals row (transaction count + total revenue) integrated as the
 *     table's <tfoot>, computed over the full filtered set (both
 *     sources), not just the current page
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php'; // court_status_badge_color()

require_permission('revenue.view');

// The UNION itself takes no bound parameters (no user input inside it) —
// every ? below belongs to $where, applied once to the derived table.
const REVENUE_UNION_SQL = "
    SELECT
        'Document' AS source_type,
        t.id AS txn_id,
        dr.ref_code AS ref_code,
        t.firstname, t.midname, t.lastname,
        dt.doctype_name AS detail,
        pt.type_name AS payment_type_name,
        t.amount, t.transac_date,
        drs.status_name AS status_label
    FROM transactions t
    JOIN document_request dr ON t.docreq_id = dr.id
    LEFT JOIN document_type dt ON dr.doc_type = dt.id
    LEFT JOIN payment_type pt ON t.payment_type = pt.id
    LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id

    UNION ALL

    SELECT
        'Court Reservation' AS source_type,
        crt.id AS txn_id,
        cr.ref_code AS ref_code,
        crt.firstname, crt.midname, crt.lastname,
        CONCAT(DATE_FORMAT(cr.reservation_date, '%b %e, %Y'), ' ',
               TIME_FORMAT(cr.time_start, '%h:%i %p'), '–', TIME_FORMAT(cr.time_end, '%h:%i %p')) AS detail,
        pt.type_name AS payment_type_name,
        crt.amount, crt.transac_date,
        cr.status AS status_label
    FROM court_reservation_transactions crt
    JOIN court_reservations cr ON crt.reservation_id = cr.id
    LEFT JOIN payment_type pt ON crt.payment_type = pt.id
";
// A plain variable, not the constant name, inside the double-quoted SQL
// strings below — PHP string interpolation only expands $variables, not
// const identifiers (there is no "$REVENUE_UNION_SQL" to interpolate).
$union_sql = REVENUE_UNION_SQL;

$search = trim($_GET['q'] ?? '');
$from_date = $_GET['from'] ?? '';
$to_date = $_GET['to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = '';
$params = [];

if ($search !== '') {
    $where .= ' AND (
        CONCAT_WS(\' \', u.firstname, u.midname, u.lastname) LIKE ?
        OR CONCAT_WS(\' \', u.firstname, u.lastname) LIKE ?
        OR u.ref_code LIKE ?
    )';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($from_date !== '') {
    $where .= ' AND DATE(u.transac_date) >= ?';
    $params[] = $from_date;
}

if ($to_date !== '') {
    $where .= ' AND DATE(u.transac_date) <= ?';
    $params[] = $to_date;
}

if ($where !== '') {
    $where = 'WHERE 1=1 ' . $where;
} else {
    $where = 'WHERE 1=1';
}

$count_stmt = $pdo->prepare(
    "SELECT COUNT(*) AS c FROM ($union_sql) u
     $where"
);
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

$stmt = $pdo->prepare(
    "SELECT u.* FROM ($union_sql) u
     $where
     ORDER BY u.transac_date DESC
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
    "SELECT SUM(u.amount) AS total FROM ($union_sql) u
     $where"
);
$total_revenue_stmt->execute($params);
$total_revenue_row = $total_revenue_stmt->fetch();
$total_revenue = $total_revenue_row['total'] ?? 0;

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

/** Dispatches to the right badge-color function for a UNIONed row's source. */
function get_revenue_status_badge_color(string $sourceType, ?string $status): string {
    return $sourceType === 'Court Reservation'
        ? court_status_badge_color($status)
        : get_docreq_status_badge_color($status);
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revenue Records — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        tfoot .revenue-total-row td {
            background-color: var(--color-surface-2);
            border-top: 2px solid var(--color-border);
            border-bottom: none;
            font-weight: var(--font-weight-bold);
        }
        tfoot .revenue-total-row .revenue-total-amount {
            color: var(--color-accent-strong);
            font-size: var(--font-size-large);
        }
    </style>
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
            <?php render_admin_sidebar('revenue'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Revenue Records</h1>
                    <p class="text-muted">Document request and court reservation fees collected</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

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
                <form method="get" action="index.php" class="report-toolbar">
                    <div class="form-group">
                        <label for="from">From Date</label>
                        <input type="date" id="from" name="from" class="form-input" value="<?= esc($from_date) ?>">
                    </div>
                    <div class="form-group">
                        <label for="to">To Date</label>
                        <input type="date" id="to" name="to" class="form-input" value="<?= esc($to_date) ?>">
                    </div>
                    <?php if ($search !== ''): ?>
                        <input type="hidden" name="q" value="<?= esc($search) ?>">
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <?php if ($from_date !== '' || $to_date !== ''): ?>
                        <a href="index.php<?= $search !== '' ? '?q=' . esc(urlencode($search)) : '' ?>" class="btn btn-secondary">Reset Dates</a>
                    <?php endif; ?>
                </form>

                <!-- TRANSACTIONS TABLE -->
                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>Source</th>
                                <th>Transaction ID</th>
                                <th>Ref Code</th>
                                <th>First Name</th>
                                <th>Middle Name</th>
                                <th>Last Name</th>
                                <th>Detail</th>
                                <th>Payment Type</th>
                                <th>Amount</th>
                                <th>Transaction Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transactions)): ?>
                                <tr><td colspan="11" class="text-center">No transactions found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($transactions as $t): ?>
                                <tr>
                                    <td><?= esc($t['source_type']) ?></td>
                                    <td><?= (int)$t['txn_id'] ?></td>
                                    <td><strong><?= esc($t['ref_code']) ?></strong></td>
                                    <td><?= esc($t['firstname']) ?></td>
                                    <td><?= esc($t['midname'] ?? '') ?></td>
                                    <td><?= esc($t['lastname']) ?></td>
                                    <td><?= esc($t['detail'] ?? 'Unknown') ?></td>
                                    <td><?= esc($t['payment_type_name'] ?? '') ?></td>
                                    <td style="text-align: right;">₱<?= number_format($t['amount'] ?? 0, 2) ?></td>
                                    <td><?= esc(format_date($t['transac_date'])) ?></td>
                                    <td><span class="badge" style="background-color:<?= get_revenue_status_badge_color($t['source_type'], $t['status_label']) ?>;"><?= esc($t['status_label'] ?? 'Unknown') ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if (!empty($transactions)): ?>
                            <tfoot>
                                <tr class="revenue-total-row">
                                    <td colspan="8" style="text-align: left;">
                                        Total (<?= (int)$total ?> transaction<?= $total === 1 ? '' : 's' ?><?= ($search !== '' || $from_date !== '' || $to_date !== '') ? ', filtered' : '' ?>)
                                    </td>
                                    <td colspan="3" class="revenue-total-amount" style="text-align: right;">₱<?= number_format($total_revenue, 2) ?></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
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
