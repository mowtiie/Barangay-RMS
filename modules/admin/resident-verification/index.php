<?php
/**
 * =====================================================================
 * RESIDENT VERIFICATION QUEUE — modules/admin/resident-verification/index.php
 * =====================================================================
 * Lists resident self-registrations awaiting review (Phase 6B,
 * MODULE_SPEC.md Registration section). This page only READS — Approve/
 * Reject go through controller.php, viewing one registration's ID/GPS
 * goes through review.php.
 *
 * Role check: System Administrator + Barangay Secretary ONLY (narrower
 * than most of the RMS — this handles a resident's government ID scan,
 * sensitive PII under RA 10173, so Chairman/BHW don't get a pass here
 * the way they might elsewhere).
 *
 * WHY "AND username IS NOT NULL": verification_status is only
 * meaningful for a self-registered portal account. A BHW/Secretary-
 * encoded offline resident has no username and never went through
 * register.php, but got the same schema-level default when the Phase
 * 6B ALTER TABLE ran — this filter keeps those out of the queue.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php';

require_permission('resident_verification.view');

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$total = (int)$pdo->query(
    "SELECT COUNT(*) FROM resident_records WHERE verification_status = 'Pending' AND username IS NOT NULL AND archive IS NULL"
)->fetchColumn();
$total_pages = max(1, (int)ceil($total / $per_page));

// Distance-from-center flagging (a screening AID, not proof — same
// caveat as the GPS map link on review.php): only active once the
// Chairman/Secretary has set a center point in Barangay Settings. Purely
// advisory — it changes sort/badge, never what a Secretary is allowed to
// approve.
$center_lat = barangay_setting('verification_center_lat');
$center_lng = barangay_setting('verification_center_lng');
$radius_km = (float) barangay_setting('verification_radius_km');
$has_center = $center_lat !== '' && $center_lng !== '';

// Column sort. Defaults to oldest-first so nothing sits ignored at the
// bottom of the queue. See resolve_sort() / sort_th().
$sort_columns = [
    'first'      => 'firstname',
    'middle'     => 'midname',
    'last'       => 'lastname',
    'email'      => 'email',
    'id_type'    => 'id_document_type',
    'registered' => 'date_added',
];
if ($has_center) {
    // 'distance_km' is a SELECT-list alias (added below), not a table
    // column, but it still passes resolve_sort()'s identifier check and
    // MySQL accepts an alias in ORDER BY.
    $sort_columns['distance'] = 'distance_km';
}
$sort = resolve_sort($sort_columns, 'registered', 'asc');

$distance_select = '';
$params = [];
if ($has_center) {
    // Haversine distance in km. gps_lat/gps_lng are always present for a
    // self-registered account (register.php requires both), so no NULL
    // handling needed here.
    // Each occurrence gets its own placeholder name — PDO_MYSQL with
    // EMULATE_PREPARES off (config/db.php) rejects a named placeholder
    // reused more than once in the same query ("Invalid parameter number").
    $distance_select = ',
         (6371 * ACOS(
             LEAST(1, GREATEST(-1,
                 COS(RADIANS(:center_lat_a)) * COS(RADIANS(gps_lat)) * COS(RADIANS(gps_lng) - RADIANS(:center_lng))
                 + SIN(RADIANS(:center_lat_b)) * SIN(RADIANS(gps_lat))
             ))
         )) AS distance_km';
    $params[':center_lat_a'] = (float) $center_lat;
    $params[':center_lat_b'] = (float) $center_lat;
    $params[':center_lng'] = (float) $center_lng;
}

$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, email, id_document_type, date_added{$distance_select}
     FROM resident_records
     WHERE verification_status = 'Pending' AND username IS NOT NULL AND archive IS NULL
     {$sort['sql']}
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $name => $value) {
    $stmt->bindValue($name, $value);
}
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
    <title>Resident Verification — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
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
            <?php render_admin_sidebar('resident_verification'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Resident Verification</h1>
                    <p class="text-muted">Self-registered accounts awaiting ID and location review.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php if (!$has_center): ?>
                    <div class="alert alert-info">
                        No verification center is set, so registrations aren't flagged by distance.
                        <?php if (has_permission('barangay_settings.edit')): ?>
                            <a href="<?= esc(BASE_URL) ?>/modules/admin/barangay-settings/index.php">Set one in Barangay Settings</a>
                            to sort/flag this queue by how far each registration's reported location is from the barangay.
                        <?php endif; ?>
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
                                <?= sort_th('email', 'Email', $sort) ?>
                                <?= sort_th('id_type', 'ID Type', $sort) ?>
                                <?= sort_th('registered', 'Date Registered', $sort, 'desc') ?>
                                <?php if ($has_center): ?>
                                    <?= sort_th('distance', 'Distance', $sort) ?>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pending)): ?>
                                <tr><td colspan="<?= $has_center ? 8 : 7 ?>" class="text-center">No pending registrations. All caught up.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($pending as $r): ?>
                                <tr>
                                    <?= render_select_td((int)$r['id']) ?>
                                    <td><?= esc($r['firstname']) ?></td>
                                    <td><?= esc($r['midname'] ?? '') ?></td>
                                    <td><?= esc($r['lastname']) ?></td>
                                    <td><?= esc($r['email'] ?? '') ?></td>
                                    <td><?= esc($r['id_document_type'] ?? '') ?></td>
                                    <td><?= esc(format_date($r['date_added'], 'M d, Y h:i A')) ?></td>
                                    <?php if ($has_center): ?>
                                        <?php $dist = (float) $r['distance_km']; $in_area = $dist <= $radius_km; ?>
                                        <td>
                                            <?= number_format($dist, 1) ?> km
                                            <span class="badge" style="background-color: var(<?= $in_area ? '--color-success' : '--color-warning' ?>);">
                                                <?= $in_area ? 'In area' : 'Review closely' ?>
                                            </span>
                                        </td>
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
