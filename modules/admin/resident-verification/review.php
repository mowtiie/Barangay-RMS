<?php
/**
 * One registration: the uploaded government ID (rendered through serve-id.php, never a direct
 * /uploads/ link) and the reported location on an embedded map with the Barangay Balibago boundary
 * (includes/location-check.php). The map is drawn here, so the coordinates are not sent to Google (RA
 * 10173).
 * The location is a screening AID, not proof: a browser can report any position. Approve / Reject is a
 * human judgment call, not an automated check.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/location-check.php';
require_once __DIR__ . '/../../../includes/registration-check.php';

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
$can_decide = has_permission('resident_verification.decide');
$can_recommend = has_permission('resident_verification.recommend');

// The BHW's check, if any. Kept after the decision as part of the record.
$checker_name = null;
if (!empty($resident['bhw_check_by'])) {
    $c = $pdo->prepare('SELECT fname, lname FROM users WHERE id = ?');
    $c->execute([(int) $resident['bhw_check_by']]);
    if ($u = $c->fetch()) {
        $checker_name = trim($u['fname'] . ' ' . $u['lname']);
    }
}

// Data retention (includes/data-retention.php): the ID photo and GPS
// coordinates are erased N days after the approve/reject decision  the
// ID type, verified_by and verified_date stay as the audit record.
$evidence_days = retention_rules()['resident_id_evidence']['days'];
$evidence_erased = !$is_pending && !empty($resident['verified_date'])
    && strtotime($resident['verified_date']) < time() - $evidence_days * 86400;
$evidence_erased_msg = 'Erased under the data retention policy, ' . $evidence_days . ' days after the verification decision. The decision itself (who, when, and the ID type) is kept above.';

$ext = strtolower(pathinfo((string)$resident['id_document_path'], PATHINFO_EXTENSION));
$is_pdf = $ext === 'pdf';

// Inside / near / outside the Balibago boundary, plus the fix's accuracy.
// A screening aid shown next to the map, not a substitute for the human look.
$location = location_assessment(
    $resident['gps_lat'],
    $resident['gps_lng'],
    $resident['gps_accuracy_m'] !== null ? (int) $resident['gps_accuracy_m'] : null,
    $resident['gps_in_boundary'] !== null ? (int) $resident['gps_in_boundary'] : null
);

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Registration | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
        .location-map {
            height: 380px;
            border: 1px solid var(--color-border);
            border-radius: var(--border-radius-md);
            z-index: 0;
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
                                <?php if ($can_decide): ?>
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
                                <?php endif; ?>
                                <div class="detail-row">
                                    <dt>Date Registered</dt>
                                    <dd><?= esc(format_date($resident['date_added'], 'F d, Y h:i A')) ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Agreed to Terms and Privacy Policy</dt>
                                    <dd><?= !empty($resident['consent_at'])
                                        ? esc('Version ' . (int) $resident['consent_version'] . ', ' . format_date($resident['consent_at'], 'F d, Y h:i A'))
                                        : 'Before consent tracking' ?></dd>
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
                                        <?php if ($location): ?>
                                            <p style="margin:0 0 var(--spacing-4);"><?= location_badge($location) ?></p>
                                            <p class="form-help" style="margin:0;"><?= esc($location['detail']) ?></p>
                                            <p class="form-help">
                                                Self-reported device location: a screening aid, not proof. The map is below.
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

                <?php if ($location): ?>
                    <!-- LOCATION MAP: pin, accuracy circle, Balibago boundary -->
                    <div class="card">
                        <div class="card-header"><h2>Reported Location</h2></div>
                        <div class="card-body">
                            <div class="location-map" data-location-map
                                 data-boundary-url="<?= esc(BASE_URL . LOCATION_BOUNDARY_URL_PATH) ?>"
                                 data-lat="<?= esc($resident['gps_lat']) ?>"
                                 data-lng="<?= esc($resident['gps_lng']) ?>"
                                 data-accuracy="<?= (int) ($resident['gps_accuracy_m'] ?? 0) ?>"></div>
                            <p class="form-help">
                                Blue dot: the reported location. Shaded circle: how accurate the device said it was.
                                Green dashed line: the <?= esc(BARANGAY_NAME) ?> boundary.
                            </p>
                        </div>
                    </div>
                    <?= location_map_assets() ?>
                <?php endif; ?>

                <!-- BHW CHECK -->
                <?php if ($resident['bhw_check_result'] || ($is_pending && $can_recommend)): ?>
                    <div class="card">
                        <div class="card-header"><h2>BHW Check</h2></div>
                        <div class="card-body">
                            <?php if ($resident['bhw_check_result']): ?>
                                <p style="margin-top:0;">
                                    <?= registration_check_badge($resident['bhw_check_result']) ?>
                                    <span class="text-muted">
                                        <?= esc($checker_name ?? 'A health worker') ?>,
                                        <?= esc(format_date($resident['bhw_check_date'], 'F d, Y h:i A')) ?>
                                    </span>
                                </p>
                                <?php if (!empty($resident['bhw_check_note'])): ?>
                                    <p><?= esc($resident['bhw_check_note']) ?></p>
                                <?php endif; ?>
                            <?php elseif (!$can_decide): ?>
                                <p class="text-muted" style="margin-top:0;">Nobody has checked this registration yet.</p>
                            <?php endif; ?>

                            <?php if ($is_pending && $can_recommend): ?>
                                <form method="post" action="controller.php" id="check-form">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="id" value="<?= (int)$resident['id'] ?>">
                                    <input type="hidden" name="decision" value="recommend">

                                    <div class="form-group">
                                        <label>Your check</label>
                                        <label><input type="radio" name="recommendation" value="<?= BHW_CHECK_APPROVE ?>" <?= $resident['bhw_check_result'] === BHW_CHECK_APPROVE ? 'checked' : '' ?> required> Looks fine: I recognise this person or the ID and location make sense</label>
                                        <label><input type="radio" name="recommendation" value="<?= BHW_CHECK_REJECT ?>" <?= $resident['bhw_check_result'] === BHW_CHECK_REJECT ? 'checked' : '' ?>> I recommend rejecting it</label>
                                    </div>
                                    <div class="form-group">
                                        <label for="check_note">Note <span class="text-muted">(required if you recommend rejecting)</span></label>
                                        <textarea id="check_note" name="check_note" class="form-textarea" rows="2" maxlength="<?= BHW_CHECK_NOTE_MAX ?>" placeholder="e.g. Known resident of Sitio ...; or ID is unreadable / not a resident"><?= esc($resident['bhw_check_note'] ?? '') ?></textarea>
                                    </div>
                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-primary"><?= $resident['bhw_check_result'] ? 'Update my check' : 'Save my check' ?></button>
                                    </div>
                                </form>
                                <p class="form-help">This does not approve or reject anything. The Secretary or Chairman makes the final decision.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- APPROVE / REJECT -->
                <?php if ($is_pending && $can_decide): ?>
                    <div class="card">
                        <div class="card-header"><h2>Decision</h2></div>
                        <div class="card-body">
                            <form method="post" action="controller.php" id="decision-form">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= (int)$resident['id'] ?>">

                                <div class="form-group">
                                    <label for="rejection_reason">Rejection Reason</label>
                                    <p class="text-muted"><small>Required only if rejecting.</small></p>
                                    <textarea id="rejection_reason" name="rejection_reason" class="form-textarea" rows="3" placeholder="e.g. ID photo unreadable, location too far from <?= esc(BARANGAY_NAME) ?>, name doesn't match ID..."></textarea>
                                </div>

                                <div class="form-actions">
                                    <button type="submit" name="decision" value="approve" class="btn btn-primary">Approve</button>
                                    <button type="submit" name="decision" value="approve_next" class="btn btn-secondary">Approve &amp; review next</button>
                                    <button type="submit" name="decision" value="reject" class="btn btn-danger" id="reject-btn">Reject</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php elseif (!$is_pending): ?>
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
