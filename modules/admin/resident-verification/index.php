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

require_once __DIR__ . '/../../../includes/id-screening.php';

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

$screening_on = id_screenings_available($pdo);
const SCREENING_FILTERS = [
    'All'             => 'All results',
    'Looks valid'     => 'Looks valid',
    'Needs attention' => 'Needs attention',
    'Not screened'    => 'Not screened',
];
$screening_filter = $_GET['screening'] ?? 'All';
if (!$screening_on || !array_key_exists($screening_filter, SCREENING_FILTERS)) {
    $screening_filter = 'All';
}
$join = $screening_on ? 'LEFT JOIN id_screenings s ON s.resident_id = r.id AND s.archive IS NULL' : '';

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = 'r.username IS NOT NULL AND r.archive IS NULL';
$params = [];
if ($status_filter !== 'All') {
    $where .= ' AND r.verification_status = ?';
    $params[] = $status_filter;
}
if ($search !== '') {
    $where .= ' AND (r.firstname LIKE ? OR r.midname LIKE ? OR r.lastname LIKE ? OR r.email LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

if ($screening_filter === 'Not screened') {
    $where .= " AND (s.verdict IS NULL OR s.verdict = 'Not screened')";
} elseif ($screening_filter !== 'All') {
    $where .= ' AND s.verdict = ?';
    $params[] = $screening_filter;
}

$count = $pdo->prepare("SELECT COUNT(*) FROM resident_records r $join WHERE $where");
$count->execute($params);
$total = (int)$count->fetchColumn();
$total_pages = max(1, (int)ceil($total / $per_page));

$sort_columns = [
    'first'      => 'r.firstname',
    'middle'     => 'r.midname',
    'last'       => 'r.lastname',
    'email'      => 'r.email',
    'id_type'    => 'r.id_document_type',
    'registered' => 'r.date_added',
    'status'     => 'r.verification_status',
] + ($screening_on ? ['screening' => 's.verdict'] : []);
$sort = resolve_sort($sort_columns, 'registered', $status_filter === VERIFICATION_PENDING ? 'asc' : 'desc', 'r.id');

$stmt = $pdo->prepare(
    "SELECT r.id, r.firstname, r.midname, r.lastname, r.email, r.id_document_type, r.date_added, r.verification_status,
            " . ($screening_on ? 's.verdict' : 'NULL') . " AS screening
     FROM resident_records r
     $join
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
                    <p class="text-muted">Self-registered accounts. Pending ones await ID review; use Status to see approved or rejected.</p>
                    <?php if (has_permission('resident_verification.walkin')): ?>
                        <a href="walk-in.php" class="btn btn-primary">Register a resident in person</a>
                    <?php endif; ?>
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
                    ] + ($screening_on ? [[
                        'name'    => 'screening',
                        'chip'    => 'ID check',
                        'value'   => $screening_filter,
                        'default' => 'All',
                        'options' => SCREENING_FILTERS,
                    ]] : []),
                ]); ?>

                <div class="table-container" data-autorefresh="45"<?= sse_region_attrs($pdo, 'verification') ?>>
                    <table class="table-striped" data-row-links>
                        <thead>
                            <tr>
                                <?= sort_th('first', 'First Name', $sort) ?>
                                <?= sort_th('middle', 'Middle Name', $sort) ?>
                                <?= sort_th('last', 'Last Name', $sort) ?>
                                <?= sort_th('id_type', 'ID Type', $sort) ?>
                                <?= sort_th('registered', 'Date Registered', $sort, 'desc') ?>
                                <?= sort_th('status', 'Status', $sort) ?>
                                <?php if ($screening_on): ?><?= sort_th('screening', 'ID Check', $sort) ?><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pending)): ?>
                                <tr><td colspan="<?= $screening_on ? 7 : 6 ?>" class="text-center"><?= $status_filter === VERIFICATION_PENDING && $search === '' ? 'No pending registrations. All caught up.' : 'No registrations found.' ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($pending as $r): ?>
                                <tr data-href="review.php?id=<?= (int)$r['id'] ?>">
                                    <td><a href="review.php?id=<?= (int)$r['id'] ?>"><?= esc($r['firstname']) ?></a></td>
                                    <td><?= esc($r['midname'] ?? '') ?></td>
                                    <td><?= esc($r['lastname']) ?></td>
                                    <td><?= esc($r['id_document_type'] ?? '') ?></td>
                                    <td><?= esc(format_date($r['date_added'], 'M d, Y h:i A')) ?></td>
                                    <td><?= esc($r['verification_status'] === VERIFICATION_VERIFIED ? 'Approved' : $r['verification_status']) ?></td>
                                    <?php if ($screening_on): ?>
                                        <td><?php if ($r['screening']): ?><span class="badge" style="background-color:<?= id_screen_verdict_color($r['screening']) ?>;"><?= esc($r['screening']) ?></span><?php else: ?>—<?php endif; ?></td>
                                    <?php endif; ?>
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
                            if ($screening_filter !== 'All') {
                                $query['screening'] = $screening_filter;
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
