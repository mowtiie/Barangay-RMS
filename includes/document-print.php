<?php
/**
 * =====================================================================
 * PRINTABLE DOCUMENT TEMPLATES  includes/document-print.php
 * =====================================================================
 * The barangay's issued copies of a Completed document request, with
 * the verification QR (MODULE_SPEC.md 2.3). Shared by:
 *   - modules/admin/document-requests/print.php   (staff)
 *   - modules/resident/document-request/download.php (the resident who
 *     owns the request)
 * so the letterhead / wording / layout lives in exactly one place.
 *
 * 2026-10 redesign (two layouts):
 *   - CERTIFICATES (Barangay Clearance, Certificate of Indigency,
 *     Certificate of Residency): an A4 page with the formal letterhead,
 *     "TO WHOM IT MAY CONCERN", wording written per document
 *     (docreq_certificate_paragraphs()), the issue line, the Punong
 *     Barangay's signature, and a slim bottom strip with a ~2 cm QR, the
 *     reference, copy number and validity. Optional faint seal watermark.
 *   - BARANGAY ID: an ID card at true size (85.6 x 54 mm), front and back
 *     side by side on an A4 page with cut lines, one copy per page. The
 *     front carries the Resident Records photo saved with the request,
 *     or an "affix 1x1 photo" box when there is none (only a photo staff
 *     put in Resident Records is trusted: uploaded there, or a survey photo
 *     a reviewer approved, includes/survey.php).
 * The QR was made smaller per the adviser (the full verify URL is no
 * longer printed; "scan to verify" + the reference code are).
 *
 * The wording only certifies what the system can back up: a Clearance's
 * "no pending case" is checked against Blotter Records before issue
 * (includes/document-details.php), and an Indigency says "as declared by
 * the applicant and per the records of this office".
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
require_once __DIR__ . '/document-details.php';   // DOCREQ_DOCTYPE_*, docreq_photo_data_uri(), docreq_age_on()

/** The place line used in the wording and on the ID. */
const DOCREQ_PRINT_PLACE = 'Barangay Balibago, Lian, Batangas';

/**
 * The body paragraphs of a certificate, as safe HTML (every value is
 * escaped here). Only the details the request actually has are used, so
 * an older request without address / civil status still reads cleanly.
 *
 * @return string[]
 */
function docreq_certificate_paragraphs(array $r): array
{
    $name = '<strong>' . esc(mb_strtoupper(trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname']))) . '</strong>';
    $issued = docreq_issued_on($r);

    $about = [];
    if (($age = docreq_age_on($r['dob'] ?? null, $issued)) !== null) {
        $about[] = $age . ' years old';
    }
    if (!empty($r['civil_status'])) {
        $about[] = esc(mb_strtolower($r['civil_status']));
    }
    $who = $name . ($about ? ', ' . implode(', ', $about) : '');
    $where = (!empty($r['address']) ? esc($r['address']) . ', ' : '') . DOCREQ_PRINT_PLACE;
    $them = match ($r['sex'] ?? null) { 'Male' => 'him', 'Female' => 'her', default => 'them' };

    $first = match ($r['doctype_name']) {
        DOCREQ_DOCTYPE_CLEARANCE => "This is to certify that {$who}, a resident of {$where}, is known to this office and, "
            . "based on the records of this office, has <strong>no pending case</strong> filed against {$them} in this barangay as of this date.",
        DOCREQ_DOCTYPE_INDIGENCY => "This is to certify that {$who}, is a resident of {$where} and, as declared by the applicant "
            . 'and per the records of this office, belongs to a <strong>low-income family</strong> in this barangay.',
        default => "This is to certify that {$who}, is a <strong>bona fide resident</strong> of {$where}.",
    };

    $purpose = trim((string) ($r['docreq_purpose'] ?? ''));
    $second = 'This certification is issued upon the request of the above-named person'
        . ($purpose !== '' ? ' for <strong>' . esc($purpose) . '</strong>' : ' for whatever legal purpose it may serve') . '.';

    $ts = strtotime((string) $issued) ?: time();
    $third = 'Issued this <strong>' . date('jS', $ts) . '</strong> day of <strong>' . date('F, Y', $ts) . '</strong> at ' . DOCREQ_PRINT_PLACE . '.';

    return [$first, $second, $third];
}

/**
 * Echoes a complete standalone HTML page for the given request row.
 *
 * With $copies (2026-10 revision, includes/document-copies.php) it prints
 * one sheet per copy, each carrying that copy's own QR token and its copy
 * line ("Copy 2 of 3", "Reprint, Copy 4"), page-broken so one print job
 * produces all of them. Without, it prints the single pre-revision sheet
 * verified by the request's own qr_code_value.
 *
 * @param array    $r        a document_request row (dr.*) joined with doctype_name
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

    $is_id = $r['doctype_name'] === DOCREQ_DOCTYPE_ID;
    $released_on = docreq_issued_on($r);
    $valid_until = docreq_valid_until($r); // includes/document-validity.php  null = never expires
    $past_validity = docreq_is_past_validity($valid_until);
    $valid_text = ($valid_until ? format_date($valid_until, 'F d, Y') : 'Does not expire') . ($past_validity ? ' (EXPIRED)' : '');
    $org = report_org_lines(); // shared with includes/report-export.php so the letterhead text exists in one place

    // One entry per sheet: [verify token, copy line or null].
    $sheets = [];
    foreach ($copies as $c) {
        $sheets[] = [$c['qr_token'], docreq_copy_label($c, $allowed)];
    }
    if (!$sheets) {
        $sheets[] = [$r['qr_code_value'], null];
    }

    $sign_block = function () use ($signature_img, $signatory): void { ?>
        <div class="sign">
            <?php if ($signature_img): ?><img class="sign__img" src="<?= $signature_img ?>" alt="Signature of the Punong Barangay"><?php endif; ?>
            <div class="sign__name"><?= $signatory !== '' ? 'HON. ' . esc(mb_strtoupper($signatory)) : '&nbsp;' ?></div>
            <div class="sign__title">Punong Barangay</div>
        </div>
    <?php };
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print  <?= esc($r['doctype_name']) ?> (<?= esc($r['ref_code']) ?>)</title>
    <style>
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #e9ebef; color: #111; font-family: 'Times New Roman', Georgia, serif; }
        .toolbar { text-align: center; padding: 16px; font-family: Arial, sans-serif; }
        .toolbar button, .toolbar a { font-size: 13px; padding: 8px 16px; margin: 0 4px; cursor: pointer; }
        .toolbar .note { display: block; margin-top: 8px; font-size: 12px; color: #555; }

        /* One A4 page per sheet. */
        @page { size: A4; margin: 0; }
        /* A fixed height a hair under A4: sub-pixel rounding past 297mm would spill a blank page. */
        .page { position: relative; width: 210mm; height: 296.5mm; margin: 0 auto 16px; padding: 16mm 20mm 14mm; background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.15); overflow: hidden; display: flex; flex-direction: column; }
        .copy-line { position: absolute; top: 8mm; right: 12mm; font: bold 9pt Arial, sans-serif; letter-spacing: .5px; text-transform: uppercase; color: #333; }

        /* Shared signature block. */
        .sign { text-align: center; }
        .sign__img { display: block; max-width: 55mm; max-height: 18mm; margin: 0 auto -5mm; object-fit: contain; position: relative; }
        .sign__name { font-weight: bold; font-size: 12pt; letter-spacing: .5px; border-bottom: 1px solid #111; padding: 0 4mm 1mm; display: inline-block; min-width: 60mm; }
        .sign__title { font-size: 10.5pt; margin-top: 1mm; }

        /* ---- Certificate ---------------------------------------------- */
        .lh { display: flex; align-items: center; justify-content: center; gap: 6mm; text-align: center; }
        .lh__seal { width: 24mm; height: 24mm; object-fit: contain; flex-shrink: 0; }
        .lh__spacer { width: 24mm; flex-shrink: 0; }
        .lh__rep { font-size: 10.5pt; }
        .lh__name { font-size: 15pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; margin-top: 1mm; }
        .lh__office { margin-top: 3mm; font: bold 11pt Arial, sans-serif; letter-spacing: 2px; text-transform: uppercase; }
        .rule { border: 0; border-top: 2.5px solid #111; border-bottom: 1px solid #111; height: 4px; margin: 4mm 0 0; }
        .watermark { position: absolute; left: 50%; top: 55%; width: 120mm; height: 120mm; transform: translate(-50%, -50%); object-fit: contain; opacity: .07; pointer-events: none; }
        .title { text-align: center; font-size: 20pt; font-weight: bold; letter-spacing: 5px; text-transform: uppercase; margin: 14mm 0 10mm; }
        .salutation { font-weight: bold; font-size: 12pt; margin: 0 0 6mm; }
        .body p { font-size: 12.5pt; line-height: 1.85; text-align: justify; text-indent: 12mm; margin: 0 0 5mm; position: relative; }
        .cert-sign { display: flex; justify-content: flex-end; margin-top: 18mm; position: relative; }
        .strip { margin-top: auto; display: flex; align-items: center; gap: 4mm; padding-top: 4mm; border-top: 1px solid #999; font: 8.5pt Arial, sans-serif; color: #333; }
        .strip svg { width: 20mm; height: 20mm; flex-shrink: 0; }
        .strip strong { color: #111; }
        .strip div + div { margin-top: 1mm; }

        /* ---- Barangay ID ---------------------------------------------- */
        .id-page { align-items: center; }
        .id-help { font: 9pt Arial, sans-serif; color: #555; text-align: center; margin: 0 0 8mm; }
        .id-pair { display: flex; gap: 10mm; justify-content: center; }
        .id-side { text-align: center; font: bold 7pt Arial, sans-serif; color: #777; letter-spacing: 1px; text-transform: uppercase; }
        .card { width: 85.6mm; height: 54mm; margin-top: 2mm; outline: 1px dashed #888; outline-offset: 1.5mm; border: 0.3mm solid #1f3a68; border-radius: 3mm; overflow: hidden; position: relative; background: #fff; font-family: Arial, sans-serif; text-align: left; color: #111; text-transform: none; letter-spacing: normal; font-weight: normal; }
        .card__band { display: flex; align-items: center; gap: 1.5mm; padding: 1.4mm 2mm; background: #1f3a68; color: #fff; }
        .card__band img { width: 8mm; height: 8mm; object-fit: contain; background: #fff; border-radius: 50%; }
        .card__band .t { flex: 1; text-align: center; line-height: 1.15; }
        .card__band .t small { display: block; font-size: 4.6pt; letter-spacing: .3px; }
        .card__band .t b { display: block; font-size: 7pt; letter-spacing: .6px; }
        .card__ribbon { background: #c8102e; color: #fff; text-align: center; font-size: 6pt; font-weight: bold; letter-spacing: 2px; padding: .5mm 0; }
        .card__body { display: flex; gap: 2.5mm; padding: 2mm 2.5mm; }
        .photo { width: 21mm; height: 25mm; flex-shrink: 0; border: .3mm solid #999; display: flex; align-items: center; justify-content: center; text-align: center; font-size: 5pt; color: #777; background: #fafafa; }
        .photo img { width: 100%; height: 100%; object-fit: cover; }
        .photo--empty { border-style: dashed; padding: 1mm; }
        .fields { flex: 1; min-width: 0; font-size: 5.6pt; line-height: 1.25; }
        .fields .lbl { display: block; font-size: 4.4pt; color: #666; text-transform: uppercase; letter-spacing: .3px; }
        .fields .val { display: block; font-weight: bold; margin-bottom: .9mm; overflow-wrap: anywhere; }
        .fields .val--name { font-size: 7.4pt; }
        .fields .row { display: flex; gap: 2mm; }
        .card__foot { position: absolute; left: 0; right: 0; bottom: 0; display: flex; justify-content: space-between; padding: .8mm 2.5mm; background: #eef2f8; font-size: 5pt; color: #1f3a68; }
        .back { padding: 2mm 2.5mm; font-size: 5.4pt; line-height: 1.3; height: 100%; display: flex; flex-direction: column; }
        .back .lbl { display: block; font-size: 4.4pt; color: #666; text-transform: uppercase; letter-spacing: .3px; }
        .back .val { display: block; font-weight: bold; margin-bottom: 1mm; }
        .back__top { display: flex; gap: 2mm; }
        .back__top .info { flex: 1; min-width: 0; }
        .back__top svg { width: 15mm; height: 15mm; flex-shrink: 0; }
        .back__sigs { display: flex; gap: 3mm; margin-top: auto; align-items: flex-end; }
        .back__sigs > div { flex: 1; text-align: center; }
        .back__line { border-top: .2mm solid #111; padding-top: .4mm; font-size: 4.6pt; }
        .back .sign__img { max-width: 26mm; max-height: 7mm; margin: 0 auto -1.5mm; }
        .back .sign__name { font-size: 5.2pt; min-width: 0; border: 0; padding: 0; }
        .back .sign__title { font-size: 4.6pt; margin-top: 0; border-top: .2mm solid #111; padding-top: .4mm; }
        .back__return { margin-top: 1.2mm; text-align: center; font-size: 4.6pt; color: #444; font-style: italic; }

        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .page { margin: 0; box-shadow: none; break-after: page; page-break-after: always; }
            .page:last-of-type { break-after: auto; page-break-after: auto; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <a href="<?= esc($back_url) ?>">Back</a>
        <span class="note">
            Print on A4 at 100% scale (turn off "Fit to page").
            <?= count($sheets) > 1 ? count($sheets) . ' copies, each on its own page with its own verification code.' : '' ?>
            <?= $is_id ? 'Cut the card out along the dotted lines; fold or laminate front and back together.' : '' ?>
        </span>
    </div>

    <?php foreach ($sheets as [$token, $copy_line]): $verify_url = docreq_verify_url($token); ?>

        <?php if (!$is_id): ?>
            <div class="page">
                <?php if ($copy_line !== null): ?><div class="copy-line"><?= esc($copy_line) ?></div><?php endif; ?>
                <?php if ($seal_left): ?><img class="watermark" src="<?= $seal_left ?>" alt=""><?php endif; ?>

                <div class="lh">
                    <?php // Either seal alone keeps the text centred: the missing side gets an empty spacer. ?>
                    <?php if ($seal_left): ?><img class="lh__seal" src="<?= $seal_left ?>" alt="Barangay seal"><?php elseif ($seal_right): ?><span class="lh__spacer"></span><?php endif; ?>
                    <div>
                        <div class="lh__rep"><?= esc($org[0]) ?></div>
                        <div class="lh__rep"><?= esc($org[1]) ?></div>
                        <div class="lh__name"><?= esc($org[2]) ?></div>
                        <div class="lh__office">Office of the Punong Barangay</div>
                    </div>
                    <?php if ($seal_right): ?><img class="lh__seal" src="<?= $seal_right ?>" alt="Municipal seal"><?php elseif ($seal_left): ?><span class="lh__spacer"></span><?php endif; ?>
                </div>
                <hr class="rule">

                <div class="title"><?= esc($r['doctype_name']) ?></div>

                <div class="body">
                    <p class="salutation" style="text-indent:0;">TO WHOM IT MAY CONCERN:</p>
                    <?php foreach (docreq_certificate_paragraphs($r) as $para): ?>
                        <p><?= $para /* escaped inside docreq_certificate_paragraphs() */ ?></p>
                    <?php endforeach; ?>
                </div>

                <div class="cert-sign"><?php $sign_block(); ?></div>

                <div class="strip">
                    <?= qr_svg($verify_url, 2, 2) ?>
                    <div>
                        <div><strong>Ref. No. <?= esc($r['ref_code']) ?></strong><?= $copy_line !== null ? ' · ' . esc($copy_line) : '' ?></div>
                        <div>Issued <?= esc(format_date($released_on, 'F d, Y')) ?> · Valid until <strong><?= esc($valid_text) ?></strong></div>
                        <div>Scan the QR code to check that this document is genuine. Not valid if altered. Generated <?= esc(date('F d, Y g:i A')) ?>.</div>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <?php
            $photo = docreq_photo_data_uri($r['photo_path'] ?? null);
            $card_name = mb_strtoupper($r['lastname']) . ', ' . $r['firstname'] . ($r['midname'] ? ' ' . mb_substr($r['midname'], 0, 1) . '.' : '');
            ?>
            <div class="page id-page">
                <?php if ($copy_line !== null): ?><div class="copy-line"><?= esc($copy_line) ?></div><?php endif; ?>
                <p class="id-help">Barangay ID · Ref. No. <?= esc($r['ref_code']) ?> · Cut along the dotted lines.</p>
                <div class="id-pair">
                    <div class="id-side">Front
                        <div class="card">
                            <div class="card__band">
                                <?php if ($seal_left): ?><img src="<?= $seal_left ?>" alt=""><?php endif; ?>
                                <div class="t">
                                    <small><?= esc($org[0]) ?></small>
                                    <small><?= esc($org[1]) ?></small>
                                    <b><?= esc(mb_strtoupper($org[2])) ?></b>
                                </div>
                                <?php if ($seal_right): ?><img src="<?= $seal_right ?>" alt=""><?php endif; ?>
                            </div>
                            <div class="card__ribbon">BARANGAY ID</div>
                            <div class="card__body">
                                <?php if ($photo): ?>
                                    <div class="photo"><img src="<?= $photo ?>" alt="Photo"></div>
                                <?php else: ?>
                                    <div class="photo photo--empty">Affix 1×1 photo here, stamped by the barangay</div>
                                <?php endif; ?>
                                <div class="fields">
                                    <span class="lbl">Name</span><span class="val val--name"><?= esc($card_name) ?></span>
                                    <span class="lbl">Address</span><span class="val"><?= esc(($r['address'] ? $r['address'] . ', ' : '') . DOCREQ_PRINT_PLACE) ?></span>
                                    <div class="row">
                                        <div><span class="lbl">Birth date</span><span class="val"><?= $r['dob'] ? esc(format_date($r['dob'], 'M d, Y')) : '' ?></span></div>
                                        <div><span class="lbl">Sex</span><span class="val"><?= esc((string) ($r['sex'] ?: '')) ?></span></div>
                                        <div><span class="lbl">Civil status</span><span class="val"><?= esc((string) ($r['civil_status'] ?: '')) ?></span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="card__foot"><span>ID No. <strong><?= esc($r['ref_code']) ?></strong></span><span>Valid until <strong><?= esc($valid_until ? format_date($valid_until, 'M d, Y') : 'No expiry') ?></strong></span></div>
                        </div>
                    </div>
                    <div class="id-side">Back
                        <div class="card">
                            <div class="back">
                                <div class="back__top">
                                    <div class="info">
                                        <span class="lbl">In case of emergency, contact</span>
                                        <span class="val"><?= esc((string) ($r['emergency_name'] ?? '')) ?: '&nbsp;' ?></span>
                                        <span class="lbl">Contact number</span>
                                        <span class="val"><?= esc((string) ($r['emergency_contact'] ?? '')) ?: '&nbsp;' ?></span>
                                        <span class="lbl">Issued</span>
                                        <span class="val"><?= esc(format_date($released_on, 'M d, Y')) ?><?= $copy_line !== null ? ' · ' . esc($copy_line) : '' ?></span>
                                    </div>
                                    <?= qr_svg($verify_url, 2, 2) ?>
                                </div>
                                <div class="back__sigs">
                                    <div><div class="back__line">Signature of holder</div></div>
                                    <div><?php $sign_block(); ?></div>
                                </div>
                                <div class="back__return">If found, please return to the Barangay Hall, <?= esc(DOCREQ_PRINT_PLACE) ?>. Scan the QR code to verify.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    <?php endforeach; ?>

    <script>
        if (!window.__printed) { window.__printed = true; window.addEventListener('load', function () { window.print(); }); }
    </script>
</body>
</html>
    <?php
}
