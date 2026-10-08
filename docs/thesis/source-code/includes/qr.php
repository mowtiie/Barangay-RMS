<?php
require_once __DIR__ . '/lib/qrcode.php';

function qr_code_token(): string
{
    return bin2hex(random_bytes(16));
}

function qr_svg(string $data, int $modulePx = 4, int $quiet = 4, string $ecl = 'qrm'): string
{
    $generator = new QRCode($data, ['s' => $ecl]);
    $matrix = $generator->matrix();

    $count = count($matrix);
    $total = $count + $quiet * 2;
    $dim = $total * $modulePx;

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
