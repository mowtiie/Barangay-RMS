<?php
/**
 * The predefined reasons a blotter is filed under (table blotter_reasons, edited under Settings > Blotter Reasons) plus "Other".
 * "Other" is not a row: it is reason_id NULL plus the typed text. A blotter stores the reason_id AND the wording in
 * blotter_title, so renaming or archiving a reason later never changes a blotter already filed.
 * Form fields: reason_choice (a blotter_reasons.id or BLOTTER_REASON_OTHER) and reason_other.
 */

const BLOTTER_REASON_OTHER = 'other';
const BLOTTER_REASON_OTHER_MAX = 150;

/** Active reasons in display order. @return array<int,string> id => label */
function blotter_reasons(PDO $pdo): array
{
    $out = [];
    foreach ($pdo->query('SELECT id, label FROM blotter_reasons WHERE archive IS NULL ORDER BY sort_order, label') as $row) {
        $out[(int) $row['id']] = $row['label'];
    }
    return $out;
}

/**
 * Server-side check of reason_choice / reason_other.
 *
 * @return array{0: string[], 1: ?int, 2: ?string} [errors, reason_id, wording for blotter_title]
 */
function blotter_reason_validate(PDO $pdo, array $post): array
{
    $choice = trim((string) ($post['reason_choice'] ?? ''));
    if ($choice === '') {
        return [['Please choose a reason.'], null, null];
    }
    if ($choice === BLOTTER_REASON_OTHER) {
        $text = trim(preg_replace('/\s+/', ' ', (string) ($post['reason_other'] ?? '')));
        if ($text === '') {
            return [['Please type the reason (you chose "Other").'], null, null];
        }
        if (mb_strlen($text) > BLOTTER_REASON_OTHER_MAX) {
            return [['The reason can be at most ' . BLOTTER_REASON_OTHER_MAX . ' characters.'], null, null];
        }
        return [[], null, $text];
    }
    if (!ctype_digit($choice)) {
        return [['Please choose a reason from the list.'], null, null];
    }
    $stmt = $pdo->prepare('SELECT id, label FROM blotter_reasons WHERE id = ? AND archive IS NULL');
    $stmt->execute([(int) $choice]);
    $row = $stmt->fetch();
    if (!$row) {
        return [['That reason is not available any more. Please choose again.'], null, null];
    }
    return [[], (int) $row['id'], $row['label']];
}

/**
 * What the form should show: the saved reason if it is still offered, otherwise "Other" with the stored wording (an older
 * blotter, or a reason archived since). A failed save keeps what the person had chosen.
 *
 * @return array{0: string, 1: string} [choice, other text]
 */
function blotter_reason_prefill(array $reasons, array $old, array $blotter): array
{
    if (isset($old['reason_choice'])) {
        return [(string) $old['reason_choice'], (string) ($old['reason_other'] ?? '')];
    }
    if (!empty($blotter['reason_id']) && isset($reasons[(int) $blotter['reason_id']])) {
        return [(string) (int) $blotter['reason_id'], ''];
    }
    $title = trim((string) ($blotter['blotter_title'] ?? ''));
    return $title !== '' ? [BLOTTER_REASON_OTHER, $title] : ['', ''];
}

/** The Reason dropdown and its "Other" box. */
function render_blotter_reason_fields(PDO $pdo, array $old, array $blotter): void
{
    $reasons = blotter_reasons($pdo);
    [$choice, $other] = blotter_reason_prefill($reasons, $old, $blotter);
    ?>
    <div class="form-group form-group--full">
        <label for="reason_choice">Reason *</label>
        <select id="reason_choice" name="reason_choice" class="form-select" required>
            <option value="">-- Select a reason --</option>
            <?php foreach ($reasons as $id => $label): ?>
                <option value="<?= (int) $id ?>" <?= $choice === (string) $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
            <option value="<?= BLOTTER_REASON_OTHER ?>" <?= $choice === BLOTTER_REASON_OTHER ? 'selected' : '' ?>>Other (type the reason)</option>
        </select>
    </div>
    <div class="form-group form-group--full" id="reason-other-group" <?= $choice === BLOTTER_REASON_OTHER ? '' : 'hidden' ?>>
        <label for="reason_other">Other reason *</label>
        <input type="text" id="reason_other" name="reason_other" class="form-input" maxlength="<?= BLOTTER_REASON_OTHER_MAX ?>" value="<?= esc($other) ?>">
    </div>
    <script>
        (function () {
            var select = document.getElementById('reason_choice');
            var group = document.getElementById('reason-other-group');
            var input = document.getElementById('reason_other');
            function sync() {
                var other = select.value === '<?= BLOTTER_REASON_OTHER ?>';
                group.hidden = !other;
                input.required = other;
            }
            select.addEventListener('change', sync);
            sync();
        })();
    </script>
    <?php
}
