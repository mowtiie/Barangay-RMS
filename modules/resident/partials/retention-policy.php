<?php
/**
 * =====================================================================
 * DATA RETENTION SCHEDULE  modules/resident/partials/retention-policy.php
 * =====================================================================
 * The published retention schedule, rendered straight from
 * retention_rules() / retention_kept_records() in
 * includes/data-retention.php  the SAME list the daily cleanup job
 * enforces, so what residents are told can't drift from what the
 * system does. Included by partials/privacy-content.php ("How Long We
 * Keep It"), which in turn appears on privacy-policy.php and in the
 * registration consent modal. Terms of Service links here (#retention).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/data-retention.php';
?>
<p>
    Personal data that has served its purpose is <strong>permanently
    deleted on a fixed schedule</strong> — for your security and so the
    Barangay keeps no more than it needs. Deletion runs automatically
    every day; it cannot be undone.
</p>

<ul class="retention-list">
    <?php foreach (retention_rules() as $rule): ?>
        <li>
            <strong><?= esc($rule['data']) ?></strong><br>
            <span class="retention-when">
                <?= (int) $rule['days'] ?> days <?= esc($rule['starts']) ?>:
            </span>
            <?= esc($rule['action']) ?>
            <br><span class="form-help">What stays: <?= esc($rule['kept']) ?></span>
        </li>
    <?php endforeach; ?>
</ul>

<p><strong>Kept, and not on this schedule:</strong></p>
<ul>
    <?php foreach (retention_kept_records() as $what => $why): ?>
        <li><strong><?= esc($what) ?></strong> — <?= esc($why) ?></li>
    <?php endforeach; ?>
</ul>

<p>
    <strong>Staying accountable after deletion.</strong> Every automatic
    deletion is itself recorded in the Barangay's activity log (by record
    number, without your personal details), so the Barangay can still show
    what was deleted, when, and under which rule above.
</p>

<p>
    <strong>Backups.</strong> For disaster recovery the system keeps
    encrypted backup copies of its database, accessible only to the System
    Administrator. Data erased above can remain inside an automatic backup
    until that backup is replaced (the most recent
    <?= function_exists('backup_auto_retain_count') ? (int) backup_auto_retain_count() : 14 ?>
    automatic backups are kept); backups the System Administrator makes by
    hand are kept until they remove them. Uploaded ID photos are not part of
    these backups. If an older backup is ever restored, the next daily run
    erases any expired data again.
</p>
