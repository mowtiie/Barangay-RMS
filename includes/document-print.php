<?php
/**
 * =====================================================================
 * PRINTABLE DOCUMENT TEMPLATE  includes/document-print.php
 * =====================================================================
 * The barangay's issued-copy sheet for a Completed document request,
 * with the verification QR (MODULE_SPEC.md 2.3). Shared by:
 *   - modules/admin/document-requests/print.php   (staff)
 *   - modules/resident/document-request/download.php (the resident who
 *     owns the request)
 * so the letterhead / wording / layout lives in exactly one place.
 *
 * This is NOT the legal certificate itself  per-document-type wording
 * is a later concern. It's the barangay's issued copy carrying the
 * reference code and the scannable authenticity check.
 *
 * Callers are responsible for their own access control (role guard /
 * ownership check) and for confirming the request is actually
 * Completed with a qr_code_value before calling this.
 *
 * Requires includes/qr.php (qr_svg) and includes/document-requests.php
 * (docreq_verify_url) to have been loaded, plus the global esc() /
 * format_date() helpers.
 */

require_once __DIR__ . '/barangay-settings.php'; // seal_barangay / seal_municipal
require_once __DIR__ . '/document-signatory.php'; // the signatory frozen on the document + the seal images

/**
 * Echoes a complete standalone HTML page for the given request row.
 *
 * With $copies (2026-10 revision, includes/document-copies.php) it prints
 * one sheet per copy, each carrying that copy's own QR token and its copy
 * line ("Copy 2 of 3", "Reprint, Copy 4"), page-broken so one print job
 * produces all of them. Without, it prints the single pre-revision sheet
 * verified by the request's own qr_code_value.
 *
 * @param array    $r        a document_request row joined with doctype_name
 * @param string   $back_url where the on-screen "Back" link points (not shown when printed)
 * @param array    $copies   docreq_copies() rows to print, or [] for the legacy single sheet
 * @param int|null $allowed  online copy limit for docreq_copy_label(); NULL for walk-ins
 */
function render_document_printout(array $r, string $back_url, array $copies = [], ?int $allowed = null): void
{
    global $pdo;

    // The Punong Barangay this document was issued under (not today's,
    // if that has changed since), and the letterhead seals. Images are
    // embedded, never linked: uploads/document-images/ is deny-all.
    $signer = signatory_for_document($pdo, $r);
    $signatory = trim((string) $signer['signatory_name']);
    $signature_img = document_image_data_uri($signer['signature_path']);
    $seal_left = document_image_data_uri(barangay_setting('seal_barangay'));
    $seal_right = document_image_data_uri(barangay_setting('seal_municipal'));

    $full_name = trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname']);
    $released_on = docreq_issued_on($r);
    $valid_until = docreq_valid_until($r); // includes/document-validity.php  null = never expires
    $past_validity = docreq_is_past_validity($valid_until);

    // One entry per sheet: [verify token, copy line or null].
    $sheets = [];
    foreach ($copies as $c) {
        $sheets[] = [$c['qr_token'], docreq_copy_label($c, $allowed)];
    }
    if (!$sheets) {
        $sheets[] = [$r['qr_code_value'], null];
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print  <?= esc($r['doctype_name']) ?> (<?= esc($r['ref_code']) ?>)</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Times New Roman', Georgia, serif; color: #111; margin: 0; padding: 40px; }
        .sheet { max-width: 720px; margin: 0 auto; }
        .letterhead { display: flex; align-items: center; justify-content: center; gap: 20px; text-align: center; border-bottom: 3px double #111; padding-bottom: 16px; margin-bottom: 24px; }
        .letterhead .seal { width: 84px; height: 84px; object-fit: contain; flex-shrink: 0; }
        .letterhead .seal-spacer { width: 84px; flex-shrink: 0; }
        .letterhead .org { flex: 1; }
        /* The signature sits over the name, like one signed by hand. */
        .sign-img { display: block; max-width: 220px; max-height: 70px; margin: 0 auto -18px; object-fit: contain; position: relative; }
        .sign-img + .sign-name, .sign-img + .sign-line { margin-top: 0; }
        .letterhead .rep { text-transform: uppercase; font-size: 12px; letter-spacing: 1px; }
        .letterhead h1 { margin: 4px 0 0; font-size: 22px; }
        .letterhead p { margin: 2px 0; font-size: 13px; }
        h2.doc-title { text-align: center; text-transform: uppercase; letter-spacing: 2px; margin: 28px 0; font-size: 18px; }
        .body-copy { line-height: 1.9; text-align: justify; }
        .fields { margin: 24px 0; }
        .fields div { margin-bottom: 6px; }
        .fields .label { display: inline-block; width: 160px; color: #555; }
        .footer { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 56px; gap: 24px; }
        .qr-cell { text-align: center; font-size: 11px; color: #333; }
        .qr-cell .url { word-break: break-all; max-width: 180px; margin: 4px auto 0; font-family: monospace; font-size: 9px; }
        .sign-cell { text-align: center; flex: 1; }
        .sign-line { margin-top: 40px; border-top: 1px solid #111; padding-top: 4px; font-size: 13px; }
        .sign-name { margin-top: 40px; font-weight: bold; font-size: 14px; letter-spacing: 0.5px; }
        .sign-line.has-name { margin-top: 2px; }
        .meta { margin-top: 32px; font-size: 11px; color: #666; border-top: 1px solid #ccc; padding-top: 8px; }
        .toolbar { text-align: center; margin-bottom: 24px; }
        .toolbar button, .toolbar a { font-family: Arial, sans-serif; font-size: 13px; padding: 8px 16px; margin: 0 4px; cursor: pointer; }
        .toolbar .copies-note { display: block; margin-top: 8px; font-family: Arial, sans-serif; font-size: 12px; color: #555; }
        .copy-line { text-align: right; font-family: Arial, sans-serif; font-size: 11px; font-weight: bold; letter-spacing: 0.5px; text-transform: uppercase; margin-bottom: 8px; }
        .sheet + .sheet { margin-top: 64px; padding-top: 40px; border-top: 2px dashed #bbb; }
        @media print {
            .toolbar { display: none; } body { padding: 0; }
            .sheet + .sheet { break-before: page; page-break-before: always; margin-top: 0; padding-top: 0; border-top: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <a href="<?= esc($back_url) ?>">Back</a>
        <?php if (count($sheets) > 1): ?>
            <span class="copies-note"><?= count($sheets) ?> copies: each prints on its own page with its own verification code.</span>
        <?php endif; ?>
    </div>

    <?php $org = report_org_lines(); // shared with includes/report-export.php so the letterhead text exists in one place ?>
    <?php foreach ($sheets as [$token, $copy_line]): $verify_url = docreq_verify_url($token); ?>
    <div class="sheet">
        <?php if ($copy_line !== null): ?>
            <div class="copy-line"><?= esc($copy_line) ?></div>
        <?php endif; ?>
        <div class="letterhead">
            <?php // Either seal alone keeps the text centred: the missing side gets an empty spacer. ?>
            <?php if ($seal_left): ?><img class="seal" src="<?= $seal_left ?>" alt="Barangay seal"><?php elseif ($seal_right): ?><span class="seal-spacer"></span><?php endif; ?>
            <div class="org">
                <div class="rep"><?= esc($org[0]) ?></div>
                <div class="rep"><?= esc($org[1]) ?></div>
                <h1><?= esc($org[2]) ?></h1>
                <p>Office of the Punong Barangay</p>
            </div>
            <?php if ($seal_right): ?><img class="seal" src="<?= $seal_right ?>" alt="Municipal seal"><?php elseif ($seal_left): ?><span class="seal-spacer"></span><?php endif; ?>
        </div>

        <h2 class="doc-title"><?= esc($r['doctype_name']) ?></h2>

        <p class="body-copy">
            This is to certify, based on the records of this barangay and the request on file,
            that the person named below has been issued the document indicated, for the purpose
            stated herein.
        </p>

        <div class="fields">
            <div><span class="label">Reference code:</span><strong><?= esc($r['ref_code']) ?></strong></div>
            <div><span class="label">Issued to:</span><strong><?= esc($full_name) ?></strong></div>
            <?php if ($r['dob']): ?>
                <div><span class="label">Date of birth:</span><?= esc(format_date($r['dob'])) ?></div>
            <?php endif; ?>
            <?php if (($pob = pob_format($r['pob_city'] ?? null, $r['pob_province'] ?? null)) !== ''): ?>
                <div><span class="label">Place of birth:</span><?= esc($pob) ?></div>
            <?php endif; ?>
            <div><span class="label">Purpose:</span><?= esc($r['docreq_purpose'] ?: '') ?></div>
            <div><span class="label">Date released:</span><?= esc(format_date($released_on, 'F d, Y')) ?></div>
            <div><span class="label">Valid until:</span><?= $valid_until ? esc(format_date($valid_until, 'F d, Y')) : 'Does not expire' ?><?= $past_validity ? ' (EXPIRED)' : '' ?></div>
        </div>

        <div class="footer">
            <div class="qr-cell">
                <?= qr_svg($verify_url, 4) ?>
                <div>Scan to verify authenticity</div>
                <div class="url"><?= esc($verify_url) ?></div>
            </div>
            <div class="sign-cell">
                <?php if ($signature_img): ?>
                    <img class="sign-img" src="<?= $signature_img ?>" alt="Signature of the Punong Barangay">
                <?php endif; ?>
                <?php if ($signatory !== ''): ?>
                    <div class="sign-name">HON. <?= esc(mb_strtoupper($signatory)) ?></div>
                <?php endif; ?>
                <div class="sign-line<?= $signatory !== '' ? ' has-name' : '' ?>">Punong Barangay</div>
            </div>
        </div>

        <div class="meta">
            Verify this document at <?= esc($verify_url) ?> &bull;
            Reference <?= esc($r['ref_code']) ?> &bull;
            <?= $copy_line !== null ? esc($copy_line) . ' &bull; ' : '' ?>
            Generated <?= esc(date('F d, Y g:i A')) ?>.
            This printout is the barangay's issued copy; tampering voids it.
        </div>
    </div>
    <?php endforeach; ?>

    <script>
        if (!window.__printed) { window.__printed = true; window.addEventListener('load', function () { window.print(); }); }
    </script>
</body>
</html>
    <?php
}
