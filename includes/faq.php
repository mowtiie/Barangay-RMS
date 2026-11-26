<?php
/**
 * The public FAQ (modules/resident/faq.php). Answers are HTML built here, never from user input, and
 * quote live values (fees, hours, the court policy) so they cannot drift from the settings pages.
 * faq_plain() gives the text form for the FAQPage structured data.
 */

require_once __DIR__ . '/barangay-settings.php';
require_once __DIR__ . '/court-reservations.php';
require_once __DIR__ . '/document-fees.php';

function faq_link(string $path, string $label): string
{
    return '<a href="' . esc(BASE_URL . $path) . '">' . esc($label) . '</a>';
}

function faq_peso(float $amount): string
{
    return $amount > 0 ? 'PHP ' . peso_plain($amount) : 'free';
}

/** "Fees and validity: Barangay Clearance PHP 150.00, valid 6 months; ..." from the settings tables. */
function faq_document_facts(): string
{
    global $pdo;
    require_once __DIR__ . '/document-validity.php';
    $presets = docreq_validity_presets();
    $parts = [];
    foreach ($pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id') as $d) {
        $id = (int) $d['id'];
        $months = docreq_validity_months($id);
        $valid = $months > 0 ? 'valid ' . ($presets[$months] ?? $months . ' months') : 'never expires';
        $parts[] = esc($d['doctype_name']) . ' ' . esc(faq_peso(docreq_fee($id))) . ', ' . esc($valid);
    }
    return 'Fee and validity: ' . implode('; ', $parts) . '.';
}

/**
 * @return array<string, array<int, array{q: string, a: string}>> group heading => questions
 */
function faq_groups(): array
{
    $hall = 'Barangay Hall (' . esc(barangay_setting('office_hours')) . ', ' . esc(barangay_setting('contact_phone')) . ')';
    $court_fee = faq_peso(court_reservation_fee());

    return [
        'Registration and your account' => [
            [
                'q' => 'Why do I have to register and be verified?',
                'a' => 'Barangay documents and the court are for residents, so we confirm you live in ' . esc(BARANGAY_NAME)
                    . ' before you can use them. Browsing announcements and this FAQ needs no account.',
            ],
            [
                'q' => 'What do I need to register?',
                'a' => 'Your name, a mobile number, an email address you can open (we may send it a confirmation code), a username and password, '
                    . 'a clear photo or scan of one valid government ID, and a phone or laptop that can share its location (you can register even if you are away from the barangay, for example working in another city). '
                    . faq_link('/modules/resident/register.php', 'Start registering') . '.',
            ],
            [
                'q' => 'Which IDs are accepted?',
                'a' => 'PhilSys ID, Driver\'s License, Passport, UMID, Postal ID, Voter\'s ID or Certification and Senior Citizen ID. '
                    . 'For the Senior Citizen ID, a screenshot of your Digital NSCID from the eGov PH app is accepted. '
                    . 'If yours is not listed, choose Other and type its name.',
            ],
            [
                'q' => 'Why does the site ask for my location?',
                'a' => 'So staff can see where you registered from when they review your registration. It is read once, not tracking. '
                    . 'You can still register from outside ' . esc(BARANGAY_NAME) . ', for example if you work in another city.'
                    . ' See the ' . faq_link('/modules/resident/privacy-policy.php', 'Privacy Policy') . ' for how it is kept.',
            ],
            [
                'q' => 'How do I know if my registration was approved?',
                'a' => 'The Chairman or Secretary reviews each registration. Try logging in with your username (or email) and password: if you get in, you are approved. '
                    . 'If it is still being reviewed, the login window tells you so, and if it was not approved it shows the reason.',
            ],
            [
                'q' => 'My registration was not approved. What now?',
                'a' => 'The login window shows the reason. Common causes are an ID that is blurry or cut off, or a name that does not match the ID. '
                    . 'Please visit the ' . $hall . ' for assistance. Your username and email stay tied to that registration, so staff will sort it out with you there.',
            ],
            [
                'q' => 'I forgot my password.',
                'a' => 'Use ' . faq_link('/modules/resident/forgot-password.php', 'Forgot password') . ' on the login window. If you can no longer open your email, visit the barangay hall.',
            ],
        ],
        'Documents' => [
            [
                'q' => 'Which documents can I get online?',
                'a' => 'Barangay Clearance, Certificate of Indigency, Certificate of Residency and Barangay ID. '
                    . faq_document_facts() . ' ' . faq_link('/modules/resident/document-request/index.php', 'Request a document') . ' after logging in.',
            ],
            [
                'q' => 'How fast do I get my document?',
                'a' => 'Right away. A free document is issued as soon as you submit, a paid one as soon as your payment goes through. You then print your own numbered copy.',
            ],
            [
                'q' => 'How do I pay?',
                'a' => 'Online through PayMongo, with an e-wallet such as GCash or a bank transfer. The fee is shown on the request form before you pay, and you get an electronic payment acknowledgement by email if you gave one.',
            ],
            [
                'q' => 'My payment went through but I see no document.',
                'a' => 'Open My Documents in your account and refresh after a minute, since the payment provider confirms to us a moment later. If it still does not appear, contact the ' . $hall . ' with the time and amount of your payment.',
            ],
            [
                'q' => 'Can I still request in person?',
                'a' => 'Yes. Walk-in requests are issued at the ' . $hall . '.',
            ],
            [
                'q' => 'How does someone check that my document is real?',
                'a' => 'Each printed copy has a QR code and a short reference code. Anyone can enter it on the '
                    . '<a href="' . esc(BASE_URL) . '/modules/verify-document.php">Verify a Document</a> page.',
            ],
        ],
        'Court reservation' => [
            [
                'q' => 'How much is a court reservation and how do I book?',
                'a' => 'The reservation fee is ' . esc($court_fee) . '. Open ' . faq_link('/modules/resident/court-reservation/index.php', 'Court Reservation')
                    . ', pick an open day on the calendar and a time, accept the reservation policy and pay online. It is confirmed as soon as the payment goes through.',
            ],
            [
                'q' => 'Can I cancel or get a refund?',
                'a' => esc(court_policy_plain(implode(' ', court_policy_groups()['Cancelling and refunds']))) . ' '
                    . 'If the barangay has to cancel or move your reservation, we contact you to arrange a new schedule or a full refund.',
            ],
            [
                'q' => 'I need a different date.',
                'a' => 'Contact the ' . $hall . ' ahead of time and we can move it for you. The reservation policy on the booking page has the details, including emergencies.',
            ],
        ],
        'Census and announcements' => [
            [
                'q' => 'What is the resident census?',
                'a' => 'A short form that keeps the barangay\'s household records accurate. A barangay secretary or health worker reviews your answers before they are added to your record. '
                    . faq_link('/modules/resident/survey/index.php', 'Take the census') . ' after logging in.',
            ],
            [
                'q' => 'How do I get barangay news?',
                'a' => 'Read the ' . faq_link('/modules/resident/announcements.php', 'Announcements') . ' page. When you are logged in, the bell in the top bar shows a count of new ones.',
            ],
        ],
        'Privacy and help' => [
            [
                'q' => 'How is my personal information protected?',
                'a' => 'Only the staff who need it for their work can see it, and personal details are erased on a schedule. The '
                    . faq_link('/modules/resident/privacy-policy.php', 'Privacy Policy') . ' lists what we keep and for how long.',
            ],
            [
                'q' => 'How do I ask about my data or have it corrected or removed?',
                'a' => 'Contact the ' . $hall . ' or write to ' . esc(barangay_setting('contact_email')) . '. The Privacy Policy names the person who handles these requests.',
            ],
            [
                'q' => 'The site did not answer my question.',
                'a' => 'Try the chat button at the bottom right of any page, or contact the ' . $hall . '.',
            ],
        ],
    ];
}

/** Plain text of an answer, for structured data. */
function faq_plain(string $html): string
{
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text));
}

/** schema.org FAQPage for the faq.php <head>, so search engines can show the answers. */
function faq_json_ld(array $groups): array
{
    $items = [];
    foreach ($groups as $questions) {
        foreach ($questions as $item) {
            $items[] = [
                '@type'          => 'Question',
                'name'           => $item['q'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => faq_plain($item['a'])],
            ];
        }
    }
    return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items];
}
