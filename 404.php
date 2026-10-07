<?php
/**
 * =====================================================================
 * 404  PAGE NOT FOUND  404.php
 * =====================================================================
 * Site-wide "not found" page, wired in via .htaccess's ErrorDocument 404
 * directive so it covers EVERY missing URL  mistyped links and any
 * sidebar link that points at a page not built yet.
 *
 * Deliberately public: reachable whether or not anyone is logged in
 * (a broken link can happen to a resident, staff, or a guest), so this
 * does NOT use require_role()/require_login(). It only reads $_SESSION
 * to decide which links make sense.
 *
 * 2026-10 revamp: barangay-branded card that follows the light/dark
 * theme tokens, shows the address that wasn't found, and offers a
 * "Go back" plus links that fit who is looking. Guests get the portal
 * and the resident login only: the staff login is not linked here (it is
 * linked from the resident login modal; staff also use /staff).
 * =====================================================================
 */

require_once __DIR__ . '/includes/init.php';

http_response_code(404);

$is_resident = IS_LOGGED_IN && ($_SESSION['user_access'] ?? null) === ROLE_RESIDENT;
$is_staff = IS_LOGGED_IN && !$is_resident;
$portal = BASE_URL . '/modules/resident';

// The address that wasn't found, without the query string, shortened.
$requested = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if (mb_strlen($requested) > 80) {
    $requested = mb_substr($requested, 0, 77) . '...';
}

if ($is_staff) {
    $primary = ['href' => admin_landing_url(), 'label' => 'Back to the admin panel'];
    $links = [];
} else {
    $primary = ['href' => $portal . '/index.php', 'label' => 'Go to the Home page'];
    $links = [
        ['href' => $portal . '/services.php', 'label' => 'Services', 'desc' => 'Request documents, reserve the court', 'icon' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h6"/>'],
        ['href' => $portal . '/announcements.php', 'label' => 'Announcements', 'desc' => 'Latest news from the barangay', 'icon' => '<path d="M3 11l18-5v12L3 13v-2z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>'],
        ['href' => $portal . '/about.php', 'label' => 'About', 'desc' => 'Contact details and office hours', 'icon' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>'],
    ];
    if (!$is_resident) {
        $links[] = ['href' => $portal . '/login.php', 'label' => 'Log in', 'desc' => 'Resident account', 'icon' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5M15 12H3"/>'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Page Not Found | <?= esc(BARANGAY_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= esc(BASE_URL) ?>/assets/images/icons/icon-192.png">
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        body {
            min-height: 100vh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: var(--spacing-24) var(--spacing-16);
            box-sizing: border-box;
            background:
                radial-gradient(circle at 15% 10%, color-mix(in srgb, var(--color-primary-light) 14%, transparent), transparent 45%),
                radial-gradient(circle at 85% 90%, color-mix(in srgb, var(--color-success) 10%, transparent), transparent 45%),
                var(--color-bg);
        }
        .nf {
            width: 100%;
            max-width: 560px;
            background: var(--color-surface);
            border: 1px solid var(--color-border);
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
            overflow: hidden;
        }
        .nf-brand {
            display: flex;
            align-items: center;
            gap: var(--spacing-12);
            padding: var(--spacing-16) var(--spacing-24);
            background: var(--color-primary);
            color: var(--color-white);
            text-decoration: none;
        }
        .nf-emblem {
            flex: none;
            width: 38px;
            height: 38px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: var(--color-white);
            color: #1e3a8a;
        }
        .nf-emblem svg { width: 22px; height: 22px; }
        .nf-brand-text strong { display: block; font-size: var(--font-size-base); }
        .nf-brand-text span { display: block; font-size: var(--font-size-small); opacity: 0.8; }
        .nf-body { padding: var(--spacing-32) var(--spacing-32) var(--spacing-24); text-align: center; }
        .nf-art { width: 132px; height: auto; margin: 0 auto var(--spacing-8); display: block; color: var(--color-accent); }
        .nf-body .nf-code {
            font-size: 64px;
            font-weight: 800;
            letter-spacing: 0.04em;
            line-height: 1;
            color: var(--color-accent-strong);
            margin: 0 auto var(--spacing-8);
        }
        .nf-body h1 { font-size: var(--font-size-xl); margin: 0 0 var(--spacing-8); }
        .nf-body p { color: var(--color-text-light); margin: 0 auto; max-width: 420px; line-height: 1.6; }
        .nf-path {
            display: inline-block;
            max-width: 100%;
            margin-top: var(--spacing-16);
            padding: var(--spacing-4) var(--spacing-12);
            border: 1px dashed var(--color-border);
            border-radius: 999px;
            font-family: ui-monospace, Consolas, monospace;
            font-size: var(--font-size-small);
            color: var(--color-text-light);
            overflow-wrap: anywhere;
        }
        .nf-actions {
            display: flex;
            gap: var(--spacing-12);
            justify-content: center;
            flex-wrap: wrap;
            margin-top: var(--spacing-24);
        }
        .nf-links {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: var(--spacing-8);
            padding: var(--spacing-16) var(--spacing-24) var(--spacing-24);
            border-top: 1px solid var(--color-border);
            margin: 0;
            list-style: none;
        }
        .nf-links--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .nf-links-title {
            grid-column: 1 / -1;
            font-size: var(--font-size-small);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--color-text-light);
            margin-bottom: var(--spacing-4);
        }
        .nf-links a {
            display: flex;
            align-items: flex-start;
            gap: var(--spacing-12);
            padding: var(--spacing-12);
            border: 1px solid var(--color-border);
            border-radius: var(--border-radius-lg);
            color: var(--color-text);
            text-decoration: none;
            transition: border-color 0.15s, background-color 0.15s;
            height: 100%;
            box-sizing: border-box;
        }
        .nf-links a:hover { border-color: var(--color-accent); background: var(--color-backlink-hover-bg); }
        .nf-links svg { flex: none; width: 20px; height: 20px; color: var(--color-accent); margin-top: 2px; }
        .nf-links strong { display: block; font-size: var(--font-size-base); }
        .nf-links small { display: block; color: var(--color-text-light); font-size: var(--font-size-small); }
        @media (max-width: 480px) {
            .nf-body { padding: var(--spacing-24) var(--spacing-16) var(--spacing-16); }
            .nf-body .nf-code { font-size: 52px; }
            .nf-links { grid-template-columns: 1fr; padding: var(--spacing-16); }
            .nf-actions .btn { flex: 1 1 100%; }
        }
    </style>
</head>
<body>
    <main class="nf">
        <a class="nf-brand" href="<?= esc($is_staff ? admin_landing_url() : $portal . '/index.php') ?>">
            <span class="nf-emblem" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M4 10h16M12 3l8 5H4z"/><path d="M6 10v8M10 10v8M14 10v8M18 10v8"/></svg>
            </span>
            <div class="nf-brand-text">
                <strong>Barangay Balibago</strong>
                <span>Lian, Batangas</span>
            </div>
        </a>

        <div class="nf-body">
            <svg class="nf-art" viewBox="0 0 120 80" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M60 78V14"/>
                <path d="M60 18h38l10 9-10 9H60z" fill="currentColor" fill-opacity="0.12"/>
                <path d="M60 42H24l-10 9 10 9h36z" fill="currentColor" fill-opacity="0.12"/>
                <path d="M74 27h20M30 51h20" stroke-opacity="0.6"/>
                <path d="M40 78h40" />
                <circle cx="60" cy="10" r="4"/>
            </svg>
            <p class="nf-code">404</p>
            <h1>We couldn't find that page</h1>
            <p>The link may be mistyped, or the page may have moved or been removed.</p>
            <?php if ($requested !== ''): ?>
                <span class="nf-path" title="The address you tried"><?= esc($requested) ?></span>
            <?php endif; ?>

            <div class="nf-actions">
                <a href="<?= esc($primary['href']) ?>" class="btn btn-primary"><?= esc($primary['label']) ?></a>
                <button type="button" class="btn btn-secondary" id="nf-back" hidden>Go back</button>
            </div>
        </div>

        <?php if ($links): ?>
            <ul class="nf-links<?= count($links) === 3 ? ' nf-links--3' : '' ?>">
                <li class="nf-links-title">Or try one of these</li>
                <?php foreach ($links as $l): ?>
                    <li>
                        <a href="<?= esc($l['href']) ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $l['icon'] ?></svg>
                            <span><strong><?= esc($l['label']) ?></strong><small><?= esc($l['desc']) ?></small></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </main>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <script>
        // "Go back" only when there's a page in this tab's history to go to.
        (function () {
            var back = document.getElementById('nf-back');
            if (back && window.history.length > 1) {
                back.hidden = false;
                back.addEventListener('click', function () { window.history.back(); });
            }
        })();
    </script>
</body>
</html>
