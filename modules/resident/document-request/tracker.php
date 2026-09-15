<?php
/**
 * =====================================================================
 * REQUEST TRACKER — modules/resident/document-request/tracker.php
 * =====================================================================
 * MODULE_SPEC.md 1.1.2. Every document_request row this resident has
 * submitted (own account only — resident_id = the logged-in session,
 * not trusted from any URL/query param), newest first.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

require_resident_login();

// Phase 18: opening the tracker clears the notification bell's
// "unseen" flag for every one of this resident's own requests — same
// "viewing the list marks it read" convention the Announcements bell
// already uses (last_seen_announcements). Before the SELECT below, so
// the freshly-cleared value doesn't itself need special-casing in the
// page's own status-badge rendering.
$pdo->prepare('UPDATE document_request SET resident_seen = 1 WHERE resident_id = ? AND resident_seen = 0')
    ->execute([(int) $_SESSION['user_id']]);

$stmt = $pdo->prepare(
    "SELECT dr.id, dr.ref_code, dr.date_added, dt.doctype_name, drs.status_name
     FROM document_request dr
     LEFT JOIN document_type dt ON dr.doc_type = dt.id
     LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
     WHERE dr.resident_id = ? AND dr.archive IS NULL
     ORDER BY dr.date_added DESC"
);
$stmt->execute([(int) $_SESSION['user_id']]);
$requests = $stmt->fetchAll();

$message = get_message();

/**
 * Resident-facing badge colours — deliberately not the same palette as
 * the staff queue (docreq_status_badge_color() in
 * includes/document-requests.php uses orange for Submitted). From a
 * resident's point of view "just submitted, nothing has happened yet"
 * reads better as neutral gray; orange is reserved for "someone is
 * actively working on it right now" (Evaluation). Per the resident-side
 * spec in docs/ROADMAP.md's Phase 7A task.
 */
function tracker_status_badge_color(?string $status): string
{
    return match ($status) {
        DOCREQ_STATUS_SUBMITTED  => 'var(--color-text-light)',
        DOCREQ_STATUS_EVALUATION => 'var(--color-warning)',
        DOCREQ_STATUS_COMPLETED  => 'var(--color-success)',
        default                  => 'var(--color-text-light)',
    };
}

$page_title = 'My Document Requests — Barangay Balibago Portal';
$active = 'track_request';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
    tr.clickable-row { cursor:pointer; }
    tr.clickable-row:hover td { background: var(--color-bg); }
</style>

<div class="page-header">
    <h1>My Document Requests</h1>
    <p class="text-muted">Track every request you've submitted, from Submitted through Completed.</p>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
        <?= esc($message['text']) ?>
    </div>
<?php endif; ?>

<div class="toolbar">
    <div></div>
    <div class="toolbar-actions">
        <a href="index.php" class="btn btn-primary">+ New Request</a>
    </div>
</div>

<div class="table-container">
    <table class="table-striped">
        <thead>
            <tr>
                <th>Ref Code</th>
                <th>Document Type</th>
                <th>Status</th>
                <th>Date Requested</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($requests)): ?>
                <tr><td colspan="4" class="text-center">You haven't submitted any document requests yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($requests as $r): ?>
                <?php $view_url = 'view.php?id=' . (int) $r['id']; ?>
                <tr class="clickable-row" data-href="<?= esc($view_url) ?>">
                    <td><strong><?= esc($r['ref_code']) ?></strong></td>
                    <td><?= esc($r['doctype_name'] ?? 'Unknown') ?></td>
                    <td>
                        <span class="badge" style="background-color:<?= tracker_status_badge_color($r['status_name']) ?>;">
                            <?= esc($r['status_name'] ?? 'Unknown') ?>
                        </span>
                    </td>
                    <td><?= esc(format_date($r['date_added'], 'M d, Y')) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
    document.querySelectorAll('tr.clickable-row').forEach(function (row) {
        row.addEventListener('click', function () { window.location = row.dataset.href; });
    });
</script>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
