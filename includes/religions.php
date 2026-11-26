<?php
/**
 * The religion drop-down list (table religions, edited under Settings > Religions; docs/plans/RELIGION_SETTINGS_PLAN.md).
 * RELIGIONS is defined from it on every request. If the table is missing (a database not yet migrated) the default list is used.
 */

const RELIGION_DEFAULTS = [
    'Roman Catholic', 'Iglesia ni Cristo', 'Islam', 'Born Again Christian', 'Aglipayan', 'Seventh-day Adventist',
    'Baptist', 'Jehovah\'s Witnesses', 'Latter-day Saints', 'None',
];

/** Active religions in display order. @return string[] */
function religion_labels(PDO $pdo): array
{
    try {
        $labels = $pdo->query('SELECT label FROM religions WHERE archive IS NULL ORDER BY sort_order, label')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return RELIGION_DEFAULTS;
    }
    return $labels ?: RELIGION_DEFAULTS;
}

/** Renames a religion wherever it is stored: residents, employees and waiting census submissions. */
function religion_rename_everywhere(PDO $pdo, string $old, string $new): void
{
    foreach (['resident_records', 'officials_staffs'] as $table) {
        $pdo->prepare("UPDATE $table SET religion = ? WHERE religion = ?")->execute([$new, $old]);
    }
    $pdo->prepare(
        "UPDATE survey_submissions SET submitted_data = JSON_SET(submitted_data, '$.religion', ?)
         WHERE JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.religion')) = ?"
    )->execute([$new, $old]);
}

if (!defined('RELIGIONS')) {
    define('RELIGIONS', religion_labels($pdo));
}
