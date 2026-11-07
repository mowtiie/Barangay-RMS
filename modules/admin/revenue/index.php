<?php
/**
 * Read-only view of collected fees; rows are created by the document release flow and, for court
 * reservations, by the PayMongo webhook.
 * Three sources are UNIONed into one normalized shape (REVENUE_UNION_SQL) so search, date range,
 * pagination and totals stay one set of logic: `transactions` (document fees),
 * `court_reservation_transactions` (court fees; a proposed addition, see docs/DATABASE_SCHEMA.sql) and
 * `blotters` with a fee_amount (the blotter filing fee, G10).
 * The filters read from the derived table `u`.
 * Search matches the full name and also first + last without the middle name, so "juan dela cruz"
 * finds someone whose middle name sits between. The totals row (count and total revenue) is the
 * table's <tfoot>, computed over the full filtered set, not just the page.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php'; // COURT_REFUND_*
require_once __DIR__ . '/../../../includes/document-requests.php'; // payment_type_label(), paymongo_type_names()

require_permission('revenue.view');

// The UNION itself takes no bound parameters (no user input inside it) 
// every ? below belongs to $where, applied once to the derived table.
const REVENUE_UNION_SQL = "
    SELECT
        'Document' AS source_type,
        t.id AS txn_id,
        CONCAT('DOC-', YEAR(t.transac_date), '-', LPAD(t.id, 6, '0')) AS txn_code,
        dr.ref_code AS ref_code,
        CONCAT_WS(', ', dt.doctype_name, NULLIF(dr.docreq_purpose, '')) AS detail,
        NULLIF(TRIM(CONCAT_WS(' ', t.firstname, t.midname, t.lastname)), '') AS payer,
        pt.type_name AS payment_type_name,
        t.amount, t.transac_date,
        NULL AS refund_status
    FROM transactions t
    JOIN document_request dr ON t.docreq_id = dr.id
    LEFT JOIN document_type dt ON dr.doc_type = dt.id
    LEFT JOIN payment_type pt ON t.payment_type = pt.id

    UNION ALL

    SELECT
        'Court Reservation' AS source_type,
        crt.id AS txn_id,
        CONCAT('CRT-', YEAR(crt.transac_date), '-', LPAD(crt.id, 6, '0')) AS txn_code,
        cr.ref_code AS ref_code,
        CONCAT('Court reservation, ', DATE_FORMAT(cr.reservation_date, '%b %e, %Y'), ', ',
               TIME_FORMAT(cr.time_start, '%l:%i %p'), ' to ', TIME_FORMAT(cr.time_end, '%l:%i %p')) AS detail,
        NULLIF(TRIM(CONCAT_WS(' ', crt.firstname, crt.midname, crt.lastname)), '') AS payer,
        pt.type_name AS payment_type_name,
        crt.amount, crt.transac_date,
        cr.refund_status
    FROM court_reservation_transactions crt
    JOIN court_reservations cr ON crt.reservation_id = cr.id
    LEFT JOIN payment_type pt ON crt.payment_type = pt.id

    UNION ALL

    SELECT
        'Blotter' AS source_type,
        b.id AS txn_id,
        CONCAT('BLT-', YEAR(b.fee_paid_at), '-', LPAD(b.id, 6, '0')) AS txn_code,
        NULL AS ref_code,
        CONCAT('Blotter filing fee (blotter #', b.id, ')') AS detail,
        NULLIF(TRIM(CONCAT_WS(' ', b.blotter_owner_firstname, b.blotter_owner_midname, b.blotter_owner_lastname)), '') AS payer,
        'Cash' AS payment_type_name,
        b.fee_amount AS amount, b.fee_paid_at AS transac_date,
        NULL AS refund_status
    FROM blotters b
    WHERE b.fee_amount IS NOT NULL
";
// A plain variable, not the constant name, inside the double-quoted SQL
// strings below, PHP string interpolation only expands $variables, not
// const identifiers (there is no "$REVENUE_UNION_SQL" to interpolate).
$union_sql = REVENUE_UNION_SQL;

$search = trim($_GET['q'] ?? '');
$from_date = $_GET['from'] ?? '';
$to_date = $_GET['to'] ?? '';
$payment_types = array_values(array_unique(array_map('payment_type_label', $pdo->query('SELECT type_name FROM payment_type ORDER BY id')->fetchAll(PDO::FETCH_COLUMN))));
$ptype = trim($_GET['ptype'] ?? '');
if (!in_array($ptype, $payment_types, true)) {
    $ptype = '';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = '';
$params = [];

if ($search !== '') {
    $where .= ' AND (u.ref_code LIKE ? OR u.txn_code LIKE ? OR u.payer LIKE ?)';
    array_push($params, ...array_fill(0, 3, '%' . $search . '%'));
}

if ($from_date !== '') {
    $where .= ' AND DATE(u.transac_date) >= ?';
    $params[] = $from_date;
}

if ($to_date !== '') {
    $where .= ' AND DATE(u.transac_date) <= ?';
    $params[] = $to_date;
}

if ($ptype === PAYMENT_TYPE_PAYMONGO) {
    $where .= ' AND u.payment_type_name IN (?, ?)';
    array_push($params, ...paymongo_type_names());
} elseif ($ptype !== '') {
    $where .= ' AND u.payment_type_name = ?';
    $params[] = $ptype;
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

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revenue Records | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
        <?php render_admin_navbar(); ?>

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
                    <form method="get" action="index.php" class="toolbar-search" data-autosubmit>
                        <input type="text" name="q" placeholder="Search by ref code, transaction ID or name..." value="<?= esc($search) ?>">
                        <?php if ($search !== ''): ?>
                            <a href="index.php" class="btn btn-secondary">Clear</a>
                        <?php endif; ?>
                    </form>
                </div>

                <!-- DATE RANGE FILTER -->
                <form method="get" action="index.php" class="report-toolbar" data-autosubmit>
                    <?php render_period_select('period', 'Period', 'from', 'to', $from_date, $to_date); ?>
                    <div class="form-group">
                        <label for="ptype">Payment Type</label>
                        <select id="ptype" name="ptype" class="form-select">
                            <option value="">All</option>
                            <?php foreach ($payment_types as $name): ?>
                                <option value="<?= esc($name) ?>"<?= $ptype === $name ? ' selected' : '' ?>><?= esc($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($search !== ''): ?>
                        <input type="hidden" name="q" value="<?= esc($search) ?>">
                    <?php endif; ?>
                    <?php if ($from_date !== '' || $to_date !== '' || $ptype !== ''): ?>
                        <a href="index.php<?= $search !== '' ? '?q=' . esc(urlencode($search)) : '' ?>" class="btn btn-secondary">Reset Filters</a>
                    <?php endif; ?>
                </form>

                <!-- TRANSACTIONS TABLE -->
                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>Service</th>
                                <th>Transaction ID</th>
                                <th>Ref Code</th>
                                <th>Particulars</th>
                                <th>Paid By</th>
                                <th>Payment Type</th>
                                <th>Amount</th>
                                <th>Transaction Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transactions)): ?>
                                <tr><td colspan="8" class="text-center">No transactions found.<?php if ($search !== '' || $from_date !== '' || $to_date !== '' || $ptype !== ''): ?> Try changing a filter, or <a href="index.php">clear all filters</a>.<?php endif; ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($transactions as $t): ?>
                                <tr>
                                    <td><?= esc($t['source_type']) ?></td>
                                    <td><?= esc($t['txn_code']) ?></td>
                                    <td><?= ($t['ref_code'] ?? '') !== '' ? '<strong>' . esc($t['ref_code']) . '</strong>' : '—' ?></td>
                                    <td><?= esc($t['detail'] ?? 'Unknown') ?><?php if ($t['refund_status'] === COURT_REFUND_REFUNDED): ?> <span class="badge" style="background-color:var(--color-text-light);" title="Paid back to the resident outside the system; kept here as collected">Refunded</span><?php elseif ($t['refund_status'] === COURT_REFUND_DUE): ?> <span class="badge" style="background-color:var(--color-danger);">Refund due</span><?php endif; ?></td>
                                    <td><?= esc($t['payer'] ?? '') ?: '—' ?></td>
                                    <td><?= esc(payment_type_label($t['payment_type_name'] ?? null)) ?></td>
                                    <td style="text-align: right;">₱<?= peso_plain($t['amount'] ?? 0) ?></td>
                                    <td><?= esc(format_date($t['transac_date'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if (!empty($transactions)): ?>
                            <tfoot>
                                <tr class="revenue-total-row">
                                    <td colspan="6" style="text-align: left;">
                                        Total (<?= (int)$total ?> transaction<?= $total === 1 ? '' : 's' ?><?= ($search !== '' || $from_date !== '' || $to_date !== '') ? ', filtered' : '' ?>)
                                    </td>
                                    <td colspan="2" class="revenue-total-amount" style="text-align: right;">₱<?= peso_plain($total_revenue) ?></td>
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
