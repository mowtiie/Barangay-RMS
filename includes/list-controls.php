<?php
/**
 * =====================================================================
 * ADMIN LIST CONTROLS — includes/list-controls.php
 * =====================================================================
 * Every admin list page (Resident Records, Households, Blotters, the
 * e-service queues, …) used to drop an Edit / Archive / View button into
 * every single table row. They now share ONE pattern instead:
 *
 *   - a checkbox in the first column of each row, plus a "select all on
 *     this page" checkbox in the header  (render_select_th / _td)
 *   - a toolbar ABOVE the table whose buttons light up by how many rows
 *     are ticked:
 *         0 selected  → only "+ Add" is active
 *         1 selected  → single-row actions (Edit, View, Review…) active
 *         2+ selected → only bulk actions (Archive / Remove) active
 *   - a bulk action opens a confirmation modal before it posts
 *
 * The behaviour is initTableSelection() in assets/js/ui.js — this file
 * only renders the markup it keys off (the data-* attributes).
 *
 * render_list_toolbar() emits: the toolbar, one hidden <form> per bulk
 * action (JS injects an <input name="ids[]"> per selected row and
 * submits it), and — once — the confirm modal.
 * =====================================================================
 */

/**
 * The header cell for the checkbox column. Goes first in the <thead> row.
 */
function render_select_th(): string
{
    return '<th class="select-col"><input type="checkbox" class="row-select-all"'
        . ' aria-label="Select every row on this page"></th>';
}

/**
 * A row's checkbox cell. Goes first in each <tbody> <tr>. $id is what a
 * single-action href's {id} token is filled with, and what a bulk
 * endpoint receives in ids[] — usually the numeric primary key, but any
 * string works (Backup & Restore keys its rows by file name).
 *
 * Pass $selectable = false to render an empty cell instead of a checkbox
 * (e.g. System Users renders no checkbox on your own account — you can't
 * archive yourself; Backup & Restore renders none for a missing file).
 */
function render_select_td(int|string $id, bool $selectable = true): string
{
    if (!$selectable) {
        return '<td class="select-col"></td>';
    }
    return '<td class="select-col"><input type="checkbox" class="row-select" value="' . esc((string) $id) . '"'
        . ' aria-label="Select this row"></td>';
}

/**
 * Render the above-table action toolbar.
 *
 * @param array $cfg {
 *   'add'    => ['label' => string, 'href' => string] | null
 *               An always-enabled primary button (usually "+ Add …").
 *   'single' => list<array{
 *                   label: string, href: string, class?: string
 *               }>
 *               Buttons enabled only when EXACTLY ONE row is selected.
 *               `href` may contain the literal token {id}; it's replaced
 *               client-side with the selected row's value, then the
 *               browser navigates there.
 *   'bulk'   => list<array{
 *                   label: string, form_action: string, noun: string,
 *                   noun_plural?: string, verb?: string, class?: string
 *               }>
 *               Buttons enabled when ONE OR MORE rows are selected. Open
 *               a confirm modal, then POST `form_action` with an ids[]
 *               field per selected row. `verb` (default "Archive") and
 *               `noun` build the modal copy, e.g. "Archive 3 residents?".
 * }
 */
function render_list_toolbar(array $cfg): void
{
    $add    = $cfg['add'] ?? null;
    $single = $cfg['single'] ?? [];
    $bulk   = $cfg['bulk'] ?? [];
    ?>
    <div class="selection-toolbar" data-selection-toolbar>
        <span class="selection-count" data-selection-count>No rows selected</span>
        <div class="selection-toolbar__actions">
            <?php if ($add): ?>
                <a href="<?= esc($add['href']) ?>" class="btn btn-primary"><?= esc($add['label']) ?></a>
            <?php endif; ?>

            <?php foreach ($single as $a): ?>
                <button type="button"
                        class="btn <?= esc($a['class'] ?? 'btn-secondary') ?>"
                        data-sel-action
                        data-sel-mode="single"
                        data-sel-href="<?= esc($a['href']) ?>"
                        disabled><?= esc($a['label']) ?></button>
            <?php endforeach; ?>

            <?php foreach ($bulk as $i => $a): ?>
                <button type="button"
                        class="btn <?= esc($a['class'] ?? 'btn-danger') ?>"
                        data-sel-action
                        data-sel-mode="bulk"
                        data-sel-form="bulk-form-<?= (int) $i ?>"
                        data-sel-verb="<?= esc($a['verb'] ?? 'Archive') ?>"
                        data-sel-noun="<?= esc($a['noun']) ?>"
                        data-sel-noun-plural="<?= esc($a['noun_plural'] ?? ($a['noun'] . 's')) ?>"
                        disabled><?= esc($a['label']) ?></button>
            <?php endforeach; ?>
        </div>
    </div>

    <?php foreach ($bulk as $i => $a): ?>
        <form id="bulk-form-<?= (int) $i ?>" method="post" action="<?= esc($a['form_action']) ?>" hidden>
            <?= csrf_input() ?>
        </form>
    <?php endforeach; ?>

    <?php if ($bulk): ?>
        <div class="modal-overlay" data-selection-modal hidden>
            <div class="modal" role="dialog" aria-modal="true" aria-labelledby="selection-modal-title">
                <h2 class="modal-title" id="selection-modal-title" data-selection-modal-title>Confirm</h2>
                <p class="modal-body" data-selection-modal-body></p>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" data-selection-modal-cancel>Cancel</button>
                    <button type="button" class="btn btn-danger" data-selection-modal-confirm>Confirm</button>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php
}

/**
 * Shared handler for a list page's "Archive" toolbar button (the bulk
 * counterpart of each module's handle_archive()).
 *
 * Reads ids[] from $_POST, soft-deletes every id that's still active in
 * $table, writes ONE audit-trail line per record — so the Chairman's
 * review sees each record, never a vague "bulk archive" — and redirects
 * back to $return_url with a count. The whole set runs in a transaction:
 * a mid-loop failure archives none of them.
 *
 * The caller (a module controller's `case 'bulk_archive':`) has already
 * done the shared POST-method + CSRF checks and its own
 * require_permission('<module>.archive') before calling this.
 *
 * @param string        $table       hardcoded table name (our code, never user input)
 * @param string[]      $label_cols  columns to SELECT for the log text
 * @param callable      $log_text    fn(array $row): string — the audit line for one row
 * @param string        $noun        singular noun for the flash ("3 residents archived")
 * @param string        $return_url  absolute URL to redirect back to
 * @param callable|null $skip_id     fn(int $id): bool — true to leave that id alone
 *                                   (System Users passes this to skip your own account)
 */
function bulk_archive_records(
    string $table,
    array $label_cols,
    callable $log_text,
    string $noun,
    string $return_url,
    ?callable $skip_id = null
): void {
    global $pdo;

    // $table / $label_cols can't be bound as SQL parameters (identifiers
    // never can), so make doubly sure a caller only ever passes a plain
    // identifier — no caller passes user input, this is belt-and-braces.
    $ident = '/^[a-z_][a-z0-9_]*$/i';
    if (!preg_match($ident, $table)) {
        throw new InvalidArgumentException('bulk_archive_records: bad table name');
    }
    foreach ($label_cols as $c) {
        if (!preg_match($ident, $c)) {
            throw new InvalidArgumentException('bulk_archive_records: bad column name');
        }
    }

    $ids = array_values(array_unique(array_filter(
        array_map('intval', (array)($_POST['ids'] ?? [])),
        static fn ($n) => $n > 0
    )));
    if ($skip_id !== null) {
        $ids = array_values(array_filter($ids, static fn ($id) => !$skip_id($id)));
    }

    if (!$ids) {
        redirect($return_url, 'Nothing was selected.', 'error');
    }

    $select_cols = implode(', ', array_merge(['id'], $label_cols));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT $select_cols FROM $table WHERE id IN ($placeholders) AND archive IS NULL"
    );
    $stmt->execute($ids);
    $rows = $stmt->fetchAll();

    if (!$rows) {
        redirect($return_url, 'Those records are already archived.', 'error');
    }

    try {
        $pdo->beginTransaction();

        $found_ids = array_column($rows, 'id');
        $ph = implode(',', array_fill(0, count($found_ids), '?'));
        $pdo->prepare("UPDATE $table SET archive = NOW() WHERE id IN ($ph)")->execute($found_ids);

        foreach ($rows as $row) {
            log_activity((int)$_SESSION['user_id'], $log_text($row));
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Bulk archive ($table) failed: " . $e->getMessage());
        redirect($return_url, 'Something went wrong while archiving. Please try again.', 'error');
    }

    $n = count($rows);
    redirect($return_url, $n . ' ' . $noun . ($n === 1 ? '' : 's') . ' archived.', 'success');
}
