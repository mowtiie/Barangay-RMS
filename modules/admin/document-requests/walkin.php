<?php
/**
 * Walk-in Issuance, the default Document Requests tab: look the person up, pick the document and
 * purpose, record copies and payment, Issue & Print. There are no review steps; the document is issued
 * on the spot. Renders only: controller.php?action=issue_walkin writes and redirects to print.php.
 * Autofill (initResidentSearch() querying resident-search.php) fills and locks the applicant fields
 * and sets resident_id, but the controller re-reads those details from Resident Records itself, so the
 * locked fields are a convenience, not the trust boundary.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/docreq-tabs.php';

require_permission('document_walkin.issue');

$doc_types = [];
foreach ($pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id') as $row) {
    $doc_types[(int) $row['id']] = $row['doctype_name'];
}
$purposes = docreq_purposes_by_doctype($pdo);
$payment_types = docreq_walkin_payment_types($pdo);

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
$message = get_message();

// A failed submit that had a resident picked comes back with that
// resident still picked (details re-read, not taken from the post).
$picked = !empty($old['resident_id']) ? docreq_walkin_resident($pdo, (int) $old['resident_id']) : null;
$val = function (string $key, ?string $residentKey = null) use ($old, $picked): string {
    if ($picked) {
        return (string) ($picked[$residentKey ?? $key] ?? '');
    }
    return (string) ($old[$key] ?? '');
};

$copies_val = (string) ($old['copies'] ?? '1');
$cash_id = array_search(DOCREQ_PAYMENT_CASH, $payment_types, true);
$payment_val = (string) ($old['payment_type'] ?? ($cash_id !== false ? $cash_id : ''));

// "Issued today": this counter's quick reprint list.
$recent = $pdo->prepare(
    "SELECT dr.id, dr.ref_code, dr.firstname, dr.midname, dr.lastname, dr.issued_at, dr.docreq_purpose, dt.doctype_name,
            (SELECT COUNT(*) FROM document_copies dc WHERE dc.docreq_id = dr.id) AS copies,
            (SELECT t.amount FROM transactions t WHERE t.docreq_id = dr.id ORDER BY t.id LIMIT 1) AS amount
       FROM document_request dr
       JOIN document_type dt ON dt.id = dr.doc_type
      WHERE dr.channel = ? AND dr.archive IS NULL AND dr.revoked_at IS NULL
        AND dr.issued_at >= CURDATE()
      ORDER BY dr.issued_at DESC, dr.id DESC
      LIMIT " . DOCREQ_WALKIN_RECENT_LIMIT
);
$recent->execute([DOCREQ_CHANNEL_WALKIN]);
$recent = $recent->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Walk-in Issuance | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .walkin-search { max-width: 560px; }
        .walkin-search .combobox-options li small { display: block; color: var(--color-text-light); font-size: var(--font-size-small); }
        .walkin-picked { display: flex; flex-wrap: wrap; align-items: center; gap: var(--spacing-8) var(--spacing-16); margin: var(--spacing-8) 0 var(--spacing-16); padding: var(--spacing-8) var(--spacing-16); border-radius: var(--border-radius-md); background: var(--color-surface-2); border: 1px solid var(--color-border); }
        .walkin-picked strong { font-size: var(--font-size-base); }
        .walkin-picked[hidden], .walkin-warning[hidden], [data-emergency][hidden] { display: none; } /* their own display rules would beat [hidden] */
        .walkin-hint { margin: var(--spacing-8) 0 var(--spacing-16); color: var(--color-text-light); font-size: var(--font-size-small); }
        .walkin-total { margin: 0 0 var(--spacing-16); color: var(--color-text-light); font-size: var(--font-size-small); }
        .walkin-total strong { color: var(--color-text); }
        .walkin-warning { margin-top: var(--spacing-8); }
        .walkin-recent { max-width: 1060px; margin: var(--spacing-32) auto 0; }
        .walkin-recent h2 { font-size: var(--font-size-large); margin-bottom: var(--spacing-12); }
        .walkin-recent td form { margin: 0; }
        .checkbox-label { display: flex; align-items: center; gap: var(--spacing-8); font-weight: var(--font-weight-normal); }
        input.is-locked, select.is-locked { background: var(--color-surface-2); cursor: not-allowed; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('document_requests'); ?>

            <div class="main-content">
                <?php render_docreq_tabs('walkin'); ?>

                <div class="page-header">
                    <h1>Walk-in Issuance</h1>
                    <p>Issue a document to someone at the counter. It's issued and printed right away.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="controller.php?action=issue_walkin" id="walkin-form" data-warn-unsaved class="form-sections"
                      data-walkin-form data-search-url="resident-search.php">
                    <?= csrf_input() ?>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-error">
                            <ul>
                                <?php foreach ($errors as $err): ?>
                                    <li><?= esc($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <!-- 1. WHO -->
                    <fieldset class="form-section">
                        <legend>1. Who</legend>

                        <div class="form-group walkin-search">
                            <label for="resident_search">Search Resident Records</label>
                            <div class="combobox" data-resident-search>
                                <input type="text" id="resident_search" class="form-input" autocomplete="off"
                                       placeholder="Type a name, e.g. dela cruz" role="combobox" aria-expanded="false"
                                       aria-controls="resident_search_results" aria-autocomplete="list">
                                <ul id="resident_search_results" class="combobox-options" role="listbox" hidden></ul>
                            </div>
                        </div>
                        <input type="hidden" name="resident_id" id="resident_id" value="<?= $picked ? (int) $picked['id'] : '' ?>">

                        <div class="walkin-picked" data-picked <?= $picked ? '' : 'hidden' ?>>
                            <span>Issuing to <strong data-picked-name><?= $picked ? esc(trim($picked['firstname'] . ' ' . $picked['lastname'])) : '' ?></strong>
                                (from Resident Records; details locked)</span>
                            <button type="button" class="btn btn-secondary btn-sm" data-picked-clear>Not this person / clear</button>
                        </div>
                        <p class="walkin-hint" data-manual-hint <?= $picked ? 'hidden' : '' ?>>
                            Not in Resident Records? Just type their details below.
                        </p>

                        <div class="form-section-grid" data-applicant>
                            <div class="form-group">
                                <label for="firstname">First name *</label>
                                <input type="text" id="firstname" name="firstname" class="form-input" maxlength="50" required value="<?= esc($val('firstname')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="midname">Middle name</label>
                                <input type="text" id="midname" name="midname" class="form-input" maxlength="50" value="<?= esc($val('midname')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="lastname">Last name *</label>
                                <input type="text" id="lastname" name="lastname" class="form-input" maxlength="50" required value="<?= esc($val('lastname')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="dob">Date of birth</label>
                                <input type="date" id="dob" name="dob" class="form-input" max="<?= date('Y-m-d') ?>" value="<?= esc($val('dob')) ?>">
                            </div>
                            <?php render_pob_fields($val('pob_city'), $val('pob_province')); ?>
                            <div class="form-group">
                                <label for="contactno">Contact number</label>
                                <input type="text" id="contactno" name="contactno" class="form-input" maxlength="50" value="<?= esc($val('contactno', 'contact_no')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="email">Email</label>
                                <input type="email" id="email" name="email" class="form-input" maxlength="50" value="<?= esc($val('email')) ?>">
                            </div>
                            <?php // Printed on the document (2026-10 redesign, includes/document-details.php). ?>
                            <div class="form-group">
                                <label for="house_no">House no.</label>
                                <input type="text" id="house_no" name="house_no" class="form-input" maxlength="50" value="<?= esc($val('house_no')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="sitio">Sitio</label>
                                <?php render_sitio_field($pdo, 'sitio', 'sitio', $val('sitio')); ?>
                            </div>
                            <div class="form-group">
                                <label for="sex">Sex</label>
                                <select id="sex" name="sex" class="form-select">
                                    <option value="">-- Select --</option>
                                    <?php foreach (DOCREQ_SEX_OPTIONS as $o): ?>
                                        <option value="<?= esc($o) ?>" <?= $val('sex', 'gender') === $o ? 'selected' : '' ?>><?= esc($o) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="civil_status">Civil status</label>
                                <select id="civil_status" name="civil_status" class="form-select">
                                    <option value="">-- Select --</option>
                                    <?php foreach (DOCREQ_CIVIL_STATUS_OPTIONS as $o): ?>
                                        <option value="<?= esc($o) ?>" <?= $val('civil_status') === $o ? 'selected' : '' ?>><?= esc($o) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </fieldset>

                    <!-- 2. DOCUMENT & PURPOSE -->
                    <fieldset class="form-section">
                        <legend>2. Document &amp; Purpose</legend>
                        <div class="form-section-grid">
                            <div class="form-group">
                                <label for="doc_type">Document *</label>
                                <select id="doc_type" name="doc_type" class="form-select" required>
                                    <option value="">-- Select a document --</option>
                                    <?php foreach ($doc_types as $id => $name): ?>
                                        <option value="<?= (int) $id ?>" data-name="<?= esc($name) ?>" data-fee="<?= esc(number_format(docreq_fee((int) $id), 2, '.', '')) ?>"
                                            <?= (string) ($old['doc_type'] ?? '') === (string) $id ? 'selected' : '' ?>>
                                            <?= esc($name) ?>  ₱<?= peso_plain(docreq_fee((int) $id)) ?> per copy
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <?php render_purpose_fields($doc_types, $purposes, (string) ($old['purpose_choice'] ?? ''), (string) ($old['purpose_other'] ?? '')); ?>
                            </div>
                        </div>
                        <div class="alert alert-warning walkin-warning" data-dup-warning hidden></div>

                        <?php // Barangay ID only; shown/required by initWalkinForm(), enforced by the controller. ?>
                        <div class="form-section-grid" data-emergency hidden>
                            <div class="form-group">
                                <label for="emergency_name">Emergency contact person *</label>
                                <input type="text" id="emergency_name" name="emergency_name" class="form-input" maxlength="100"
                                       value="<?= esc((string) ($old['emergency_name'] ?? '')) ?>" placeholder="Who to contact in an emergency">
                            </div>
                            <div class="form-group">
                                <label for="emergency_contact">Their phone number *</label>
                                <input type="text" id="emergency_contact" name="emergency_contact" class="form-input" maxlength="20"
                                       value="<?= esc((string) ($old['emergency_contact'] ?? '')) ?>" placeholder="e.g. 0917 123 4567">
                            </div>
                        </div>

                        <?php if (!empty($old['blotter_match'])): ?>
                            <div class="form-group">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="blotter_different_person" value="<?= esc((string) $old['blotter_match']) ?>">
                                    I checked Blotter Records: the applicant is a <strong>different person</strong> with the same name as the respondent in case #<?= esc(str_replace(',', ', #', (string) $old['blotter_match'])) ?> (recorded in the Audit Trail)
                                </label>
                            </div>
                        <?php endif; ?>
                    </fieldset>

                    <!-- 3. COPIES & PAYMENT -->
                    <fieldset class="form-section">
                        <legend>3. Copies &amp; Payment</legend>
                        <div class="form-section-grid">
                            <div class="form-group">
                                <label for="copies">Copies *</label>
                                <input type="number" id="copies" name="copies" class="form-input" min="1" max="<?= DOCREQ_WALKIN_MAX_COPIES ?>" step="1" required value="<?= esc($copies_val) ?>">
                            </div>
                            <div class="form-group">
                                <label for="amount">Amount collected (₱) *</label>
                                <input type="text" id="amount" name="amount" class="form-input" inputmode="decimal" required
                                       pattern="\d{1,6}(\.\d{1,2})?" value="<?= esc((string) ($old['amount'] ?? '')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="payment_type">Paid by *</label>
                                <select id="payment_type" name="payment_type" class="form-select" required>
                                    <?php foreach ($payment_types as $id => $name): ?>
                                        <option value="<?= (int) $id ?>" <?= $payment_val === (string) $id ? 'selected' : '' ?>><?= esc($name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Records how the fee was received at the counter. The system does not process the payment.</small>
                            </div>
                        </div>
                        <p class="walkin-total" data-expected>Choose a document to see the fee.</p>
                        <div class="form-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="fee_waived" value="1" id="fee_waived" <?= !empty($old['fee_waived']) ? 'checked' : '' ?>>
                                Waive the fee (₱0 collected)
                            </label>
                        </div>
                        <div class="form-group" data-fee-note>
                            <label for="fee_note">Reason the amount differs from the fee</label>
                            <input type="text" id="fee_note" name="fee_note" class="form-input" maxlength="255"
                                   value="<?= esc((string) ($old['fee_note'] ?? '')) ?>" placeholder="e.g. indigent senior citizen, fee waived by the Punong Barangay">
                        </div>
                    </fieldset>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" data-confirm-label="Issue the document" data-confirm-title="Issue &amp; Print" data-confirm="Issue this document now? It is numbered, the amount collected is recorded in Revenue Records, and it cannot be undone (it can only be revoked).">Issue &amp; Print</button>
                    </div>
                </form>

                <section class="walkin-recent">
                    <h2>Issued today</h2>
                    <?php if (!$recent): ?>
                        <p class="text-muted">No walk-in documents issued yet today.</p>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="table-striped">
                                <thead>
                                    <tr><th>Time</th><th>Ref</th><th>First Name</th><th>Middle Name</th><th>Last Name</th><th>Document</th><th>Purpose</th><th>Copies</th><th>Amount</th><th></th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent as $r): ?>
                                        <tr>
                                            <td><?= esc(format_date($r['issued_at'], 'g:i A')) ?></td>
                                            <td><a href="view.php?id=<?= (int) $r['id'] ?>"><?= esc($r['ref_code']) ?></a></td>
                                            <td><?= esc($r['firstname']) ?></td>
                                            <td><?= esc($r['midname'] ?? '') ?></td>
                                            <td><?= esc($r['lastname']) ?></td>
                                            <td><?= esc($r['doctype_name']) ?></td>
                                            <td><?= esc((string) $r['docreq_purpose']) ?></td>
                                            <td><?= (int) $r['copies'] ?></td>
                                            <td>₱<?= peso_plain((float) $r['amount']) ?></td>
                                            <td>
                                                <form method="post" action="controller.php?action=reprint&amp;id=<?= (int) $r['id'] ?>">
                                                    <?= csrf_input() ?>
                                                    <input type="hidden" name="back" value="walkin">
                                                    <button type="submit" class="btn btn-secondary btn-sm"
                                                            data-confirm="Print one more numbered copy of <?= esc($r['ref_code']) ?>?">Reprint</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
