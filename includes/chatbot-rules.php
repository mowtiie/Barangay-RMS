<?php
/**
 * Keyword-matching FAQ bot (MODULE_SPEC 1.2, no LLM). chatbot_answer() returns the response of the
 * FIRST rule whose trigger appears in the message, else the fallback. A pure function: no DB, no
 * session, no side effects.
 * - Triggers of 3 characters or fewer are matched as whole words so they do not fire inside other
 *   words ("hi" in "this"); longer triggers match as substrings.
 * - Responses may hold a little safe HTML (<strong>, <br>, chatbot_link()) and never echo any of the
 *   visitor's message, so the widget can render them as-is.
 * - The controller checks for a document reference code first and answers from the DB, bypassing this
 *   file.
 * Not auto-loaded; require_once it from the chatbot controller only.
 */

require_once __DIR__ . '/barangay-settings.php';

require_once __DIR__ . '/helpers.php';

/**
 * Build an anchor to a portal path. $path is app-absolute (starts with
 * "/"), BASE_URL is prepended. Label and href are escaped.
 */
function chatbot_link(string $path, string $label): string
{
    return '<a href="' . esc(BASE_URL . $path) . '">' . esc($label) . '</a>';
}

/**
 * The rule table. Order matters  first trigger hit wins.
 *
 * @return array<int, array{triggers: string[], response: string}>
 */
function chatbot_rules(): array
{
    return [
        // --- Greetings / "what can you do" -----------------------------
        [
            'triggers' => [
                'hi', 'hello', 'hey', 'kumusta', 'kamusta', 'magandang',
                'good morning', 'good afternoon', 'good evening',
                'help', 'menu', 'what can you do', 'what can i ask',
            ],
            'response' =>
                "Hi! I'm the " . BARANGAY_NAME . " assistant. I can help you with:<br>"
                . "&bull; Requesting a document (clearance, certificates, Barangay ID)<br>"
                . "&bull; Reserving the barangay court<br>"
                . "&bull; The resident census<br>"
                . "&bull; Registering and verifying your account<br>"
                . "Type a keyword for any of those and I'll point you the right way.",
        ],

        // --- Status questions: the chatbot does not look anything up (adviser, 2026-10) ---
        [
            'triggers' => [
                'status', 'track', 'tracker', 'follow up', 'followup',
                'where is my', 'is it ready', 'is my request', 'is my reservation',
                'check my request', 'check my reservation', 'my reservation', 'my request',
                'my document', 'is my document',
            ],
            'response' =>
                "I can't check the status of a document request or a court reservation. "
                . "If you're logged in, open "
                . chatbot_link('/modules/resident/document-request/index.php?tab=documents', 'My Documents')
                . " to see your documents. For anything else about your request or reservation, please contact "
                . "the Barangay Hall (type <strong>contact</strong> for the phone number and email).",
        ],

        // --- Guides: FAQ and the documents guide -------------------------
        [
            'triggers' => ['faq', 'frequently asked', 'guide', 'requirements', 'requirement', 'how long', 'valid for', 'validity', 'expire'],
            'response' =>
                "The " . chatbot_link('/modules/resident/document-guide.php', 'Documents Guide')
                . " shows what each document is for, its fee and how long it stays valid. "
                . "Common questions about registering, paying and the court are in the "
                . chatbot_link('/modules/resident/faq.php', 'FAQ') . ".",
        ],

        // --- Document requests ---------------------------------------
        [
            'triggers' => [
                'clearance', 'certificate', 'indigency', 'residency',
                'barangay id', 'brgy id', 'get a document', 'request a document',
                'need a document', 'apply for a', 'documents', 'permit',
            ],
            'response' =>
                "The barangay issues four documents online: <strong>Barangay Clearance</strong>, "
                . "<strong>Certificate of Indigency</strong>, <strong>Certificate of Residency</strong>, "
                . "and <strong>Barangay ID</strong>. You'll need a verified resident account. "
                . "Start your request here: " . chatbot_link('/modules/resident/document-request/index.php', 'Document Request')
                . ". It's issued right away: free documents on the spot, paid ones as soon as your "
                . "PayMongo payment goes through. Then you print your own numbered copies.",
        ],

        // --- Paying / fees --------------------------------------------
        [
            'triggers' => [
                'gcash', 'g-cash', 'paymaya', 'maya', 'e-wallet', 'ewallet', 'bank transfer',
                'how to pay', 'how do i pay', 'can i pay', 'pay online', 'payment',
                'how much', 'fee', 'cost', 'price',
            ],
            'response' =>
                "Payments are online through PayMongo, with an e-wallet (such as GCash) or a bank transfer, "
                . "and the fee for each document is shown on the request form before you pay. "
                . "Once the payment goes through, your document is issued right away. A free document needs no payment. "
                . "Start here: " . chatbot_link('/modules/resident/document-request/index.php', 'Document Request') . ".",
        ],

        // --- Court reservation --------------------------------------
        [
            'triggers' => [
                'court', 'reserve', 'reservation', 'booking', 'book the',
                'venue', 'basketball', 'gym', 'hall for',
            ],
            'response' =>
                "You can reserve the barangay court/hall for events. Open "
                . chatbot_link('/modules/resident/court-reservation/index.php', 'Court Reservation')
                . " to see which days are open (green), booked or closed (red), or have a booking "
                . "awaiting payment (blue). Pick a time, agree to the reservation policy, and pay "
                . "online; your reservation is confirmed as soon as the payment goes through. "
                . "Reservations can't be cancelled or refunded at your request, but you can ask the "
                . "barangay hall to move yours to another date a few days ahead. A verified account is required.",
        ],

        // --- Survey -------------------------------------------------
        [
            'triggers' => ['survey', 'census'],
            'response' =>
                "The resident census helps keep the barangay census accurate. Any logged-in "
                . "resident can take it &mdash; open "
                . chatbot_link('/modules/resident/survey/index.php', 'Resident Census')
                . ". Your answers are reviewed by a barangay secretary or health worker before "
                . "they're added to your record.",
        ],

        // --- Registration / verification ---------------------------
        [
            'triggers' => [
                'register', 'registration', 'sign up', 'signup', 'create an account',
                'verify', 'verification', 'verified', 'account', 'id upload',
                'upload id', 'upload my id', 'government id', 'gov id', 'valid id', 'gps',
            ],
            'response' =>
                "To get full access to e-services you need to register and get verified. "
                . "Registration asks for your name, contact, and a username/password, then you "
                . "confirm your location (GPS) and upload a valid government ID (PhilSys, driver's "
                . "license, passport, UMID, postal ID, voter's ID, senior citizen ID, etc.). "
                . "Barangay staff review it; once approved you can log in and use every service. "
                . "Register here: " . chatbot_link('/modules/resident/register.php', 'Create an account') . ".",
        ],

        // --- Announcements ----------------------------------------
        [
            'triggers' => ['announcement', 'announcements', 'news', 'updates', 'bulletin'],
            'response' =>
                "Barangay news and updates are on the "
                . chatbot_link('/modules/resident/announcements.php', 'Announcements')
                . " page. If you're logged in, the bell in the top bar shows a count when "
                . "there's something new.",
        ],

        // --- Contact / hours / location --------------------------
        [
            'triggers' => [
                'contact', 'phone', 'email', 'address', 'location',
                'office hours', 'barangay hall', 'where is the barangay',
                'what time', 'hours', 'open today',
            ],
            'response' =>
                "Barangay Balibago Hall is in Lian, Batangas.<br>"
                . "Phone: " . esc(barangay_setting('contact_phone')) . "<br>"
                . "Email: " . esc(barangay_setting('contact_email')) . "<br>"
                . "Office hours: " . esc(barangay_setting('office_hours')) . "<br>"
                . "For anything I can't answer, please visit the hall during office hours or "
                . "contact staff directly.",
        ],
    ];
}

/** The no-keyword-matched response (kept separate so it's easy to find). */
function chatbot_fallback(): string
{
    return "I'm not sure about that. Try the " . chatbot_link('/modules/resident/faq.php', 'FAQ')
        . ", or visit the barangay hall or contact staff directly for more help.";
}

/**
 * Run a visitor message through the rules and return the matched
 * response (or the fallback). Pure function of its input + the rule
 * table  no DB, no session, no side effects.
 */
function chatbot_answer(string $message): string
{
    // Lowercase, drop punctuation, collapse whitespace.
    $msg = mb_strtolower(trim($message));
    $msg = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $msg);
    $msg = trim(preg_replace('/\s+/', ' ', $msg));

    if ($msg === '') {
        return chatbot_fallback();
    }

    $padded = ' ' . $msg . ' ';

    foreach (chatbot_rules() as $rule) {
        foreach ($rule['triggers'] as $kw) {
            $kw = mb_strtolower($kw);
            $matched = mb_strlen($kw) <= 3
                ? str_contains($padded, ' ' . $kw . ' ')   // short: whole word only
                : str_contains($msg, $kw);                 // longer: substring (per spec)
            if ($matched) {
                return $rule['response'];
            }
        }
    }

    return chatbot_fallback();
}
