<?php
/**
 * =====================================================================
 * DOCUMENT PURPOSES  includes/document-purposes.php
 * =====================================================================
 * 2026-10 document request revision (docs/plans/DOCREQ_REVISION_PLAN.md §8).
 * The predefined purposes offered for each document, read from
 * `document_purpose` (edited by Chairman/Secretary on Settings ->
 * Document Purposes, modules/admin/document-purposes/), plus "Other".
 *
 * "Other" is NOT a row: it's purpose_id NULL + the typed text. A request
 * stores both purpose_id and a SNAPSHOT of the label in docreq_purpose,
 * so renaming or archiving a purpose later never changes what an issued
 * document says. Printouts and the verify page read docreq_purpose only.
 *
 * Form fields, shared by every request form:
 *   purpose_choice  a document_purpose.id, or DOCREQ_PURPOSE_OTHER
 *   purpose_other   the custom text when purpose_choice is "other"
 * render_purpose_fields() draws them; docreq_purpose_validate() checks
 * them server-side; initPurposeSelect() in assets/js/ui.js narrows the
 * list to the chosen document and shows the text box for "Other".
 * =====================================================================
 */

const DOCREQ_PURPOSE_OTHER = 'other';
const DOCREQ_PURPOSE_OTHER_MAX = 150;

/**
 * Active purposes grouped by document, in display order.
 *
 * @return array<int, array<int, string>>  doc_type id => [purpose id => label]
 */
function docreq_purposes_by_doctype(PDO $pdo): array
{
    $out = [];
    $rows = $pdo->query(
        'SELECT id, doc_type, label FROM document_purpose
          WHERE archive IS NULL ORDER BY doc_type, sort_order, label'
    );
    foreach ($rows as $row) {
        $out[(int) $row['doc_type']][(int) $row['id']] = $row['label'];
    }
    return $out;
}

/**
 * Server-side check of purpose_choice / purpose_other against the chosen
 * document. A predefined purpose must be active AND belong to $docTypeId
 * (the client-side filter is only a convenience).
 *
 * @return array{0: string[], 1: ?int, 2: ?string}  [errors, purpose_id, docreq_purpose text]
 */
function docreq_purpose_validate(PDO $pdo, int $docTypeId, array $post): array
{
    $choice = trim((string) ($post['purpose_choice'] ?? ''));

    if ($choice === '') {
        return [['Please choose a purpose.'], null, null];
    }

    if ($choice === DOCREQ_PURPOSE_OTHER) {
        $text = trim((string) ($post['purpose_other'] ?? ''));
        if ($text === '') {
            return [['Please type the purpose (you chose "Other").'], null, null];
        }
        if (mb_strlen($text) > DOCREQ_PURPOSE_OTHER_MAX) {
            return [['The purpose can be at most ' . DOCREQ_PURPOSE_OTHER_MAX . ' characters.'], null, null];
        }
        return [[], null, $text];
    }

    if (!ctype_digit($choice)) {
        return [['Please choose a purpose from the list.'], null, null];
    }

    $stmt = $pdo->prepare('SELECT id, label FROM document_purpose WHERE id = ? AND doc_type = ? AND archive IS NULL');
    $stmt->execute([(int) $choice, $docTypeId]);
    $row = $stmt->fetch();
    if (!$row) {
        // Wrong document (no-JS user picked another document's purpose),
        // or archived since the form loaded.
        return [['That purpose is not available for the chosen document. Please choose again.'], null, null];
    }

    return [[], (int) $row['id'], $row['label']];
}

/**
 * Prefill values for an existing request: its purpose_id if that purpose
 * is still offered for its document, otherwise "Other" with the stored
 * text (covers pre-2026-10 free-text requests and archived purposes).
 *
 * @param array $request  needs purpose_id, doc_type, docreq_purpose
 * @param array $purposes docreq_purposes_by_doctype() result
 * @return array{0: string, 1: string}  [purpose_choice, purpose_other]
 */
function docreq_purpose_prefill(array $request, array $purposes): array
{
    $pid = $request['purpose_id'] ?? null;
    $doc = (int) ($request['doc_type'] ?? 0);
    if ($pid !== null && isset($purposes[$doc][(int) $pid])) {
        return [(string) (int) $pid, ''];
    }
    $text = (string) ($request['docreq_purpose'] ?? '');
    return $text === '' ? ['', ''] : [DOCREQ_PURPOSE_OTHER, $text];
}

/**
 * Purpose dropdown + "Other" text box. Without JavaScript every
 * document's purposes are listed in labelled groups and the text box is
 * always visible; initPurposeSelect() then narrows the list to the
 * document chosen in the select whose id is $docSelectId.
 *
 * @param array<int, string> $docTypes  doc_type id => name, for the group labels
 * @param array              $purposes  docreq_purposes_by_doctype() result
 * @param string             $choice    current purpose_choice ('' | id | 'other')
 * @param string             $otherText current purpose_other
 */
function render_purpose_fields(array $docTypes, array $purposes, string $choice, string $otherText, string $docSelectId = 'doc_type'): void
{
    $isOther = $choice === DOCREQ_PURPOSE_OTHER;
    ?>
    <div class="form-group">
        <label for="purpose_choice">Purpose *</label>
        <select id="purpose_choice" name="purpose_choice" class="form-select" required
                data-purpose-select data-doc-select="<?= esc($docSelectId) ?>">
            <option value="">-- Select a purpose --</option>
            <?php foreach ($docTypes as $docId => $docName): ?>
                <?php if (empty($purposes[$docId])) { continue; } ?>
                <optgroup label="<?= esc($docName) ?>" data-doc="<?= (int) $docId ?>">
                    <?php foreach ($purposes[$docId] as $pid => $label): ?>
                        <option value="<?= (int) $pid ?>" <?= $choice === (string) $pid ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
            <option value="<?= DOCREQ_PURPOSE_OTHER ?>" <?= $isOther ? 'selected' : '' ?>>Other (type it below)</option>
        </select>
    </div>
    <div class="form-group" data-purpose-other>
        <label for="purpose_other">If Other, type the purpose</label>
        <input type="text" id="purpose_other" name="purpose_other" class="form-input"
               maxlength="<?= DOCREQ_PURPOSE_OTHER_MAX ?>" value="<?= esc($otherText) ?>"
               placeholder="e.g. requirement for a travel permit">
    </div>
    <?php
}
