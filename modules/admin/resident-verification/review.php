<?php
/**
 * One registration: the uploaded government ID (rendered through serve-id.php, never a direct
 * /uploads/ link). Approve / Reject is a human judgment call, not an automated check.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_once __DIR__ . '/../../../includes/id-screening.php';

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

// Data retention (includes/data-retention.php): the ID photo is erased N days after the
// approve/reject decision; the ID type, verified_by and verified_date stay as the audit record.
$evidence_days = retention_rules()['resident_id_evidence']['days'];
$evidence_erased = !$is_pending && !empty($resident['verified_date'])
    && strtotime($resident['verified_date']) < time() - $evidence_days * 86400;
$evidence_erased_msg = 'Erased under the data retention policy, ' . $evidence_days . ' days after the verification decision. The decision itself (who, when, and the ID type) is kept above.';

$screening = id_screening_for($pdo, $id);
$staff_step = ID_SCREEN_STAFF_STEPS[(string) $resident['id_document_type']] ?? null;
$census = $pdo->prepare(
    'SELECT firstname, midname, lastname, dob, sitio FROM resident_records
     WHERE archive IS NULL AND household_id IS NOT NULL AND firstname = ? AND lastname = ? AND id <> ? LIMIT 5'
);
$census->execute([$resident['firstname'], $resident['lastname'], $id]);
$census_matches = $census->fetchAll();

$ext = strtolower(pathinfo((string)$resident['id_document_path'], PATHINFO_EXTENSION));
$is_pdf = $ext === 'pdf';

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
                    <!-- RESIDENT DETAILS -->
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

                <!-- ID SCREENING -->
                <div class="card">
                    <div class="card-header"><h2>ID Check</h2></div>
                    <div class="card-body">
                        <?php if ($screening): ?>
                            <p>
                                <span class="badge" style="background-color:<?= id_screen_verdict_color($screening['verdict']) ?>;"><?= esc($screening['verdict']) ?></span>
                                <?php if ($screening['verdict'] !== 'Not screened'): ?>Score <?= (int) $screening['score'] ?> of 100.<?php endif; ?>
                            </p>
                            <?php if ($screening['checks']): ?>
                                <div class="table-container">
                                    <table class="table-striped">
                                        <thead><tr><th>Check</th><th>Result</th><th>Note</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($screening['checks'] as $c): ?>
                                                <tr>
                                                    <td><?= esc($c['label']) ?></td>
                                                    <td><span class="badge" style="background-color:<?= $c['result'] === 'pass' ? 'var(--color-success)' : ($c['result'] === 'fail' ? 'var(--color-warning)' : 'var(--color-text-light)') ?>;"><?= $c['result'] === 'pass' ? 'Passed' : ($c['result'] === 'fail' ? 'Flag' : 'Skipped') ?></span></td>
                                                    <td><?= esc($c['reason']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="text-muted">This registration was not screened automatically.</p>
                        <?php endif; ?>
                        <p class="text-muted"><small>The automatic check only flags things for you to look at. It cannot tell whether an ID is genuine, and it never decides. Nothing read from the ID is kept.</small></p>

                        <h3>Census record with this name</h3>
                        <?php if ($census_matches): ?>
                            <ul>
                                <?php foreach ($census_matches as $m): ?>
                                    <li><?= esc(trim($m['firstname'] . ' ' . ($m['midname'] ?? '') . ' ' . $m['lastname'])) ?>, born <?= $m['dob'] ? esc(format_date($m['dob'], 'F j, Y')) : 'date not recorded' ?><?= $m['sitio'] ? esc(', ' . $m['sitio']) : '' ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <p class="text-muted"><small>Compare the birth date with the one on the ID.</small></p>
                        <?php else: ?>
                            <p class="text-muted">No resident in the census has this name.</p>
                        <?php endif; ?>

                        <?php if ($staff_step): ?>
                            <h3>Check by hand: <?= esc($resident['id_document_type']) ?></h3>
                            <p><?= esc($staff_step['text']) ?>
                                <?php if ($staff_step['url']): ?><a href="<?= esc($staff_step['url']) ?>" target="_blank" rel="noopener noreferrer"><?= esc($staff_step['link']) ?></a><?php endif; ?></p>
                            <?php if ($screening && $screening['staff_checked_at']): ?>
                                <p><strong>&#10003; Checked by <?= esc($screening['staff_name'] ?: 'staff') ?> on <?= esc(format_date($screening['staff_checked_at'], 'F d, Y h:i A')) ?>.</strong></p>
                            <?php elseif ($is_pending && has_permission('resident_verification.decide')): ?>
                                <form method="post" action="controller.php">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="id" value="<?= (int)$resident['id'] ?>">
                                    <input type="hidden" name="action" value="staff_check">
                                    <button type="submit" class="btn btn-secondary"><?= esc($staff_step['button']) ?></button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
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
                                    <p class="text-muted"><small>Required only if rejecting. Tap a common reason to add it, then edit if needed. The resident is emailed this message. Reasons are managed under Settings, Rejection Reasons.</small></p>
                                    <div class="quick-picks">
                                        <?php foreach (rejection_reasons($pdo) as $pick): ?>
                                            <button type="button" class="quick-pick" data-reason="<?= esc($pick) ?>"><?= esc(strtok($pick, '.')) ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                    <textarea id="rejection_reason" name="rejection_reason" class="form-textarea" rows="3" placeholder="e.g. ID photo unreadable, name doesn't match ID..."></textarea>
                                </div>

                                <div class="form-actions">
                                    <button type="submit" name="decision" value="approve" class="btn btn-primary">Approve</button>
                                    <button type="submit" name="decision" value="reject" class="btn btn-danger" id="reject-btn" data-confirm-label="Reject registration" data-confirm-title="Reject registration" data-confirm="Reject this registration? The resident is told the reason you entered.">Reject</button>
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
        // Client-side nudge only, controller.php enforces this
        // server-side regardless, since a request can always skip JS.
        var form = document.getElementById('decision-form');
        if (form) {
            var reasonBox = document.getElementById('rejection_reason');
            form.querySelectorAll('[data-reason]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var text = btn.dataset.reason;
                    if (reasonBox.value.indexOf(text) === -1) {
                        reasonBox.value = (reasonBox.value.trim() ? reasonBox.value.trim() + ' ' : '') + text;
                    }
                    reasonBox.focus();
                });
            });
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
