<?php
/**
 * =====================================================================
 * RESIDENT RESIDENCY STATUS ("weeding") — modules/admin/residents/status.php
 * =====================================================================
 * Records a real-world life event on a resident: Deceased or Moved Out
 * (or a restore back to Active). Renders the form only — the write goes
 * through controller.php?action=set_status, same render/controller split
 * as form.php. See controller.php's handle_set_status() for the logic
 * and why this is a separate audited action instead of a field on the
 * edit form.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('residents.weed');

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Missing resident id.');
}

$stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$resident = $stmt->fetch();

if (!$resident) {
    http_response_code(404);
    die('Resident not found or already archived.');
}

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old']; // repopulate after a failed submit; else fall back to the DB row

/** Submitted value wins over the stored value wins over blank. */
$val = function (string $name, $default = '') use ($old, $resident) {
    if (array_key_exists($name, $old)) {
        return (string) $old[$name];
    }
    if (array_key_exists($name, $resident) && $resident[$name] !== null) {
        return (string) $resident[$name];
    }
    return (string) $default;
};

$current = $resident['residency_status'] ?: 'Active';
$selected = $old['new_status'] ?? $current;
$full_name = trim($resident['firstname'] . ' ' . $resident['midname'] . ' ' . $resident['lastname']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Residency Status — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('residents'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to list</a></p>
                <div class="page-header">
                    <h1>Residency Status: <?= esc(trim($resident['firstname'] . ' ' . $resident['lastname'])) ?></h1>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error">
                        <ul>
                            <?php foreach ($errors as $err): ?>
                                <li><?= esc($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="card" style="max-width:640px;">
                    <div class="card-body">
                        <p class="text-muted" style="margin-top:0;">
                            Use this to record that <strong><?= esc($full_name) ?></strong> has
                            <strong>died</strong> or <strong>permanently moved away</strong>. The
                            record is kept (and stays linked to their household and past
                            documents) but is removed from the current population and every
                            resident report. This is reversible.
                        </p>
                        <p>Current status:
                            <strong><?= esc($current) ?></strong>
                        </p>

                        <form method="post" action="controller.php?action=set_status&id=<?= $id ?>" id="status-form">
                            <?= csrf_input() ?>

                            <div class="form-group">
                                <label for="new_status">New status *</label>
                                <select class="form-select" id="new_status" name="new_status" required>
                                    <?php foreach (['Active' => 'Active (living, in the barangay)', 'Deceased' => 'Deceased', 'Moved Out' => 'Moved out / transferred'] as $v => $label): ?>
                                        <option value="<?= esc($v) ?>" <?= $selected === $v ? 'selected' : '' ?>><?= esc($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <fieldset id="fs-deceased" style="border:1px solid var(--color-border);padding:var(--spacing-16);margin-bottom:var(--spacing-16);">
                                <legend>Death details</legend>
                                <div class="form-group">
                                    <label for="date_of_death">Date of death *</label>
                                    <input type="date" class="form-input" id="date_of_death" name="date_of_death"
                                           value="<?= esc($val('date_of_death')) ?>" max="<?= date('Y-m-d') ?>">
                                </div>
                                <div class="form-group">
                                    <label for="place_of_death">Place of death</label>
                                    <input type="text" class="form-input" id="place_of_death" name="place_of_death"
                                           value="<?= esc($val('place_of_death')) ?>" maxlength="150">
                                </div>
                                <div class="form-group">
                                    <label for="cause_of_death">Cause of death</label>
                                    <input type="text" class="form-input" id="cause_of_death" name="cause_of_death"
                                           value="<?= esc($val('cause_of_death')) ?>" maxlength="255">
                                </div>
                            </fieldset>

                            <fieldset id="fs-moved" style="border:1px solid var(--color-border);padding:var(--spacing-16);margin-bottom:var(--spacing-16);">
                                <legend>Moved-out details</legend>
                                <div class="form-group">
                                    <label for="moved_out_date">Date moved out *</label>
                                    <input type="date" class="form-input" id="moved_out_date" name="moved_out_date"
                                           value="<?= esc($val('moved_out_date')) ?>" max="<?= date('Y-m-d') ?>">
                                </div>
                                <div class="form-group">
                                    <label for="moved_out_to">Moved to (new address / barangay)</label>
                                    <input type="text" class="form-input" id="moved_out_to" name="moved_out_to"
                                           value="<?= esc($val('moved_out_to')) ?>" maxlength="255">
                                </div>
                            </fieldset>

                            <div class="form-group">
                                <label for="status_remarks">Remarks</label>
                                <textarea class="form-input" id="status_remarks" name="status_remarks" rows="3"><?= esc($val('status_remarks')) ?></textarea>
                            </div>

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">Save</button>
                                <a href="index.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <script>
        // Show only the fieldset that matches the chosen status. The
        // server (handle_set_status) re-validates regardless of this.
        (function () {
            var sel = document.getElementById('new_status');
            var fsDeceased = document.getElementById('fs-deceased');
            var fsMoved = document.getElementById('fs-moved');

            function sync() {
                fsDeceased.hidden = sel.value !== 'Deceased';
                fsMoved.hidden = sel.value !== 'Moved Out';
            }
            sel.addEventListener('change', sync);
            sync();

            document.getElementById('status-form').addEventListener('submit', function (e) {
                if (sel.value === 'Deceased' && !document.getElementById('date_of_death').value) {
                    e.preventDefault();
                    alert('Date of death is required.');
                } else if (sel.value === 'Moved Out' && !document.getElementById('moved_out_date').value) {
                    e.preventDefault();
                    alert('Date moved out is required.');
                }
            });
        })();
    </script>
</body>
</html>
