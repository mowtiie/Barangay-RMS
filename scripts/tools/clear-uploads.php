<?php
/**
 * =====================================================================
 * CLEAR UPLOADS  scripts/tools/clear-uploads.php
 * =====================================================================
 * Deletes every UPLOADED FILE under /uploads/  resident photos, gov-ID
 * verification scans, staff/official profile pictures, announcement
 * images, and (opt-in, see --include-backups) Backup & Restore dumps.
 * Companion to scripts/setup/setup-database.php for a full fresh-start reset:
 * that empties the database, this empties the file uploads that go with
 * it, since resident/official/announcement records reference files here
 * by path.
 *
 *     php scripts/tools/clear-uploads.php                        # dry run
 *     php scripts/tools/clear-uploads.php --apply                # delete
 *     php scripts/tools/clear-uploads.php --apply --include-backups
 *                                                            # also wipe
 *                                                            # uploads/backups
 *
 * RA 10173 (Data Privacy Act) note: resident-ids/ and id-verification/
 * hold actual gov-ID scans and photos. This script exists so that data
 * CAN be purged (data minimisation), but that also means running --apply
 * is irreversible and destroys real evidence a resident submitted
 * confirm this is actually wanted (e.g. resetting a demo/no-longer-live
 * deployment) before running it against anything with real resident data.
 *
 * What it does NOT touch:
 *   - Each folder's own .htaccess (the deny-all/no-script-execution
 *     protection  never deleted, only files inside).
 *   - uploads/backups/, UNLESS --include-backups is passed  a backup
 *     dump is deliberately kept out of the default sweep since deleting
 *     it destroys your recovery history, a different kind of "real
 *     data" than resident-submitted PII.
 *   - Anything outside /uploads/ (the database itself  see
 *     scripts/setup/setup-database.php  and everything else in the repo).
 *
 * Directories are left in place (just emptied), so handle_image_upload()/
 * handle_id_document_upload() in includes/helpers.php don't need to
 * recreate them on the next upload.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

$apply = in_array('--apply', $argv, true);
$include_backups = in_array('--include-backups', $argv, true);

$uploads_dir = dirname(__DIR__, 2) . '/uploads';

$targets = [
    'resident-ids'    => 'Resident photos (Resident Records)',
    'id-verification' => 'Resident self-registration gov-ID scans',
    'user-pics'       => 'Staff account profile pictures',
    'official-pics'   => 'Officials & Staff record photos',
    'announcements'   => 'Announcement images',
];
if ($include_backups) {
    $targets['backups'] = 'Backup & Restore dumps (.sql / .sql.enc)';
}

echo "=====================================================================\n";
echo " Barangay RMS  clear uploads\n";
echo "=====================================================================\n";
echo " Mode: " . ($apply ? 'APPLY (files will be deleted)' : 'dry run') . "\n";
echo " Backups: " . ($include_backups ? 'INCLUDED' : 'excluded (pass --include-backups to include)') . "\n";
echo "=====================================================================\n\n";

$total_deleted = 0;
$total_failed = 0;

foreach ($targets as $sub_dir => $label) {
    $dir = $uploads_dir . '/' . $sub_dir;
    if (!is_dir($dir)) {
        echo "[{$sub_dir}] {$label}  folder doesn't exist yet, nothing to do.\n";
        continue;
    }

    $files = array_filter(
        scandir($dir) ?: [],
        fn(string $name): bool => $name !== '.' && $name !== '..' && $name !== '.htaccess' && is_file($dir . '/' . $name)
    );

    if (empty($files)) {
        echo "[{$sub_dir}] {$label}  already empty.\n";
        continue;
    }

    echo "[{$sub_dir}] {$label}  " . count($files) . " file(s)";

    if (!$apply) {
        echo " (dry run, not deleted)\n";
        continue;
    }

    $deleted = 0;
    $failed = 0;
    foreach ($files as $name) {
        if (@unlink($dir . '/' . $name)) {
            $deleted++;
        } else {
            $failed++;
        }
    }
    echo "  deleted {$deleted}" . ($failed > 0 ? ", FAILED to delete {$failed}" : '') . ".\n";
    $total_deleted += $deleted;
    $total_failed += $failed;
}

echo "\n=====================================================================\n";
if (!$apply) {
    echo " Dry run  no files were deleted. Re-run with --apply to actually delete.\n";
} else {
    echo " Done. Deleted {$total_deleted} file(s)" . ($total_failed > 0 ? ", {$total_failed} FAILED (check permissions)" : '') . ".\n";
    if (!$include_backups) {
        echo " uploads/backups/ was left untouched  pass --include-backups to also clear it.\n";
    }
}
echo "=====================================================================\n";

exit($total_failed > 0 ? 1 : 0);
