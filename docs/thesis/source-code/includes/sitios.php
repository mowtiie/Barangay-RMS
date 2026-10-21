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

function is_head_bhw(PDO $pdo, int $user_id): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM users u JOIN user_access a ON a.id = u.user_access
             WHERE u.id = ? AND u.is_head_bhw = 1 AND u.archive IS NULL AND a.access_name = ?'
        );
        $stmt->execute([$user_id, ROLE_BHW]);
        return (bool) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return false;
    }
}

function require_head_bhw(PDO $pdo): void
{
    if (!is_head_bhw($pdo, (int) ($_SESSION['user_id'] ?? 0))) {
        http_response_code(403);
        die('Only the Head BHW can do this.');
    }
}

function sitio_bhw_choices(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT u.id, CONCAT_WS(' ', u.fname, u.lname) AS name
         FROM users u JOIN user_access a ON a.id = u.user_access
         WHERE u.archive IS NULL AND a.access_name = ?
         ORDER BY u.lname, u.fname"
    );
    $stmt->execute([ROLE_BHW]);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(int) $row['id']] = $row['name'];
    }
    return $out;
}

function sitio_bhw_rows(PDO $pdo): array
{
    try {
        return $pdo->query(
            "SELECT s.id, s.name, s.bhw_user_id, CONCAT_WS(' ', u.fname, u.lname) AS bhw_name,
                    (SELECT COUNT(*) FROM households h WHERE h.sitio = s.name AND h.archive IS NULL) AS households
             FROM sitios s LEFT JOIN users u ON u.id = s.bhw_user_id AND u.archive IS NULL
             WHERE s.archive IS NULL
             ORDER BY s.name"
        )->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function sitio_coverage(PDO $pdo): array
{
    try {
        return $pdo->query(
            "SELECT s.id, s.bhw_user_id AS user_id, s.name AS sitio, CONCAT_WS(' ', u.fname, u.lname) AS name,
                    u.fname AS first_name, u.mname AS middle_name, u.lname AS last_name
             FROM sitios s JOIN users u ON u.id = s.bhw_user_id AND u.archive IS NULL
             WHERE s.archive IS NULL"
        )->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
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
