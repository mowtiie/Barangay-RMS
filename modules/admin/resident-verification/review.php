<?php
/**
 * =====================================================================
 * REVIEW ONE REGISTRATION — modules/admin/resident-verification/review.php
 * =====================================================================
 * Shows a single resident's uploaded government ID (rendered inline via
 * serve-id.php, never a direct /uploads/ link — see that file's own
 * comment for why) and reported GPS coordinates as a Google Maps link,
 * so staff can visually confirm the account before Approve/Reject.
 *
 * Role check: System Administrator + Barangay Secretary ONLY (same as
 * index.php — this page renders a resident's government ID).
 *
 * SECURITY REMINDER (CLAUDE.md): the GPS coordinates below are exactly
 * what the resident's browser reported at registration — a screening
 * AID, not proof. A determined person can spoof geolocation. This page
 * hands staff a map link so a human can sanity-check "is this roughly
 * in Barangay Balibago," it does not (and cannot) verify authenticity
 * on its own. Approve/Reject is a human judgment call, not this page
 * running an automated check.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN, ROLE_SECRETARY]);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect('index.php', 'Invalid resident record.', 'error');
}

$stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND username IS NOT NULL');
$stmt->execute([$id]);
$resident = $stmt->fetch();

if (!$resident) {
    redirect('index.php', 'Resident registration not found.', 'error');
}

$is_pending = $resident['verification_status'] === VERIFICATION_PENDING;

$ext = strtolower(pathinfo((string)$resident['id_document_path'], PATHINFO_EXTENSION));
$is_pdf = $ext === 'pdf';

$maps_url = null;
if ($resident['gps_lat'] !== null && $resident['gps_lng'] !== null) {
    $maps_url = 'https://maps.google.com/?q=' . urlencode($resident['gps_lat']) . ',' . urlencode($resident['gps_lng']);
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Registration — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .id-preview {
            max-width: 100%;
            max-height: 480px;
            display: block;
            border: 1px solid var(--color-border);
            border-radius: var(--border-radius-md);
        }
        .detail-row {
            display: flex;
            gap: var(--spacing-16);
            padding: var(--spacing-8) 0;
            border-bottom: 1px solid var(--color-border);
        }
        .detail-row dt {
            width: 180px;
            flex-shrink: 0;
            font-weight: var(--font-weight-bold);
            color: var(--color-text-light);
        }
        .detail-row dd {
            margin: 0;
        }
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
                        <li><a href="index.php" class="active">Resident Verification</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY, ROLE_BHW], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/survey-review/index.php">Survey Review</a></li>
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
                    <h1>Review Registration</h1>
                    <a href="index.php" class="btn btn-secondary">&larr; Back to Queue</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-2">
                    <!-- RESIDENT DETAILS + GPS -->
                    <div class="card">
                        <div class="card-header"><h2>Applicant Details</h2></div>
                        <div class="card-body">
                            <dl>
                                <div class="detail-row">
                                    <dt>Full Name</dt>
                                    <dd><?= esc(trim($resident['firstname'] . ' ' . ($resident['midname'] ?? '') . ' ' . $resident['lastname'])) ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Email</dt>
                                    <dd><?= esc($resident['email'] ?? '') ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Contact Number</dt>
                                    <dd><?= esc($resident['contact_no'] ?? '') ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Username</dt>
                                    <dd><?= esc($resident['username'] ?? '') ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Date Registered</dt>
                                    <dd><?= esc(format_date($resident['date_added'], 'F d, Y h:i A')) ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Current Status</dt>
                                    <dd><?= esc($resident['verification_status'] ?? 'Pending') ?></dd>
                                </div>
                                <?php if (!$is_pending): ?>
                                    <div class="detail-row">
                                        <dt>Decided On</dt>
                                        <dd><?= esc(format_date($resident['verified_date'], 'F d, Y h:i A')) ?></dd>
                                    </div>
                                    <?php if (!empty($resident['rejection_reason'])): ?>
                                        <div class="detail-row">
                                            <dt>Rejection Reason</dt>
                                            <dd><?= esc($resident['rejection_reason']) ?></dd>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <div class="detail-row">
                                    <dt>Reported Location</dt>
                                    <dd>
                                        <?php if ($maps_url): ?>
                                            <a href="<?= esc($maps_url) ?>" target="_blank" rel="noopener noreferrer">
                                                <?= esc($resident['gps_lat']) ?>, <?= esc($resident['gps_lng']) ?> (open in Google Maps)
                                            </a>
                                            <p class="form-help">
                                                Confirm this falls within Barangay Balibago. This is a
                                                self-reported device location — a screening aid, not proof.
                                            </p>
                                        <?php else: ?>
                                            <span class="text-muted">No location was captured.</span>
                                        <?php endif; ?>
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </div>

                    <!-- GOVERNMENT ID PREVIEW -->
                    <div class="card">
                        <div class="card-header"><h2>Government ID: <?= esc($resident['id_document_type'] ?? 'Not specified') ?></h2></div>
                        <div class="card-body">
                            <?php if (empty($resident['id_document_path'])): ?>
                                <p class="text-muted">No ID document on file.</p>
                            <?php elseif ($is_pdf): ?>
                                <object data="serve-id.php?id=<?= (int)$resident['id'] ?>" type="application/pdf" width="100%" height="480">
                                    <p>
                                        Your browser can't preview this PDF inline.
                                        <a href="serve-id.php?id=<?= (int)$resident['id'] ?>" target="_blank" rel="noopener noreferrer">Open it in a new tab</a>.
                                    </p>
                                </object>
                            <?php else: ?>
                                <img src="serve-id.php?id=<?= (int)$resident['id'] ?>" alt="Uploaded government ID" class="id-preview">
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- APPROVE / REJECT -->
                <?php if ($is_pending): ?>
                    <div class="card">
                        <div class="card-header"><h2>Decision</h2></div>
                        <div class="card-body">
                            <form method="post" action="controller.php" id="decision-form">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= (int)$resident['id'] ?>">

                                <div class="form-group">
                                    <label for="rejection_reason">Rejection Reason (required only if rejecting)</label>
                                    <textarea id="rejection_reason" name="rejection_reason" class="form-textarea" rows="3" placeholder="e.g. ID photo unreadable, location too far from Barangay Balibago, name doesn't match ID..."></textarea>
                                </div>

                                <div class="form-actions">
                                    <button type="submit" name="decision" value="approve" class="btn btn-primary">Approve</button>
                                    <button type="submit" name="decision" value="reject" class="btn btn-danger" id="reject-btn">Reject</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info">
                        This registration was already <?= esc(strtolower($resident['verification_status'])) ?> — no further action needed.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Client-side nudge only — controller.php enforces this
        // server-side regardless, since a request can always skip JS.
        var form = document.getElementById('decision-form');
        if (form) {
            form.addEventListener('submit', function (e) {
                var decision = e.submitter ? e.submitter.value : null;
                var reason = document.getElementById('rejection_reason').value.trim();
                if (decision === 'reject' && reason === '') {
                    e.preventDefault();
                    alert('Please enter a reason before rejecting this registration.');
                }
            });
        }
    </script>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
