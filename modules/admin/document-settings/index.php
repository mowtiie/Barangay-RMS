<?php
/**
 * =====================================================================
 * DOCUMENT FEE SETTINGS — modules/admin/document-settings/index.php
 * =====================================================================
 * Module 2.6.1 (docs/MODULE_SPEC.md). Lets the Chairman/Secretary edit
 * the peso fee for each of the 4 canonical documents — previously a
 * hardcoded constant (includes/document-fees.php) nobody could change
 * without a code deploy.
 *
 * Not a CRUD module: the four document TYPES themselves are fixed by
 * the approved revisions (CLAUDE.md: "do not add a 5th"), so this page
 * only edits the one column that's meant to change, `fee_amount` — no
 * add/archive.
 *
 * require_permission(), not require_role() — this is an ordinary
 * operational module gated through role_permissions like any other
 * (default: Chairman + Secretary, see includes/permissions-catalog.php).
 * Deliberately NOT System Administrator: document pricing is a
 * barangay revenue/policy decision, the same category of thing the
 * 2026-09 "not a super-user" revision already excluded the
 * Administrator from (CLAUDE.md role table).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/paymongo-helper.php'; // PAYMONGO_MIN_AMOUNT_CENTAVOS

require_permission('document_settings.edit');

$doc_types = $pdo->query('SELECT id, doctype_name, fee_amount FROM document_type ORDER BY id')->fetchAll();

$paymongo_min = PAYMONGO_MIN_AMOUNT_CENTAVOS / 100;
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Fee Settings — Barangay Balibago RMS</title>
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
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <span><?= esc($_SESSION['username']) ?></span>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span><span></span><span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('document_settings'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Document Fee Settings</h1>
                    <p class="text-muted">
                        Set the peso fee residents pay for each document. Changes
                        apply to new requests immediately and are written to the
                        Audit Trail.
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
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <p class="fee-note">
                        A fee of ₱0 is treated as free — the document is still
                        logged in Revenue Records, just with no payment collected.
                        A fee between ₱0.01 and ₱<?= esc(number_format($paymongo_min - 0.01, 2)) ?>
                        can't be paid through PayMongo (its minimum is
                        ₱<?= esc(number_format($paymongo_min, 2)) ?>) — residents
                        requesting it will be told to pay at the barangay hall instead.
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
