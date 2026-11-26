<?php
/**
 * The civil status drop-down list (table civil_statuses, edited under Settings > Civil Statuses). CIVIL_STATUSES is defined from it on every
 * request, so every form, filter and check that already reads the constant follows the list. If the table is missing (a database not yet
 * migrated) the default list is used.
 */

const CIVIL_STATUS_DEFAULTS = ['Single', 'Married', 'Widowed', 'Separated', 'Annulled'];

/** Active civil statuses in display order. @return string[] */
function civil_status_labels(PDO $pdo): array
{
    try {
        $labels = $pdo->query('SELECT label FROM civil_statuses WHERE archive IS NULL ORDER BY sort_order, label')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return CIVIL_STATUS_DEFAULTS;
    }
    return $labels ?: CIVIL_STATUS_DEFAULTS;
}

/** Renames a civil status wherever it is stored: residents, employees, documents and waiting census submissions. */
function civil_status_rename_everywhere(PDO $pdo, string $old, string $new): void
{
    foreach (['resident_records', 'officials_staffs', 'document_request'] as $table) {
        $pdo->prepare("UPDATE $table SET civil_status = ? WHERE civil_status = ?")->execute([$new, $old]);
    }
    $pdo->prepare(
        "UPDATE survey_submissions SET submitted_data = JSON_SET(submitted_data, '$.civil_status', ?)
         WHERE JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.civil_status')) = ?"
    )->execute([$new, $old]);
}

if (!defined('CIVIL_STATUSES')) {
    define('CIVIL_STATUSES', civil_status_labels($pdo));
}
