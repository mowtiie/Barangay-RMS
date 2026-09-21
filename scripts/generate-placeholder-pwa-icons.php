<?php
/**
 * =====================================================================
 * ONE-OFF: generate placeholder PWA icons
 * =====================================================================
 * Writes assets/images/icons/icon-192.png and icon-512.png  solid
 * --color-primary (#1e3a8a) squares with a plain white circle, built
 * by hand (no GD/Imagick extension is installed in this environment)
 * by constructing the PNG bytes directly with zlib + crc32, both of
 * which are always available.
 *
 * These are PLACEHOLDERS ONLY (manifest.json says so too)  swap them
 * for real Barangay Balibago branding before the defense/deployment,
 * then this script can be deleted; it has no other purpose.
 *
 * Run: php scripts/generate-placeholder-pwa-icons.php
 * =====================================================================
 */

function make_png(int $size, string $out_path): void
{
    // --color-primary from assets/css/base.css
    [$bg_r, $bg_g, $bg_b] = [0x1e, 0x3a, 0x8a];
    [$fg_r, $fg_g, $fg_b] = [0xff, 0xff, 0xff];

    $radius = $size * 0.32;
    $cx = $size / 2;
    $cy = $size / 2;

    $raw = '';
    for ($y = 0; $y < $size; $y++) {
        $raw .= "\x00"; // filter type 0 (none) for this scanline
        for ($x = 0; $x < $size; $x++) {
            $dx = $x + 0.5 - $cx;
            $dy = $y + 0.5 - $cy;
            $inside_circle = ($dx * $dx + $dy * $dy) <= ($radius * $radius);
            if ($inside_circle) {
                $raw .= chr($fg_r) . chr($fg_g) . chr($fg_b);
            } else {
                $raw .= chr($bg_r) . chr($bg_g) . chr($bg_b);
            }
        }
    }

    $chunk = function (string $type, string $data): string {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    };

    $png = "\x89PNG\x0d\x0a\x1a\x0a";
    $png .= $chunk('IHDR', pack('NNCCCCC', $size, $size, 8, 2, 0, 0, 0));
    $png .= $chunk('IDAT', gzcompress($raw, 9));
    $png .= $chunk('IEND', '');

    file_put_contents($out_path, $png);
}

$icons_dir = __DIR__ . '/../assets/images/icons';
if (!is_dir($icons_dir)) {
    mkdir($icons_dir, 0755, true);
}

make_png(192, $icons_dir . '/icon-192.png');
make_png(512, $icons_dir . '/icon-512.png');

echo "Wrote placeholder icons to {$icons_dir}\n";
