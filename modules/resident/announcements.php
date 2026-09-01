<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — ANNOUNCEMENTS — modules/resident/announcements.php
 * =====================================================================
 * Public list of posted announcements (MODULE_SPEC.md 1.3). No login
 * required to view. Posting/editing announcements is staff-side work
 * (Phase 9, not built yet) — this page only reads.
 *
 * Image note: announcements.file_name stores a path relative to
 * /uploads/ (the same convention handle_image_upload() in
 * includes/helpers.php returns, e.g. 'announcements/ab12cd.jpg') —
 * rendered below as BASE_URL . '/uploads/' . file_name.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

// ---------------------------------------------------------------------
// Pagination
// ---------------------------------------------------------------------
$per_page = ITEMS_PER_PAGE;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $per_page;

$total = (int)$pdo->query(
    'SELECT COUNT(*) FROM announcements WHERE archive IS NULL'
)->fetchColumn();
$total_pages = max(1, (int)ceil($total / $per_page));
$page = min($page, $total_pages); // clamp so a stale/typed ?page= doesn't run off the end
$offset = ($page - 1) * $per_page;

$stmt = $pdo->prepare(
    "SELECT id, announcement_title, announcement_desc, file_name, date_added
     FROM announcements
     WHERE archive IS NULL
     ORDER BY date_added DESC
     LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$announcements = $stmt->fetchAll();

// Viewing the full list marks everything posted so far as "seen" for
// the notification bell — same UPDATE announcements-seen.php runs when
// the bell is opened (see partials/header.php for the unread-count
// query resident_records.last_seen_announcements feeds).
if (IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT)) {
    $seen = $pdo->prepare('UPDATE resident_records SET last_seen_announcements = NOW() WHERE id = ?');
    $seen->execute([(int) $_SESSION['user_id']]);
}

$page_title = 'Announcements — Barangay Balibago Portal';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Announcements</h1>
    <p class="text-muted">News and updates from Barangay Balibago.</p>
</div>

<?php if (empty($announcements)): ?>
    <div class="alert alert-info">No announcements have been posted yet. Check back soon.</div>
<?php else: ?>
    <?php foreach ($announcements as $ann): ?>
        <div class="card">
            <?php if (!empty($ann['file_name'])): ?>
                <img
                    src="<?= esc(BASE_URL . '/uploads/' . $ann['file_name']) ?>"
                    alt="<?= esc($ann['announcement_title']) ?>"
                    class="announcement-image"
                >
            <?php endif; ?>
            <div class="card-body">
                <h2><?= esc($ann['announcement_title']) ?></h2>
                <p class="announcement-meta">Posted on <?= esc(format_date($ann['date_added'], 'F d, Y')) ?></p>
                <p><?= nl2br(esc($ann['announcement_desc'] ?? '')) ?></p>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if ($total_pages > 1): ?>
        <nav class="pagination" aria-label="Announcements pages">
            <?php if ($page > 1): ?>
                <a href="?page=<?= $page - 1 ?>">&laquo; Prev</a>
            <?php endif; ?>

            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <?php if ($p === $page): ?>
                    <span class="pagination-current"><?= $p ?></span>
                <?php else: ?>
                    <a href="?page=<?= $p ?>"><?= $p ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $total_pages): ?>
                <a href="?page=<?= $page + 1 ?>">Next &raquo;</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
