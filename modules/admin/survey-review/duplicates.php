<?php
/**
 * Possible duplicates: census entries held in survey_duplicates (the temporary table) until the Secretary decides. An entry waits
 * here instead of in the review queue when it looks like a resident already on file or an entry already waiting
 * (includes/duplicate-check.php). Opening one (duplicate.php) lets the Secretary release it to the queue as not a duplicate,
 * merge it into the matching resident, or reject it.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey.php';

require_permission('survey_review.view');

$entries = $pdo->query(
    "SELECT id, submitted_data, submitted_via, match_kind, match_note, date_added
       FROM survey_duplicates WHERE status = 'Waiting' ORDER BY date_added ASC, id ASC LIMIT 200"
)->fetchAll();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Possible Duplicates | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('survey_review'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to Census Review</a></p>
                <div class="page-header">
                    <h1>Possible Duplicates</h1>
                    <p class="text-muted">Census entries that look like a resident already on file, or like an entry already waiting. They are held here, apart from the review queue, until the Secretary decides.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php render_list_toolbar([
                    'single' => [['label' => 'Review', 'href' => 'duplicate.php?id={id}', 'class' => 'btn-primary']],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <th>First Name</th>
                                <th>Middle Name</th>
                                <th>Last Name</th>
                                <th>Date of Birth</th>
                                <th>Submitted Via</th>
                                <th>Match</th>
                                <th>Date Submitted</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($entries)): ?>
                                <tr><td colspan="8" class="text-center">No possible duplicates are waiting.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($entries as $row): ?>
                                <?php $data = json_decode((string) $row['submitted_data'], true) ?: []; ?>
                                <tr>
                                    <?= render_select_td((int) $row['id']) ?>
                                    <td><?= esc($data['firstname'] ?? '') ?></td>
                                    <td><?= esc($data['midname'] ?? '') ?></td>
                                    <td><?= esc($data['lastname'] ?? '') ?></td>
                                    <td><?= esc(!empty($data['dob']) ? format_date($data['dob']) : '') ?></td>
                                    <td><?= esc(survey_via_label((string) $row['submitted_via'])) ?></td>
                                    <td><span class="badge" style="background-color:<?= $row['match_kind'] === 'Exact' ? 'var(--color-danger)' : 'var(--color-warning)' ?>;" title="<?= esc((string) $row['match_note']) ?>"><?= esc($row['match_kind']) ?></span></td>
                                    <td><?= esc(format_date($row['date_added'], 'M d, Y h:i A')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
