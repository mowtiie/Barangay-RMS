<?php
/**
 * =====================================================================
 * FEES & VALIDITY  modules/admin/document-settings/index.php
 * =====================================================================
 * Module 2.6.1 (docs/MODULE_SPEC.md), now also covering Phase 13's court
 * reservation fee. Displayed to staff as "Fees & Validity"  the one
 * place they set what residents pay for anything  but the folder path
 * and the `document_settings.edit` permission key are left unchanged to
 * avoid an unnecessary rename cascade through permissions-catalog.php,
 * the sidebar, and Audit Trail text; only the user-facing label changed.
 *
 * Independent things on one form/one save:
 *   - the peso fee for each of the 4 canonical documents  previously a
 *     hardcoded constant (includes/document-fees.php) nobody could
 *     change without a code deploy. Not a CRUD module: the four document
 *     TYPES themselves are fixed by the approved revisions (CLAUDE.md:
 *     "do not add a 5th"), so this only edits `fee_amount`  no
 *     add/archive.
 *   - (2026-10, per adviser) each document's VALIDITY period in months
 *     (how long the ISSUED document stays good for its purpose, not how
 *     long we keep its data  see includes/document-validity.php's file
 *     header), same `document_type` row: 0 means "never expires", bounded
 *     by DOCREQ_VALIDITY_MIN/MAX_MONTHS. Picked from a preset dropdown
 *     (docreq_validity_presets()) with a "Custom" number for
 *     anything else.
 *   - the printable copies per online document (barangay_settings
 *     'docreq_online_copies', moved here from Barangay Settings in the
 *     2026-10 UX pass so every per-document rule sits on one page).
 *   - the flat court reservation fee (Phase 13), stored in
 *     `barangay_settings` under the 'Fees' catalog group (see
 *     includes/barangay-settings.php)  the two barangay_settings keys
 *     here are both in that group, which is how this page and Barangay
 *     Settings split one catalog without either touching the other's.
 *
 * 2026-10 UX pass: each row shows, live as you type (initFeeSettings()
 * in ui.js), what the value means for residents (free online / paid via
 * PayMongo / walk-in only), changed fields are highlighted, a sticky bar
 * counts unsaved changes, leaving with unsaved edits warns, and Save
 * shows an old → new summary to confirm first.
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
require_once __DIR__ . '/../../../includes/paymongo-helper.php'; // PAYMONGO_MIN_AMOUNT_CENTAVOS, paymongo_is_configured()
require_once __DIR__ . '/../../../includes/barangay-settings.php'; // barangay_setting()
require_once __DIR__ . '/../../../includes/court-reservations.php'; // court_reservation_fee()
require_once __DIR__ . '/../../../includes/document-validity.php'; // DOCREQ_VALIDITY_MAX_MONTHS, docreq_validity_presets()

require_permission('document_settings.edit');

$doc_types = $pdo->query('SELECT id, doctype_name, fee_amount, validity_months FROM document_type ORDER BY id')->fetchAll();
$court_fee = court_reservation_fee();
$copies = (int) barangay_setting('docreq_online_copies');
$copies_meta = barangay_settings_catalog()['docreq_online_copies'];

$paymongo_min = PAYMONGO_MIN_AMOUNT_CENTAVOS / 100;
$paymongo_ready = paymongo_is_configured();
$presets = docreq_validity_presets();
$message = get_message();

$peso = fn (float $n): string => number_format($n, 2, '.', '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fees &amp; Validity | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .fees-section { max-width: 860px; margin-bottom: var(--spacing-32); }
        .fees-section > h2 { font-size: var(--font-size-large); margin: 0 0 var(--spacing-4); }
        .fees-section > p { margin: 0 0 var(--spacing-16); }

        .fees-table { width: 100%; border-collapse: collapse; }
        .fees-table th, .fees-table td { padding: var(--spacing-12); border-bottom: 1px solid var(--color-border); text-align: left; vertical-align: top; }
        .fees-table th { font-size: var(--font-size-small); color: var(--color-text-light); text-transform: uppercase; }
        .fees-table td:first-child { font-weight: var(--font-weight-bold); padding-top: calc(var(--spacing-12) + 8px); }

        .input-affix { display: inline-flex; align-items: stretch; }
        .input-affix > span {
            display: inline-flex; align-items: center; padding: 0 var(--spacing-8);
            border: 1px solid var(--color-border); background: var(--color-surface-2);
            color: var(--color-text-light); font-size: var(--font-size-small);
        }
        .input-affix > span:first-child { border-right: 0; border-radius: var(--border-radius-md) 0 0 var(--border-radius-md); }
        .input-affix > span:last-child { border-left: 0; border-radius: 0 var(--border-radius-md) var(--border-radius-md) 0; }
        .input-affix > input { width: 110px; border-radius: 0; }
        .input-affix > input:first-child { border-radius: var(--border-radius-md) 0 0 var(--border-radius-md); }
        .input-affix > input:last-child { border-radius: 0 var(--border-radius-md) var(--border-radius-md) 0; }
        .validity-cell { display: flex; gap: var(--spacing-8); flex-wrap: wrap; align-items: flex-start; }
        .validity-cell select { width: auto; min-width: 160px; }
        .validity-cell .input-affix[hidden] { display: none; }

        .fee-status {
            display: inline-block; padding: 2px var(--spacing-8); border-radius: 999px;
            font-size: var(--font-size-small); font-weight: var(--font-weight-bold); white-space: nowrap;
            border: 1px solid currentColor;
        }
        .fee-status--ok { color: var(--color-success); }
        .fee-status--warn { color: var(--color-warning); }
        .fee-status__why { display: block; margin-top: 4px; font-size: var(--font-size-small); color: var(--color-text-light); }

        /* Changed but not yet saved. */
        .is-changed { outline: 2px solid var(--color-accent); outline-offset: 1px; }

        .copies-row { display: flex; gap: var(--spacing-12); align-items: center; flex-wrap: wrap; margin-top: var(--spacing-16); }
        .copies-row label { font-weight: var(--font-weight-bold); margin: 0; }
        .copies-row select { width: auto; }

        .fees-help { max-width: 860px; margin-bottom: var(--spacing-24); }
        .fees-help summary { cursor: pointer; font-weight: var(--font-weight-bold); }
        .fees-help ul { margin: var(--spacing-12) 0 0; padding-left: var(--spacing-24); color: var(--color-text-light); font-size: var(--font-size-small); }
        .fees-help li + li { margin-top: var(--spacing-8); }

        .fees-savebar {
            position: sticky; bottom: 0; z-index: 5; max-width: 860px;
            display: flex; justify-content: space-between; align-items: center; gap: var(--spacing-12); flex-wrap: wrap;
            padding: var(--spacing-12) var(--spacing-16); margin-top: var(--spacing-16);
            background: var(--color-surface); border: 1px solid var(--color-border);
            border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm);
        }
        .fees-savebar__count { color: var(--color-text-light); font-size: var(--font-size-small); }
        .fees-savebar.has-changes .fees-savebar__count { color: var(--color-text); font-weight: var(--font-weight-bold); }

        .settings-confirm-list { margin: 0; padding-left: var(--spacing-24); }
        .settings-confirm-list li + li { margin-top: var(--spacing-4); }

        /* Phone: each document row becomes a stacked card. */
        @media (max-width: 640px) {
            .fees-table thead { display: none; }
            .fees-table tr { display: block; padding: var(--spacing-12) 0; border-bottom: 1px solid var(--color-border); }
            .fees-table td { display: block; border: 0; padding: var(--spacing-4) 0; }
            .fees-table td:first-child { padding-top: 0; }
            .fees-table td[data-label]::before {
                content: attr(data-label); display: block; margin-bottom: 2px;
                font-size: var(--font-size-small); color: var(--color-text-light); text-transform: uppercase;
            }
        }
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
                    <p class="text-muted">What residents pay for each document and the court, and how long an issued document stays valid. Changes apply right away and are recorded in the Audit Trail.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : ($message['type'] === 'info' ? 'info' : 'error') ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <details class="fees-help">
                    <summary>How these settings work</summary>
                    <ul>
                        <li><strong>Fees apply online and at the counter.</strong> Online, the resident pays through PayMongo. Walk-in Issuance charges the fee per copy, and staff can change or waive it there with a reason.</li>
                        <li><strong>₱0 means free.</strong> A free document is issued online right away and still logged in Revenue Records, with no payment collected.</li>
                        <li><strong>PayMongo's minimum is ₱<?= esc(number_format($paymongo_min, 2)) ?>.</strong> A document with a fee between ₱0.01 and ₱<?= esc(number_format($paymongo_min - 0.01, 2)) ?> can't be requested online, only at the barangay hall. A court fee under the minimum turns off online court booking.</li>
                        <li><strong>Validity</strong> is how long an issued document stays good for its purpose. It's printed on the document and checked on the public QR verification page. A change applies only to documents issued <strong>after</strong> you save; ones already issued keep the period they were issued with.</li>
                        <li>Validity is <strong>not</strong> how long we keep a request's personal details. That's
                            <?= has_permission('data_retention.edit')
                                ? '<a href="' . esc(BASE_URL) . '/modules/admin/data-retention/index.php">Data Retention</a>'
                                : 'Data Retention' ?>.</li>
                        <li><strong>Printable copies</strong> is how many numbered copies a resident can print of one online document. It's fixed on each document when it's issued, so a change only affects documents issued afterwards.</li>
                    </ul>
                </details>

                <form method="post" action="controller.php?action=save" data-fee-settings
                      data-paymongo-min="<?= esc($peso($paymongo_min)) ?>"
                      data-paymongo-ready="<?= $paymongo_ready ? '1' : '0' ?>">
                    <?= csrf_input() ?>

                    <section class="fees-section">
                        <h2>Documents</h2>
                        <p class="text-muted">The four documents residents can request.</p>
                        <div class="table-container">
                            <table class="fees-table">
                                <thead>
                                    <tr>
                                        <th>Document</th>
                                        <th>Fee</th>
                                        <th>Valid for</th>
                                        <th>Online request</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($doc_types as $dt):
                                        $id = (int) $dt['id'];
                                        $months = (int) $dt['validity_months'];
                                        $is_preset = array_key_exists($months, $presets); ?>
                                        <tr data-doc-row data-name="<?= esc($dt['doctype_name']) ?>">
                                            <td><?= esc($dt['doctype_name']) ?></td>
                                            <td data-label="Fee">
                                                <span class="input-affix">
                                                    <span>₱</span>
                                                    <input type="number" step="0.01" min="0" class="form-input"
                                                           name="fee[<?= $id ?>]" aria-label="<?= esc($dt['doctype_name']) ?> fee"
                                                           value="<?= esc($peso((float) $dt['fee_amount'])) ?>"
                                                           data-fee data-initial="<?= esc($peso((float) $dt['fee_amount'])) ?>" required>
                                                </span>
                                            </td>
                                            <td data-label="Valid for">
                                                <div class="validity-cell">
                                                    <select name="validity_preset[<?= $id ?>]" class="form-select"
                                                            aria-label="<?= esc($dt['doctype_name']) ?> validity"
                                                            data-validity-preset data-initial="<?= $is_preset ? $months : 'custom' ?>">
                                                        <?php foreach ($presets as $value => $label): ?>
                                                            <option value="<?= $value ?>" <?= $is_preset && $value === $months ? 'selected' : '' ?>><?= esc($label) ?></option>
                                                        <?php endforeach; ?>
                                                        <option value="custom" <?= $is_preset ? '' : 'selected' ?>>Custom…</option>
                                                    </select>
                                                    <span class="input-affix" data-validity-custom-wrap <?= $is_preset ? 'hidden' : '' ?>>
                                                        <input type="number" step="1" class="form-input"
                                                               min="1" max="<?= DOCREQ_VALIDITY_MAX_MONTHS ?>"
                                                               name="validity_custom[<?= $id ?>]" aria-label="<?= esc($dt['doctype_name']) ?> validity in months"
                                                               value="<?= $is_preset ? '' : $months ?>"
                                                               data-validity-custom data-initial="<?= $is_preset ? '' : $months ?>">
                                                        <span>months</span>
                                                    </span>
                                                </div>
                                            </td>
                                            <td data-label="Online request"><span data-fee-status></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="copies-row">
                            <label for="docreq_online_copies">Printable copies per online document</label>
                            <select id="docreq_online_copies" name="docreq_online_copies" class="form-select"
                                    data-copies data-initial="<?= $copies ?>">
                                <?php for ($n = (int) $copies_meta['min']; $n <= (int) $copies_meta['max']; $n++): ?>
                                    <option value="<?= $n ?>" <?= $n === $copies ? 'selected' : '' ?>><?= $n ?> <?= $n === 1 ? 'copy' : 'copies' ?></option>
                                <?php endfor; ?>
                            </select>
                            <span class="text-muted" style="font-size:var(--font-size-small);">Same for all four documents.</span>
                        </div>
                    </section>

                    <section class="fees-section">
                        <h2>Court Reservation</h2>
                        <p class="text-muted">A flat fee per booking, paid online only.</p>
                        <div class="table-container">
                            <table class="fees-table">
                                <thead>
                                    <tr>
                                        <th>Service</th>
                                        <th>Fee</th>
                                        <th>Online booking</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr data-court-row data-name="Court Reservation">
                                        <td>Court Reservation</td>
                                        <td data-label="Fee">
                                            <span class="input-affix">
                                                <span>₱</span>
                                                <input type="number" step="0.01" min="0" class="form-input"
                                                       name="court_fee" aria-label="Court reservation fee"
                                                       value="<?= esc($peso($court_fee)) ?>"
                                                       data-fee data-initial="<?= esc($peso($court_fee)) ?>" required>
                                            </span>
                                        </td>
                                        <td data-label="Online booking"><span data-fee-status></span></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <div class="fees-savebar" data-savebar>
                        <span class="fees-savebar__count" data-change-count>No unsaved changes</span>
                        <div style="display:flex; gap:var(--spacing-8);">
                            <button type="button" class="btn btn-secondary" data-reset disabled>Discard</button>
                            <button type="submit" class="btn btn-primary" data-save disabled>Save changes</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
