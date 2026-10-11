<?php
/**
 * Deletes every UPLOADED FILE under /uploads/ (resident photos, gov-ID scans, profile pictures,
 * announcement images and, with --include-backups, the Backup & Restore dumps). The companion to
 * setup-database.php --drop for a full fresh-start reset, since records reference these files by path.
 * Dry run by default; --apply deletes.
 * RA 10173: resident-ids/ and id-verification/ hold real ID scans, so this exists so such data CAN be
 * purged, but --apply is irreversible. Only run it on a demo or no-longer-live deployment.
 * Never touched: each folder's own .htaccess (the deny-all / no-script-execution protection);
 * directories (left in place, emptied, so the upload helpers need not recreate them); anything outside
 * /uploads/; and uploads/backups/ unless --include-backups is passed, since deleting it destroys your
 * recovery history.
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
    'official-pics'   => 'Barangay Employee record photos',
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
