<?php
/**
 * =====================================================================
 * FEES  modules/admin/document-settings/index.php
 * =====================================================================
 * Module 2.6.1 (docs/MODULE_SPEC.md), now also covering Phase 13's court
 * reservation fee. Displayed to staff as "Fees"  the one place they set
 * what residents pay for anything  but the folder path and the
 * `document_settings.edit` permission key are left unchanged to avoid an
 * unnecessary rename cascade through permissions-catalog.php, the
 * sidebar, and Audit Trail text; only the user-facing label changed.
 *
 * Three independent things on one form/one save:
 *   - the peso fee for each of the 4 canonical documents  previously a
 *     hardcoded constant (includes/document-fees.php) nobody could
 *     change without a code deploy. Not a CRUD module: the four document
 *     TYPES themselves are fixed by the approved revisions (CLAUDE.md:
 *     "do not add a 5th"), so this only edits `fee_amount`  no
 *     add/archive.
 *   - (2026-10, per adviser) each document's VALIDITY period in months
 *     (how long the ISSUED document stays good for its purpose, not how
 *     long we keep its data  see includes/document-validity.php's file
 *     header), same `document_type` row, same fee_amount discipline: 0
 *     means "never expires", bounded by DOCREQ_VALIDITY_MIN/MAX_MONTHS.
 *   - the flat court reservation fee (Phase 13), stored in
 *     `barangay_settings` under the 'Fees' catalog group (see
 *     includes/barangay-settings.php)  a different group than the
 *     'Court Reservation' one on the Barangay Settings page, which is
 *     how the two pages split a shared catalog without either
 *     duplicating or erroring on the other's field.
 *
 * require_permission(), not require_role()  this is an ordinary
 * operational module gated through role_permissions like any other
 * (default: Chairman + Secretary, see includes/permissions-catalog.php).
 * Deliberately NOT System Administrator: fee-setting is a barangay
 * revenue/policy decision, the same category of thing the 2026-09
 * "not a super-user" revision already excluded the Administrator from
 * (CLAUDE.md role table).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/paymongo-helper.php'; // PAYMONGO_MIN_AMOUNT_CENTAVOS
require_once __DIR__ . '/../../../includes/barangay-settings.php'; // barangay_setting()
require_once __DIR__ . '/../../../includes/court-reservations.php'; // court_reservation_fee()

require_permission('document_settings.edit');

$doc_types = $pdo->query('SELECT id, doctype_name, fee_amount, validity_months FROM document_type ORDER BY id')->fetchAll();
$court_fee = court_reservation_fee();

$paymongo_min = PAYMONGO_MIN_AMOUNT_CENTAVOS / 100;
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fees &amp; Validity  Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .fee-table { width: 100%; border-collapse: collapse; max-width: 640px; }
        .fee-table th, .fee-table td { padding: 10px 12px; border-bottom: 1px solid var(--color-border); text-align: left; }
        .fee-table input[type=number] { width: 140px; }
        .fee-note { color: var(--color-text-light); font-size: var(--font-size-small); margin-top: 4px; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('document_settings'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Fees &amp; Validity</h1>
                    <p class="text-muted">
                        Set the peso fee residents pay when requesting a document
                        <strong>online</strong>, and for reserving the court. A
                        request made in person at the barangay hall is always
                        free  these fees don't apply to walk-ins. Also set how
                        many months an <strong>issued</strong> document stays
                        valid for its purpose (0 = never expires)  this is
                        separate from
                        <?= has_permission('data_retention.edit')
                            ? '<a href="' . esc(BASE_URL) . '/modules/admin/data-retention/index.php">Data Retention</a>'
                            : 'Data Retention' ?>,
                        which controls how long we keep a request's personal
                        details, not how long the document itself remains valid.
                        Changes apply immediately and are written to the Audit Trail.
                    </p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="controller.php?action=save">
                    <?= csrf_input() ?>

                    <div class="table-container">
                        <table class="fee-table">
                            <thead>
                                <tr>
                                    <th>Document</th>
                                    <th>Fee (₱)</th>
                                    <th>Valid for (months)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($doc_types as $dt): ?>
                                    <tr>
                                        <td><?= esc($dt['doctype_name']) ?></td>
                                        <td>
                                            <input type="number" step="0.01" min="0"
                                                   name="fee[<?= (int) $dt['id'] ?>]"
                                                   value="<?= esc(number_format((float) $dt['fee_amount'], 2, '.', '')) ?>"
                                                   required>
                                        </td>
                                        <td>
                                            <input type="number" step="1"
                                                   min="<?= DOCREQ_VALIDITY_MIN_MONTHS ?>" max="<?= DOCREQ_VALIDITY_MAX_MONTHS ?>"
                                                   name="validity[<?= (int) $dt['id'] ?>]"
                                                   value="<?= (int) $dt['validity_months'] ?>"
                                                   required>
                                            <?php if ((int) $dt['validity_months'] === 0): ?>
                                                <span class="fee-note" style="margin:0;">Never expires</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <p class="fee-note">
                        A fee of ₱0 is treated as free  the document is still
                        logged in Revenue Records, just with no payment collected.
                        A fee between ₱0.01 and ₱<?= esc(number_format($paymongo_min - 0.01, 2)) ?>
                        can't be paid through PayMongo (its minimum is
                        ₱<?= esc(number_format($paymongo_min, 2)) ?>)  residents
                        requesting it will be told to pay at the barangay hall instead.
                    </p>

                    <p class="fee-note">
                        <strong>Valid for</strong> is how long a document stays valid for its
                        purpose once released, shown on the printed document and checked on the
                        public QR verification page; it does NOT affect how long we keep the
                        request's own data (see Data Retention). 0 months means the document never
                        expires. A change here only applies to documents released <strong>after</strong>
                        you save  a document already in someone's hands keeps the validity period
                        it was promised when it was released, even if you shorten or lengthen this
                        setting afterward.
                    </p>

                    <div class="table-container" style="margin-top:var(--spacing-24);">
                        <table class="fee-table">
                            <thead>
                                <tr>
                                    <th>Service</th>
                                    <th>Fee (₱)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Court Reservation</td>
                                    <td>
                                        <input type="number" step="0.01" min="0"
                                               name="court_fee"
                                               value="<?= esc(number_format($court_fee, 2, '.', '')) ?>"
                                               required>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="fee-note">
                        Court reservations require online payment only  there is
                        no "pay at the counter" option, since that's exactly the
                        loophole this fee closes. A fee below
                        ₱<?= esc(number_format($paymongo_min, 2)) ?> would make
                        court reservation booking unavailable to residents until
                        raised back above that minimum.
                    </p>

                    <div class="form-actions" style="margin-top:var(--spacing-24);">
                        <button type="submit" class="btn btn-primary">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
