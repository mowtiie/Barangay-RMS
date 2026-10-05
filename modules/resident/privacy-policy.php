<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL  PRIVACY POLICY  modules/resident/privacy-policy.php
 * =====================================================================
 * Public, no login required. Added so registration (and every other
 * PII-collecting form: document requests, blotter, survey, court
 * reservation) can point to a real disclosure instead of none, per
 * RA 10173 (Data Privacy Act of 2012)  see CLAUDE.md "Security &
 * compliance". This is a legal/compliance document, not a UI mock:
 * the specifics below (what's collected, who can see it, retention)
 * are drawn from docs/DATABASE_SCHEMA.sql and the role table in
 * CLAUDE.md, not invented copy  keep it in sync if either changes.
 *
 * PLACEHOLDERS  flagged for the adviser/panel, same convention as
 * about.php's history section:
 *   - No Data Protection Officer has been designated yet (RA 10173
 *     Sec. 21 requires one for entities processing personal data at
 *     this scale). Contact routes to the barangay hall in the
 *     meantime.
 *   - Retention periods are stated in general terms (LGU records
 *     retention practice)  confirm exact schedules with the adviser
 *     / barangay records officer before defense.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/barangay-settings.php';

$page_title = 'Privacy Policy | Barangay Balibago, Lian, Batangas';
$meta_description = 'How Barangay Balibago, Lian collects, uses, keeps and protects your personal information on this portal, under the Data Privacy Act of 2012 (RA 10173).';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Privacy Policy</h1>
    <p class="text-muted">Last updated: <?= esc(date('F Y')) ?></p>
</div>

<?php require __DIR__ . '/partials/privacy-content.php'; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
