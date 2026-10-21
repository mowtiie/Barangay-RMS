<?php

require_once __DIR__ . '/sitios.php';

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

function staff_covers_household(PDO $pdo, int $user_id, array $household): bool
{
    $coverage = sitio_coverage($pdo);
    if (!$coverage) {
        return true;
    }
    $owner = coverage_owner($coverage, $household);
    return $owner !== null && (int) $owner['user_id'] === $user_id;
}
