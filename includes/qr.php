<?php
/**
 * =====================================================================
 * QR CODE HELPERS — includes/qr.php
 * =====================================================================
 * Two things:
 *   1. qr_code_token()  — a random value to store in
 *      document_request.qr_code_value. This is what the printed
 *      document's QR encodes (as part of a verify URL); the public
 *      verification page (modules/verify-document.php) looks a request
 *      up by it. Opaque and unguessable so the QR can't be forged by
 *      incrementing an ID.
 *   2. qr_svg()  — render any string as an inline <svg> QR code.
 *
 * WHY SVG (not a PNG): this XAMPP build ships with ext/gd disabled
 * (php.ini has ';extension=gd'), and the vendored library's only image
 * output path needs GD. SVG needs no extension at all, stays crisp at
 * any print size, and drops straight into the page markup with no
 * separate image request. We reuse the vendored encoder for the hard
 * part (mode/version selection, Reed-Solomon EC, data masking) via its
 * matrix() method and just draw the squares ourselves.
 *
 * Not auto-loaded by includes/init.php — require_once this only on the
 * pages that actually show a QR (document release, print, verify).
 * =====================================================================
 */

require_once __DIR__ . '/lib/qrcode.php';

/**
 * A fresh opaque token for document_request.qr_code_value. 32 hex
 * chars (128 bits) — fits the VARCHAR(64) column with room to spare
 * and is far too large to brute-force.
 */
function qr_code_token(): string
{
    return bin2hex(random_bytes(16));
}

/**
 * Render $data as a QR code, returned as a self-contained <svg> string
 * ready to echo into a page. No external requests, no <img>, no library
 * on the client.
 *
 * @param string $data     the payload to encode (e.g. a verify URL)
 * @param int    $modulePx  size in px of one QR module (square). 4 gives
 *                          a ~130px code for a short URL; bump to 6-8
 *                          for print.
 * @param int    $quiet     quiet-zone width in modules (spec minimum is
 *                          4; keep it unless space is genuinely tight).
 * @param string $ecl       error-correction level: 'qrl'|'qrm'|'qrq'|'qrh'.
 *                          'qrm' (~15% recovery) is the sensible default
 *                          for a document that may get toner-streaked or
 *                          photocopied.
 * @return string <svg ...>...</svg>
 */
function qr_svg(string $data, int $modulePx = 4, int $quiet = 4, string $ecl = 'qrm'): string
{
    $generator = new QRCode($data, ['s' => $ecl]);
    $matrix = $generator->matrix();

    $count = count($matrix);              // modules per side (no quiet zone)
    $total = $count + $quiet * 2;         // including quiet zone
    $dim = $total * $modulePx;            // pixel dimensions

    // Build one <path> for all dark modules — far smaller than one
    // <rect> per module, and renders identically.
    $d = '';
    foreach ($matrix as $r => $row) {
        foreach ($row as $c => $dark) {
            if ($dark) {
                $x = ($c + $quiet) * $modulePx;
                $y = ($r + $quiet) * $modulePx;
                $d .= "M{$x} {$y}h{$modulePx}v{$modulePx}h-{$modulePx}z";
            }
        }
    }

    $dimAttr = (int) $dim;

    return sprintf(
        '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" '
        . 'viewBox="0 0 %d %d" shape-rendering="crispEdges" role="img" '
        . 'aria-label="QR code">'
        . '<rect width="%d" height="%d" fill="#ffffff"/>'
        . '<path d="%s" fill="#000000"/>'
        . '</svg>',
        $dimAttr, $dimAttr, $dimAttr, $dimAttr, $dimAttr, $dimAttr, $d
    );
}
