<?php
/**
 * An announcement can carry several images, the first being the cover.
 * No schema change: announcements.file_name holds either one relative path or, for two or more, a JSON
 * array of paths in display order. announcement_image_paths() reads both and
 * announcement_images_encode() writes them.
 * Every path read from the column is re-validated before use.
 */

const ANNOUNCEMENT_IMAGE_MAX = 6;
const ANNOUNCEMENT_IMAGE_DIR = 'announcements';
const ANNOUNCEMENT_IMAGE_MIME = ['image/jpeg', 'image/png', 'image/webp'];

/** Is this a path this module could have stored (and safe to put in a URL / unlink)? */
function announcement_image_valid_path(string $path): bool
{
    return str_starts_with($path, ANNOUNCEMENT_IMAGE_DIR . '/')
        && !str_contains($path, '..')
        && !str_contains($path, '\\')
        && strlen($path) <= 200;
}

/**
 * The image paths stored in announcements.file_name, in display order.
 *
 * @return string[]
 */
function announcement_image_paths(?string $file_name): array
{
    $raw = trim((string) $file_name);
    if ($raw === '') {
        return [];
    }
    if ($raw[0] === '[') {
        $list = json_decode($raw, true);
        $list = is_array($list) ? $list : [];
    } else {
        $list = [$raw];
    }
    $paths = [];
    foreach ($list as $p) {
        if (is_string($p) && announcement_image_valid_path($p) && !in_array($p, $paths, true)) {
            $paths[] = $p;
        }
    }
    return $paths;
}

/** What to store back in announcements.file_name (null = no images). */
function announcement_images_encode(array $paths): ?string
{
    $paths = array_values($paths);
    if (!$paths) {
        return null;
    }
    return count($paths) === 1 ? $paths[0] : json_encode($paths, JSON_UNESCAPED_SLASHES);
}

/** A stored image as a URL (BASE_URL-relative, each segment encoded). */
function announcement_image_url(string $path): string
{
    return BASE_URL . '/uploads/' . implode('/', array_map('rawurlencode', explode('/', $path)));
}

/** Delete a stored announcement image file (no-op for anything that isn't one). */
function announcement_image_delete(string $path): void
{
    if (!announcement_image_valid_path($path)) {
        return;
    }
    $full = dirname(__DIR__) . '/uploads/' . $path;
    if (is_file($full)) {
        @unlink($full);
    }
}

/**
 * Store every image picked in <input type="file" name="images[]" multiple>.
 * All-or-nothing: if one file is rejected, the ones already stored from
 * this request are deleted again and the error is returned.
 *
 * @return array{ok: bool, paths: string[], error: ?string}
 */
function announcement_images_upload(?array $files): array
{
    if (!$files || !isset($files['name']) || !is_array($files['name'])) {
        return ['ok' => true, 'paths' => [], 'error' => null];
    }

    $stored = [];
    foreach (array_keys($files['name']) as $i) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $one = [
            'name'     => $files['name'][$i],
            'type'     => $files['type'][$i] ?? '',
            'tmp_name' => $files['tmp_name'][$i] ?? '',
            'error'    => $files['error'][$i],
            'size'     => $files['size'][$i] ?? 0,
        ];
        $res = handle_image_upload($one, ANNOUNCEMENT_IMAGE_DIR, ANNOUNCEMENT_IMAGE_MIME);
        if (!$res['ok']) {
            foreach ($stored as $p) {
                announcement_image_delete($p);
            }
            return ['ok' => false, 'paths' => [], 'error' => $res['error']];
        }
        if ($res['path']) {
            $stored[] = $res['path'];
        }
    }
    return ['ok' => true, 'paths' => $stored, 'error' => null];
}

/** post_max_size in bytes (what one form submit, all files together, can be). */
function announcement_post_max_bytes(): int
{
    $v = trim((string) ini_get('post_max_size'));
    if ($v === '') {
        return 8 * 1024 * 1024;
    }
    $n = (int) $v;
    return match (strtolower(substr($v, -1))) {
        'g'     => $n * 1024 * 1024 * 1024,
        'm'     => $n * 1024 * 1024,
        'k'     => $n * 1024,
        default => $n,
    };
}
