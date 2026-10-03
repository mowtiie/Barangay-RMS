<?php
/**
 * =====================================================================
 * REVIEW ONE REGISTRATION  modules/admin/resident-verification/review.php
 * =====================================================================
 * Shows a single resident's uploaded government ID (rendered inline via
 * serve-id.php, never a direct /uploads/ link  see that file's own
 * comment for why) and reported GPS coordinates as a Google Maps link,
 * so staff can visually confirm the account before Approve/Reject.
 *
 * Role check: System Administrator + Barangay Secretary ONLY (same as
 * index.php  this page renders a resident's government ID).
 *
 * SECURITY REMINDER (CLAUDE.md): the GPS coordinates below are exactly
 * what the resident's browser reported at registration  a screening
 * AID, not proof. A determined person can spoof geolocation. This page
 * hands staff a map link so a human can sanity-check "is this roughly
 * in Barangay Balibago," it does not (and cannot) verify authenticity
 * on its own. Approve/Reject is a human judgment call, not this page
 * running an automated check.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/barangay-settings.php';

require_permission('resident_verification.view');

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

// Data retention (includes/data-retention.php): the ID photo and GPS
// coordinates are erased N days after the approve/reject decision  the
// ID type, verified_by and verified_date stay as the audit record.
$evidence_days = retention_rules()['resident_id_evidence']['days'];
$evidence_erased = !$is_pending && !empty($resident['verified_date'])
    && strtotime($resident['verified_date']) < time() - $evidence_days * 86400;
$evidence_erased_msg = 'Erased under the data retention policy, ' . $evidence_days . ' days after the verification decision. The decision itself (who, when, and the ID type) is kept above.';

$ext = strtolower(pathinfo((string)$resident['id_document_path'], PATHINFO_EXTENSION));
$is_pdf = $ext === 'pdf';

$maps_url = null;
if ($resident['gps_lat'] !== null && $resident['gps_lng'] !== null) {
    $maps_url = 'https://maps.google.com/?q=' . urlencode($resident['gps_lat']) . ',' . urlencode($resident['gps_lng']);
}

// Same distance-from-center flag as the queue list  a screening aid
// shown alongside the raw GPS pin, not a substitute for the human look
// at it. See includes/barangay-settings.php.
$center_lat = barangay_setting('verification_center_lat');
$center_lng = barangay_setting('verification_center_lng');
$radius_km = (float) barangay_setting('verification_radius_km');
$distance_km = null;
if ($center_lat !== '' && $center_lng !== '' && $resident['gps_lat'] !== null && $resident['gps_lng'] !== null) {
    $distance_km = haversine_km(
        (float) $center_lat,
        (float) $center_lng,
        (float) $resident['gps_lat'],
        (float) $resident['gps_lng']
    );
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Registration  Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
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
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('resident_verification'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to queue</a></p>
                <div class="page-header">
                    <h1>Review Registration</h1>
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
                                            <?php if ($distance_km !== null): ?>
                                                <?php $in_area = $distance_km <= $radius_km; ?>
                                                <p>
                                                    <span class="badge" style="background-color: var(<?= $in_area ? '--color-success' : '--color-warning' ?>);">
                                                        <?= number_format($distance_km, 1) ?> km from center &mdash; <?= $in_area ? 'in area' : 'review closely' ?>
                                                    </span>
                                                </p>
                                            <?php endif; ?>
                                            <p class="form-help">
                                                Confirm this falls within Barangay Balibago. This is a
                                                self-reported device location  a screening aid, not proof.
                                            </p>
                                        <?php else: ?>
                                            <span class="text-muted"><?= $evidence_erased ? esc($evidence_erased_msg) : 'No location was captured.' ?></span>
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
                                <p class="text-muted"><?= $evidence_erased ? esc($evidence_erased_msg) : 'No ID document on file.' ?></p>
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
                                    <label for="rejection_reason">Rejection Reason</label>
                                    <p class="text-muted"><small>Required only if rejecting.</small></p>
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
                        This registration was already <?= esc(strtolower($resident['verification_status'])) ?>  no further action needed.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Client-side nudge only  controller.php enforces this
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
