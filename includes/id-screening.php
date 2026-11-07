<?php
/**
 * Server-side screening of the ID photo uploaded at registration (defense panel A3).
 * Plan: docs/plans/ID_VALIDATION_PLAN.md. It flags; staff decide. Only a photo that clearly is not an
 * ID (cannot be read, tiny, blank) is refused, and only while ID_SCREENING_BLOCK is not 0.
 * Phase 2 runs C1 (image quality), C2 (card shape), C3 (edit traces) and C8 (same image on another account).
 * The text checks C4 to C6 and the census match come later. Nothing read from the ID is stored.
 */

const ID_SCREEN_REFUSAL = 'We could not read an ID in this photo. Retake it flat, in good light, with all four corners visible.';
const ID_SCREEN_MIN_REFUSE_PX = 300;
const ID_SCREEN_MIN_PX = 600;
const ID_SCREEN_BLANK_STDDEV = 6.0;
const ID_SCREEN_DARK_MEAN = 45.0;
const ID_SCREEN_BRIGHT_MEAN = 225.0;
const ID_SCREEN_BLUR_VARIANCE = 25.0;
const ID_SCREEN_MAX_DECODE_PIXELS = 30000000;
const ID_SCREEN_WORK_SIZE = 500;
const ID_SCREEN_EDIT_SOFTWARE = ['photoshop', 'gimp', 'canva', 'paint.net', 'pixlr', 'picsart', 'illustrator', 'affinity', 'coreldraw', 'inkscape', 'figma'];
const ID_SCREEN_WEIGHTS = ['C1' => 2, 'C2' => 1, 'C3' => 1, 'C8' => 3];

function id_screening_enabled(): bool
{
    global $env;
    return trim((string) ($env['ID_SCREENING'] ?? '')) !== '0';
}

function id_screening_blocks(): bool
{
    global $env;
    return trim((string) ($env['ID_SCREENING_BLOCK'] ?? '')) !== '0';
}

function id_screen_check(string $key, string $label, string $result, string $reason): array
{
    return ['key' => $key, 'label' => $label, 'result' => $result, 'reason' => $reason];
}

/** Brightness spread, mean and sharpness (variance of a Laplacian) of a downsized grayscale copy, or null if it cannot be decoded. */
function id_screen_measure(string $path, string $mime): ?array
{
    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/png' => @imagecreatefrompng($path),
        default => false,
    };
    if (!$src) {
        return null;
    }
    $sw = imagesx($src);
    $sh = imagesy($src);
    $scale = min(1.0, ID_SCREEN_WORK_SIZE / max($sw, $sh));
    $w = max(3, (int) round($sw * $scale));
    $h = max(3, (int) round($sh * $scale));
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
    imagecopyresampled($img, $src, 0, 0, 0, 0, $w, $h, $sw, $sh);
    imagedestroy($src);

    $lum = [];
    $sum = 0.0;
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($img, $x, $y);
            $l = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
            $lum[$y * $w + $x] = $l;
            $sum += $l;
        }
    }
    imagedestroy($img);

    $n = $w * $h;
    $mean = $sum / $n;
    $sq = 0.0;
    foreach ($lum as $l) {
        $sq += ($l - $mean) ** 2;
    }
    $lap = 0.0;
    $lap_sq = 0.0;
    $m = 0;
    for ($y = 1; $y < $h - 1; $y++) {
        for ($x = 1; $x < $w - 1; $x++) {
            $i = $y * $w + $x;
            $v = $lum[$i - 1] + $lum[$i + 1] + $lum[$i - $w] + $lum[$i + $w] - 4 * $lum[$i];
            $lap += $v;
            $lap_sq += $v * $v;
            $m++;
        }
    }
    $lap_mean = $lap / $m;
    return ['mean' => $mean, 'stddev' => sqrt($sq / $n), 'sharpness' => $lap_sq / $m - $lap_mean ** 2];
}

/** The editing program named in a JPEG's metadata, or null. */
function id_screen_edit_software(string $path): ?string
{
    $exif = @exif_read_data($path, 'IFD0');
    $software = strtolower(trim((string) ($exif['Software'] ?? '')));
    foreach (ID_SCREEN_EDIT_SOFTWARE as $name) {
        if ($software !== '' && str_contains($software, $name)) {
            return trim((string) $exif['Software']);
        }
    }
    return null;
}

/** Another active account already used this exact image. */
function id_screen_duplicate(PDO $pdo, string $hash): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM id_screenings s JOIN resident_records r ON r.id = s.resident_id
             WHERE s.image_hash = ? AND s.archive IS NULL AND r.archive IS NULL LIMIT 1'
        );
        $stmt->execute([$hash]);
        return (bool) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('ID screening duplicate check failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * @param string $path  absolute path of the stored upload
 * @param array  $claim reserved for the text and census checks: firstname, lastname, id_document_type
 * @return array{verdict: string, score: int, checks: array, image_hash: ?string, engine: string, refuse: bool, message: ?string}
 */
function screen_id_document(string $path, array $claim, ?PDO $pdo = null): array
{
    $out = ['verdict' => 'Not screened', 'score' => 0, 'checks' => [], 'image_hash' => null, 'engine' => 'none', 'refuse' => false, 'message' => null];
    if (!is_file($path)) {
        return $out;
    }
    $out['image_hash'] = hash_file('sha256', $path);

    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $checks = [];
    $refuse = false;

    if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
        $checks[] = id_screen_check('C1', 'Image quality', 'skipped', 'A PDF is not screened. Check it by eye.');
    } elseif (!function_exists('imagecreatefromjpeg')) {
        $checks[] = id_screen_check('C1', 'Image quality', 'skipped', 'Image checks are not available on this server.');
    } else {
        $out['engine'] = 'gd';
        $size = @getimagesize($path);
        if (!$size) {
            $refuse = true;
            $checks[] = id_screen_check('C1', 'Image quality', 'fail', 'The file could not be read as an image.');
        } else {
            [$w, $h] = $size;
            $long = max($w, $h);
            $short = max(1, min($w, $h));
            $problems = [];
            if ($long < ID_SCREEN_MIN_REFUSE_PX) {
                $refuse = true;
                $problems[] = "only {$w} x {$h} px";
            } elseif ($long < ID_SCREEN_MIN_PX) {
                $problems[] = "small ({$w} x {$h} px, at least " . ID_SCREEN_MIN_PX . ' on the long side is better)';
            }
            if ($w * $h > ID_SCREEN_MAX_DECODE_PIXELS) {
                $measure = null;
                $note = 'brightness and sharpness not measured (very large image)';
            } else {
                $measure = id_screen_measure($path, $mime);
                $note = null;
                if ($measure === null) {
                    $refuse = true;
                    $problems[] = 'the image data is damaged';
                } elseif ($measure['stddev'] < ID_SCREEN_BLANK_STDDEV) {
                    $refuse = true;
                    $problems[] = 'blank or a single color';
                } else {
                    if ($measure['mean'] < ID_SCREEN_DARK_MEAN) {
                        $problems[] = 'too dark';
                    } elseif ($measure['mean'] > ID_SCREEN_BRIGHT_MEAN) {
                        $problems[] = 'too bright or washed out';
                    }
                    if ($measure['sharpness'] < ID_SCREEN_BLUR_VARIANCE) {
                        $problems[] = 'blurry';
                    }
                }
            }
            $checks[] = $problems
                ? id_screen_check('C1', 'Image quality', 'fail', ucfirst(implode(', ', $problems)) . '.')
                : id_screen_check('C1', 'Image quality', 'pass', 'Size, light and sharpness look fine' . ($note ? ' (' . $note . ')' : '') . '.');

            $ratio = $long / $short;
            $checks[] = ($ratio >= 1.2 && $ratio <= 1.9)
                ? id_screen_check('C2', 'Card shape', 'pass', 'The picture has the proportions of a card or photo of one.')
                : id_screen_check('C2', 'Card shape', 'fail', 'The picture is ' . ($ratio < 1.2 ? 'almost square' : 'very long and narrow') . ', unlike an ID card.');

            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $edited = id_screen_edit_software($path);
                $checks[] = $edited !== null
                    ? id_screen_check('C3', 'Edit traces', 'fail', 'The file says it was saved by ' . $edited . '.')
                    : id_screen_check('C3', 'Edit traces', 'pass', 'No editing program is named in the file.');
            } else {
                $checks[] = id_screen_check('C3', 'Edit traces', 'skipped', 'Only JPEG photos carry this information.');
            }
        }
    }

    if ($pdo !== null) {
        $checks[] = id_screen_duplicate($pdo, $out['image_hash'])
            ? id_screen_check('C8', 'Used before', 'fail', 'The same image is already on another account.')
            : id_screen_check('C8', 'Used before', 'pass', 'This image is not on another account.');
    }

    $out['checks'] = $checks;
    $got = 0;
    $max = 0;
    $failed = false;
    $c1_ran = false;
    foreach ($checks as $c) {
        if ($c['result'] === 'skipped') {
            continue;
        }
        $wt = ID_SCREEN_WEIGHTS[$c['key']] ?? 1;
        $max += $wt;
        $got += $c['result'] === 'pass' ? $wt : 0;
        $failed = $failed || $c['result'] === 'fail';
        $c1_ran = $c1_ran || $c['key'] === 'C1';
    }
    $out['score'] = $max > 0 ? (int) round(100 * $got / $max) : 0;
    if ($refuse) {
        $out['verdict'] = 'Not an ID';
        $out['refuse'] = true;
        $out['message'] = ID_SCREEN_REFUSAL;
    } elseif ($failed) {
        $out['verdict'] = 'Needs attention';
    } else {
        $out['verdict'] = $c1_ran ? 'Looks valid' : 'Not screened';
    }
    return $out;
}

/** Saves the result for a new account. Never stops the registration if the table is missing. */
function id_screening_save(PDO $pdo, int $resident_id, ?array $r): void
{
    if (!$r || $r['verdict'] === 'Not an ID') {
        return;
    }
    try {
        $pdo->prepare(
            'INSERT INTO id_screenings (resident_id, verdict, score, checks, image_hash, engine, date_added)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        )->execute([$resident_id, $r['verdict'], $r['score'], json_encode($r['checks']), $r['image_hash'], $r['engine']]);
        log_resident_activity($resident_id, 'ID screened, result: ' . $r['verdict']);
    } catch (PDOException $e) {
        error_log('ID screening was not saved: ' . $e->getMessage());
    }
}
