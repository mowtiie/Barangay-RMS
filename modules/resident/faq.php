<?php
/**
 * Public FAQ (no login). Content and live values: includes/faq.php. Filter box: initFaqFilter() in assets/js/ui.js.
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/faq.php';

$groups = faq_groups();

$page_title = 'Frequently Asked Questions | Barangay Balibago, Lian, Batangas';
$meta_description = 'Answers about registering, requesting barangay documents, paying, reserving the court and your privacy on the Barangay Balibago, Lian e-services portal.';
$json_ld = faq_json_ld($groups);
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Frequently Asked Questions</h1>
    <p class="text-muted">Quick answers about the portal. Not here? Use the chat button or visit the barangay hall.</p>
</div>

<div class="faq-wrap" data-faq>
    <div class="form-group faq-search">
        <label for="faq-filter">Search the questions</label>
        <input type="search" id="faq-filter" class="form-input" placeholder="e.g. payment, ID, court" autocomplete="off">
        <p class="form-help" id="faq-count" role="status" aria-live="polite"></p>
    </div>

    <?php foreach ($groups as $heading => $questions): ?>
        <section class="faq-group" data-faq-group>
            <h2><?= esc($heading) ?></h2>
            <?php foreach ($questions as $item): ?>
                <details class="faq-item" data-faq-item>
                    <summary><?= esc($item['q']) ?></summary>
                    <div class="faq-answer"><?= $item['a'] ?></div>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <p class="faq-empty text-muted" data-faq-empty hidden>No question matches that. Try another word, or ask the chat assistant.</p>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
