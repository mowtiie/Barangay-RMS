<?php
/**
 * =====================================================================
 * REVIEW ONE SURVEY SUBMISSION — modules/admin/survey-review/review.php
 * =====================================================================
 * Side-by-side: what was submitted vs. the existing resident_records
 * row the duplicate check matched (if any), so a reviewer can tell
 * "same person updating their info" from "genuine duplicate/fraud
 * attempt" (MODULE_SPEC.md 1.1.3). The candidate match is RE-DERIVED
 * here via find_matching_resident() rather than trusted from the
 * stored duplicate_flag — same inputs, same function, so it can't drift
 * from what index.php's badge showed, and it's what "Verify & Merge as
 * existing resident" actually targets (never a client-supplied id).
 *
 * Role check: Admin / Secretary / BHW can VIEW a submission here, but
 * only Admin / Secretary see the Decision form — a BHW collects survey
 * data, the Secretary finalizes it (CLAUDE.md role table). The
 * controller enforces the same split on ?action=decide.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_role([ROLE_ADMIN, ROLE_SECRETARY, ROLE_BHW]);

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect('index.php', 'Invalid submission.', 'error');
}

$stmt = $pdo->prepare(
    'SELECT ss.*, u.username AS verified_by_username
     FROM survey_submissions ss
     LEFT JOIN users u ON ss.verified_by = u.id
     WHERE ss.id = ?'
);
$stmt->execute([$id]);
$submission = $stmt->fetch();

if (!$submission) {
    redirect('index.php', 'Survey submission not found.', 'error');
}

$data = json_decode($submission['submitted_data'], true) ?: [];
$match = find_matching_resident($pdo, $data);
$is_pending = $submission['verification_status'] === VERIFICATION_PENDING;
// BHW can review the comparison but not act on it — see the header note.
$can_decide = in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true);
$labels = survey_field_labels();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Survey Submission — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .compare-table { width:100%; border-collapse:collapse; }
        .compare-table th, .compare-table td { padding:var(--spacing-8) var(--spacing-12); border-bottom:1px solid var(--color-border); text-align:left; vertical-align:top; }
        .compare-table th { color:var(--color-text-light); font-size:var(--font-size-small); text-transform:uppercase; }
        .compare-table tr.diff td.submitted, .compare-table tr.diff td.existing { background:#fff8e1; }
        .merge-option { border:1px solid var(--color-border); border-radius:var(--border-radius-md); padding:var(--spacing-12); margin-bottom:var(--spacing-8); display:block; cursor:pointer; }
        .merge-option.disabled { opacity:0.5; cursor:not-allowed; }
        .merge-option input { margin-right:var(--spacing-8); }
    </style>
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <span><?= esc($_SESSION['username']) ?></span>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <nav class="sidebar">
                <ul class="sidebar-menu">
                    <li><a href="<?= esc(BASE_URL) ?>/modules/admin/dashboard.php">Dashboard</a></li>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/residents/index.php">Resident Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/resident-verification/index.php">Resident Verification</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY, ROLE_BHW], true)): ?>
                        <li><a href="index.php" class="active">Survey Review</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/officials/index.php">Officials & Staff</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/households/index.php">Household Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/blotters/index.php">Blotter Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/document-requests/index.php">Document Requests</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/court-reservations/index.php">Court Reservations</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/announcements/index.php">Announcements</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/users/index.php">System Users</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/revenue/index.php">Revenue Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/reports/index.php">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/activity-logs/index.php">Activity Logs</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="page-header">
                    <h1>Review Survey Submission</h1>
                    <a href="index.php" class="btn btn-secondary">&larr; Back to Queue</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="card" style="margin-bottom:var(--spacing-24);">
                    <div class="card-header">
                        <h2>
                            Submitted <?= esc($submission['submitted_via']) ?> &bull;
                            <?= esc(format_date($submission['date_added'], 'M d, Y h:i A')) ?>
                            <?php if ((int) $submission['duplicate_flag'] === 1): ?>
                                <span class="badge" style="background-color:var(--color-danger);">Possible Duplicate</span>
                            <?php else: ?>
                                <span class="badge" style="background-color:var(--color-success);">No Match Found</span>
                            <?php endif; ?>
                            <?php if (!$is_pending): ?>
                                <span class="badge" style="background-color:<?= survey_status_badge_color($submission['verification_status']) ?>;"><?= esc($submission['verification_status']) ?></span>
                            <?php endif; ?>
                        </h2>
                    </div>
                    <div class="card-body">
                        <?php if ($match): ?>
                            <p class="text-muted">
                                A likely match was found in Resident Records: <strong><?= esc(trim($match['firstname'] . ' ' . ($match['midname'] ?? '') . ' ' . $match['lastname'])) ?></strong>
                                (resident #<?= (int) $match['id'] ?>). Compare the two columns below before deciding.
                            </p>
                        <?php else: ?>
                            <p class="text-muted">No existing resident record matched this submission's name+date of birth or government ID number.</p>
                        <?php endif; ?>

                        <div class="table-container">
                            <table class="compare-table">
                                <thead>
                                    <tr>
                                        <th>Field</th>
                                        <th>Submitted</th>
                                        <th><?= $match ? 'Existing record (#' . (int) $match['id'] . ')' : 'Existing record' ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($labels as $key => $label): ?>
                                        <?php
                                        $submitted_val = $data[$key] ?? null;
                                        $existing_val = $match[$key] ?? null;
                                        $submitted_display = $key === 'dob' && $submitted_val ? format_date($submitted_val) : ($submitted_val ?? '—');
                                        $existing_display = $match ? (($key === 'dob' && $existing_val) ? format_date($existing_val) : ($existing_val ?? '—')) : '—';
                                        $differs = $match && (string) $submitted_val !== (string) $existing_val;
                                        ?>
                                        <tr class="<?= $differs ? 'diff' : '' ?>">
                                            <td><?= esc($label) ?></td>
                                            <td class="submitted"><?= esc((string) $submitted_display) ?></td>
                                            <td class="existing"><?= esc((string) $existing_display) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <?php if ($is_pending && !$can_decide): ?>
                    <div class="alert alert-info">
                        This submission is still pending. A Barangay Secretary or the
                        System Administrator reviews and finalizes survey submissions —
                        your role collects survey data but does not merge it into
                        Resident Records.
                    </div>
                <?php elseif ($is_pending): ?>
                    <div class="card">
                        <div class="card-header"><h2>Decision</h2></div>
                        <div class="card-body">
                            <form method="post" action="controller.php?action=decide" id="decision-form">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= (int) $submission['id'] ?>">

                                <label class="merge-option">
                                    <input type="radio" name="merge_mode" value="new" checked>
                                    <strong>Genuinely new resident</strong> — insert a brand-new Resident Records row from the submitted answers.
                                </label>
                                <label class="merge-option <?= $match ? '' : 'disabled' ?>">
                                    <input type="radio" name="merge_mode" value="existing" <?= $match ? '' : 'disabled' ?>>
                                    <strong>Update to an existing resident</strong> — apply the submitted answers on top of resident #<?= $match ? (int) $match['id'] : '—' ?>.
                                    <?php if (!$match): ?><em>(no match found — unavailable)</em><?php endif; ?>
                                </label>

                                <div class="form-group" style="margin-top:var(--spacing-16);">
                                    <label for="reason">Rejection reason (required only if rejecting)</label>
                                    <textarea id="reason" name="reason" class="form-textarea" rows="3" placeholder="e.g. clearly fabricated details, duplicate of an already-verified submission, ID number doesn't match the name given..."></textarea>
                                </div>

                                <div class="form-actions">
                                    <button type="submit" name="decision" value="verify" class="btn btn-primary">Verify &amp; Merge</button>
                                    <button type="submit" name="decision" value="reject" class="btn btn-danger" id="reject-btn">Reject</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info">
                        This submission was already <?= esc(strtolower($submission['verification_status'])) ?>
                        <?php if ($submission['verified_by_username']): ?>
                            by <?= esc($submission['verified_by_username']) ?>
                        <?php endif; ?>
                        <?php if ($submission['verified_date']): ?>
                            on <?= esc(format_date($submission['verified_date'], 'M d, Y h:i A')) ?>
                        <?php endif; ?>
                        <?php if ($submission['resident_id']): ?>
                            — merged into <a href="<?= esc(BASE_URL) ?>/modules/admin/residents/edit.php?id=<?= (int) $submission['resident_id'] ?>">resident #<?= (int) $submission['resident_id'] ?></a>.
                        <?php else: ?>
                            .
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        var form = document.getElementById('decision-form');
        if (form) {
            form.addEventListener('submit', function (e) {
                var decision = e.submitter ? e.submitter.value : null;
                var reason = document.getElementById('reason').value.trim();
                if (decision === 'reject' && reason === '') {
                    e.preventDefault();
                    alert('Please enter a reason before rejecting this submission.');
                }
            });
        }
    </script>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
