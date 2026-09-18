<?php
/**
 * =====================================================================
 * RESIDENT RECORDS — modules/admin/residents/index.php
 * =====================================================================
 * Lists active residents (archive IS NULL) with search + pagination.
 * This page only READS from the database — every write (add/edit/
 * archive) goes through controller.php. See controller.php's top
 * comment block for the full explanation of this module's pattern.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

// Only System Administrator, Barangay Chairman, and Barangay Secretary
// reach Resident Records (CLAUDE.md's role table) — anyone else hitting
// this URL directly gets a 403, not just a hidden menu link.
require_permission('residents.view');

$search = trim($_GET['q'] ?? '');

// Residency-status filter ("weeding"). Defaults to Active so the list is
// the current population unless staff deliberately look at the rest.
$status_options = ['Active', 'Deceased', 'Moved Out', 'All'];
$status_filter = $_GET['status'] ?? 'Active';
if (!in_array($status_filter, $status_options, true)) {
    $status_filter = 'Active';
}

// The Status column only earns its place when the list can hold more than
// one status. In the default "Active" view every row would read "Active",
// so drop the column there (the filter chip already says as much).
$show_status_col = $status_filter !== 'Active';

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

/** Pill colour for a residency_status value (see components.css `.badge`). */
function residency_status_badge_color(string $status): string {
    return match ($status) {
        'Deceased'  => 'var(--color-text-light)',
        'Moved Out' => 'var(--color-warning)',
        default     => 'var(--color-success)',
    };
}

// The WHERE clause TEXT here is a fixed string we build ourselves —
// never built from user input. Only the actual search VALUE goes
// through a `?` placeholder below, so this is just as injection-safe
// as a single static query would be.
$where = 'archive IS NULL';
$params = [];
if ($search !== '') {
    $where .= ' AND (firstname LIKE ? OR lastname LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($status_filter !== 'All') {
    $where .= ' AND residency_status = ?';
    $params[] = $status_filter;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM resident_records WHERE $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

// Column sort. Whitelist of sort key => real column(s); anything else in
// ?sort falls back to name A–Z. See resolve_sort() / sort_th().
$sort = resolve_sort([
    'id'       => 'id',
    'first'    => 'firstname',
    'middle'   => 'midname',
    'last'     => 'lastname',
    'dob'      => 'dob',
    'gender'   => 'gender',
    'contact'  => 'contact_no',
    'status'   => 'residency_status',
], 'last');

// LIMIT/OFFSET are bound explicitly as PDO::PARAM_INT via bindValue()
// rather than passed through execute($params) like the search terms
// above. execute() binds every value as a string by default, and MySQL
// can be picky about a LIMIT clause receiving something that isn't
// unambiguously an integer — bindValue() lets us be explicit about the
// type for just these two.
$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, dob, gender, contact_no, residency_status
     FROM resident_records
     WHERE $where
     {$sort['sql']}
     LIMIT ? OFFSET ?"
);
$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index++, $value, PDO::PARAM_STR);
}
$stmt->bindValue($param_index++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$residents = $stmt->fetchAll();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resident Records — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <!-- HEADER / NAVBAR -->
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
            <?php render_admin_sidebar('residents'); ?>

            <!-- MAIN CONTENT -->
            <div class="main-content">
                <div class="page-header">
                    <h1>Resident Records</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <!-- TOOLBAR: SEARCH + FILTER -->
                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search residents by name…',
                        'label'       => 'Search residents by name',
                    ],
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Active',
                            'options' => [
                                'Active'    => 'Active',
                                'Deceased'  => 'Deceased',
                                'Moved Out' => 'Moved Out',
                                'All'       => 'All statuses',
                            ],
                        ],
                    ],
                ]); ?>

                <!-- SELECTION TOOLBAR: Add / Edit (1 row) / Archive (1+ rows) -->
                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Resident', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                        ['label' => 'Weed / change status', 'href' => 'status.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'noun'        => 'resident',
                            'verb'        => 'Archive',
                        ],
                    ],
                ]); ?>

                <!-- RESIDENTS TABLE -->
                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('id', 'ID', $sort) ?>
                                <?= sort_th('first', 'First Name', $sort) ?>
                                <?= sort_th('middle', 'Middle Name', $sort) ?>
                                <?= sort_th('last', 'Last Name', $sort) ?>
                                <?= sort_th('dob', 'DOB', $sort, 'desc') ?>
                                <?= sort_th('gender', 'Gender', $sort) ?>
                                <?= sort_th('contact', 'Contact', $sort) ?>
                                <?php if ($show_status_col): ?><?= sort_th('status', 'Status', $sort) ?><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($residents)): ?>
                                <tr><td colspan="<?= $show_status_col ? 9 : 8 ?>" class="text-center">No residents found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($residents as $r): ?>
                                <?php $rstatus = $r['residency_status'] ?: 'Active'; ?>
                                <tr>
                                    <?= render_select_td((int)$r['id']) ?>
                                    <td><?= (int)$r['id'] ?></td>
                                    <td><?= esc($r['firstname']) ?></td>
                                    <td><?= esc($r['midname'] ?? '') ?></td>
                                    <td><?= esc($r['lastname']) ?></td>
                                    <td><?= esc(format_date($r['dob'])) ?></td>
                                    <td><?= esc($r['gender'] ?? '') ?></td>
                                    <td><?= esc($r['contact_no'] ?? '') ?></td>
                                    <?php if ($show_status_col): ?>
                                        <td>
                                            <span class="badge" style="background-color:<?= residency_status_badge_color($rstatus) ?>;">
                                                <?= esc($rstatus) ?>
                                            </span>
                                        </td>
                                    <?php endif; ?>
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
                            if ($status_filter !== 'Active') {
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
