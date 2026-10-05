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
 * under the field on the settings page.
 *
 * @return array<string, array{label: string, group: string, default: string, type: string, required?: bool, min?: int, max?: int, help?: string}>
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
        // Printed above the "Punong Barangay" signature line on every
        // released document (includes/document-print.php). Optional: blank
        // prints the line with no name, as before.
        'punong_barangay_name' => [
            'label' => 'Punong Barangay (name on documents)', 'group' => 'Document Signatory',
            'default' => '', 'type' => 'text', 'required' => false,
            'help' => 'Printed above the signature line on released documents, e.g. Juan Dela Cruz. Update it after each election.',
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
            'help' => 'Between 7 and 365 days from today.',
        ],
        'court_payment_window_minutes' => [
            'label' => 'Time to Pay Before a Booking Is Released (minutes)', 'group' => 'Court Reservation',
            'default' => '30', 'type' => 'number', 'min' => 10, 'max' => 1440,
            'help' => 'An unpaid online booking holds its slot this long, then frees it for others. Between 10 and 1440 (one day).',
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
        // 2026-10 document request revision (docs/DOCREQ_REVISION_PLAN.md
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
