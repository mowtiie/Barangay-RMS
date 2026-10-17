<?php
/**
 * Settings > Sitios: the barangay's list of sitios (includes/sitios.php). Every sitio field in the
 * system offers this list. One permission, barangay_settings.edit (Chairman + Secretary). Writes go
 * through controller.php.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('barangay_settings.edit');

$rows = sitio_rows($pdo);
$active = array_filter($rows, static fn ($r) => $r['archive'] === null);
$message = get_message();
$flash = get_form_errors();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sitios | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .sitio-add { display: flex; gap: .6rem; flex-wrap: wrap; align-items: flex-end; max-width: 560px; margin-bottom: 1.25rem; }
        .sitio-add .form-group { flex: 1 1 220px; margin: 0; }
        .sitio-rename { display: flex; gap: .4rem; flex-wrap: wrap; }
        .sitio-rename input { min-width: 9rem; flex: 1 1 9rem; }
        .sitio-actions { display: flex; gap: .5rem; flex-wrap: wrap; align-items: center; }
        .sitio-off td { opacity: .6; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('sitios'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Sitios</h1>
                    <p class="text-muted">The barangay's sitios. Forms offer this list as a drop-down, so everyone spells them the same way.
                        There are <?= count($active) ?> in the list.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if ($flash['errors']): ?>
                    <div class="alert alert-error"><ul><?php foreach ($flash['errors'] as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <form method="post" action="controller.php?action=add" class="sitio-add">
                    <?= csrf_input() ?>
                    <div class="form-group">
                        <label for="name">Add a sitio</label>
                        <input type="text" id="name" name="name" class="form-input" maxlength="50" required placeholder="e.g. Sitio Aplaya" value="<?= esc($flash['old']['name'] ?? '') ?>">
                    </div>
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th scope="col">Sitio</th>
                                <th scope="col">Households</th>
                                <th scope="col">Residents</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$rows): ?>
                                <tr><td colspan="4" class="text-center">No sitios yet. Add the barangay's sitios above; until then forms accept any text.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $r): ?>
                                <?php $off = $r['archive'] !== null; ?>
                                <tr class="<?= $off ? 'sitio-off' : '' ?>">
                                    <td><?= esc($r['name']) ?><?= $off ? ' <span class="text-muted">(hidden)</span>' : '' ?></td>
                                    <td><?= (int) $r['households'] ?></td>
                                    <td><?= (int) $r['residents'] ?></td>
                                    <td>
                                        <div class="sitio-actions">
                                            <?php if (!$off): ?>
                                                <form method="post" action="controller.php?action=rename&amp;id=<?= (int) $r['id'] ?>" class="sitio-rename" data-warn-unsaved>
                                                    <?= csrf_input() ?>
                                                    <input type="text" name="name" class="form-input" maxlength="50" required aria-label="New name for <?= esc($r['name']) ?>" value="<?= esc($r['name']) ?>">
                                                    <button type="submit" class="btn btn-secondary" data-confirm="Rename this sitio? Records already using it are updated to the new name.">Rename</button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="post" action="controller.php?action=<?= $off ? 'restore' : 'archive' ?>&amp;id=<?= (int) $r['id'] ?>">
                                                <?= csrf_input() ?>
                                                <button type="submit" class="btn btn-secondary"
                                                    <?= !$off ? 'data-confirm="Hide this sitio from the drop-downs? Records that already use it keep it."' : '' ?>>
                                                    <?= $off ? 'Show again' : 'Hide' ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="text-muted"><small>Renaming a sitio updates every household, resident and official that uses it. A sitio that people still live in cannot be hidden; move them first.</small></p>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
