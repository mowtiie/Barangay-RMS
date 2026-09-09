<?php
/**
 * =====================================================================
 * 404 — PAGE NOT FOUND — 404.php
 * =====================================================================
 * Site-wide "not found" page, wired in via .htaccess's ErrorDocument 404
 * directive so it covers EVERY missing URL — mistyped links and any
 * sidebar link that points at a page not built yet.
 *
 * Deliberately public: reachable whether or not anyone is logged in
 * (a broken link can happen to a resident, staff, or a guest), so this
 * does NOT use require_role()/require_login(). It only reads $_SESSION
 * to decide which "go back" link makes sense.
 * =====================================================================
 */

require_once __DIR__ . '/includes/init.php';

http_response_code(404);

$is_resident = IS_LOGGED_IN && ($_SESSION['user_access'] ?? null) === ROLE_RESIDENT;
$is_staff = IS_LOGGED_IN && !$is_resident;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Page Not Found — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
        }
        .error-card {
            background: var(--color-white);
            padding: var(--spacing-48);
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-lg);
            max-width: 480px;
            width: 100%;
            text-align: center;
        }
        .error-code {
            font-size: 72px;
            font-weight: var(--font-weight-bold);
            color: var(--color-primary);
            line-height: 1;
            margin-bottom: var(--spacing-8);
        }
        .error-actions {
            display: flex;
            gap: var(--spacing-16);
            justify-content: center;
            margin-top: var(--spacing-24);
            flex-wrap: wrap;
        }
    </style>
</head>
<body>
    <div class="error-card">
        <div class="error-code">404</div>
        <h1>Page Not Found</h1>
        <p class="text-muted">
            The page you're looking for doesn't exist, may have moved, or
            the link is mistyped. If you followed a link from within the
            system, that feature may still be under development.
        </p>
        <div class="error-actions">
            <?php if ($is_staff): ?>
                <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-primary">Back to the admin panel</a>
            <?php elseif ($is_resident): ?>
                <a href="<?= esc(BASE_URL) ?>/modules/resident/index.php" class="btn btn-primary">Back to Home</a>
            <?php else: ?>
                <a href="<?= esc(BASE_URL) ?>/modules/resident/index.php" class="btn btn-primary">Resident Portal</a>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php" class="btn btn-secondary">Staff Login</a>
            <?php endif; ?>
        </div>
    </div>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
