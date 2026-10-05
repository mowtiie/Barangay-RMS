<?php
/**
 * =====================================================================
 * DATA RETENTION PERIODS  modules/admin/data-retention/index.php
 * =====================================================================
 * Settings → Data Retention. Lets staff with data_retention.edit
 * (default: Chairman + Secretary; adjustable in Role Permissions 2.8.4)
 * set how many days each kind of personal data is kept before the daily
 * retention job (includes/data-retention.php) deletes or erases it
 * within fixed min/max bounds per rule. The published Privacy Policy /
 * Terms render from the same values, so they update automatically.
 *
 * Shortening a period applies to existing records, so a shortening goes
 * through a preview (?confirm=1): a dry run of the job with the new
 * values, showing how many records would be erased at the next run
 * BECAUSE of the change, before anything is saved. See controller.php.
 *
 * Not the System Administrator  same reasoning as 2.6.1 / 2.8.5: this
 * governs resident data, not IT infrastructure.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('data_retention.edit');

$rules = retention_rules();
$message = get_message();

// --- Preview of a parked shortening (see controller.php handle_save) ---
$pending = null;
$preview = [];
if (isset($_GET['confirm']) && !empty($_SESSION['retention_pending']['values'])) {
    $pending = $_SESSION['retention_pending']['values'];

    // Dry runs only count; they write nothing. "Extra" = what becomes due
    // only because of the new values (anything already due under the
    // current values would go at the next run regardless).
    $now_counts = run_data_retention($pdo, 'settings preview', true)['counts'] ?? [];
    retention_set_overrides($pending);
    $new_counts = run_data_retention($pdo, 'settings preview', true)['counts'] ?? [];
    retention_set_overrides([]);

    foreach ($pending as $key => $new) {
        $old = $rules[$key]['days'];
        if ($old === (int) $new) {
            continue;
        }
        $preview[$key] = [
            'old'   => $old,
            'new'   => (int) $new,
            'extra' => max(0, ($new_counts[$key] ?? 0) - ($now_counts[$key] ?? 0)),
        ];
    }
}
$total_extra = array_sum(array_column($preview, 'extra'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Retention | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .retention-days { width: 6.5rem; }
        .retention-table td { vertical-align: middle; }
        .retention-table .rule-starts { display: block; font-size: var(--font-size-small); color: var(--color-text-light); }
        .retention-confirm { border-left: 4px solid var(--color-danger); margin-bottom: var(--spacing-24); }
        .retention-confirm ul { margin: var(--spacing-12) 0; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('data_retention'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Data Retention</h1>
                    <p class="text-muted">
                        How long personal data is kept before it is permanently
                        deleted or erased by the daily cleanup. The Privacy Policy
                        and Terms of Service show these periods to residents and
                        update automatically. Every change is written to the Audit Trail.
                    </p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'success' ? 'success' : ($message['type'] === 'warning' ? 'warning' : 'error')) ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php if (!retention_enabled()): ?>
                    <div class="alert alert-warning">
                        Automatic deletion is currently <strong>switched off</strong> on this
                        server (<code>DATA_RETENTION_ENABLED=0</code> in <code>.env</code>, for
                        demo databases). Periods saved here take effect once it is switched on.
                    </div>
                <?php endif; ?>

                <?php if ($pending !== null && $preview): ?>
                    <div class="card retention-confirm"><div class="card-body">
                        <h2>Confirm: shorten <?= count(array_filter($preview, fn ($p) => $p['new'] < $p['old'])) === 1 ? 'a retention period' : 'retention periods' ?></h2>
                        <p>
                            Shortening a period applies to <strong>existing records</strong> too.
                            Nothing has been saved yet.
                        </p>
                        <ul>
                            <?php foreach ($preview as $key => $p): ?>
                                <li>
                                    <strong><?= esc($rules[$key]['label']) ?></strong>:
                                    <?= (int) $p['old'] ?> &rarr; <?= (int) $p['new'] ?> days
                                    <?php if ($p['new'] < $p['old']): ?>
                                        &mdash; <strong><?= (int) $p['extra'] ?></strong>
                                        existing record<?= $p['extra'] === 1 ? '' : 's' ?> would be permanently
                                        <?= $key === 'docreq_released' || $key === 'resident_id_evidence' ? 'erased' : 'deleted' ?>
                                        at the next daily run because of this change.
                                    <?php else: ?>
                                        (longer &mdash; records already deleted can't be brought back).
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p>
                            <?= $total_extra > 0
                                ? '<strong>This cannot be undone.</strong> Each deletion will be logged in the Audit Trail.'
                                : 'No existing records are affected right now; the shorter period applies as records age.' ?>
                        </p>
                        <div class="form-actions">
                            <form method="post" action="controller.php?action=confirm" style="display:inline">
                                <?= csrf_input() ?>
                                <button type="submit" class="btn btn-danger">Confirm &amp; save</button>
                            </form>
                            <form method="post" action="controller.php?action=cancel" style="display:inline">
                                <?= csrf_input() ?>
                                <button type="submit" class="btn btn-secondary">Cancel</button>
                            </form>
                        </div>
                    </div></div>
                <?php endif; ?>

                <form method="post" action="controller.php?action=save">
                    <?= csrf_input() ?>
                    <div class="table-container">
                        <table class="retention-table">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Keep for (days)</th>
                                    <th>Allowed</th>
                                    <th>Default</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rules as $key => $rule): ?>
                                    <?php $shown = $pending[$key] ?? $rule['days']; ?>
                                    <tr>
                                        <td>
                                            <label for="days_<?= esc($key) ?>"><?= esc($rule['label']) ?></label>
                                            <span class="rule-starts">Counted from <?= esc($rule['from']) ?></span>
                                        </td>
                                        <td>
                                            <input type="number" id="days_<?= esc($key) ?>" name="days[<?= esc($key) ?>]"
                                                   class="form-input retention-days" value="<?= (int) $shown ?>"
                                                   min="<?= (int) $rule['min_days'] ?>" max="<?= (int) $rule['max_days'] ?>" step="1" required>
                                        </td>
                                        <td><?= (int) $rule['min_days'] ?>–<?= (int) $rule['max_days'] ?></td>
                                        <td><?= (int) $rule['default_days'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="form-help">
                        Census, household, blotter, revenue and officials records, and the
                        Audit Trail itself, are never deleted automatically and aren't listed here.
                    </p>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
