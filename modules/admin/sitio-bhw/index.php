<?php
/**
 * Census > Sitio Health Workers: which Health Worker covers each sitio. Everyone with sitio_bhw.view
 * can read it; only the Head BHW sees the controls. Writes go through controller.php.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('sitio_bhw.view');

$is_head = is_head_bhw($pdo, (int) $_SESSION['user_id']);
$rows = sitio_bhw_rows($pdo);
$choices = sitio_bhw_choices($pdo);
$can_pick_head = has_permission('sitio_bhw.head');
$head = $pdo->prepare(
    'SELECT u.id FROM users u JOIN user_access a ON a.id = u.user_access
     WHERE u.is_head_bhw = 1 AND u.archive IS NULL AND a.access_name = ?'
);
$head->execute([ROLE_BHW]);
$head_id = (int) $head->fetchColumn();
$unassigned = count(array_filter($rows, static fn ($r) => $r['bhw_user_id'] === null));
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sitio Health Workers | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .sb-assign { display: flex; gap: .4rem; flex-wrap: wrap; }
        .sb-head { margin-bottom: 1rem; }
        .sb-assign { align-items: center; }
        .sb-assign select { min-width: 12rem; flex: 1 1 12rem; min-height: 44px; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('sitio_bhw'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Sitio Health Workers</h1>
                    <p class="text-muted">Each sitio has one Health Worker. Their households come up as "Mine" in Census Rounds field work
                        and they can open those residents. <?= $is_head ? 'You are the Head BHW, so you choose who covers each sitio.' : 'Only the Head BHW changes this list.' ?></p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= esc($message['type'] === 'error' ? 'error' : ($message['type'] === 'success' ? 'success' : 'info')) ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if ($can_pick_head || $head_id): ?>
                    <div class="sb-head">
                        <?php if ($can_pick_head): ?>
                            <form method="post" action="controller.php?action=head" class="sb-assign">
                                <?= csrf_input() ?>
                                <label for="head_user_id"><strong>Head BHW</strong></label>
                                <select id="head_user_id" name="head_user_id" class="form-select">
                                    <option value="">-- Nobody --</option>
                                    <?php foreach ($choices as $uid => $name): ?>
                                        <option value="<?= (int) $uid ?>" <?= $head_id === $uid ? 'selected' : '' ?>><?= esc($name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-secondary" data-confirm-label="Change Head BHW" data-confirm-title="Change the Head BHW" data-confirm="Change the Head BHW? The new Head BHW can assign and reassign sitio health workers.">Save</button>
                            </form>
                            <p class="text-muted"><small>The Head BHW assigns a Health Worker to each sitio. Only you choose who that is.</small></p>
                        <?php else: ?>
                            <p><strong>Head BHW:</strong> <?= esc($choices[$head_id] ?? '') ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($rows && !$head_id): ?>
                    <div class="alert alert-info">There is no Head BHW yet, so nobody can assign the sitios. The Chairman chooses one above.</div>
                <?php endif; ?>
                <?php if ($rows && $unassigned > 0): ?>
                    <div class="alert alert-info"><?= $unassigned ?> sitio<?= $unassigned === 1 ? ' has' : 's have' ?> no Health Worker yet.</div>
                <?php endif; ?>

                <?php if ($is_head && $rows): ?>
                    <form method="post" action="controller.php?action=assign" data-warn-unsaved>
                        <?= csrf_input() ?>
                        <div class="form-actions"><button type="submit" class="btn btn-primary">Save changes</button></div>
                <?php endif; ?>
                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th scope="col">Sitio</th>
                                <th scope="col">Households</th>
                                <th scope="col">Health Worker</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$rows): ?>
                                <tr><td colspan="3" class="text-center">No sitios yet. The Chairman or Secretary adds them under Settings, Sitios.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><?= esc($r['name']) ?></td>
                                    <td><?= (int) $r['households'] ?></td>
                                    <td>
                                        <?php if ($is_head): ?>
                                                <select name="bhw[<?= (int) $r['id'] ?>]" class="form-select" aria-label="Health Worker for <?= esc($r['name']) ?>">
                                                    <option value="">-- Nobody --</option>
                                                    <?php foreach ($choices as $uid => $name): ?>
                                                        <option value="<?= (int) $uid ?>" <?= (int) $r['bhw_user_id'] === $uid ? 'selected' : '' ?>><?= esc($name) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                        <?php else: ?>
                                            <?= $r['bhw_name'] !== null ? esc($r['bhw_name']) : '<span class="text-muted">Nobody yet</span>' ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($is_head && $rows): ?>
                        <div class="form-actions"><button type="submit" class="btn btn-primary">Save changes</button></div>
                    </form>
                <?php endif; ?>
                <?php if ($is_head && !$choices): ?>
                    <p class="text-muted"><small>No Health Worker accounts exist yet. The System Administrator adds them under Staff Accounts.</small></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
