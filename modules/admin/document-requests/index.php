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

require_permission('document_requests.view');

$search = trim($_GET['q'] ?? '');

// Status filter. Defaults to "Open" — the requests still needing staff
// action (Submitted + In Evaluation). Completed requests are done work;
// they stay one click away via the dropdown or the Completed card.
// (Rejected requests are archived on rejection, so they never appear here.)
$status_options = array_merge(['Open'], DOCREQ_STATUSES, ['All']);
$status_filter = $_GET['status'] ?? 'Open';
if (!in_array($status_filter, $status_options, true)) {
    $status_filter = 'Open';
}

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

if ($status_filter === 'Open') {
    $where .= ' AND dr.docreq_status IN (?, ?)';
    $params[] = docreq_status_id($pdo, 'Submitted');
    $params[] = docreq_status_id($pdo, 'Evaluation');
} elseif (in_array($status_filter, DOCREQ_STATUSES, true)) {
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

// Column sort. Expressions are qualified (this query LEFT JOINs three
// lookup tables). "Channel" is a resident_id IS NULL test, not a column,
// so it isn't sortable. See resolve_sort() / sort_th().
$sort = resolve_sort([
    'ref'       => 'dr.ref_code',
    'first'     => 'dr.firstname',
    'middle'    => 'dr.midname',
    'last'      => 'dr.lastname',
    'document'  => 'dt.doctype_name',
    'payment'   => 'pt.type_name',
    'status'    => 'drs.status_name',
    'requested' => 'dr.date_added',
], 'requested', 'desc', 'dr.id');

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
     {$sort['sql']}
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

$message = get_message();

/** Preserve the current filters when building pagination / card links. */
function dr_query(array $overrides = []): string
{
    $merged = array_merge([
        'q' => $_GET['q'] ?? '',
        'status' => $_GET['status'] ?? '',
        'channel' => $_GET['channel'] ?? '',
        'sort' => $_GET['sort'] ?? '',
        'dir' => $_GET['dir'] ?? '',
    ], $overrides);
    if (($merged['status'] ?? '') === 'Open') {
        $merged['status'] = '';   // "Open" is the default — keep it out of the URL
    }
    return http_build_query(array_filter($merged, fn ($v) => $v !== '' && $v !== null));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Requests — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .badge { color:#fff; padding:4px 8px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .channel-tag { font-size:12px; padding:2px 8px; border-radius:10px; background:var(--color-surface-2); border:1px solid var(--color-border); }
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
            <?php render_admin_sidebar('document_requests'); ?>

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

                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search ref code, name, or email…',
                        'label'       => 'Search document requests',
                    ],
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Open',
                            'options' => array_merge(
                                ['Open' => 'Open (Submitted + In Evaluation)'],
                                array_combine(DOCREQ_STATUSES, DOCREQ_STATUSES),
                                ['All' => 'All statuses']
                            ),
                        ],
                        [
                            'name'    => 'channel',
                            'chip'    => 'Channel',
                            'value'   => $channel_filter,
                            'default' => '',
                            'options' => [
                                ''       => 'All channels',
                                'online' => 'Online',
                                'walkin' => 'Walk-in',
                            ],
                        ],
                    ],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Walk-in Request', 'href' => 'form.php'],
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
                                <?= sort_th('first', 'First Name', $sort) ?>
                                <?= sort_th('middle', 'Middle Name', $sort) ?>
                                <?= sort_th('last', 'Last Name', $sort) ?>
                                <?= sort_th('document', 'Document', $sort) ?>
                                <th>Channel</th>
                                <?= sort_th('payment', 'Payment', $sort) ?>
                                <?= sort_th('status', 'Status', $sort) ?>
                                <?= sort_th('requested', 'Requested', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($requests)): ?>
                                <tr><td colspan="10" class="text-center">No document requests found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($requests as $r): ?>
                                <tr>
                                    <?= render_select_td((int)$r['id']) ?>
                                    <td><strong><?= esc($r['ref_code']) ?></strong></td>
                                    <td><?= esc($r['firstname']) ?></td>
                                    <td><?= esc($r['midname'] ?? '') ?></td>
                                    <td><?= esc($r['lastname']) ?></td>
                                    <td><?= esc($r['doctype_name'] ?? 'Unknown') ?></td>
                                    <td><span class="channel-tag"><?= $r['resident_id'] ? 'Online' : 'Walk-in' ?></span></td>
                                    <td><?= esc($r['payment_name'] ?? '—') ?></td>
                                    <td>
                                        <span class="badge" style="background-color:<?= docreq_status_badge_color($r['status_name']) ?>;">
                                            <?= esc($r['status_name'] ?? 'Unknown') ?>
                                        </span>
                                    </td>
                                    <td><?= esc(format_date($r['date_added'], 'M d, Y')) ?></td>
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
