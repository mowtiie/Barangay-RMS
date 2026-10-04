<?php
/**
 * =====================================================================
 * ISSUED DOCUMENTS  modules/admin/document-requests/index.php
 * =====================================================================
 * Module 2.3, the "Issued Documents" tab of Document Requests (2026-10
 * revision, Phase 4  docs/DOCREQ_REVISION_PLAN.md §5.3). A read-only log
 * of every document issued online or at the counter, with search and
 * Status / Channel / Document filters. No Add (walk-ins are issued from
 * the Walk-in Issuance tab) and no Edit: an issued document is corrected
 * by Revoke & Re-issue from its detail page (view.php). Every write goes
 * through controller.php.
 *
 * Status filter:
 *   Issued (default)  issued and still within its validity period
 *   Expired           issued, past its valid-until date (computed)
 *   Revoked           cancelled after issue
 *   Awaiting review   online requests still in the pre-revision
 *                     Submitted -> Evaluation flow (until Phase 5)
 *   All
 *
 * Access: document_requests.view (Chairman + Secretary by default).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

require_permission('document_requests.view');

$search = trim($_GET['q'] ?? '');

const ISSUED_STATUS_FILTERS = [
    'Issued'  => 'Issued (still valid)',
    'Expired' => 'Expired',
    'Revoked' => 'Revoked',
    'Open'    => 'Awaiting review (online)',
    'All'     => 'All statuses',
];
$status_filter = $_GET['status'] ?? 'Issued';
if (!array_key_exists($status_filter, ISSUED_STATUS_FILTERS)) {
    $status_filter = 'Issued';
}

$channel_filter = trim($_GET['channel'] ?? '');

$doc_types = [];
foreach ($pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id') as $row) {
    $doc_types[(int) $row['id']] = $row['doctype_name'];
}
$doc_filter = (int) ($_GET['doc'] ?? 0);
if (!isset($doc_types[$doc_filter])) {
    $doc_filter = 0;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

// WHERE text is assembled from fixed strings only (the two DOCREQ_SQL_*
// constants included); every user value goes through a ? placeholder.
$where = 'dr.archive IS NULL';
$params = [];

if ($search !== '') {
    $where .= ' AND (dr.ref_code LIKE ? OR dr.firstname LIKE ? OR dr.lastname LIKE ? OR dr.email LIKE ? OR dr.docreq_purpose LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$completed_id = docreq_status_id($pdo, DOCREQ_STATUS_COMPLETED);
switch ($status_filter) {
    case 'Issued':
        $where .= ' AND dr.docreq_status = ? AND (' . DOCREQ_SQL_NEVER_EXPIRES . ' OR ' . DOCREQ_SQL_VALID_UNTIL . ' >= NOW())';
        $params[] = $completed_id;
        break;
    case 'Expired':
        $where .= ' AND dr.docreq_status = ? AND NOT (' . DOCREQ_SQL_NEVER_EXPIRES . ') AND ' . DOCREQ_SQL_VALID_UNTIL . ' < NOW()';
        $params[] = $completed_id;
        break;
    case 'Revoked':
        $where .= ' AND dr.docreq_status = ?';
        $params[] = docreq_status_id($pdo, DOCREQ_STATUS_REVOKED);
        break;
    case 'Open':
        $where .= ' AND dr.docreq_status IN (?, ?)';
        $params[] = docreq_status_id($pdo, DOCREQ_STATUS_SUBMITTED);
        $params[] = docreq_status_id($pdo, DOCREQ_STATUS_EVALUATION);
        break;
}

if ($channel_filter === DOCREQ_CHANNEL_ONLINE || $channel_filter === DOCREQ_CHANNEL_WALKIN) {
    $where .= ' AND dr.channel = ?';
    $params[] = $channel_filter;
}
if ($doc_filter > 0) {
    $where .= ' AND dr.doc_type = ?';
    $params[] = $doc_filter;
}

// Same joins as the list query: the validity expressions read dt.
$count_stmt = $pdo->prepare(
    "SELECT COUNT(*) AS c FROM document_request dr LEFT JOIN document_type dt ON dr.doc_type = dt.id WHERE $where"
);
$count_stmt->execute($params);
$total = (int) $count_stmt->fetch()['c'];
$total_pages = max(1, (int) ceil($total / $per_page));

$sort = resolve_sort([
    'ref'      => 'dr.ref_code',
    'name'     => ['dr.lastname', 'dr.firstname'],
    'document' => 'dr.doc_type',
    'channel'  => 'dr.channel',
    'amount'   => 'amount',
    'issued'   => ['issued_on'],
    'valid'    => 'valid_until',
    'status'   => 'drs.status_name',
], 'issued', 'desc', 'dr.id');

$stmt = $pdo->prepare(
    "SELECT dr.id, dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.channel, dr.docreq_purpose,
            dr.copies_allowed, dr.copies_granted, dr.date_added,
            COALESCE(dr.issued_at, IF(drs.status_name IN ('Completed', 'Revoked'), dr.date_modified, NULL)) AS issued_on,
            IF(" . DOCREQ_SQL_NEVER_EXPIRES . ", NULL, " . DOCREQ_SQL_VALID_UNTIL . ") AS valid_until,
            dt.doctype_name, drs.status_name,
            (SELECT COUNT(*) FROM document_copies dc WHERE dc.docreq_id = dr.id) AS copies,
            (SELECT SUM(t.amount) FROM transactions t WHERE t.docreq_id = dr.id) AS amount
     FROM document_request dr
     LEFT JOIN document_type dt ON dr.doc_type = dt.id
     LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
     WHERE $where
     {$sort['sql']}
     LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $value) {
    $stmt->bindValue($i++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue($i++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($i++, $offset, PDO::PARAM_INT);
$stmt->execute();
$requests = $stmt->fetchAll();

$message = get_message();

/** Preserve the current filters when building pagination links. */
function dr_query(array $overrides = []): string
{
    $merged = array_merge([
        'q' => $_GET['q'] ?? '',
        'status' => $_GET['status'] ?? '',
        'channel' => $_GET['channel'] ?? '',
        'doc' => $_GET['doc'] ?? '',
        'sort' => $_GET['sort'] ?? '',
        'dir' => $_GET['dir'] ?? '',
    ], $overrides);
    if (($merged['status'] ?? '') === 'Issued') {
        $merged['status'] = '';   // the default  keep it out of the URL
    }
    return http_build_query(array_filter($merged, fn ($v) => $v !== '' && $v !== null && $v !== '0'));
}

/** "2 / 3" for an online document's copies against its limit; the count for a walk-in. */
function issued_copies_cell(array $r): string
{
    if ($r['channel'] === DOCREQ_CHANNEL_ONLINE && $r['copies_allowed'] !== null) {
        return (int) $r['copies'] . ' / ' . ((int) $r['copies_allowed'] + (int) $r['copies_granted']);
    }
    return (int) $r['copies'] > 0 ? (string) (int) $r['copies'] : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Issued Documents  Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .badge { color:#fff; padding:4px 8px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .channel-tag { font-size:12px; padding:2px 8px; border-radius:10px; background:var(--color-surface-2); border:1px solid var(--color-border); white-space:nowrap; }
        .purpose-cell { max-width: 220px; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('document_requests'); ?>

            <div class="main-content">
                <?php render_docreq_tabs('requests'); ?>

                <div class="page-header">
                    <h1>Issued Documents</h1>
                    <p>Every document issued online or at the counter. Online requests still waiting for review are under Status: Awaiting review.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php
                $doc_options = ['0' => 'All documents'];
                foreach ($doc_types as $id => $name) {
                    $doc_options[(string) $id] = $name;
                }
                render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search ref code, name, email, or purpose…',
                        'label'       => 'Search issued documents',
                    ],
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Issued',
                            'options' => ISSUED_STATUS_FILTERS,
                        ],
                        [
                            'name'    => 'channel',
                            'chip'    => 'Channel',
                            'value'   => $channel_filter,
                            'default' => '',
                            'options' => [
                                ''                    => 'All channels',
                                DOCREQ_CHANNEL_ONLINE => 'Online',
                                DOCREQ_CHANNEL_WALKIN => 'Walk-in',
                            ],
                        ],
                        [
                            'name'    => 'doc',
                            'chip'    => 'Document',
                            'value'   => (string) $doc_filter,
                            'default' => '0',
                            'options' => $doc_options,
                        ],
                    ],
                ]);
                ?>

                <?php render_list_toolbar([
                    'single' => [
                        ['label' => 'View', 'href' => 'view.php?id={id}', 'class' => 'btn-primary'],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('ref', 'Ref Code', $sort) ?>
                                <?= sort_th('name', 'Name', $sort) ?>
                                <?= sort_th('document', 'Document', $sort) ?>
                                <th>Purpose</th>
                                <?= sort_th('channel', 'Channel', $sort) ?>
                                <th>Copies</th>
                                <?= sort_th('amount', 'Amount', $sort, 'desc') ?>
                                <?= sort_th('issued', 'Issued', $sort, 'desc') ?>
                                <?= sort_th('valid', 'Valid Until', $sort) ?>
                                <?= sort_th('status', 'Status', $sort) ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($requests)): ?>
                                <tr><td colspan="11" class="text-center">No documents found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($requests as $r): ?>
                                <?php $past = $r['status_name'] === DOCREQ_STATUS_COMPLETED && docreq_is_past_validity($r['valid_until']); ?>
                                <tr>
                                    <?= render_select_td((int) $r['id']) ?>
                                    <td><strong><?= esc($r['ref_code']) ?></strong></td>
                                    <td><?= esc(trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname'])) ?></td>
                                    <td><?= esc($r['doctype_name'] ?? 'Unknown') ?></td>
                                    <td class="purpose-cell"><?= esc((string) $r['docreq_purpose']) ?></td>
                                    <td><span class="channel-tag"><?= $r['channel'] === DOCREQ_CHANNEL_WALKIN ? 'Walk-in' : 'Online' ?></span></td>
                                    <td><?= esc(issued_copies_cell($r)) ?></td>
                                    <td><?= $r['amount'] !== null ? '₱' . number_format((float) $r['amount'], 2) : '' ?></td>
                                    <td><?= $r['issued_on'] ? esc(format_date($r['issued_on'], 'M d, Y')) : '' ?></td>
                                    <td><?= $r['issued_on'] ? ($r['valid_until'] ? esc(format_date($r['valid_until'], 'M d, Y')) : 'No expiry') : '' ?></td>
                                    <td>
                                        <?php $label = $past ? 'Expired' : docreq_status_label($r['status_name']); ?>
                                        <span class="badge" style="background-color:<?= $past ? 'var(--color-warning)' : docreq_status_badge_color($r['status_name']) ?>;">
                                            <?= esc($label) ?>
                                        </span>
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
                                <a href="index.php?<?= esc(dr_query(['page' => $p])) ?>" class="btn btn-secondary"><?= $p ?></a>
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
