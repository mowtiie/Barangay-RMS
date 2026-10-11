<?php
/**
 * Read-only record pages (the "View" button on a list). One layout for every module: render_record_view() draws the whole
 * page from a title, sections of label/value rows, and optional action buttons. A value is plain text (escaped) or
 * ['html' => '...'] for markup the caller already escaped. Empty values read "Not recorded".
 * log_record_view() writes the "Viewed ..." line the Audit Trail groups under Exports and views.
 */

function record_view_cell($value): string
{
    if (is_array($value)) {
        return (string) ($value['html'] ?? '');
    }
    $text = trim((string) $value);
    return $text === '' ? '<span class="text-muted">Not recorded</span>' : nl2br(esc($text));
}

function record_view_date($date, string $format = 'F j, Y'): string
{
    return $date ? format_date($date, $format) : '';
}

/** The audit line for opening a sensitive record. Ids only, no names (docs: audit log message format). */
function log_record_view(string $what, int $id): void
{
    log_activity((int) $_SESSION['user_id'], "Viewed {$what} record #{$id}");
}

/**
 * @param array{
 *   title: string, sidebar: string, heading: string, sub?: string, back_href: string, back_label: string,
 *   photo?: string, actions?: array<int,array{label:string,href:string,class?:string}>,
 *   sections: array<int,array{0:string,1:array<string,mixed>}>
 * } $cfg
 */
function render_record_view(array $cfg): void
{
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($cfg['title']) ?> | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar($cfg['sidebar']); ?>

            <div class="main-content">
                <p><a href="<?= esc($cfg['back_href']) ?>" class="back-link">&larr; <?= esc($cfg['back_label']) ?></a></p>

                <div class="page-header">
                    <h1><?= esc($cfg['heading']) ?></h1>
                    <?php if (!empty($cfg['sub'])): ?><p class="text-muted"><?= esc($cfg['sub']) ?></p><?php endif; ?>
                </div>

                <?php if (!empty($cfg['actions'])): ?>
                    <div class="record-view__actions">
                        <?php foreach ($cfg['actions'] as $a): ?>
                            <a href="<?= esc($a['href']) ?>" class="btn <?= esc($a['class'] ?? 'btn-secondary') ?>"><?= esc($a['label']) ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($cfg['photo'])): ?>
                    <img class="record-view__photo" src="<?= esc($cfg['photo']) ?>" alt="Photo">
                <?php endif; ?>

                <?php foreach ($cfg['sections'] as [$legend, $rows]): ?>
                    <section class="record-view__section">
                        <h2><?= esc($legend) ?></h2>
                        <dl class="record-view">
                            <?php foreach ($rows as $label => $value): ?>
                                <div>
                                    <dt><?= esc((string) $label) ?></dt>
                                    <dd><?= record_view_cell($value) ?></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
    <?php
}
