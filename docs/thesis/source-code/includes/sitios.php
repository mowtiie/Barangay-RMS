<?php

function sitio_names(PDO $pdo): array
{
    static $cache = null;
    if ($cache === null) {
        try {
            $cache = $pdo->query('SELECT name FROM sitios WHERE archive IS NULL ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            $cache = [];
        }
    }
    return $cache;
}

function sitio_resolve(PDO $pdo, $raw, ?string $current = null): array
{
    $value = trim((string) $raw);
    if ($value === '') {
        return [null, null];
    }
    $names = sitio_names($pdo);
    if (!$names) {
        return [$value, null];
    }
    foreach ($names as $name) {
        if (mb_strtolower($name) === mb_strtolower($value)) {
            return [$name, null];
        }
    }
    if ($current !== null && $current !== '' && mb_strtolower(trim($current)) === mb_strtolower($value)) {
        return [$value, null];
    }
    return [null, 'Please choose a sitio from the list. If it is missing, ask the Chairman or Secretary to add it under Settings, Sitios.'];
}

function render_sitio_field(PDO $pdo, string $id, string $name, ?string $selected, string $class = 'form-select', string $extra = ''): void
{
    $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $names = sitio_names($pdo);
    $selected = $selected === null ? '' : trim($selected);

    if (!$names) {
        echo '<input type="text" id="' . $e($id) . '" name="' . $e($name) . '" maxlength="50" class="form-input" value="' . $e($selected) . '" ' . $extra . '>';
        return;
    }

    echo '<select id="' . $e($id) . '" name="' . $e($name) . '" class="' . $e($class) . '" ' . $extra . '>';
    echo '<option value="">-- Select a sitio --</option>';
    $found = false;
    foreach ($names as $n) {
        $is = $selected !== '' && mb_strtolower($n) === mb_strtolower($selected);
        $found = $found || $is;
        echo '<option value="' . $e($n) . '"' . ($is ? ' selected' : '') . '>' . $e($n) . '</option>';
    }
    if ($selected !== '' && !$found) {
        echo '<option value="' . $e($selected) . '" selected>' . $e($selected) . ' (not in the list)</option>';
    }
    echo '</select>';
}

function sitio_rows(PDO $pdo): array
{
    return $pdo->query(
        "SELECT s.id, s.name, s.archive,
                (SELECT COUNT(*) FROM households h WHERE h.sitio = s.name AND h.archive IS NULL) AS households,
                (SELECT COUNT(*) FROM resident_records r WHERE r.sitio = s.name AND r.archive IS NULL AND r.residency_status = 'Active') AS residents
         FROM sitios s
         ORDER BY s.archive IS NOT NULL, s.name"
    )->fetchAll();
}

function sitio_name_error(string $name): ?string
{
    if (mb_strlen($name) < 3 || mb_strlen($name) > 50) {
        return 'Please enter a sitio name between 3 and 50 characters, for example "Sitio Aplaya".';
    }
    if (!preg_match('/^[\p{L}\p{N} .\'\-]+$/u', $name)) {
        return 'A sitio name can use letters, numbers, spaces, periods, apostrophes and hyphens only.';
    }
    return null;
}
