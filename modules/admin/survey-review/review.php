<?php
/**
 * Side-by-side: what was submitted vs the existing resident_records row the duplicate check matched,
 * so a reviewer can tell "same person updating their info" from a genuine duplicate or fraud attempt.
 * The candidate is RE-DERIVED here with find_matching_resident(), not trusted from the stored
 * duplicate_flag, so it cannot drift from index.php's badge, and it is what "Verify & Merge as
 * existing resident" actually targets (never a client-supplied id).
 * survey_review.view opens the page; only survey_review.decide sees the Decision form, and the
 * controller enforces the same split.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_permission('survey_review.view');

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
$similar = find_similar_residents($pdo, $data, $match ? (int) $match['id'] : null);
$similar_pending = find_similar_pending($pdo, $data, (int) $submission['id']);
$is_pending = $submission['verification_status'] === VERIFICATION_PENDING;
// BHW can review the comparison but not act on it  see the header note.
// Permission-driven now (module 2.8.4): the form shows only for a role
// the Admin has granted survey_review.decide (default: Secretary).
$can_decide = has_permission('survey_review.decide');
$labels = survey_field_labels();
// Optional ID photo (2026-10, includes/survey.php): shown embedded, never linked.
$photo_uri = survey_photo_data_uri($data['_photo'] ?? null);
$current_photo = $match && !empty($match['image']) && str_starts_with((string) $match['image'], 'resident-ids/') && !str_contains((string) $match['image'], '..')
    ? BASE_URL . '/uploads/' . $match['image'] : null;

$review_household = null;
if (!empty($data['_household_id'])) {
    $hh = $pdo->prepare('SELECT household_number, address, sitio FROM households WHERE id = ? AND archive IS NULL');
    $hh->execute([(int) $data['_household_id']]);
    $review_household = $hh->fetch() ?: null;
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Survey Submission | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .compare-table { width:100%; border-collapse:collapse; }
        .compare-table th, .compare-table td { padding:var(--spacing-8) var(--spacing-12); border-bottom:1px solid var(--color-border); text-align:left; vertical-align:top; }
        .compare-table th { color:var(--color-text-light); font-size:var(--font-size-small); text-transform:uppercase; }
        .compare-table tr.diff td.submitted, .compare-table tr.diff td.existing { background:var(--alert-warning-bg); }
        .merge-option { border:1px solid var(--color-border); border-radius:var(--border-radius-md); padding:var(--spacing-12); margin-bottom:var(--spacing-8); display:block; cursor:pointer; }
        .merge-option.disabled { opacity:0.5; cursor:not-allowed; }
        .merge-option input { margin-right:var(--spacing-8); }
        .photo-compare { display:flex; gap:var(--spacing-24); flex-wrap:wrap; margin-bottom:var(--spacing-16); }
        .photo-compare figure { margin:0; text-align:center; font-size:var(--font-size-small); color:var(--color-text-light); }
        .photo-compare img, .photo-compare .none { width:140px; height:140px; object-fit:cover; border-radius:var(--border-radius-md); border:1px solid var(--color-border); display:flex; align-items:center; justify-content:center; background:var(--color-surface-2); }
        .photo-check { display:flex; gap:var(--spacing-8); align-items:flex-start; font-weight:normal; }
        .photo-check input { margin-top:4px; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('survey_review'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to queue</a></p>
                <div class="page-header">
                    <h1>Review Survey Submission</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="card" style="margin-bottom:var(--spacing-24);">
                    <div class="card-header">
                        <h2>
                            Submitted <?= esc(survey_via_label((string) $submission['submitted_via'])) ?> &bull;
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

                        <?php if ($similar || $similar_pending): ?>
                            <div class="alert alert-info">
                                <strong>Someone similar is already on file or waiting.</strong>
                                The names or the birth date are close but not identical (a spelling variation or a typing mistake?).
                                If it is the same person, reject this one with the reason "duplicate" instead of adding them again.
                                <ul>
                                    <?php foreach ($similar as $s): ?>
                                        <li>
                                            <?php if (has_permission('residents.edit')): ?><a href="../residents/form.php?id=<?= (int) $s['id'] ?>" target="_blank" rel="noopener"><?= esc(dup_person_label($s)) ?></a><?php else: ?><?= esc(dup_person_label($s)) ?><?php endif; ?>
                                            <?= $s['household_number'] ? ' &middot; household ' . esc($s['household_number']) : '' ?>
                                            <?= $s['sitio'] ? ' &middot; ' . esc($s['sitio']) : '' ?>
                                            <?= $s['residency_status'] !== 'Active' ? ' &middot; ' . esc($s['residency_status']) : '' ?>
                                        </li>
                                    <?php endforeach; ?>
                                    <?php foreach ($similar_pending as $p): ?>
                                        <li>Another survey still waiting: <a href="review.php?id=<?= (int) $p['id'] ?>"><?= esc($p['name']) ?> (born <?= esc(format_date($p['dob'], 'M j, Y')) ?>)</a> via <?= esc(survey_via_label($p['via'])) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <?php if (survey_is_roster($data)): ?>
                            <div class="alert alert-info">
                                <?php if (($data['_reported_by'] ?? '') === 'BHW'): ?>
                                <strong>Proposed by a health worker during a household visit.</strong>
                                Check it with the household if you are unsure before you approve.
                            <?php else: ?>
                                <strong>Reported by a household member from the resident portal</strong>
                                (<?= ($data['_reported_by'] ?? '') === 'Head' ? 'the recorded head of the household' : 'no head is recorded for the household yet' ?>),
                                not by this person. Check it with the household before you approve.
                            <?php endif; ?>
                                Only the details shown here were reported; everything else on an existing record is left as it is.
                                Approving puts the person in the household shown below.
                            </div>
                        <?php endif; ?>

                        <?php if ($review_household): ?>
                            <p class="text-muted">
                                <strong>Household <?= survey_is_roster($data) ? 'of the person who reported them' : 'set by the BHW' ?>:</strong>
                                <?= esc($review_household['household_number'] . ($review_household['sitio'] ? ' · ' . $review_household['sitio'] : '') . ($review_household['address'] ? ' · ' . $review_household['address'] : '')) ?>.
                                The resident is placed in it when you verify.
                            </p>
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
                                        $submitted_display = $key === 'dob' && $submitted_val ? format_date($submitted_val) : census_display_value($key, $submitted_val);
                                        $existing_display = $match ? (($key === 'dob' && $existing_val) ? format_date($existing_val) : census_display_value($key, $existing_val)) : '';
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

                <?php if ($photo_uri): ?>
                    <div class="card" style="margin-bottom:var(--spacing-24);">
                        <div class="card-header"><h2>ID photo</h2></div>
                        <div class="card-body">
                            <div class="photo-compare">
                                <figure><img src="<?= $photo_uri ?>" alt="Submitted photo"><figcaption>Submitted with this survey</figcaption></figure>
                                <?php if ($match): ?>
                                    <figure>
                                        <?php if ($current_photo): ?><img src="<?= esc($current_photo) ?>" alt="Current photo"><?php else: ?><div class="none">No photo</div><?php endif; ?>
                                        <figcaption>Current photo, resident #<?= (int) $match['id'] ?></figcaption>
                                    </figure>
                                <?php endif; ?>
                            </div>
                            <p class="text-muted" style="margin:0;">
                                If approved, this becomes the person's Resident Records photo and is printed on their
                                Barangay ID. Only approve a clear photo of this person's face. Whether or not it's used,
                                the uploaded file is deleted once you decide.
                            </p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($is_pending && !$can_decide): ?>
                    <div class="alert alert-info">
                        This submission is still pending. A Barangay Secretary or the
                        System Administrator reviews and finalizes survey submissions 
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
                                    <strong>Genuinely new resident</strong>  insert a brand-new Resident Records row from the submitted answers.
                                </label>
                                <label class="merge-option <?= $match ? '' : 'disabled' ?>">
                                    <input type="radio" name="merge_mode" value="existing" <?= $match ? '' : 'disabled' ?>>
                                    <strong>Update to an existing resident</strong>  apply the submitted answers on top of resident #<?= $match ? (int) $match['id'] : '' ?>.
                                    <?php if (!$match): ?><em>(no match found  unavailable)</em><?php endif; ?>
                                </label>

                                <?php if ($photo_uri): ?>
                                    <div class="form-group" style="margin-top:var(--spacing-16);">
                                        <label class="photo-check">
                                            <input type="checkbox" name="use_photo" value="1">
                                            <span>I checked the ID photo above: it clearly shows this person's face. Use it as their
                                            Resident Records photo (printed on their Barangay ID)<?= $current_photo ? ', replacing the current one' : '' ?>.</span>
                                        </label>
                                    </div>
                                <?php endif; ?>

                                <div class="form-group" style="margin-top:var(--spacing-16);">
                                    <label for="reason">Rejection reason</label>
                                    <p class="text-muted"><small>Required only if rejecting. An online submitter will see this reason on their Survey page, so write it plainly.</small></p>
                                    <textarea id="reason" name="reason" class="form-textarea" rows="3" maxlength="500" placeholder="e.g. The ID number doesn't match the name given. Please check it and submit again."></textarea>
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
                             merged into <a href="<?= esc(BASE_URL) ?>/modules/admin/residents/form.php?id=<?= (int) $submission['resident_id'] ?>">resident #<?= (int) $submission['resident_id'] ?></a>.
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
