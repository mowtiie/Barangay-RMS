<?php
require_once __DIR__ . '/helpers.php';

require_once __DIR__ . '/permissions.php';

require_once __DIR__ . '/backup-helper.php';

require_once __DIR__ . '/data-retention.php';

require_once __DIR__ . '/payment-acknowledgement.php';

const SESSION_REVALIDATE_SECONDS = 60;

function require_login(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/modules/admin/login.php');
        exit;
    }

    if (($_SESSION['user_access'] ?? null) !== ROLE_RESIDENT) {
        revalidate_staff_session();

        global $pdo;
        maybe_run_automatic_backup($pdo, (int) $_SESSION['user_id']);

        maybe_run_data_retention($pdo);

        maybe_send_queued_emails($pdo);
    }
}

function revalidate_staff_session(): void {
    global $pdo;

    $checked_at = $_SESSION['role_checked_at'] ?? 0;
    if ((time() - $checked_at) < SESSION_REVALIDATE_SECONDS) {
        return;
    }

    $stmt = $pdo->prepare(
        'SELECT ua.access_name
         FROM users u
         JOIN user_access ua ON u.user_access = ua.id
         WHERE u.id = ? AND u.archive IS NULL'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $live_role = $stmt->fetchColumn();

    if ($live_role === false) {

        destroy_session(BASE_URL . '/modules/admin/login.php');
    }

    $_SESSION['user_access'] = $live_role;

    $_SESSION['permissions'] = session_permission_snapshot($live_role);
    $_SESSION['role_checked_at'] = time();
}

function require_role(array $allowed_roles): void {

    require_login();

    $current_role = $_SESSION['user_access'] ?? null;

    if ($current_role === null || !in_array($current_role, $allowed_roles, true)) {

        log_activity(
            (int)($_SESSION['user_id'] ?? 0),
            'Access denied: tried to reach ' . ($_SERVER['REQUEST_URI'] ?? 'an unknown page')
                . ' (role: ' . ($current_role ?? 'none') . ')'
        );

        http_response_code(403);
        die('403 Forbidden  you do not have permission to view this page.');
    }
}

function require_permission(string $key): void
{
    require_login();

    if (has_permission($key)) {
        return;
    }

    log_activity(
        (int) ($_SESSION['user_id'] ?? 0),
        'Access denied (missing "' . $key . '"): tried to reach '
            . ($_SERVER['REQUEST_URI'] ?? 'an unknown page')
            . ' (role: ' . ($_SESSION['user_access'] ?? 'none') . ')'
    );

    http_response_code(403);
    die('403 Forbidden  you do not have permission to view this page.');
}

function require_any_permission(array $keys): void
{
    require_login();

    if (has_any_permission($keys)) {
        return;
    }

    log_activity(
        (int) ($_SESSION['user_id'] ?? 0),
        'Access denied (missing any of "' . implode('", "', $keys) . '"): tried to reach '
            . ($_SERVER['REQUEST_URI'] ?? 'an unknown page')
            . ' (role: ' . ($_SESSION['user_access'] ?? 'none') . ')'
    );

    http_response_code(403);
    die('403 Forbidden  you do not have permission to view this page.');
}

function require_feature(string $flag): void
{
    if (feature_enabled($flag)) {
        return;
    }
    $_SESSION['message'] = [
        'text' => 'That service is temporarily unavailable. Please try again later or visit the barangay hall.',
        'type' => 'info',
    ];
    header('Location: ' . resident_landing_url());
    exit;
}

function require_resident_login(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/modules/resident/index.php?login=1');
        exit;
    }

    if (($_SESSION['user_access'] ?? null) !== ROLE_RESIDENT) {

        header('Location: ' . admin_landing_url());
        exit;
    }

    revalidate_resident_session();

    global $pdo;
    maybe_send_resident_emails($pdo, (int) $_SESSION['user_id']);
}

function revalidate_resident_session(): void
{
    global $pdo;

    $checked_at = $_SESSION['role_checked_at'] ?? 0;
    if ((time() - $checked_at) < SESSION_REVALIDATE_SECONDS) {
        return;
    }

    $stmt = $pdo->prepare(
        "SELECT verification_status
         FROM resident_records
         WHERE id = ? AND username IS NOT NULL AND archive IS NULL
           AND residency_status = 'Active'"
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $status = $stmt->fetchColumn();

    if ($status === false || $status !== VERIFICATION_VERIFIED) {
        destroy_session(BASE_URL . '/modules/resident/index.php?login=1');
    }

    $_SESSION['role_checked_at'] = time();
}
