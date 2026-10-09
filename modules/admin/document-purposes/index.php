<?php
/**
 * =====================================================================
 * DOCUMENT PURPOSES  modules/admin/document-purposes/index.php
 * =====================================================================
 * Settings -> Document Purposes (2026-10 document request revision,
 * docs/plans/DOCREQ_REVISION_PLAN.md §8). Lists the active predefined
 * purposes offered for each document, with search, a Document filter
 * and pagination. Same index / form / controller / _form layout as
 * Resident Records (the reference module); this page only READS  every
 * write goes through controller.php.
 *
 * One permission for every action, document_settings.edit (the same
 * people who set Fees & Validity: Chairman + Secretary by default), not
 * the usual view/add/edit/archive set: it's a small settings list, not a
 * record module.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('document_settings.edit');

$search = trim($_GET['q'] ?? '');

$doc_types = [];
foreach ($pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id') as $row) {
    $doc_types[(int) $row['id']] = $row['doctype_name'];
}

$doc_filter = (int) ($_GET['doc'] ?? 0);
if (!isset($doc_types[$doc_filter])) {
    $doc_filter = 0;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

// WHERE text is fixed strings only; every value goes through a placeholder.
$where = 'dp.archive IS NULL';
$params = [];
if ($search !== '') {
    $where .= ' AND dp.label LIKE ?';
    $params[] = '%' . $search . '%';
}
if ($doc_filter > 0) {
    $where .= ' AND dp.doc_type = ?';
    $params[] = $doc_filter;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM document_purpose dp WHERE $where");
$count_stmt->execute($params);
$total = (int) $count_stmt->fetch()['c'];
$total_pages = max(1, (int) ceil($total / $per_page));

// Default order is how residents see the list: by document, then the
// purpose's own position. See resolve_sort() / sort_th().
$sort = resolve_sort([
    'document' => ['dp.doc_type', 'dp.sort_order', 'dp.label'], // canonical document order, not alphabetical
    'label'    => 'dp.label',
    'order'    => 'dp.sort_order',
    'used'     => 'used',
], 'document', 'asc', 'dp.id');

// "Used" = how many requests carry this purpose. Archiving a used
// purpose is fine (requests keep their label snapshot); the count just
// tells staff what they're retiring.
$stmt = $pdo->prepare(
    "SELECT dp.id, dp.label, dp.sort_order, dt.doctype_name,
            (SELECT COUNT(*) FROM document_request dr WHERE dr.purpose_id = dp.id) AS used
     FROM document_purpose dp
     JOIN document_type dt ON dt.id = dp.doc_type
     WHERE $where
     {$sort['sql']}
     LIMIT ? OFFSET ?"
);
$param_index = 1;
foreach ($params as $value) {
    $stmt->bindValue($param_index++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue($param_index++, $per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$purposes = $stmt->fetchAll();

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Purposes | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('document_purposes'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Document Purposes</h1>
                </div>
                <p class="text-muted">
                    The purposes residents and staff pick from when requesting a document. Every document also offers
                    <strong>Other</strong>, where the purpose is typed in. Renaming or archiving a purpose never changes a
                    document already issued: each request keeps the purpose it was filed with.
                </p>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <?php
                $doc_options = ['0' => 'All documents'];
                foreach ($doc_types as $id => $name) {
                    $doc_options[(string) $id] = $name;
                }
                render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search purposes…',
                        'label'       => 'Search purposes',
                    ],
                    'filters' => [
                        [
                            'name'    => 'doc',
                            'chip'    => 'Document',
                            'value'   => (string) $doc_filter,
                            'default' => '0',
                            'options' => $doc_options,
                        ],
                    ],
                ]);
                ?>

                <?php render_list_toolbar([
                    'add'    => ['label' => '+ Add Purpose', 'href' => 'form.php' . ($doc_filter > 0 ? '?doc=' . $doc_filter : '')],
                    'single' => [
                        ['label' => 'Edit', 'href' => 'form.php?id={id}'],
                    ],
                    'bulk'   => [
                        [
                            'label'       => 'Archive',
                            'form_action' => 'controller.php?action=bulk_archive',
                            'noun'        => 'purpose',
                            'verb'        => 'Archive',
                        ],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('document', 'Document', $sort) ?>
                                <?= sort_th('label', 'Purpose', $sort) ?>
                                <?= sort_th('order', 'Order', $sort) ?>
                                <?= sort_th('used', 'Used by Requests', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($purposes)): ?>
                                <tr><td colspan="5" class="text-center">No purposes found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($purposes as $p): ?>
                                <tr>
                                    <?= render_select_td((int) $p['id']) ?>
                                    <td><?= esc($p['doctype_name']) ?></td>
                                    <td><?= esc($p['label']) ?></td>
                                    <td><?= (int) $p['sort_order'] ?></td>
                                    <td><?= (int) $p['used'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="text-center mt-24">
                        <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                            <?php
                            $query = ['page' => $p];
                            if ($search !== '') {
                                $query['q'] = $search;
                            }
                            if ($doc_filter > 0) {
                                $query['doc'] = $doc_filter;
                            }
                            if (isset($_GET['sort'])) {
                                $query['sort'] = $sort['key'];
                                $query['dir'] = $sort['dir'];
                            }
                            ?>
                            <?php if ($p === $page): ?>
                                <strong class="btn btn-secondary" style="cursor:default;"><?= $p ?></strong>
                            <?php else: ?>
                                <a href="index.php?<?= esc(http_build_query($query)) ?>" class="btn btn-secondary"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
