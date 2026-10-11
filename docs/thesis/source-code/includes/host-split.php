<?php

function host_split_enforce(string $staffHost): void
{
    $staffHost = strtolower(trim($staffHost));
    if ($staffHost === '' || PHP_SAPI === 'cli') {
        return;
    }

    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (BASE_URL !== '' && str_starts_with($path, BASE_URL)) {
        $path = substr($path, strlen(BASE_URL));
    }
    $path = '/' . ltrim($path, '/');

    $is_admin = str_starts_with($path, '/modules/admin/');
    $is_entry = in_array($path, ['/', '/index.php', '/staff', '/staff.php'], true);

    if ($host === $staffHost) {
        if ($is_admin || $path === '/404.php') {
            return;
        }
        if ($is_entry) {
            header('Location: ' . BASE_URL . '/modules/admin/login.php', true, 302);
            exit;
        }
    } elseif (!$is_admin && $path !== '/staff' && $path !== '/staff.php') {
        return;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not found.';
    exit;
}
