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

// Court reservation statuses
define('COURT_STATUS_PENDING', 'Pending');
define('COURT_STATUS_APPROVED', 'Approved');
define('COURT_STATUS_REJECTED', 'Rejected');

// Survey verification statuses
define('SURVEY_STATUS_PENDING', 'Pending Verification');
define('SURVEY_STATUS_VERIFIED', 'Verified');
define('SURVEY_STATUS_REJECTED', 'Rejected');

// File upload settings
define('MAX_UPLOAD_SIZE', 5242880); // 5MB in bytes
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif']);
define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif']);

// Pagination
define('ITEMS_PER_PAGE', 15);
