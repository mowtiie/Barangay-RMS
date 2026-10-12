<?php
/**
 * The staff responsibilities notice shown once at first login (and again whenever STAFF_NOTICE_VERSION in
 * includes/constants.php goes up), together with choosing a new password when the administrator set a temporary one.
 * The page is modules/admin/first-login.php; require_login() sends staff there while $_SESSION['staff_notice_pending'] is set.
 * Have the adviser or the barangay's data protection contact read this wording before the defense.
 */

/** @return string[] the numbered points staff agree to */
function staff_notice_items(): array
{
    return [
        'Residents\' records are personal data protected by the Data Privacy Act of 2012 (RA 10173). Use them only for your work for ' . BARANGAY_NAME . ', and never copy, photograph or share them outside it.',
        'This account is yours alone. Do not share your username, password or login codes, do not sign in as someone else, and log out when you leave a shared computer.',
        'You can only reach what your role needs. Do not try to get around the system\'s access controls.',
        'Everything you do is recorded in the Audit Trail, which the Chairman reviews.',
        'Handle printed reports and documents that carry personal data with care, and dispose of them securely.',
        'Tell the Chairman at once if your device is lost or stolen, you think someone used your account, or you opened or changed a record by mistake.',
        'These duties continue after you leave your post.',
    ];
}
