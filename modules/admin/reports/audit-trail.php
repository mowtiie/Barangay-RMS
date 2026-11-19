<?php
/**
 * The activity log: logins, data changes, document processing. STRICT role check (require_role):
 * System Administrator and Chairman only. It is the one screen of this kind the Administrator keeps
 * after the 2026-09 "not a super-user" revision (for troubleshooting); the Chairman keeps it for
 * independent oversight, including of the Administrator's own actions.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/system-actor.php'; // SYSTEM_ACTOR_USERNAME

// STRICT: Admin + Chairman only (Secretary and BHW never; every other
// report is Chairman + Secretary and does NOT include the Admin).
require_role([ROLE_ADMIN, ROLE_CHAIRMAN]);

// Actor types (2026-10, docs/plans/DOCREQ_REVISION_PLAN.md §10): a row is a
// staff action (user_id), a resident action (resident_id, written by
// log_resident_activity()), or an automatic action under the archived
// `system` account. Both ids NULL = a resident since deleted by data
// retention (resident_id is ON DELETE SET NULL); still a resident row.
const AUDIT_ACTOR_TYPES = ['staff' => 'Staff', 'resident' => 'Residents', 'system' => 'System (automatic)'];

/**
 * What kind of action a row records. Matched on the first word(s) of the description,
 * which log_activity() always starts with a verb. 'activity' is everything except logins,
 * to cut through the login noise.
 */
const AUDIT_ACTION_GROUPS = [
    'signin'   => ['Logins and access',  '^(Logged|Login|Failed|Invalid|Remembered|Access|Reset|Resent)'],
    'added'    => ['Added',         '^(Added|Posted|Created|Recorded|Requested|Request|Booked|Reserved|Submitted|Issued|Registered)'],
    'edited'   => ['Edited',      '^(Edited|Edit|Changed|Rescheduled|Role|Signed|Barangay|Census|Updated|Marked)'],
    'archived' => ['Archived or blocked',    '^(Archived|Blocked|Unblocked|Closed|Deleted|Erased)'],
    'decided'  => ['Decisions',              '^(Verified|Approved|Rejected|Cancelled|Revoked|Reviewed|Granted|Payment|Refunded)'],
    'export'   => ['Exports and views',      '^(Exported|Downloaded|Printed|Reprinted|Viewed)'],
    'system'   => ['Backups and maintenance',     '^(Backup|Restore|Restored|Data|Automatic|Pre|System)'],
];

const AUDIT_TYPE_LABELS = [
    'signin' => 'Access', 'added' => 'Added', 'edited' => 'Edited', 'archived' => 'Archived',
    'decided' => 'Decision', 'export' => 'Export', 'system' => 'Maintenance',
];

$username_filter = trim($_GET['username'] ?? '');
$keyword_filter = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$action_filter = ($_GET['action'] ?? '') === 'activity' || array_key_exists($_GET['action'] ?? '', AUDIT_ACTION_GROUPS) ? (string) $_GET['action'] : '';
$actor_filter = array_key_exists($_GET['actor'] ?? '', AUDIT_ACTOR_TYPES) ? $_GET['actor'] : '';
$from_date = report_filter_date($_GET['from'] ?? '') ?? '';
$to_date = report_filter_date($_GET['to'] ?? '') ?? '';

// Staff usernames for the dropdown (residents have no username).
$usernames = $pdo->query(
    "SELECT DISTINCT u.username FROM user_logs ul JOIN users u ON ul.user_id = u.id ORDER BY u.username"
)->fetchAll(PDO::FETCH_COLUMN);

// A reversed date range would silently return nothing: ignore it and say so (2026-10).
$range_error = null;
if ($from_date !== '' && $to_date !== '' && $from_date > $to_date) {
    $range_error = 'Date range: the start date is after the end date, so the dates were not applied.';
    $from_date = $to_date = '';
}

$where = '';
$params = [];

if ($username_filter !== '') {
    $where .= ' AND u.username = ?';
    $params[] = $username_filter;
}
if ($actor_filter === 'staff') {
    $where .= ' AND ul.user_id IS NOT NULL AND u.username <> ?';
    $params[] = SYSTEM_ACTOR_USERNAME;
} elseif ($actor_filter === 'system') {
    $where .= ' AND u.username = ?';
    $params[] = SYSTEM_ACTOR_USERNAME;
} elseif ($actor_filter === 'resident') {
    $where .= ' AND ul.user_id IS NULL';
}
if ($keyword_filter !== '') {
    $where .= ' AND ul.description LIKE ?';
    $params[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword_filter) . '%';
}
if ($action_filter === 'activity') {
    $where .= ' AND ul.description NOT REGEXP ?';
    $params[] = AUDIT_ACTION_GROUPS['signin'][1];
} elseif ($action_filter !== '') {
    $where .= ' AND ul.description REGEXP ?';
    $params[] = AUDIT_ACTION_GROUPS[$action_filter][1];
}
// Plain range on log_date (not DATE(log_date)) so idx_logs_date serves it; the end is the next midnight to keep the whole last day.
if ($from_date !== '') {
    $where .= ' AND ul.log_date >= ?';
    $params[] = $from_date . ' 00:00:00';
}
if ($to_date !== '') {
    $where .= ' AND ul.log_date < ?';
    $params[] = (new DateTime($to_date))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
}

// LEFT JOIN: resident rows have no users row and must still show up.
$query = "SELECT ul.id, ul.log_date, ul.user_id, ul.resident_id, u.username, ul.description
          FROM user_logs ul
          LEFT JOIN users u ON ul.user_id = u.id
          WHERE 1=1 $where
          ORDER BY ul.log_date DESC, ul.id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$logs = $stmt->fetchAll();
$total_logs = count($logs);

/** Who performed a logged action, as shown in the report (no names: see the audit log message rule). */
function audit_actor_label(array $log): string
{
    if ($log['user_id'] !== null) {
        return $log['username'] === SYSTEM_ACTOR_USERNAME ? 'System' : (string) $log['username'];
    }
    return $log['resident_id'] !== null ? 'Resident #' . (int) $log['resident_id'] : 'Resident (deleted)';
}

/** The short label for what kind of action a description records (first matching group wins, as in the Action filter). */
function audit_type_label(string $description): string
{
    foreach (AUDIT_TYPE_LABELS as $key => $label) {
        if (preg_match('~' . AUDIT_ACTION_GROUPS[$key][1] . '~i', $description)) {
            return $label;
        }
    }
    return 'Other';
}

// Export rows, shared by the on-screen table, CSV and print-to-PDF.
$columns = ['Date/Time', 'User', 'Activity', 'Details'];
$rows = [];
$ids = [];   // resident id for a resident's own action, so the Actor cell can link to the record
foreach ($logs as $log) {
    $ids[] = ($log['user_id'] === null && $log['resident_id'] !== null) ? (int) $log['resident_id'] : null;
    $rows[] = [
        format_date($log['log_date'], 'M j, Y g:i A'),
        audit_actor_label($log),
        audit_type_label((string) ($log['description'] ?? '')),
        $log['description'] ?? '',
    ];
}

// The same removable chips the other reports show (this page has its own filter form).
$filters = ['chips' => [], 'clear' => []];
foreach ([
    ['actor', 'User type', AUDIT_ACTOR_TYPES[$actor_filter] ?? ''],
    ['username', 'Staff account', $username_filter],
    ['action', 'Activity', $action_filter === 'activity' ? 'Everything except logins' : (AUDIT_ACTION_GROUPS[$action_filter][0] ?? '')],
    ['q', 'Search', $keyword_filter],
    ['from', 'From', $from_date !== '' ? date('M j, Y', strtotime($from_date)) : ''],
    ['to', 'To', $to_date !== '' ? date('M j, Y', strtotime($to_date)) : ''],
] as [$param, $label, $value]) {
    if ($value !== '') {
        $filters['chips'][] = ['text' => $label . ': ' . $value, 'params' => [$param]];
    }
}

// On-screen view: ?sort applied (includes/report-view.php); the exports get the same order.
$view = report_view($columns, $rows, ['ids' => $ids]);
if ($view['sort']['key'] === '') {
    $view['sort'] = ['key' => '0', 'dir' => 'desc'];   // newest first is the order the rows already come in: show it on the header
}

$meta = report_meta(
    'Audit Trail Report',
    [
        'User type' => AUDIT_ACTOR_TYPES[$actor_filter] ?? '',
        'Staff account' => $username_filter,
        'Activity' => $action_filter === 'activity' ? 'Everything except logins' : (AUDIT_ACTION_GROUPS[$action_filter][0] ?? ''),
        'Search' => $keyword_filter,
        'From date' => $from_date !== '' ? date('M j, Y', strtotime($from_date)) : '',
        'To date' => $to_date !== '' ? date('M j, Y', strtotime($to_date)) : '',
    ],
    $total_logs
);

// No-op unless ?export=csv|pdf, must run before any output.
handle_report_export('audit-trail-report', $meta, $columns, $view['rows'], report_print_view($view));

// On-screen pagination, CSV/PDF export above already got every row.
// Same shared helper every other 2.7 report uses (see population.php),
// swapped in here so a long audit trail gets numbered pages instead of
// one unbounded scrolling table.
$pagination = report_paginate($view['screen_rows']);
$display_rows = $pagination['rows'];
$by_date = $view['sort']['key'] === '0';   // newest first or oldest first: group the entries by day and show only the time in each row
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Trail Report | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style media="print">
        .navbar, .sidebar, .hamburger, .report-toolbar, .report-actions, .no-print { display: none !important; }
        body { background: #fff !important; }
        .admin-container, .admin-layout, .main-content { display: block !important; padding: 0 !important; margin: 0 !important; background: #fff !important; overflow: visible !important; }
        .table-container { overflow: visible !important; }
        table { box-shadow: none !important; font-size: 11px; border: 1px solid #000; }
        thead { background: #e5e7eb !important; color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        th { color: #000 !important; }
        tbody tr:nth-child(odd) { background: #f5f5f5 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        @page { margin: 1.5cm; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('audit_trail'); ?>

            <div class="main-content">
                <?php render_report_header($meta, $filters, ['noun' => ['entry', 'entries'], 'export' => true, 'chips' => false]); ?>

                <?php if ($range_error): ?>
                    <div class="alert alert-error no-print" role="alert"><?= esc($range_error) ?></div>
                <?php endif; ?>
                <form method="get" action="audit-trail.php" class="report-toolbar report-toolbar--audit no-print" data-autosubmit>
                    <?php report_filters_keep_view(); ?>
                    <div class="form-group">
                        <label for="q">Search</label>
                        <input type="text" id="q" name="q" class="form-input" value="<?= esc($keyword_filter) ?>" placeholder="e.g. resident #12">
                    </div>
                    <div class="form-group">
                        <label for="action">Activity</label>
                        <select id="action" name="action" class="form-select">
                            <option value="">All</option>
                            <option value="activity" <?= $action_filter === 'activity' ? 'selected' : '' ?>>Everything except logins</option>
                            <?php foreach (AUDIT_ACTION_GROUPS as $key => [$label]): ?>
                                <option value="<?= esc($key) ?>" <?= $action_filter === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="actor">User type</label>
                        <select id="actor" name="actor" class="form-select">
                            <option value="">Anyone</option>
                            <?php foreach (AUDIT_ACTOR_TYPES as $key => $label): ?>
                                <option value="<?= esc($key) ?>" <?= $actor_filter === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="username">Staff account</label>
                        <select id="username" name="username" class="form-select">
                            <option value="">All</option>
                            <?php foreach ($usernames as $un): ?>
                                <option value="<?= esc($un) ?>" <?= $username_filter === $un ? 'selected' : '' ?>>
                                    <?= esc($un) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php render_period_select('period', 'Date', 'from', 'to', $from_date, $to_date); ?>
                    <?php if ($actor_filter !== '' || $username_filter !== '' || $from_date !== '' || $to_date !== '' || $keyword_filter !== '' || $action_filter !== ''): ?>
                        <a href="audit-trail.php" class="btn btn-secondary">Clear</a>
                    <?php endif; ?>
                </form>

                <?php render_report_chips($filters); ?>

                <?php render_report_table($view, $display_rows, $meta, 'No audit entries match the current filters.', report_resident_link($view, $pagination, 1, false), [], [
                    'class' => 'report-table--stack',
                    'days'  => $by_date ? ['col' => 0] : null,
                    'tags'  => [
                        'Date/Time' => fn (string $when) => $by_date ? ['class' => 'nowrap', 'text' => trim((string) preg_replace('/^[A-Z][a-z]{2} \d{1,2}, \d{4}/', '', $when))] : null,
                        'Activity'  => fn (string $label) => ['label' => $label, 'kind' => (string) (array_search($label, AUDIT_TYPE_LABELS, true) ?: 'other')],
                        'User' => fn (string $actor) => $actor === 'System' ? ['class' => 'report-actor--system'] : null,
                    ],
                ]); ?>

                <?php render_report_pagination($pagination); ?>
            </div>
        </div>
    </div>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
