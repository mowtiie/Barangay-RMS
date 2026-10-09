<?php
/**
 * =====================================================================
 * BARANGAY SETTINGS  includes/barangay-settings.php
 * =====================================================================
 * Module 2.8.5 (docs/MODULE_SPEC.md). A small, FIXED list of
 * barangay-wide values  the public contact block and the court
 * reservation booking window  that used to be hardcoded PHP constants
 * copy-pasted across several files. Backed by the `barangay_settings`
 * key/value table.
 *
 * This is NOT a generic settings framework: barangay_settings_catalog()
 * below is the whole list of keys that exist  except the
 * `retention_days_<rule>` keys, which share this table but are cataloged
 * (with defaults and min/max bounds) by retention_rule_catalog() in
 * includes/data-retention.php and edited on their own page,
 * modules/admin/data-retention/. Adding a new one means
 * adding a catalog entry here (with a sane default)  same discipline
 * as includes/permissions-catalog.php's permission_modules().
 *
 * NOT auto-loaded by includes/init.php  require_once this only on the
 * pages that actually read/write a setting, same convention as
 * includes/court-reservations.php.
 * =====================================================================
 */

/**
 * Every editable setting, in display order. 'group' is just for the
 * settings-page UI (mirrors permission_modules()'s grouping).
 *
 * 'min'/'max' bound a 'number' setting (whole numbers); 'help' is shown
 * under the field on the settings page. 'presets' (value => label) makes
 * the settings page show a dropdown with a "Custom…" option instead of a
 * bare number box; 'unit' labels that custom box. type 'image' is an
 * uploaded file path (see includes/document-signatory.php).
 *
 * @return array<string, array{label: string, group: string, default: string, type: string, required?: bool, min?: int, max?: int, help?: string, presets?: array<string, string>, unit?: string}>
 */
function barangay_settings_catalog(): array
{
    return [
        'contact_phone' => [
            'label' => 'Phone Number', 'group' => 'Contact Info',
            'default' => '(043) 000-0000', 'type' => 'text',
        ],
        'contact_email' => [
            'label' => 'Email Address', 'group' => 'Contact Info',
            'default' => 'barangaybalibago.lian@gmail.com', 'type' => 'email',
        ],
        'contact_address' => [
            'label' => 'Address', 'group' => 'Contact Info',
            'default' => 'Barangay Hall, Barangay Balibago, Lian, Batangas', 'type' => 'text',
        ],
        'office_hours' => [
            'label' => 'Office Hours', 'group' => 'Contact Info',
            'default' => 'Monday to Friday, 8:00 AM to 5:00 PM', 'type' => 'text',
            'help' => 'Shown in the site footer and in the chatbot.',
        ],
        // The Punong Barangay's name used to be a setting here
        // (punong_barangay_name). Since 2026-10 the name + signature live in
        // document_signatories instead, versioned so each document keeps the
        // signatory it was issued under: includes/document-signatory.php.
        //
        // Letterhead seals on the printed documents (2026-10). Relative
        // upload paths under uploads/document-images/, '' = none. type
        // 'image' is uploaded and saved by Barangay Settings' own image
        // handling, never by its generic text-field loop.
        'seal_barangay' => [
            'label' => 'Barangay Seal', 'group' => 'Letterhead',
            'default' => '', 'type' => 'image', 'required' => false,
            'help' => 'Printed on the left of the document letterhead.',
        ],
        'seal_municipal' => [
            'label' => 'Municipal Seal', 'group' => 'Letterhead',
            'default' => '', 'type' => 'image', 'required' => false,
            'help' => 'Printed on the right of the document letterhead.',
        ],
        'court_hour_open' => [
            'label' => 'Court Opening Time', 'group' => 'Court Reservation',
            'default' => '05:00', 'type' => 'time',
        ],
        'court_hour_close' => [
            'label' => 'Court Closing Time', 'group' => 'Court Reservation',
            'default' => '23:00', 'type' => 'time',
        ],
        'court_booking_horizon_days' => [
            'label' => 'How Far Ahead Residents Can Book (days)', 'group' => 'Court Reservation',
            'default' => '365', 'type' => 'number', 'min' => 7, 'max' => 365,
            'help' => 'How far from today residents can pick a date.',
            // Dropdown choices on the settings page; anything else in
            // min..max is entered as "Custom…" (2026-10 revamp).
            'presets' => ['7' => '1 week', '14' => '2 weeks', '30' => '1 month', '60' => '2 months', '90' => '3 months', '180' => '6 months', '365' => '1 year'],
            'unit' => 'days',
        ],
        'court_payment_window_minutes' => [
            'label' => 'Time to Pay Before a Booking Is Released (minutes)', 'group' => 'Court Reservation',
            'default' => '30', 'type' => 'number', 'min' => 10, 'max' => 1440,
            'help' => 'An unpaid online booking holds its slot this long, then frees it for others.',
            'presets' => ['10' => '10 minutes', '15' => '15 minutes', '30' => '30 minutes', '60' => '1 hour', '120' => '2 hours', '240' => '4 hours', '1440' => '1 day'],
            'unit' => 'minutes',
        ],
        // 2026-10 court revision (docs/plans/COURT_REVISION_PLAN.md §4): the
        // resident-facing reservation policy reads these, and staff are
        // warned (not blocked) when a resident-requested reschedule falls
        // outside them.
        'court_reschedule_notice_days' => [
            'label' => 'Notice Needed for a Resident-Requested Reschedule (days)', 'group' => 'Court Reservation',
            'default' => '3', 'type' => 'number', 'min' => 0, 'max' => 30,
            'help' => 'Shown in the reservation policy. Staff can still make an exception for a valid reason.',
            'presets' => ['0' => 'Any time', '1' => '1 day', '2' => '2 days', '3' => '3 days', '7' => '1 week'],
            'unit' => 'days',
        ],
        'court_resident_reschedule_limit' => [
            'label' => 'Free Reschedules a Resident Can Ask For', 'group' => 'Court Reservation',
            'default' => '1', 'type' => 'number', 'min' => 0, 'max' => 5,
            'help' => 'Per reservation. Reschedules the barangay makes itself never count.',
            'presets' => ['0' => 'None', '1' => 'Once', '2' => 'Twice'],
            'unit' => 'times',
        ],
        // 2026-10-09: the quarterly CBMR (includes/cbmr.php). The barangay
        // named the reports Q1 to Q4 but gave no deadline, so this default is
        // ours, not from a source: change it to the barangay's real one.
        'cbmr_due_days' => [
            'label' => 'Days After a Quarter Ends to Submit the CBMR', 'group' => 'CBMR',
            'default' => '10', 'type' => 'number', 'min' => 1, 'max' => 60,
            'help' => 'The report is due this many days after the quarter ends. A later one is marked late, not blocked.',
            'presets' => ['5' => '5 days', '10' => '10 days', '15' => '15 days', '30' => '30 days'],
            'unit' => 'days',
        ],
        // Phase 13 (mandatory court reservation payment). Deliberately a
        // DIFFERENT group ('Fees') than the two settings above  group
        // name is how modules/admin/barangay-settings/ and
        // modules/admin/document-settings/ ("Fees") each filter the
        // shared catalog down to the keys they own; this one is rendered
        // and saved on the Fees page, not here. See
        // BARANGAY_SETTINGS_PAGE_GROUPS in modules/admin/barangay-settings/.
        'court_reservation_fee' => [
            'label' => 'Court Reservation Fee', 'group' => 'Fees',
            'default' => '300.00', 'type' => 'number',
        ],
        // 2026-10 document request revision (docs/plans/DOCREQ_REVISION_PLAN.md
        // D5b): how many numbered copies a resident can print of one
        // online document. Frozen onto each request at issue
        // (document_request.copies_allowed), so a change only affects
        // documents issued afterwards. Moved from the Barangay Settings
        // page to Fees & Validity (group 'Fees') in the 2026-10 UX pass, so
        // every per-document rule is on one page; saved by that page's
        // controller (modules/admin/document-settings/).
        'docreq_online_copies' => [
            'label' => 'Printable Copies per Online Document', 'group' => 'Fees',
            'default' => '3', 'type' => 'number', 'min' => 1, 'max' => 10,
            'help' => 'A resident who uses them all, or needs it for a different purpose, files a new request. Between 1 and 10.',
        ],
    ];
}

/**
 * Current value of one setting  the stored row if there is one,
 * otherwise the catalog default (so a fresh install works before
 * anyone visits the settings page, same fallback convention
 * feature_flags uses).
 *
 * Cached per-request (a static array)  several pages read the same
 * key more than once (e.g. the court booking form reads both hours
 * plus renders them in a help string) and the value never changes
 * mid-request.
 */
function barangay_setting(string $key): string
{
    static $values = null;

    if ($values === null) {
        global $pdo;
        $values = [];
        foreach ($pdo->query('SELECT setting_key, setting_value FROM barangay_settings') as $row) {
            $values[$row['setting_key']] = $row['setting_value'];
        }
    }

    if (isset($values[$key])) {
        return $values[$key];
    }

    $catalog = barangay_settings_catalog();
    return $catalog[$key]['default'] ?? '';
}
