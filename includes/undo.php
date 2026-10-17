<?php
/**
 * "Undo" for archive actions. The controller stores what it archived in the session (never in the
 * request), the next admin page renders a hidden form, and ui.js shows it as the Undo button of the
 * toast. The table, permission and ids all come from the session, so a request cannot choose them.
 */

const UNDO_WINDOW_SECONDS = 120;

function undo_offer(string $table, array $ids, string $permission, string $noun, string $return_url): void
{
    $_SESSION['undo'] = [
        'token'      => bin2hex(random_bytes(16)),
        'table'      => $table,
        'ids'        => array_map('intval', $ids),
        'permission' => $permission,
        'noun'       => $noun,
        'url'        => $return_url,
        'expires'    => time() + UNDO_WINDOW_SECONDS,
        'shown'      => false,
    ];
}

/** Echoes the hidden Undo form once, on the first page after the archive. */
function render_undo_offer(): void
{
    $u = $_SESSION['undo'] ?? null;
    if (!$u || $u['shown'] || $u['expires'] < time()) {
        return;
    }
    $_SESSION['undo']['shown'] = true;
    $n = count($u['ids']);
    ?>
    <form id="undo-offer" method="post" action="<?= esc(BASE_URL) ?>/modules/admin/undo.php" hidden
          data-message="<?= esc($n . ' ' . $u['noun'] . ($n === 1 ? '' : 's') . ' archived.') ?>">
        <?= csrf_input() ?>
        <input type="hidden" name="undo_token" value="<?= esc($u['token']) ?>">
    </form>
    <?php
}
