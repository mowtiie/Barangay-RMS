<?php
/**
 * Server-side screening of the ID photo uploaded at registration (defense panel A3).
 * Plan: docs/plans/ID_VALIDATION_PLAN.md. It flags; staff decide. Only a photo that clearly is not an
 * ID (cannot be read, tiny, blank) is refused, and only while ID_SCREENING_BLOCK is not 0.
 * Image checks: C1 quality, C2 shape, C3 edit traces. Text checks (need Tesseract, skipped without it): C4 wording of
 * the chosen ID type, C5 number format, C6 typed name, C10 census birth date. C8: same image or number on another
 * account. The text read from the ID stays in memory and is never stored.
 */

require_once __DIR__ . '/id-screening-rules.php';

const ID_SCREEN_REFUSAL = 'We could not read an ID in this photo. Retake it flat, in good light, with all four corners visible.';
const ID_SCREEN_MIN_REFUSE_PX = 300;
const ID_SCREEN_MIN_PX = 600;
const ID_SCREEN_BLANK_STDDEV = 6.0;
const ID_SCREEN_DARK_MEAN = 45.0;
const ID_SCREEN_BRIGHT_MEAN = 240.0;
const ID_SCREEN_BLUR_VARIANCE = 100.0;
const ID_SCREEN_MAX_DECODE_PIXELS = 30000000;
const ID_SCREEN_WORK_SIZE = 500;
const ID_SCREEN_EDIT_SOFTWARE = ['photoshop', 'gimp', 'canva', 'paint.net', 'pixlr', 'picsart', 'illustrator', 'affinity', 'coreldraw', 'inkscape', 'figma'];
const ID_SCREEN_WEIGHTS = ['C1' => 2, 'C2' => 1, 'C3' => 1, 'C4' => 3, 'C5' => 2, 'C6' => 3, 'C10' => 2, 'C8' => 3];
const ID_SCREEN_OCR_MAX_PX = 2400;
const ID_SCREEN_OCR_SECONDS = 25;
const ID_SCREEN_MIN_WORDS = 3;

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

/** Another active account already used this exact image, or an ID with this number. @return ?string 'image', 'number' or null */
function id_screen_duplicate(PDO $pdo, string $hash, ?string $number_hash): ?string
{
    try {
        $stmt = $pdo->prepare(
            'SELECT IF(s.image_hash = ?, \'image\', \'number\') FROM id_screenings s JOIN resident_records r ON r.id = s.resident_id
             WHERE (s.image_hash = ? OR (? IS NOT NULL AND s.idnum_hash = ?)) AND s.archive IS NULL AND r.archive IS NULL LIMIT 1'
        );
        $stmt->execute([$hash, $hash, $number_hash, $number_hash]);
        return $stmt->fetchColumn() ?: null;
    } catch (PDOException $e) {
        error_log('ID screening duplicate check failed: ' . $e->getMessage());
        return null;
    }
}

function id_screen_tesseract(): ?string
{
    global $env;
    $bin = trim((string) ($env['TESSERACT_PATH'] ?? ''));
    return ($bin !== '' && is_file($bin) && function_exists('proc_open')) ? $bin : null;
}

/** Runs Tesseract on one image file; null on failure or timeout. */
function id_screen_ocr_run(string $bin, string $image, int $psm): ?string
{
    $out = tempnam(sys_get_temp_dir(), 'ocr');
    $proc = @proc_open([$bin, $image, 'stdout', '-l', 'eng', '--psm', (string) $psm], [1 => ['file', $out, 'w'], 2 => ['file', $out . '.err', 'w']], $pipes);
    $text = null;
    if (is_resource($proc)) {
        $deadline = time() + ID_SCREEN_OCR_SECONDS;
        while (proc_get_status($proc)['running'] && time() < $deadline) {
            usleep(100000);
        }
        if (proc_get_status($proc)['running']) {
            proc_terminate($proc);
        } else {
            $text = (string) file_get_contents($out);
        }
        proc_close($proc);
    }
    foreach ([$out, $out . '.err'] as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    return $text;
}

/**
 * Text read from the picture, kept in memory only; null when Tesseract is not set up or fails. The picture is read
 * twice, in sparse mode (scattered fields) and in automatic mode (headings on a colored band, which sparse mode skips).
 */
function id_screen_ocr(string $path): ?string
{
    $bin = id_screen_tesseract();
    if ($bin === null) {
        return null;
    }
    $size = @getimagesize($path);
    $work = $path;
    $temps = [];
    $src = null;
    if ($size && function_exists('imagecreatetruecolor') && in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
        $src = $size[2] === IMAGETYPE_PNG ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);
        if ($src && max($size[0], $size[1]) > ID_SCREEN_OCR_MAX_PX) {
            $scale = ID_SCREEN_OCR_MAX_PX / max($size[0], $size[1]);
            $small = imagecreatetruecolor((int) round($size[0] * $scale), (int) round($size[1] * $scale));
            imagecopyresampled($small, $src, 0, 0, 0, 0, imagesx($small), imagesy($small), $size[0], $size[1]);
            imagedestroy($src);
            $src = $small;
            $temps[] = $work = tempnam(sys_get_temp_dir(), 'ocr');
            imagepng($src, $work);
        }
    }
    $text = id_screen_ocr_run($bin, $work, 11);
    if ($text !== null) {
        $text .= ' ' . (string) id_screen_ocr_run($bin, $work, 3);
    }
    if ($src) {
        imagedestroy($src);
    }
    foreach ($temps as $f) {
        @unlink($f);
    }
    return $text;
}

function id_screen_number_hash(string $number): string
{
    global $env;
    return hash_hmac('sha256', $number, 'id-screening|' . trim((string) ($env['ID_HASH_SALT'] ?? '')));
}

/** Birth dates of census residents (on a household) with this first and last name. */
function id_screen_census_dobs(PDO $pdo, string $first, string $last): array
{
    try {
        $stmt = $pdo->prepare(
            'SELECT dob FROM resident_records
             WHERE archive IS NULL AND household_id IS NOT NULL AND firstname = ? AND lastname = ?'
        );
        $stmt->execute([$first, $last]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        error_log('ID screening census match failed: ' . $e->getMessage());
        return [];
    }
}

/**
 * C4 to C6 and C10 from the text on the ID. $text is null when it could not be read here.
 *
 * @return array{checks: array, refuse: bool, idnum_hash: ?string}
 */
function id_screen_text_checks(?string $text, array $claim, ?PDO $pdo): array
{
    $label = ['C4' => 'ID text', 'C5' => 'ID number', 'C6' => 'Name on the ID', 'C10' => 'Census record'];
    if ($text === null) {
        $why = 'Text reading is not set up on this server.';
        return ['checks' => array_map(fn($k) => id_screen_check($k, $label[$k], 'skipped', $why), array_keys($label)), 'refuse' => false, 'idnum_hash' => null];
    }

    $words = id_screen_words($text);
    $type = id_screen_base_type((string) ($claim['id_document_type'] ?? ''));
    $checks = [];
    $number = null;

    $real = array_unique(array_filter($words, fn($w) => strlen($w) >= 3 && !ctype_digit($w)));
    if (count($real) < ID_SCREEN_MIN_WORDS) {
        $checks[] = id_screen_check('C4', $label['C4'], 'fail', 'No readable text was found in the picture.');
        foreach (['C5', 'C6', 'C10'] as $k) {
            $checks[] = id_screen_check($k, $label[$k], 'skipped', 'No text to compare.');
        }
        return ['checks' => $checks, 'refuse' => true, 'idnum_hash' => null];
    }

    $keywords = ID_SCREEN_RULES[$type]['keywords'] ?? [];
    if (!$keywords) {
        $checks[] = id_screen_check('C4', $label['C4'], 'pass', 'Text was found. This ID type has no wording to look for.');
    } else {
        $hit = array_filter($keywords, fn($k) => id_screen_phrase_in($k, $words));
        if ($hit) {
            $checks[] = id_screen_check('C4', $label['C4'], 'pass', 'The wording of a ' . $type . ' was found.');
        } else {
            $other = id_screen_other_type($words, $type);
            $checks[] = id_screen_check('C4', $label['C4'], 'fail', $other !== null
                ? 'The wording looks like a ' . $other . ', not the ' . $type . ' you chose.'
                : 'The wording of a ' . $type . ' was not found.');
        }
    }

    if ((ID_SCREEN_RULES[$type]['number'] ?? null) === null) {
        $checks[] = id_screen_check('C5', $label['C5'], 'skipped', 'This ID type has no fixed number format.');
    } else {
        $number = id_screen_find_number($text, $type);
        $checks[] = $number !== null
            ? id_screen_check('C5', $label['C5'], 'pass', 'A number in the usual format of a ' . $type . ' was found.')
            : id_screen_check('C5', $label['C5'], 'fail', 'No number in the usual format of a ' . $type . ' was found.');
    }

    $missing = [];
    foreach (['lastname' => 'last name', 'firstname' => 'first name'] as $key => $name) {
        $parts = array_filter(id_screen_words((string) ($claim[$key] ?? '')), fn($w) => strlen($w) >= 2);
        foreach ($parts as $p) {
            if (!id_screen_word_in($p, $words)) {
                $missing[] = $name;
                break;
            }
        }
    }
    $checks[] = $missing
        ? id_screen_check('C6', $label['C6'], 'fail', 'The ' . implode(' and ', $missing) . (count($missing) > 1 ? ' you typed were' : ' you typed was') . ' not found on the ID.')
        : id_screen_check('C6', $label['C6'], 'pass', 'The first and last name you typed are on the ID.');

    $dobs = $pdo ? id_screen_census_dobs($pdo, (string) ($claim['firstname'] ?? ''), (string) ($claim['lastname'] ?? '')) : [];
    $dobs = array_filter($dobs);
    if (!$dobs) {
        $checks[] = id_screen_check('C10', $label['C10'], 'skipped', 'No census record with a birth date matches this name.');
    } else {
        $flat = ' ' . implode(' ', $words) . ' ';
        $found = false;
        foreach ($dobs as $dob) {
            foreach (id_screen_date_forms($dob) as $form) {
                $found = $found || str_contains($flat, ' ' . $form . ' ');
            }
        }
        $checks[] = $found
            ? id_screen_check('C10', $label['C10'], 'pass', 'The birth date in the census record appears on the ID.')
            : id_screen_check('C10', $label['C10'], 'fail', 'The birth date in the census record was not found on the ID.');
    }

    // Nothing on the picture ties it to an ID: no ID wording of any type, no ID number, neither typed name.
    $id_wording = ($keywords && array_filter($keywords, fn($k) => id_screen_phrase_in($k, $words))) || id_screen_other_type($words, $type) !== null;
    $refuse = !$id_wording && $number === null && count($missing) === 2;
    if ($refuse) {
        $checks[0] = id_screen_check('C4', $label['C4'], 'fail', 'No ID wording, ID number or the name you typed was found in the picture.');
    }

    return ['checks' => $checks, 'refuse' => $refuse, 'idnum_hash' => $number !== null ? id_screen_number_hash($number) : null];
}

/**
 * @param string $path  absolute path of the stored upload
 * @param array  $claim what the resident typed: firstname, lastname, id_document_type
 * @return array{verdict: string, score: int, checks: array, image_hash: ?string, idnum_hash: ?string, engine: string, refuse: bool, message: ?string}
 */
function screen_id_document(string $path, array $claim, ?PDO $pdo = null): array
{
    $out = ['verdict' => 'Not screened', 'score' => 0, 'checks' => [], 'image_hash' => null, 'idnum_hash' => null, 'engine' => 'none', 'refuse' => false, 'message' => null];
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

    $number_hash = null;
    if (!$refuse && in_array($mime, ['image/jpeg', 'image/png'], true)) {
        $text = id_screen_ocr($path);
        $res = id_screen_text_checks($text, $claim, $pdo);
        $checks = array_merge($checks, $res['checks']);
        $refuse = $res['refuse'];
        $number_hash = $res['idnum_hash'];
        $out['idnum_hash'] = $number_hash;
        if ($text !== null) {
            $out['engine'] = 'gd+tesseract';
        }
        unset($text);
    }

    if ($pdo !== null) {
        $dup = id_screen_duplicate($pdo, $out['image_hash'], $number_hash);
        $checks[] = match ($dup) {
            'image' => id_screen_check('C8', 'Used before', 'fail', 'The same image is already on another account.'),
            'number' => id_screen_check('C8', 'Used before', 'fail', 'An ID with this number is already on another account.'),
            default => id_screen_check('C8', 'Used before', 'pass', 'This image and ID number are not on another account.'),
        };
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
        $c1_ran = $c1_ran || in_array($c['key'], ['C1', 'C4'], true);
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

function id_screenings_available(PDO $pdo): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            $pdo->query('SELECT 1 FROM id_screenings LIMIT 0');
            $ok = true;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/** The saved screening of one registration with its checks decoded, plus who ticked the staff step. */
function id_screening_for(PDO $pdo, int $resident_id): ?array
{
    if (!id_screenings_available($pdo)) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT s.*, CONCAT_WS(' ', u.fname, u.lname) AS staff_name
         FROM id_screenings s LEFT JOIN users u ON u.id = s.staff_checked_by
         WHERE s.resident_id = ? AND s.archive IS NULL"
    );
    $stmt->execute([$resident_id]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['checks'] = json_decode((string) $row['checks'], true) ?: [];
    return $row;
}

/** Erased with the ID photo; call inside the retention transaction. */
function id_screening_erase(PDO $pdo, int $resident_id): void
{
    if (id_screenings_available($pdo)) {
        $pdo->prepare('DELETE FROM id_screenings WHERE resident_id = ?')->execute([$resident_id]);
    }
}

function id_screen_verdict_color(?string $verdict): string
{
    return match ($verdict) {
        'Looks valid' => 'var(--color-success)',
        'Needs attention' => 'var(--color-warning)',
        default => 'var(--color-text-light)',
    };
}

/** Records that staff did the PhilSys or voter check by hand. Creates a 'Not screened' row if there is none. */
function id_screening_mark_staff_checked(PDO $pdo, int $resident_id, int $staff_id): void
{
    $pdo->prepare(
        "INSERT INTO id_screenings (resident_id, verdict, score, engine, staff_checked_by, staff_checked_at, date_added)
         VALUES (?, 'Not screened', 0, 'none', ?, NOW(), NOW())
         ON DUPLICATE KEY UPDATE staff_checked_by = VALUES(staff_checked_by), staff_checked_at = NOW(), date_modified = NOW()"
    )->execute([$resident_id, $staff_id]);
}

/** Saves the result for a new account. Never stops the registration if the table is missing. */
function id_screening_save(PDO $pdo, int $resident_id, ?array $r): void
{
    if (!$r || $r['verdict'] === 'Not an ID') {
        return;
    }
    try {
        $pdo->prepare(
            'INSERT INTO id_screenings (resident_id, verdict, score, checks, image_hash, idnum_hash, engine, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        )->execute([$resident_id, $r['verdict'], $r['score'], json_encode($r['checks']), $r['image_hash'], $r['idnum_hash'] ?? null, $r['engine']]);
        log_resident_activity($resident_id, 'ID screened, result: ' . $r['verdict']);
    } catch (PDOException $e) {
        error_log('ID screening was not saved: ' . $e->getMessage());
    }
}
