<?php
// Application constants

// The barangay's name. "Balibago" alone is ambiguous (there are several in the
// Philippines), so every user-facing mention of the barangay uses one of these
// instead of a bare "Balibago". Identifiers (file names, the domain, e-mail
// addresses) are not names and stay as they are.
define('BARANGAY_NAME', 'Barangay Balibago, Lian');
define('BARANGAY_NAME_FULL', 'Barangay Balibago, Lian, Batangas');

// Shown as "Last updated" on the Privacy Policy and Terms. Change it whenever either text changes.
define('POLICY_LAST_UPDATED', 'October 12, 2026');

// Stored with each registration (resident_records.consent_version). Raise it whenever the Terms or the Privacy Policy change in substance.
define('POLICY_VERSION', 1);

// The staff responsibilities notice (includes/staff-notice.php). Raise it when the wording changes and every staff member sees it again.
define('STAFF_NOTICE_VERSION', 1);

// User roles
define('ROLE_ADMIN', 'System Administrator');
define('ROLE_CHAIRMAN', 'Barangay Chairman');
define('ROLE_SECRETARY', 'Barangay Secretary');
define('ROLE_BHW', 'Barangay Health Worker');
define('ROLE_RESIDENT', 'Resident');

// Document types (canonical list)
define('DOC_TYPES', [
    1 => 'Barangay Clearance',
    2 => 'Certificate of Indigency',
    3 => 'Certificate of Residency',
    4 => 'Barangay ID',
]);

// Document request statuses
define('DOC_STATUS_PENDING', 'Pending');
define('DOC_STATUS_APPROVED', 'Approved');
define('DOC_STATUS_RELEASED', 'Released');
define('DOC_STATUS_REJECTED', 'Rejected');

// Court reservation statuses (2026-10 revision, docs/plans/COURT_REVISION_PLAN.md
// §5). A reservation is created as PENDING_PAYMENT; once PayMongo confirms
// payment it is CONFIRMED (no staff approval). Staff can CANCEL a confirmed
// one. EXPIRED is an unpaid PENDING_PAYMENT row whose payment window lapsed.
// 'Approved' was migrated to CONFIRMED (scripts/migrations/migrate-court-revision.php).
// PENDING (paid, awaiting staff) and REJECTED are legacy: PENDING is retired
// in Phase 2 when the webhook confirms directly; REJECTED stays only on
// rows from before the revision.
define('COURT_STATUS_PENDING_PAYMENT', 'Pending Payment');
define('COURT_STATUS_CONFIRMED', 'Confirmed');
define('COURT_STATUS_CANCELLED', 'Cancelled');
define('COURT_STATUS_EXPIRED', 'Expired');
define('COURT_STATUS_PENDING', 'Pending');    // legacy, see above
define('COURT_STATUS_REJECTED', 'Rejected');  // legacy, see above

// court_reservations.refund_status: a paid reservation that was cancelled
// (or paid after it expired) owes a manual refund; staff mark it refunded.
define('COURT_REFUND_DUE', 'Due');
define('COURT_REFUND_REFUNDED', 'Refunded');

// Survey verification statuses
define('SURVEY_STATUS_PENDING', 'Pending Verification');
define('SURVEY_STATUS_VERIFIED', 'Verified');
define('SURVEY_STATUS_REJECTED', 'Rejected');

// File upload settings
define('MAX_UPLOAD_SIZE', 5242880); // 5MB in bytes
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif']);
define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif']);

// Government ID uploads (resident registration verification, Phase 6B).
// Narrower than ALLOWED_IMAGE_TYPES (no GIF; a scanned/photographed ID
// is a photo or a PDF, never an animation) and includes application/pdf,
// which ALLOWED_IMAGE_TYPES deliberately doesn't cover since it's not an
// image format. Maps MIME type -> the extension the stored file gets,
// so the extension always matches what finfo actually detected in the
// file's bytes, never what the uploader's filename claimed.
define('ALLOWED_ID_DOCUMENT_TYPES', [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'application/pdf' => 'pdf',
]);

// Government ID types a resident can pick from when registering
// (MODULE_SPEC.md Registration section, "PhilSys, Driver's License,
// Passport, UMID, Postal ID, Voter's ID/Certification, Senior Citizen
// ID, or other recognized gov't ID").
define('GOV_ID_TYPES', [
    'PhilSys ID',
    "Driver's License",
    'Passport',
    'UMID',
    'Postal ID',
    "Voter's ID/Certification",
    'Senior Citizen ID',
    'Other',
]);

// Resident registration verification statuses (resident_records.verification_status).
define('VERIFICATION_PENDING', 'Pending');
define('VERIFICATION_VERIFIED', 'Verified');
define('VERIFICATION_REJECTED', 'Rejected');

// The civil status choices every form, report filter and validator offers
define('DEFAULT_POSTAL_CODE', '4216');   // Lian, Batangas
define('CIVIL_STATUSES', ['Single', 'Married', 'Widowed', 'Separated', 'Divorced']);
define('GENDERS', ['Male', 'Female']);

// Pagination
define('ITEMS_PER_PAGE', 15);

// Place of birth (2026-10, per adviser): split from one free-text `pob`
// field into City/Municipality (free text) + Province (this fixed list),
// on resident_records, document_request and officials_staffs. The 82
// provinces plus Metro Manila (a region with no province) and a catch-all
// for people born abroad. Alphabetical; see includes/place-of-birth.php.
define('POB_PROVINCE_ABROAD', 'Outside the Philippines');
define('PH_PROVINCES', [
    'Abra', 'Agusan del Norte', 'Agusan del Sur', 'Aklan', 'Albay', 'Antique',
    'Apayao', 'Aurora', 'Basilan', 'Bataan', 'Batanes', 'Batangas', 'Benguet',
    'Biliran', 'Bohol', 'Bukidnon', 'Bulacan', 'Cagayan', 'Camarines Norte',
    'Camarines Sur', 'Camiguin', 'Capiz', 'Catanduanes', 'Cavite', 'Cebu',
    'Cotabato', 'Davao de Oro', 'Davao del Norte', 'Davao del Sur',
    'Davao Occidental', 'Davao Oriental', 'Dinagat Islands', 'Eastern Samar',
    'Guimaras', 'Ifugao', 'Ilocos Norte', 'Ilocos Sur', 'Iloilo', 'Isabela',
    'Kalinga', 'La Union', 'Laguna', 'Lanao del Norte', 'Lanao del Sur', 'Leyte',
    'Maguindanao del Norte', 'Maguindanao del Sur', 'Marinduque', 'Masbate',
    'Metro Manila', 'Misamis Occidental', 'Misamis Oriental', 'Mountain Province',
    'Negros Occidental', 'Negros Oriental', 'Northern Samar', 'Nueva Ecija',
    'Nueva Vizcaya', 'Occidental Mindoro', 'Oriental Mindoro', 'Palawan',
    'Pampanga', 'Pangasinan', 'Quezon', 'Quirino', 'Rizal', 'Romblon', 'Samar',
    'Sarangani', 'Siquijor', 'Sorsogon', 'South Cotabato', 'Southern Leyte',
    'Sultan Kudarat', 'Sulu', 'Surigao del Norte', 'Surigao del Sur', 'Tarlac',
    'Tawi-Tawi', 'Zambales', 'Zamboanga del Norte', 'Zamboanga del Sur',
    'Zamboanga Sibugay',
    POB_PROVINCE_ABROAD,
]);
