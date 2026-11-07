<?php
/**
 * Measures the ID screening (includes/id-screening.php) on synthetic cards, with and without Tesseract.
 * Every card is drawn here with invented names and numbers; no real ID is used. Because the cards follow the same
 * description the rules were written from, this tests the machinery and the thresholds, not coverage of real cards.
 * Run: php docs/thesis/testing/id-screening-test.php [--write]   (--write saves id-screening-results.md)
 * Needs PHP GD with FreeType. Tesseract is read from TESSERACT_PATH in .env.
 */

if (PHP_SAPI !== 'cli') {
    exit("Command line only.\n");
}

$root = dirname(__DIR__, 3);
$env = [];
if (is_file($root . '/.env')) {
    $env = parse_ini_file($root . '/.env', false, INI_SCANNER_RAW) ?: [];
}
require $root . '/includes/id-screening.php';

$font = null;
foreach (['C:/Windows/Fonts/arial.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'] as $f) {
    if (is_file($f)) {
        $font = $f;
        break;
    }
}
if (!$font || !function_exists('imagettftext')) {
    exit("Needs GD with FreeType and a TrueType font.\n");
}
$dir = sys_get_temp_dir() . '/id-screening-fixtures';
@mkdir($dir);
mt_srand(7);

const TYPES = [
    'PhilSys ID' => ['head' => ['REPUBLIKA NG PILIPINAS', 'PHILIPPINE IDENTIFICATION CARD'], 'lines' => ['LAST NAME: {L}', 'GIVEN NAMES: {F}', 'DATE OF BIRTH: {DLONG}'], 'num' => '1234-5678-9012-3456'],
    "Driver's License" => ['head' => ['REPUBLIC OF THE PHILIPPINES', 'LAND TRANSPORTATION OFFICE', "DRIVER'S LICENSE"], 'lines' => ['{L}, {F}', 'BIRTH DATE: {DSLASH}'], 'num' => 'A12-34-567890'],
    'Passport' => ['head' => ['REPUBLIC OF THE PHILIPPINES', 'PASSPORT / PASAPORTE'], 'lines' => ['SURNAME: {L}', 'GIVEN NAMES: {F}', 'DATE OF BIRTH: {DSHORT}'], 'num' => 'P1234567A'],
    'UMID' => ['head' => ['UNIFIED MULTI-PURPOSE ID', 'SOCIAL SECURITY SYSTEM'], 'lines' => ['{L}, {F}', 'BIRTHDATE: {DSLASH}'], 'num' => '0111-2345678-9'],
    'Postal ID' => ['head' => ['PHILIPPINE POSTAL CORPORATION', 'POSTAL IDENTITY CARD'], 'lines' => ['{F} {L}', 'BORN {DLONG}'], 'num' => 'PRN 123456789012'],
    "Voter's ID/Certification" => ['head' => ['COMMISSION ON ELECTIONS', "VOTER'S IDENTIFICATION"], 'lines' => ['{F} {L}', 'PRECINCT NO. 0123A', 'BORN {DLONG}'], 'num' => ''],
    'Senior Citizen ID' => ['head' => ['OFFICE OF THE SENIOR CITIZENS AFFAIRS', 'SENIOR CITIZEN ID'], 'lines' => ['{F} {L}', 'BORN {DLONG}'], 'num' => 'OSCA NO. 2026-0001'],
];
const PEOPLE = [['JUAN', 'DELA CRUZ', '1958-01-05'], ['MARIA', 'SANTOS', '1962-03-09'], ['JOSE', 'REYES', '1955-11-23'], ['ANA', 'GARCIA', '1960-07-14'],
                ['PEDRO', 'BAUTISTA', '1957-09-30'], ['ROSA', 'MENDOZA', '1959-12-02'], ['LUIS', 'RAMOS', '1956-04-18']];

function card(string $type, array $p, int $w = 1000, int $h = 640)
{
    global $font;
    $t = TYPES[$type];
    $tpl = ['{L}' => $p[1], '{F}' => $p[0], '{DLONG}' => strtoupper(date('F j, Y', strtotime($p[2]))), '{DSLASH}' => date('Y/m/d', strtotime($p[2])), '{DSHORT}' => strtoupper(date('d M Y', strtotime($p[2])))];
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 232, 238, 246));
    for ($i = 0; $i < $h; $i += 9) {
        imageline($im, 0, $i, $w, $i + 40, imagecolorallocate($im, 214, 224, 238));
    }
    imagefilledrectangle($im, 0, 0, $w, 24 + 36 * count($t['head']), imagecolorallocate($im, 30, 60, 130));
    $white = imagecolorallocate($im, 255, 255, 255);
    $ink = imagecolorallocate($im, 15, 20, 50);
    foreach ($t['head'] as $i => $line) {
        imagettftext($im, 22, 0, 30, 40 + 36 * $i, $white, $font, $line);
    }
    $top = 24 + 36 * count($t['head']);
    imagefilledrectangle($im, 30, $top + 30, 270, $top + 320, imagecolorallocate($im, 160, 165, 175));
    imagefilledellipse($im, 150, $top + 130, 120, 140, imagecolorallocate($im, 205, 180, 160));
    $y = $top + 70;
    foreach ($t['lines'] as $line) {
        imagettftext($im, 26, 0, 310, $y, $ink, $font, strtr($line, $tpl));
        $y += 56;
    }
    if ($t['num'] !== '') {
        imagettftext($im, 30, 0, 310, $y + 40, $ink, $font, $t['num']);
    }
    return $im;
}

function phone($card, int $w = 1600, int $h = 1200, float $angle = 4.0)
{
    $bg = imagecreatetruecolor($w, $h);
    imagefill($bg, 0, 0, imagecolorallocate($bg, 120, 100, 80));
    for ($i = 0; $i < 4000; $i++) {
        imagesetpixel($bg, mt_rand(0, $w - 1), mt_rand(0, $h - 1), imagecolorallocate($bg, mt_rand(90, 150), mt_rand(75, 120), mt_rand(60, 100)));
    }
    $cw = (int) ($w * 0.72);
    $ch = (int) ($cw * imagesy($card) / imagesx($card));
    $c = imagecreatetruecolor($cw, $ch);
    imagecopyresampled($c, $card, 0, 0, 0, 0, $cw, $ch, imagesx($card), imagesy($card));
    $c = imagerotate($c, $angle, imagecolorallocate($c, 120, 100, 80));
    imagecopy($bg, $c, (int) (($w - imagesx($c)) / 2), (int) (($h - imagesy($c)) / 2), 0, 0, imagesx($c), imagesy($c));
    return $bg;
}

function blur($im, int $n)
{
    for ($i = 0; $i < $n; $i++) {
        imagefilter($im, IMG_FILTER_GAUSSIAN_BLUR);
    }
    return $im;
}

function shrink($im, int $long)
{
    $s = $long / max(imagesx($im), imagesy($im));
    $o = imagecreatetruecolor((int) round(imagesx($im) * $s), (int) round(imagesy($im) * $s));
    imagecopyresampled($o, $im, 0, 0, 0, 0, imagesx($o), imagesy($o), imagesx($im), imagesy($im));
    return $o;
}

function noisy($im, int $amount)
{
    for ($i = 0; $i < imagesx($im) * imagesy($im) / 6; $i++) {
        $x = mt_rand(0, imagesx($im) - 1);
        $y = mt_rand(0, imagesy($im) - 1);
        $v = mt_rand(-$amount, $amount);
        $c = imagecolorat($im, $x, $y);
        $r = max(0, min(255, (($c >> 16) & 255) + $v));
        $g = max(0, min(255, (($c >> 8) & 255) + $v));
        $b = max(0, min(255, ($c & 255) + $v));
        imagesetpixel($im, $x, $y, ($r << 16) | ($g << 8) | $b);
    }
    return $im;
}

function glare($im)
{
    imagealphablending($im, true);
    $w = imagesx($im);
    $h = imagesy($im);
    for ($r = 220; $r > 0; $r -= 20) {
        imagefilledellipse($im, (int) ($w * 0.65), (int) ($h * 0.35), $r * 2, $r, imagecolorallocatealpha($im, 255, 255, 255, 105));
    }
    return $im;
}

function save($im, string $name, int $q = 90): string
{
    global $dir;
    $p = $dir . '/' . $name . '.jpg';
    imagejpeg($im, $p, $q);
    return $p;
}

function with_software(string $path, string $software, string $tag): string
{
    $jpeg = file_get_contents($path);
    $val = $software . "\0";
    $ifd = pack('v', 1) . pack('vvVV', 0x0131, 2, strlen($val), 26) . pack('V', 0);
    $tiff = 'II' . pack('vV', 42, 8) . $ifd . $val;
    $app1 = "Exif\0\0" . $tiff;
    $out = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    $new = preg_replace('/\.jpg$/', "-$tag.jpg", $path);
    file_put_contents($new, $out);
    return $new;
}

/** [group, name, file, claimed type, claimed first, claimed last, expected, needs_text] */
$cases = [];
$add = function (string $group, string $name, string $file, string $type, array $p, string $expect, bool $text = false, ?array $claim = null) use (&$cases) {
    $cases[] = compact('group', 'name', 'file', 'type', 'p', 'expect', 'text', 'claim');
};

$i = 0;
foreach (TYPES as $type => $_) {
    $p = PEOPLE[$i++ % count(PEOPLE)];
    $slug = preg_replace('/[^a-z]/', '', strtolower($type));
    $add('A Acceptable photos', "$type, clean scan", save(card($type, $p), "$slug-clean"), $type, $p, 'valid');
    $add('A Acceptable photos', "$type, phone photo on a table, tilted", save(phone(card($type, $p)), "$slug-phone", 80), $type, $p, 'valid');
    $add('A Acceptable photos', "$type, slightly soft", save(blur(card($type, $p), 2), "$slug-soft"), $type, $p, 'valid');
    $add('A Acceptable photos', "$type, 700 px, JPEG quality 55", save(shrink(card($type, $p), 700), "$slug-small", 55), $type, $p, 'valid');
    $add('A Acceptable photos', "$type, light camera noise", save(noisy(card($type, $p), 18), "$slug-noise", 85), $type, $p, 'valid');
}
$p = PEOPLE[0];
$add('B Poor photos', 'PhilSys ID, heavy blur', save(blur(card('PhilSys ID', $p), 40), 'b-blur'), 'PhilSys ID', $p, 'flag');
$add('B Poor photos', 'PhilSys ID, very dark', save((function () use ($p) { $c = card('PhilSys ID', $p); imagefilter($c, IMG_FILTER_BRIGHTNESS, -200); return $c; })(), 'b-dark'), 'PhilSys ID', $p, 'flag');
$add('B Poor photos', 'PhilSys ID, 450 px wide', save(shrink(card('PhilSys ID', $p), 450), 'b-450'), 'PhilSys ID', $p, 'flag');
$add('B Poor photos', 'PhilSys ID, washed out', save((function () use ($p) { $c = card('PhilSys ID', $p); imagefilter($c, IMG_FILTER_BRIGHTNESS, 120); return $c; })(), 'b-bright'), 'PhilSys ID', $p, 'flag');
$add('B Poor photos', 'PhilSys ID, square crop', save((function () use ($p) { $c = card('PhilSys ID', $p, 800, 800); return $c; })(), 'b-square'), 'PhilSys ID', $p, 'flag');
$add('B Poor photos', 'PhilSys ID with glare patch (reported, no expectation)', save(glare(card('PhilSys ID', $p)), 'b-glare'), 'PhilSys ID', $p, 'info');

$blank = imagecreatetruecolor(1000, 640);
imagefill($blank, 0, 0, imagecolorallocate($blank, 205, 205, 205));
$add('C Not an ID', 'Blank gray image', save($blank, 'c-blank'), 'PhilSys ID', $p, 'refuse');
$add('C Not an ID', 'Tiny image (200 px)', save(shrink(card('PhilSys ID', $p), 200), 'c-tiny'), 'PhilSys ID', $p, 'refuse');
file_put_contents($dir . '/c-damaged.jpg', "\xFF\xD8\xFF" . random_bytes(600));
$add('C Not an ID', 'Damaged file', $dir . '/c-damaged.jpg', 'PhilSys ID', $p, 'refuse');
$note = imagecreatetruecolor(1000, 640);
imagefill($note, 0, 0, imagecolorallocate($note, 250, 250, 245));
foreach (['Weekly grocery list', 'rice and eggs', 'onions and garlic', 'coffee and sugar', 'laundry soap'] as $k => $l) {
    imagettftext($note, 28, 0, 60, 90 + $k * 70, imagecolorallocate($note, 20, 20, 20), $font, $l);
}
$add('C Not an ID', 'Photo of a shopping list', save($note, 'c-note'), 'PhilSys ID', $p, 'flag', true);
$shot = imagecreatetruecolor(1000, 640);
imagefill($shot, 0, 0, imagecolorallocate($shot, 255, 255, 255));
foreach (['Home   News   Weather   Sports   Sign in', 'Top stories today', 'Local council approves new road project', 'Read more about the story here', 'Subscribe to our newsletter'] as $k => $l) {
    imagettftext($shot, 24, 0, 40, 80 + $k * 90, imagecolorallocate($shot, 30, 60, 160), $font, $l);
}
$add('C Not an ID', 'Screenshot of a web page', save($shot, 'c-shot'), 'PhilSys ID', $p, 'flag', true);
$selfie = imagecreatetruecolor(900, 1200);
imagefill($selfie, 0, 0, imagecolorallocate($selfie, 90, 120, 160));
imagefilledellipse($selfie, 450, 480, 420, 520, imagecolorallocate($selfie, 215, 180, 155));
imagefilledrectangle($selfie, 250, 760, 650, 1200, imagecolorallocate($selfie, 40, 50, 70));
$add('C Not an ID', 'Selfie-like portrait, no text', save($selfie, 'c-selfie'), 'PhilSys ID', $p, 'refuse', true);

$add('D Wrong claim', 'PhilSys card, resident chose Passport', save(card('PhilSys ID', $p), 'd-type'), 'Passport', $p, 'flag', true);
$add('D Wrong claim', "Driver's License card, resident chose UMID", save(card("Driver's License", $p), 'd-type2'), 'UMID', $p, 'flag', true);
$add('D Wrong claim', 'Card of another person (last name differs)', save(card('PhilSys ID', PEOPLE[1]), 'd-name'), 'PhilSys ID', $p, 'flag', true);
$add('D Wrong claim', 'Same card, first name differs', save(card('UMID', ['LORENZO', 'DELA CRUZ', '1958-01-05']), 'd-name2'), 'UMID', $p, 'flag', true);

$ed = save(card('PhilSys ID', $p), 'e-base');
$add('E Edit traces', 'JPEG saved by Adobe Photoshop', with_software($ed, 'Adobe Photoshop 25.0', 'ps'), 'PhilSys ID', $p, 'flag');
$add('E Edit traces', 'JPEG saved by Canva', with_software($ed, 'Canva', 'canva'), 'PhilSys ID', $p, 'flag');
$add('E Edit traces', 'JPEG saved by a phone camera app', with_software($ed, 'Pixel Camera 9.1', 'cam'), 'PhilSys ID', $p, 'valid');

file_put_contents($dir . '/f-doc.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
$add('F PDF', 'PDF upload', $dir . '/f-doc.pdf', 'PhilSys ID', $p, 'notscreened');

function matches(string $expect, array $r): bool
{
    return match ($expect) {
        'valid' => $r['verdict'] === 'Looks valid',
        'flag' => in_array($r['verdict'], ['Needs attention', 'Not an ID'], true),
        'refuse' => $r['verdict'] === 'Not an ID',
        'notscreened' => $r['verdict'] === 'Not screened',
        default => true,
    };
}

function run_all(array $cases, bool $text): array
{
    global $env;
    $saved = $env['TESSERACT_PATH'] ?? '';
    if (!$text) {
        $env['TESSERACT_PATH'] = '';
    }
    $rows = [];
    foreach ($cases as $c) {
        $claim = ['firstname' => $c['p'][0], 'lastname' => $c['p'][1], 'id_document_type' => $c['type']];
        $t0 = microtime(true);
        $r = screen_id_document($c['file'], $claim);
        $r['seconds'] = microtime(true) - $t0;
        $r['flags'] = array_values(array_map(fn($k) => $k['key'], array_filter($r['checks'], fn($k) => $k['result'] === 'fail')));
        $rows[] = $c + ['r' => $r];
    }
    $env['TESSERACT_PATH'] = $saved;
    return $rows;
}

$has_tess = id_screen_tesseract() !== null;
$out = "# ID screening: measured results on synthetic cards\n\n";
$out .= "Generated by `docs/thesis/testing/id-screening-test.php` on " . date('Y-m-d') . ". " . count($cases) . " generated images, invented names and numbers, no real ID.\n\n";
$out .= "**Limit.** The cards follow the same description the keyword and number rules were written from, so the text checks look better here than they will on real cards. These numbers test the machinery and the image thresholds. Real card photos still need a check by a person.\n\n";

foreach (array_filter([true => $has_tess, false => true], fn($v) => $v) as $text => $_) {
    $rows = run_all($cases, (bool) $text);
    $title = $text ? 'With Tesseract (laptop)' : 'Image checks only (live host, no Tesseract)';
    $out .= "## $title\n\n| Group | Images | As expected | Notes |\n|---|---|---|---|\n";
    $groups = [];
    foreach ($rows as $row) {
        $groups[$row['group']][] = $row;
    }
    ksort($groups);
    $detail = '';
    foreach ($groups as $g => $list) {
        $judged = array_filter($list, fn($x) => $x['expect'] !== 'info' && ($text || !$x['text']));
        $ok = count(array_filter($judged, fn($x) => matches($x['expect'], $x['r'])));
        $skipped = count($list) - count($judged);
        $note = $skipped ? "$skipped not judged" . ($text ? '' : ' (needs text reading)') : '';
        $out .= sprintf("| %s | %d | %d of %d | %s |\n", substr($g, 2), count($list), $ok, count($judged), $note);
        foreach ($list as $x) {
            $good = $x['expect'] === 'info' ? 'info' : (!$text && $x['text'] ? 'n/a' : (matches($x['expect'], $x['r']) ? 'ok' : 'MISS'));
            $detail .= sprintf("| %s | %s | %s | %s | %s | %.1fs |\n", substr($g, 2, 1), $x['name'], $x['r']['verdict'], implode(' ', $x['r']['flags']) ?: '-', $good, $x['r']['seconds']);
        }
    }
    $a = $groups['A Acceptable photos'];
    $refused = count(array_filter($a, fn($x) => $x['r']['refuse']));
    $valid = count(array_filter($a, fn($x) => $x['r']['verdict'] === 'Looks valid'));
    $out .= sprintf("\nAcceptable photos: %d of %d read as Looks valid, %d wrongly flagged, **%d wrongly refused**.\n\n", $valid, count($a), count($a) - $valid - $refused, $refused);
    $out .= "<details><summary>Every image</summary>\n\n| G | Image | Verdict | Flagged checks | Result | Time |\n|---|---|---|---|---|---|\n$detail\n</details>\n\n";
    if (!$has_tess) {
        $out .= "_Tesseract is not set in `.env`; only this run was possible._\n\n";
    }
}

$out .= "## Where the image thresholds trip (image checks, PhilSys card)\n\nOne card made progressively worse. Result is the Image quality check.\n\n| Change | Level | Image quality |\n|---|---|---|\n";
$sweep = [];
foreach ([1, 2, 4, 6, 8, 12, 20, 40] as $n) {
    $sweep[] = ['Blur passes', (string) $n, blur(card('PhilSys ID', $p), $n)];
}
foreach ([900, 700, 600, 599, 450, 300, 299] as $px) {
    $sweep[] = ['Long side in px', (string) $px, shrink(card('PhilSys ID', $p), $px)];
}
foreach ([-60, -100, -140, -180, 60, 100, 140, 180] as $d) {
    $c = card('PhilSys ID', $p);
    imagefilter($c, IMG_FILTER_BRIGHTNESS, $d);
    $sweep[] = ['Brightness change', sprintf('%+d', $d), $c];
}
foreach ($sweep as $k => [$what, $level, $img]) {
    $r = screen_id_document(save($img, 'sweep' . $k), ['firstname' => $p[0], 'lastname' => $p[1], 'id_document_type' => 'PhilSys ID']);
    $c1 = $r['checks'][0] ?? ['result' => '-', 'reason' => '-'];
    $out .= sprintf("| %s | %s | %s: %s |\n", $what, $level, $c1['result'] === 'pass' ? 'pass' : ($r['refuse'] ? 'refused' : 'flag'), $c1['reason']);
}
$out .= "\n";

echo $out;
if (in_array('--write', $argv, true)) {
    file_put_contents(__DIR__ . '/id-screening-results.md', $out);
    echo "\nSaved docs/thesis/testing/id-screening-results.md\n";
}
