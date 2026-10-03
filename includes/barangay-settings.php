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
 * @return array<string, array{label: string, group: string, default: string, type: string, required?: bool}>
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
        'court_hour_open' => [
            'label' => 'Court Opening Time', 'group' => 'Court Reservation',
            'default' => '05:00', 'type' => 'time',
        ],
        'court_hour_close' => [
            'label' => 'Court Closing Time', 'group' => 'Court Reservation',
            'default' => '23:00', 'type' => 'time',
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
        // Registration-verification distance flag (see the Secretary
        // workload discussion this came out of): purely advisory  the
        // Resident Verification queue uses this to badge a pending
        // registration as "in area" / "review closely" and to sort by
        // distance, but Approve/Reject stays a manual per-record decision
        // either way. 'required' => false on the two coordinates lets the
        // feature stay OFF (no center configured) without blocking saves
        // of the unrelated Contact Info / Court Reservation groups on
        // this same form.
        'verification_center_lat' => [
            'label' => 'Verification Center Latitude', 'group' => 'Registration Verification',
            'default' => '', 'type' => 'text', 'required' => false,
        ],
        'verification_center_lng' => [
            'label' => 'Verification Center Longitude', 'group' => 'Registration Verification',
            'default' => '', 'type' => 'text', 'required' => false,
        ],
        'verification_radius_km' => [
            'label' => 'Expected Radius (km)', 'group' => 'Registration Verification',
            'default' => '5', 'type' => 'number',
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

/**
 * Great-circle distance between two lat/lng points, in kilometers
 * (Haversine formula). Used by the Resident Verification queue/review
 * page to flag how far a registration's reported GPS point is from the
 * configured 'verification_center_lat/lng'  a screening aid, not proof.
 *
 * The list page (modules/admin/resident-verification/index.php) computes
 * the same formula in SQL instead, because it needs to ORDER BY it before
 * LIMIT/OFFSET; this PHP version is for the single-record review page,
 * where there's nothing to sort.
 */
function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earth_radius_km = 6371.0;
    $lat_delta = deg2rad($lat2 - $lat1);
    $lng_delta = deg2rad($lng2 - $lng1);

    $a = sin($lat_delta / 2) ** 2
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lng_delta / 2) ** 2;

    return $earth_radius_km * 2 * atan2(sqrt($a), sqrt(1 - $a));
}
