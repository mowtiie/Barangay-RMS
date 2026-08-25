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
require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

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

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM resident_records WHERE $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetch()['c'];
$total_pages = max(1, (int)ceil($total / $per_page));

// LIMIT/OFFSET are bound explicitly as PDO::PARAM_INT via bindValue()
// rather than passed through execute($params) like the search terms
// above. execute() binds every value as a string by default, and MySQL
// can be picky about a LIMIT clause receiving something that isn't
// unambiguously an integer — bindValue() lets us be explicit about the
// type for just these two.
$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, dob, gender, contact_no
     FROM resident_records
     WHERE $where
     ORDER BY lastname, firstname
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
    <title>Resident Records — Barangay Balibago RMS</title>
</head>
<body>
    <h1>Resident Records</h1>
    <p><a href="<?= esc(BASE_URL) ?>/modules/admin/dashboard.php">&larr; Dashboard</a></p>

    <?php if ($message): ?>
        <p style="color: <?= $message['type'] === 'success' ? 'green' : 'red' ?>;"><?= esc($message['text']) ?></p>
    <?php endif; ?>

    <p><a href="create.php">+ Add Resident</a></p>

    <form method="get" action="index.php">
        <input type="text" name="q" placeholder="Search by first or last name" value="<?= esc($search) ?>">
        <button type="submit">Search</button>
        <?php if ($search !== ''): ?>
            <a href="index.php">Clear</a>
        <?php endif; ?>
    </form>

    <table border="1" cellpadding="6">
        <thead>
            <tr>
                <th>ID</th>
                <th>Name</th>
                <th>DOB</th>
                <th>Gender</th>
                <th>Contact</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($residents)): ?>
                <tr><td colspan="6">No residents found.</td></tr>
            <?php endif; ?>
            <?php foreach ($residents as $r): ?>
                <tr>
                    <td><?= (int)$r['id'] ?></td>
                    <td><?= esc(trim($r['firstname'] . ' ' . $r['midname'] . ' ' . $r['lastname'])) ?></td>
                    <td><?= esc(format_date($r['dob'])) ?></td>
                    <td><?= esc($r['gender'] ?? '') ?></td>
                    <td><?= esc($r['contact_no'] ?? '') ?></td>
                    <td>
                        <a href="edit.php?id=<?= (int)$r['id'] ?>">Edit</a>

                        <form method="post" action="controller.php?action=archive&id=<?= (int)$r['id'] ?>"
                              style="display:inline"
                              onsubmit="return confirm('Archive this resident? They will no longer appear in the active list.');">
                            <?= csrf_input() ?>
                            <button type="submit">Archive</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($total_pages > 1): ?>
        <div>
            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <?php
                $query = ['page' => $p];
                if ($search !== '') {
                    $query['q'] = $search;
                }
                ?>
                <?php if ($p === $page): ?>
                    <strong><?= $p ?></strong>
                <?php else: ?>
                    <a href="index.php?<?= esc(http_build_query($query)) ?>"><?= $p ?></a>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</body>
</html>
