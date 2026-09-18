<?php
/**
 * =====================================================================
 * ANNOUNCEMENT HTML SANITIZER — includes/html-sanitizer.php
 * =====================================================================
 * docs/ANNOUNCEMENTS_FORMATTING_PLAN.md. The rich-text editor on
 * modules/admin/announcements/_form.php lets Chairman/Secretary format
 * announcement_desc with a toolbar (bold/italic/underline/lists/
 * link/heading) instead of plain text. Whatever HTML the browser sends
 * is re-parsed and whitelisted HERE, server-side, before it ever reaches
 * the database — announcements are the one place a staff account's
 * input becomes every resident's raw HTML (see
 * modules/resident/announcements-view.php, which prints this column
 * WITHOUT esc() specifically because this function already made it
 * safe). A modified POST body — not even a compromised account, just
 * someone editing the request with devtools — could send anything here
 * regardless of what the editor's toolbar allows in the UI, so this
 * function, not the editor, is the actual security boundary.
 *
 * Built on PHP's built-in DOMDocument — not a Composer package like
 * HTML Purifier (CLAUDE.md: no Composer-heavy stack).
 *
 * Whitelist is deliberately exactly what the editor's toolbar can
 * produce, nothing more: p, br, strong, em, u, ol, ul, li, h3,
 * blockquote, a (href only, scheme-checked). Everything else is either
 * unwrapped (keep the text, drop the tag — e.g. a stray <span>) or, for
 * tags that are dangerous even as a wrapper (script/style/iframe/img/
 * svg/object/form/...), dropped ENTIRELY including their contents.
 * HTML comments are dropped outright too (a comment's inner text is
 * never parsed as markup by DOMDocument, but there's no reason to keep
 * it either).
 * =====================================================================
 */

require_once __DIR__ . '/helpers.php'; // esc(), used by render_announcement_body()

const ANNOUNCEMENT_HTML_ALLOWED_TAGS = [
    'p', 'br', 'strong', 'em', 'u', 'ol', 'ul', 'li', 'h3', 'blockquote', 'a',
];

// Tags dropped along with everything inside them — never just unwrapped.
const ANNOUNCEMENT_HTML_STRIP_ENTIRE = [
    'script', 'style', 'iframe', 'object', 'embed', 'svg', 'img',
    'form', 'input', 'button', 'select', 'option', 'textarea',
    'link', 'meta', 'title', 'head',
];

/**
 * Re-parses $html and returns only the whitelisted subset, safe to
 * store and later print WITHOUT esc(). Malformed/partial markup from
 * the editor never throws — DOMDocument's HTML parser is lenient by
 * design, and libxml's own warnings about that are suppressed
 * (libxml_use_internal_errors) rather than surfaced as an error to the
 * person posting an announcement.
 */
function sanitize_announcement_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);

    // LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD: parse this as a bare
    // fragment, without DOMDocument silently wrapping it in <html><body>
    // — so $doc's own childNodes ARE the fragment's top-level nodes, no
    // digging into a synthesized body element required. The leading XML
    // encoding declaration prepended below is the standard trick to make
    // libxml treat the fragment as UTF-8 instead of guessing (and
    // possibly mangling multibyte text); it shows up as its own node
    // below and is skipped along with anything else that isn't an
    // element/text/comment. (Not spelled out literally in THIS comment —
    // a "?" immediately followed by ">" inside a // comment would end
    // the PHP block right here, same as it would outside one.)
    $doc->loadHTML(
        '<?xml encoding="utf-8" ?>' . $html,
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $out = '';
    foreach ($doc->childNodes as $node) {
        $out .= announcement_html_sanitize_node($node);
    }

    return trim($out);
}

function announcement_html_sanitize_node(DOMNode $node): string
{
    if ($node instanceof DOMText) {
        return htmlspecialchars($node->wholeText, ENT_QUOTES, 'UTF-8');
    }

    if (!($node instanceof DOMElement)) {
        // DOMComment, DOMProcessingInstruction, DOMDocumentType, etc. —
        // none of these are ever safe or useful to keep.
        return '';
    }

    $tag = strtolower($node->nodeName);

    if (in_array($tag, ANNOUNCEMENT_HTML_STRIP_ENTIRE, true)) {
        return '';
    }

    if ($tag === 'br') {
        return '<br>'; // void element — ignore any (invalid) children
    }

    $inner = '';
    foreach ($node->childNodes as $child) {
        $inner .= announcement_html_sanitize_node($child);
    }

    if (!in_array($tag, ANNOUNCEMENT_HTML_ALLOWED_TAGS, true)) {
        // Not on the whitelist (e.g. <span>, <div>, <table>) — unwrap:
        // keep whatever safe content is inside, drop the tag itself.
        return $inner;
    }

    if ($tag === 'a') {
        $href = announcement_html_safe_href($node->getAttribute('href'));
        if ($href === null) {
            // No safe destination — an anchor to nowhere is worse than
            // no anchor; keep the link text, drop the tag.
            return $inner;
        }
        $attr = ' href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" rel="noopener noreferrer" target="_blank"';
        return "<a{$attr}>{$inner}</a>";
    }

    // Every other allowed tag carries no attributes at all.
    return "<{$tag}>{$inner}</{$tag}>";
}

/**
 * Renders an announcements.announcement_desc value for display.
 * modules/resident/announcements-view.php prints the return value
 * WITHOUT esc() — that's correct here (not a missed escaping call) only
 * because this function guarantees the result is either already
 * sanitizer-produced HTML, or freshly escaped plain text.
 *
 * New posts always store sanitizer output (an unformatted post still
 * comes back wrapped in <p> tags — the editor never submits bare text).
 * Rows from before this feature shipped are still plain text with
 * literal "\n"s, which is detected here by the total absence of '<' —
 * those get the ORIGINAL pre-rich-text treatment (nl2br + esc) so their
 * line breaks keep working, instead of being printed raw (nothing to
 * escape, but also no <br> to turn a newline into a line break either).
 * No backfill migration needed for existing rows because of this branch.
 */
function render_announcement_body(string $desc): string
{
    if (strpos($desc, '<') === false) {
        return nl2br(esc($desc));
    }

    return $desc;
}

/**
 * Only http:, https:, and mailto: links survive — rejects javascript:,
 * data:, vbscript:, and anything else, including a bare "//host" or a
 * relative path (nothing the toolbar's link button ever produces, so
 * there's no legitimate case to accommodate here). Returns null for
 * anything that isn't safe to keep.
 */
function announcement_html_safe_href(string $href): ?string
{
    $href = trim($href);
    if ($href === '') {
        return null;
    }

    $scheme = parse_url($href, PHP_URL_SCHEME);
    if ($scheme === null || !in_array(strtolower($scheme), ['http', 'https', 'mailto'], true)) {
        return null;
    }

    return $href;
}
