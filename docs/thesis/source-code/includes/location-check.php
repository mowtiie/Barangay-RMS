<?php
const LOCATION_BOUNDARY_FILE = __DIR__ . '/../assets/data/balibago-boundary.geojson';
const LOCATION_BOUNDARY_URL_PATH = '/assets/data/balibago-boundary.geojson';

const GPS_MAX_ACCURACY_M = 500;

function location_boundary(): ?array
{
    static $ring = false;
    if ($ring !== false) {
        return $ring;
    }
    $ring = null;
    $json = is_readable(LOCATION_BOUNDARY_FILE) ? json_decode((string) file_get_contents(LOCATION_BOUNDARY_FILE), true) : null;
    $coords = $json['geometry']['coordinates'][0] ?? null;
    if (is_array($coords) && count($coords) >= 4) {
        $ring = $coords;
    }
    return $ring;
}

function location_point_in_ring(float $lat, float $lng, array $ring): bool
{
    $inside = false;
    $n = count($ring);
    for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
        [$xi, $yi] = $ring[$i];
        [$xj, $yj] = $ring[$j];
        if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
            $inside = !$inside;
        }
    }
    return $inside;
}

function location_distance_to_edge_m(float $lat, float $lng, array $ring): float
{
    $m_per_deg_lat = 111320.0;
    $m_per_deg_lng = 111320.0 * cos(deg2rad($lat));
    $best = INF;
    $n = count($ring);
    for ($i = 0; $i < $n - 1; $i++) {
        $ax = ($ring[$i][0] - $lng) * $m_per_deg_lng;
        $ay = ($ring[$i][1] - $lat) * $m_per_deg_lat;
        $bx = ($ring[$i + 1][0] - $lng) * $m_per_deg_lng;
        $by = ($ring[$i + 1][1] - $lat) * $m_per_deg_lat;
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $len2 = $dx * $dx + $dy * $dy;
        $t = $len2 > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $len2)) : 0.0;
        $best = min($best, hypot($ax + $t * $dx, $ay + $t * $dy));
    }
    return $best;
}

function location_in_boundary(float $lat, float $lng): ?int
{
    $ring = location_boundary();
    return $ring === null ? null : (int) location_point_in_ring($lat, $lng, $ring);
}

function location_assessment(?string $lat, ?string $lng, ?int $accuracy_m, ?int $in_boundary): ?array
{
    if ($lat === null || $lng === null) {
        return null;
    }
    $ring = location_boundary();
    if ($in_boundary === null && $ring !== null) {

        $in_boundary = (int) location_point_in_ring((float) $lat, (float) $lng, $ring);
    }
    $acc = $accuracy_m !== null ? '±' . number_format($accuracy_m) . ' m' : 'accuracy not recorded';

    if ($in_boundary === null) {
        return ['key' => 'unchecked', 'label' => 'Not checked', 'detail' => $acc];
    }
    if ($in_boundary === 1) {
        return ['key' => 'inside', 'label' => 'Inside Balibago, Lian', 'detail' => $acc];
    }

    $edge_m = location_distance_to_edge_m((float) $lat, (float) $lng, $ring);
    $edge = $edge_m < 1000 ? number_format($edge_m) . ' m' : number_format($edge_m / 1000, 1) . ' km';

    $near = $edge_m <= max(200, (int) $accuracy_m);
    return [
        'key'    => $near ? 'near' : 'outside',
        'label'  => $near ? 'Near the boundary' : 'Outside Balibago, Lian',
        'detail' => $edge . ' outside the boundary, ' . $acc,
    ];
}

function location_badge(array $a): string
{
    $color = ['inside' => '--color-success', 'near' => '--color-warning', 'outside' => '--color-danger', 'unchecked' => '--color-text-light'][$a['key']];
    return '<span class="badge" style="background-color: var(' . $color . ');">' . esc($a['label']) . '</span>';
}

function location_map_assets(): string
{
    $b = esc(BASE_URL);
    return '<link rel="stylesheet" href="' . $b . '/assets/vendor/leaflet/leaflet.css">' . "\n"
        . '<script src="' . $b . '/assets/vendor/leaflet/leaflet.js" defer></script>' . "\n"
        . '<script src="' . $b . '/assets/js/location-map.js" defer></script>' . "\n";
}
