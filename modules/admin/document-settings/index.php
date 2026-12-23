<?php
/**
 * Fees & Validity (module 2.6.1): the one place staff set what residents pay, on one form and one
 * save: the fee and the validity of each of the 4 canonical documents (months; 0 = never expires,
 * bounded by DOCREQ_VALIDITY_MIN/MAX_MONTHS), and the flat court reservation fee. The 4 document types
 * are fixed (CLAUDE.md), so this edits values only: no add or archive. Validity is about the issued
 * document, not data retention (includes/document-validity.php).
 * The folder name and the `document_settings` key predate the label "Fees & Validity" and were
 * left unchanged to avoid a rename cascade. The two barangay_settings keys are in the 'Fees' catalog
 * group, which is how this page and Barangay Settings split one catalog.
 * Gated by require_permission() (default Chairman + Secretary), deliberately NOT the System
 * Administrator: fees are a barangay policy and revenue decision (CLAUDE.md role table).
 * initFeeSettings() in ui.js shows what each value means for residents, highlights changes and
 * confirms old -> new.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/paymongo-helper.php'; // PAYMONGO_MIN_AMOUNT_CENTAVOS, paymongo_is_configured()
require_once __DIR__ . '/../../../includes/barangay-settings.php'; // barangay_setting()
require_once __DIR__ . '/../../../includes/court-reservations.php'; // court_reservation_fee()
require_once __DIR__ . '/../../../includes/document-validity.php'; // DOCREQ_VALIDITY_MAX_MONTHS, docreq_validity_presets()
require_once __DIR__ . '/../../../includes/document-walkin.php'; // docreq_walkin_copy_fee_centavos()

require_permission('document_settings.fees');

$doc_types = $pdo->query('SELECT id, doctype_name, fee_amount, validity_months FROM document_type ORDER BY id')->fetchAll();
$court_fee = court_reservation_fee();
$blotter_fee = blotter_fee_centavos() / 100;
$walkin_fee = docreq_walkin_copy_fee_centavos() / 100;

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
                    <p class="text-muted">What residents pay online for each document and the court, the walk-in fee per copy, the blotter fee, and how long an issued document stays valid. Changes apply right away and are recorded in the Audit Trail.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : ($message['type'] === 'info' ? 'info' : 'error') ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <details class="fees-help">
                    <summary>How these settings work</summary>
                    <ul>
                        <li><strong>Online and counter fees are separate.</strong> Online, the resident pays the document's fee through PayMongo. At the counter, Walk-in Issuance charges the walk-in fee per copy, which staff cannot change or waive.</li>
                        <li><strong>₱0 means free.</strong> A free document is issued online right away and still logged in Revenue Records, with no payment collected.</li>
                        <li><strong>PayMongo's minimum is ₱<?= esc(peso_plain($paymongo_min)) ?>.</strong> A document with a fee between ₱0.01 and ₱<?= esc(peso_plain($paymongo_min - 0.01)) ?> can't be requested online, only at the barangay hall. A court fee under the minimum turns off online court booking.</li>
                        <li><strong>Validity</strong> is how long an issued document stays good for its purpose. It's printed on the document and checked on the public QR verification page. A change applies only to documents issued <strong>after</strong> you save; ones already issued keep the period they were issued with.</li>
                        <li>Validity is <strong>not</strong> how long we keep a request's personal details. That's
                            <?= has_permission('data_retention.edit')
                                ? '<a href="' . esc(BASE_URL) . '/modules/admin/data-retention/index.php">Data Retention</a>'
                                : 'Data Retention' ?>.</li>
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

                    <section class="fees-section">
                        <h2>Walk-in documents</h2>
                        <p class="text-muted">What a document issued at the counter costs per copy, whatever the document. Staff cannot change or waive it on the Walk-in Issuance form. The fees above are what residents pay online.</p>
                        <div class="table-container">
                            <table class="fees-table">
                                <thead>
                                    <tr>
                                        <th>Service</th>
                                        <th>Fee per copy</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr data-walkin-row data-name="Walk-in">
                                        <td>Walk-in document</td>
                                        <td data-label="Fee per copy">
                                            <span class="input-affix">
                                                <span>₱</span>
                                                <input type="number" step="0.01" min="0" class="form-input"
                                                       name="walkin_copy_fee" aria-label="Walk-in fee per copy"
                                                       value="<?= esc($peso($walkin_fee)) ?>"
                                                       data-fee data-initial="<?= esc($peso($walkin_fee)) ?>" required>
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="fees-section">
                        <h2>Blotter</h2>
                        <p class="text-muted">Paid by the complainant at the counter, in cash, on a blotter that needs it. Staff tick it on the blotter record, and it is counted in Revenue Records.</p>
                        <div class="table-container">
                            <table class="fees-table">
                                <thead>
                                    <tr>
                                        <th>Service</th>
                                        <th>Fee</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr data-blotter-row data-name="Blotter">
                                        <td>Blotter</td>
                                        <td data-label="Fee">
                                            <span class="input-affix">
                                                <span>₱</span>
                                                <input type="number" step="0.01" min="0" class="form-input"
                                                       name="blotter_fee" aria-label="Blotter fee"
                                                       value="<?= esc($peso($blotter_fee)) ?>"
                                                       data-fee data-initial="<?= esc($peso($blotter_fee)) ?>" required>
                                            </span>
                                        </td>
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
