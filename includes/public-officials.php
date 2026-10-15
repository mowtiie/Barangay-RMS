<?php
/**
 * The elected officials and secretary/treasurer shown on the public About section. Read from Barangay
 * Employee Records (officials_staffs): active, in term, and only positions that are public offices.
 * Other staff (tanod, utility, etc.) never appear. Name, position and photo only (RA 10173: nothing
 * else on the record leaves the staff side).
 */

const PUBLIC_OFFICIAL_RANKS = [
    1 => '/\b(punong barangay|barangay captain|captain|chairman|chairperson of the barangay)\b/i',
    2 => '/\b(kagawad|konsehal|councilor|councillor)\b/i',
    3 => '/\b(sk|sangguniang kabataan)\b.*\bchair/i',
    4 => '/\bsecretary\b/i',
    5 => '/\btreasurer\b/i',
];

/** Rank 1..5 of a position text, or 0 when it is not a public office. SK first so "SK Chairperson" is not read as the Captain. */
function public_official_rank(string $position): int
{
    if (preg_match(PUBLIC_OFFICIAL_RANKS[3], $position)) {
        return 3;
    }
    if (preg_match('/\b(sk|sangguniang kabataan)\b/i', $position)) {
        return 0; // other SK members are not listed
    }
    foreach (PUBLIC_OFFICIAL_RANKS as $rank => $re) {
        if (preg_match($re, $position)) {
            return $rank;
        }
    }
    return 0;
}

/**
 * @return array<int, array{name: string, position: string, image: ?string, rank: int}>
 */
function public_officials(PDO $pdo): array
{
    $rows = $pdo->query(
        'SELECT firstname, midname, lastname, position, image
           FROM officials_staffs
          WHERE archive IS NULL AND status = 1
            AND (end_term IS NULL OR end_term = 0 OR end_term >= YEAR(CURDATE()))
          ORDER BY lastname, firstname'
    )->fetchAll();

    $out = [];
    foreach ($rows as $r) {
        $rank = public_official_rank((string) $r['position']);
        if ($rank === 0) {
            continue;
        }
        $image = (string) ($r['image'] ?? '');
        $out[] = [
            'name'     => trim($r['firstname'] . ' ' . ($r['midname'] !== null && $r['midname'] !== '' ? mb_substr($r['midname'], 0, 1) . '. ' : '') . $r['lastname']),
            'position' => (string) $r['position'],
            'image'    => $image !== '' && !str_contains($image, '..') && str_starts_with($image, 'official-pics/') ? $image : null,
            'rank'     => $rank,
        ];
    }
    usort($out, static fn (array $a, array $b) => $a['rank'] <=> $b['rank']);
    return $out;
}
