<?php
/**
 * Self-registrations awaiting review. Read-only: Approve / Reject go through controller.php, one
 * registration's ID and location through review.php. Narrow on purpose, since it exposes a government
 * ID scan (sensitive PII, RA 10173).
 * The filter `username IS NOT NULL` matters: verification_status only means something for a
 * self-registered portal account. A staff-encoded resident has no username but got the same schema
 * default, so this keeps them out of the queue.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/location-check.php';

require_permission('resident_verification.view');

$search = trim($_GET['q'] ?? '');
const VERIFICATION_STATUS_FILTERS = [
    VERIFICATION_PENDING  => 'Pending',
    VERIFICATION_VERIFIED => 'Approved',
    VERIFICATION_REJECTED => 'Rejected',
    'All'                 => 'All statuses',
];
$status_filter = $_GET['status'] ?? VERIFICATION_PENDING;
if (!array_key_exists($status_filter, VERIFICATION_STATUS_FILTERS)) {
    $status_filter = VERIFICATION_PENDING;
}

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = 'username IS NOT NULL AND archive IS NULL';
$params = [];
if ($status_filter !== 'All') {
    $where .= ' AND verification_status = ?';
    $params[] = $status_filter;
}
if ($search !== '') {
    $where .= ' AND (firstname LIKE ? OR midname LIKE ? OR lastname LIKE ? OR email LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

$count = $pdo->prepare("SELECT COUNT(*) FROM resident_records WHERE $where");
$count->execute($params);
$total = (int)$count->fetchColumn();
$total_pages = max(1, (int)ceil($total / $per_page));

// Location column (2026-10, includes/location-check.php): inside / near /
// outside the Barangay Balibago boundary, from gps_in_boundary stored at
// registration. A screening aid, not proof; it changes sort/badge, never
// what a Secretary is allowed to approve.
//
// Column sort. Defaults to oldest-first so nothing sits ignored at the
// bottom of the queue. See resolve_sort() / sort_th(). Sorting Location
// ascending puts outside-the-boundary registrations first.
$sort_columns = [
    'first'      => 'firstname',
    'middle'     => 'midname',
    'last'       => 'lastname',
    'email'      => 'email',
    'id_type'    => 'id_document_type',
    'registered' => 'date_added',
    'location'   => 'gps_in_boundary',
    'status'     => 'verification_status',
];
$sort = resolve_sort($sort_columns, 'registered', $status_filter === VERIFICATION_PENDING ? 'asc' : 'desc');

$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, email, id_document_type, date_added, verification_status,
            gps_lat, gps_lng, gps_accuracy_m, gps_in_boundary
     FROM resident_records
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
$pending = $stmt->fetchAll();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resident Verification | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('resident_verification'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Resident Verification</h1>
                    <p class="text-muted">Self-registered accounts. Pending ones await ID and location review; use Status to see approved or rejected.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search name or email…',
                        'label'       => 'Search registrations',
                    ],
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => VERIFICATION_PENDING,
                            'options' => VERIFICATION_STATUS_FILTERS,
                        ],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <?= sort_th('first', 'First Name', $sort) ?>
                                <?= sort_th('middle', 'Middle Name', $sort) ?>
                                <?= sort_th('last', 'Last Name', $sort) ?>
                                <?= sort_th('id_type', 'ID Type', $sort) ?>
                                <?= sort_th('registered', 'Date Registered', $sort, 'desc') ?>
                                <?= sort_th('location', 'Location', $sort) ?>
                                <?= sort_th('status', 'Status', $sort) ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pending)): ?>
                                <tr><td colspan="7" class="text-center"><?= $status_filter === VERIFICATION_PENDING && $search === '' ? 'No pending registrations. All caught up.' : 'No registrations found.' ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($pending as $r): ?>
                                <tr>
                                    <td><a href="review.php?id=<?= (int)$r['id'] ?>"><?= esc($r['firstname']) ?></a></td>
                                    <td><?= esc($r['midname'] ?? '') ?></td>
                                    <td><?= esc($r['lastname']) ?></td>
                                    <td><?= esc($r['id_document_type'] ?? '') ?></td>
                                    <td><?= esc(format_date($r['date_added'], 'M d, Y h:i A')) ?></td>
                                    <?php $loc = location_assessment(
                                        $r['gps_lat'], $r['gps_lng'],
                                        $r['gps_accuracy_m'] !== null ? (int) $r['gps_accuracy_m'] : null,
                                        $r['gps_in_boundary'] !== null ? (int) $r['gps_in_boundary'] : null
                                    ); ?>
                                    <?php if ($loc === null): ?>
                                        <td class="text-muted">&mdash;</td>
                                    <?php else: ?>
                                        <td><?= location_badge($loc) ?><br><small class="text-muted"><?= esc($loc['detail']) ?></small></td>
                                    <?php endif; ?>
                                    <td><?= esc($r['verification_status'] === VERIFICATION_VERIFIED ? 'Approved' : $r['verification_status']) ?></td>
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
                            if ($status_filter !== VERIFICATION_PENDING) {
                                $query['status'] = $status_filter;
                            }
                            if (isset($_GET['sort'])) {
                                $query['sort'] = $sort['key'];
                                $query['dir'] = $sort['dir'];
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
