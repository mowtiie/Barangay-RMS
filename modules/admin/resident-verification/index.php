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
require_once __DIR__ . '/../../../includes/registration-check.php';

require_permission('resident_verification.view');

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$total = (int)$pdo->query(
    "SELECT COUNT(*) FROM resident_records WHERE verification_status = 'Pending' AND username IS NOT NULL AND archive IS NULL"
)->fetchColumn();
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
    'bhw'        => 'bhw_check_result',
];
$sort = resolve_sort($sort_columns, 'registered', 'asc');

$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, email, id_document_type, date_added,
            gps_lat, gps_lng, gps_accuracy_m, gps_in_boundary, bhw_check_result
     FROM resident_records
     WHERE verification_status = 'Pending' AND username IS NOT NULL AND archive IS NULL
     {$sort['sql']}
     LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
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
                    <p class="text-muted">
                        <?php if (has_permission('resident_verification.decide')): ?>
                            Self-registered accounts awaiting ID and location review. A BHW may have checked some first.
                        <?php else: ?>
                            Self-registered accounts awaiting review. Open one, look at the ID and location, and add your check. The Secretary or Chairman makes the final decision.
                        <?php endif; ?>
                    </p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_list_toolbar([
                    'single' => [
                        ['label' => 'Review', 'href' => 'review.php?id={id}', 'class' => 'btn-primary'],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('first', 'First Name', $sort) ?>
                                <?= sort_th('middle', 'Middle Name', $sort) ?>
                                <?= sort_th('last', 'Last Name', $sort) ?>
                                <?= sort_th('id_type', 'ID Type', $sort) ?>
                                <?= sort_th('registered', 'Date Registered', $sort, 'desc') ?>
                                <?= sort_th('location', 'Location', $sort) ?>
                                <?= sort_th('bhw', 'BHW Check', $sort) ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pending)): ?>
                                <tr><td colspan="8" class="text-center">No pending registrations. All caught up.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($pending as $r): ?>
                                <tr>
                                    <?= render_select_td((int)$r['id']) ?>
                                    <td><?= esc($r['firstname']) ?></td>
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
                                    <td><?= registration_check_badge($r['bhw_check_result']) ?></td>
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
