<?php
// Application constants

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

// Court reservation statuses. 'Pending' no longer means "just submitted"
// — since the payment gate (Phase 13), a reservation is created as
// PENDING_PAYMENT and only becomes PENDING (paid, awaiting staff
// decision) once PayMongo confirms payment via the webhook. EXPIRED is
// an unpaid PENDING_PAYMENT row whose payment window lapsed.
define('COURT_STATUS_PENDING', 'Pending');
define('COURT_STATUS_PENDING_PAYMENT', 'Pending Payment');
define('COURT_STATUS_APPROVED', 'Approved');
define('COURT_STATUS_REJECTED', 'Rejected');
define('COURT_STATUS_EXPIRED', 'Expired');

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

// Pagination
define('ITEMS_PER_PAGE', 15);
