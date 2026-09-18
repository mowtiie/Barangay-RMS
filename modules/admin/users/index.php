<?php
/**
 * =====================================================================
 * SYSTEM USERS — modules/admin/users/index.php
 * =====================================================================
 * Lists staff accounts (the `users` table) with role and status badges.
 * System Administrator only — see docs/MODULE_SPEC.md 2.8.1.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN]);

$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$where = 'u.archive IS NULL';
$params = [];
if ($search !== '') {
    $where .= ' AND (u.fname LIKE ? OR u.lname LIKE ? OR u.email LIKE ? OR u.username LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM users u WHERE $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

// Column sort. Expressions are qualified (this query JOINs user_access,
// which also has an `id`). See resolve_sort() / sort_th().
$sort = resolve_sort([
    'id'       => 'u.id',
    'first'    => 'u.fname',
    'middle'   => 'u.mname',
    'last'     => 'u.lname',
    'email'    => 'u.email',
    'username' => 'u.username',
    'role'     => 'ua.access_name',
], 'last', 'asc', 'u.id');

$stmt = $pdo->prepare(
    "SELECT u.id, u.fname, u.lname, u.mname, u.email, u.username, ua.access_name
     FROM users u
     JOIN user_access ua ON u.user_access = ua.id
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
$users = $stmt->fetchAll();

$message = get_message();

function get_role_badge_color(string $role): string {
    return match ($role) {
        ROLE_ADMIN => '#7c3aed',     // purple
        ROLE_CHAIRMAN => '#2563eb',  // blue
        ROLE_SECRETARY => 'var(--color-success)', // green
        ROLE_BHW => '#f59e0b',       // orange
        default => '#6b7280',        // gray (e.g. Resident, though not managed here)
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Users — Barangay Balibago RMS</title>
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
            <?php render_admin_sidebar('system_users'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>System Users</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="toolbar">
                    <form method="get" action="index.php" class="toolbar-search">
                        <input type="text" name="q" placeholder="Search by name, email, or username..." value="<?= esc($search) ?>">
                        <button type="submit" class="btn btn-secondary">Search</button>
                        <?php if ($search !== ''): ?>
                            <a href="index.php" class="btn btn-secondary">Clear</a>
                        <?php endif; ?>
                    </form>
                </div>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add User', 'href' => 'form.php'],
                    'single' => [
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'noun'        => 'user',
                            'verb'        => 'Archive',
                        ],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('id', 'ID', $sort) ?>
                                <?= sort_th('first', 'First Name', $sort) ?>
                                <?= sort_th('middle', 'Middle Name', $sort) ?>
                                <?= sort_th('last', 'Last Name', $sort) ?>
                                <?= sort_th('email', 'Email', $sort) ?>
                                <?= sort_th('username', 'Username', $sort) ?>
                                <?= sort_th('role', 'Role', $sort) ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr><td colspan="8" class="text-center">No users found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($users as $u): ?>
                                <?php $is_self = (int)$u['id'] === (int)$_SESSION['user_id']; ?>
                                <tr>
                                    <?= render_select_td((int)$u['id'], !$is_self) ?>
                                    <td><?= (int)$u['id'] ?><?= $is_self ? ' <span class="text-muted">(you)</span>' : '' ?></td>
                                    <td><?= esc($u['fname']) ?></td>
                                    <td><?= esc($u['mname'] ?? '') ?></td>
                                    <td><?= esc($u['lname']) ?></td>
                                    <td><?= esc($u['email']) ?></td>
                                    <td><?= esc($u['username']) ?></td>
                                    <td>
                                        <span class="badge" style="background-color:<?= get_role_badge_color($u['access_name']) ?>;">
                                            <?= esc($u['access_name']) ?>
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
                            <?php
                            $query = ['page' => $p];
                            if ($search !== '') {
                                $query['q'] = $search;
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
