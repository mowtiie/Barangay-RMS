<?php
/**
 * Who covers which households: the Health Worker of the household's sitio (Sitio Health Workers, set by the Head BHW).
 * It guides, it does not block: someone can still open another person's household, with a warning.
 */

require_once __DIR__ . '/sitios.php'; // sitio_coverage(); scripts that load this file do not go through init.php

/** Which sitio's Health Worker covers this household (a row with sitio)? Null when its sitio has none. */
function coverage_owner(array $coverage, array $household): ?array
{
    $sitio = mb_strtolower(trim((string) ($household['sitio'] ?? '')));
    foreach ($coverage as $c) {
        if ($sitio !== '' && mb_strtolower(trim((string) $c['sitio'])) === $sitio) {
            return $c;
        }
    }
    return null;
}

/**
 * May this staff member open a resident of this household? Where any sitio has a Health Worker, only the households of
 * the sitios the person covers; with none assigned yet nothing narrows it (everyone sees every household).
 *
 * @param array $household a row with sitio
 */
function staff_covers_household(PDO $pdo, int $user_id, array $household): bool
{
    $coverage = sitio_coverage($pdo);
    if (!$coverage) {
        return true;
    }
    $owner = coverage_owner($coverage, $household);
    return $owner !== null && (int) $owner['user_id'] === $user_id;
}
