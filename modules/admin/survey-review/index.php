<?php
/**
 * =====================================================================
 * SURVEY REVIEW QUEUE — modules/admin/survey-review/index.php
 * =====================================================================
 * Defaults to the Pending queue (MODULE_SPEC.md 1.1.3), oldest first —
 * same as Resident Verification, so nothing sits ignored at the bottom.
 * A Status filter (Pending/Verified/Rejected/All) and a Flag filter
 * uncover the decision history one dropdown away, same pattern as Court
 * Reservations / Document Requests. duplicate_flag=1 rows get a visible
 * warning badge so reviewers know to look closer at review.php's
 * side-by-side comparison before deciding.
 *
 * Role check: System Administrator, Barangay Secretary, Barangay
 * Health Worker. Deliberately NOT Chairman, even though CLAUDE.md's
 * role table normally gives Chairman everything Secretary can do —
 * this queue exists to compare a submission against another resident's
 * PII to decide if it's a duplicate, the same category of sensitive
 * lookup Resident Verification narrows to Admin+Secretary only (see
 * that module's index.php comment). BHW is admitted specifically
 * because MODULE_SPEC.md 1.1.3 names BHW as one of the two roles who
 * can verify survey data — this is BHW's one and only admin-side module
 * (CLAUDE.md: BHW gets "data-collection modules only").
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_permission('survey_review.view');

// Status filter. Defaults to Pending (the queue that needs a decision);
// Verified / Rejected / All are the decision history, one dropdown away
// — same pattern as Court Reservations / Document Requests.
$status_options = ['Pending', VERIFICATION_VERIFIED, VERIFICATION_REJECTED, 'All'];
$status_filter = $_GET['status'] ?? 'Pending';
if (!in_array($status_filter, $status_options, true)) {
    $status_filter = 'Pending';
}

// Flag filter — narrow to (or exclude) submissions the duplicate check
// flagged, independent of status.
$flag_filter = $_GET['flag'] ?? '';
if (!in_array($flag_filter, ['1', '0'], true)) {
    $flag_filter = '';
}

// The Status column only matters once the list mixes statuses. In the
// default "Pending" queue every row is Pending, so drop the column there.
$show_status_col = $status_filter !== 'Pending';

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = '1=1';
$params = [];
if ($status_filter !== 'All') {
    $where .= ' AND verification_status = ?';
    $params[] = $status_filter;
}
if ($flag_filter !== '') {
    $where .= ' AND duplicate_flag = ?';
    $params[] = $flag_filter;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM survey_submissions WHERE $where");
$count_stmt->execute($params);
$total = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total / $per_page));

// Column sort. Name and Date of Birth live inside the submitted_data
// JSON blob, so they can't be sorted in SQL — only the real columns are
// sortable. Default direction follows the status filter, same as Court
// Reservations: the Pending queue shows the oldest submission first (act
// before it goes stale); the history views show the most recent first.
// See resolve_sort() / sort_th().
$sort = resolve_sort([
    'via'    => 'submitted_via',
    'flag'   => 'duplicate_flag',
    'status' => 'verification_status',
    'date'   => 'date_added',
], 'date', $status_filter === 'Pending' ? 'asc' : 'desc');

$stmt = $pdo->prepare(
    "SELECT id, submitted_data, submitted_via, duplicate_flag, verification_status, date_added
     FROM survey_submissions
     WHERE $where
     {$sort['sql']}
     LIMIT ? OFFSET ?"
);
$bind = 1;
foreach ($params as $value) {
    $stmt->bindValue($bind++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($bind++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($bind++, $offset, PDO::PARAM_INT);
$stmt->execute();
$pending = $stmt->fetchAll();

$message = get_message();
$is_bhw = $_SESSION['user_access'] === ROLE_BHW;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Survey Review — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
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
            <?php render_admin_sidebar('survey_review'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Survey Review</h1>
                    <p class="text-muted">Survey submissions awaiting duplicate-check review before they're added to Resident Records.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_filter_bar([
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Pending',
                            'options' => [
                                'Pending'              => 'Pending',
                                VERIFICATION_VERIFIED  => 'Verified',
                                VERIFICATION_REJECTED  => 'Rejected',
                                'All'                  => 'All statuses',
                            ],
                        ],
                        [
                            'name'    => 'flag',
                            'chip'    => 'Flag',
                            'value'   => $flag_filter,
                            'default' => '',
                            'options' => [
                                ''  => 'All',
                                '1' => 'Possible duplicate',
                                '0' => 'No match found',
                            ],
                        ],
                    ],
                ]); ?>

                <?php render_list_toolbar([
                    'add'    => $is_bhw ? ['label' => '+ BHW Intake', 'href' => 'bhw-intake.php'] : null,
                    'single' => [
                        ['label' => 'Review', 'href' => 'review.php?id={id}', 'class' => 'btn-primary'],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <th>First Name</th>
                                <th>Middle Name</th>
                                <th>Last Name</th>
                                <th>Date of Birth</th>
                                <?= sort_th('via', 'Submitted Via', $sort) ?>
                                <?= sort_th('flag', 'Flag', $sort, 'desc') ?>
                                <?php if ($show_status_col): ?><?= sort_th('status', 'Status', $sort) ?><?php endif; ?>
                                <?= sort_th('date', 'Date Submitted', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pending)): ?>
                                <tr><td colspan="<?= $show_status_col ? 9 : 8 ?>" class="text-center">No <?= $status_filter === 'All' ? '' : strtolower($status_filter) . ' ' ?>survey submissions found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($pending as $row): ?>
                                <?php $data = json_decode($row['submitted_data'], true) ?: []; ?>
                                <tr>
                                    <?= render_select_td((int)$row['id']) ?>
                                    <td><?= esc($data['firstname'] ?? '') ?></td>
                                    <td><?= esc($data['midname'] ?? '') ?></td>
                                    <td><?= esc($data['lastname'] ?? '') ?></td>
                                    <td><?= esc(!empty($data['dob']) ? format_date($data['dob']) : '—') ?></td>
                                    <td><?= esc($row['submitted_via']) ?></td>
                                    <td>
                                        <?php if ((int) $row['duplicate_flag'] === 1): ?>
                                            <span class="badge" style="background-color:var(--color-danger);">Possible Duplicate</span>
                                        <?php else: ?>
                                            <span class="badge" style="background-color:var(--color-success);">No Match Found</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($show_status_col): ?>
                                        <td><span class="badge" style="background-color:<?= survey_status_badge_color($row['verification_status']) ?>;"><?= esc($row['verification_status']) ?></span></td>
                                    <?php endif; ?>
                                    <td><?= esc(format_date($row['date_added'], 'M d, Y h:i A')) ?></td>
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
                            if ($status_filter !== 'Pending') {
                                $query['status'] = $status_filter;
                            }
                            if ($flag_filter !== '') {
                                $query['flag'] = $flag_filter;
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
