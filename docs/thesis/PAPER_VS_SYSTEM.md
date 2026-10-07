# Paper vs. System: What Changed Since the Approved Proposal

Working log for the "changes since the proposal" section of the paper and
for the defense. Status: `todo` (paper still says the old thing), `edit`
(paper edit in progress), `done`. "Adviser" = needs the adviser's sign-off.
Written from a read of the paper's text on 2026-10-07; the paper's figures
were not inspected.

Source of truth for the system: `CLAUDE.md`, `docs/MODULE_SPEC.md`,
`docs/DATABASE_SCHEMA.sql`, and the plan documents in `docs/`.

## 1. Technology

| Paper says | System now | Status |
|---|---|---|
| Microsoft SQL Server, SSMS | MySQL / MariaDB via phpMyAdmin | done (revised copy) |
| (PHP never mentioned) | PHP backend, no framework; vanilla HTML/CSS/JS | done (revised copy) |
| Cloud storage for media | Local `uploads/` with deny rules | done (revised copy) |
| Dedicated web server | Shared PHP/MySQL hosting, domain, SSL | done (revised copy) |
| PayMongo (e-wallet, bank) | PayMongo, test mode for the demo | ok, add "test mode" |
| (no email/SMS tools) | PHPMailer email, Semaphore SMS | done (revised copy; Resources entries still to add) |
| (no maps) | OpenStreetMap + Leaflet for the location check | done (revised copy; Resources entry still to add) |

## 2. Roles and access

| Paper says | System now | Status |
|---|---|---|
| Administrator has full control | IT only: users, backup/restore, role permissions, audit trail. No resident, household, blotter, document, revenue or officials records. | done (revised copy) |
| Security objective lists Administrator, Secretary, Chairman only | Plus the BHW | done (revised copy) |
| Secretary does backup (objectives) / Administrator (scope) | Administrator only | done (revised copy) |
| BHW inputs and updates resident information in their "purok" | BHW: survey intake and household view/add/edit. Cannot edit resident records. "Sitio", not purok. | done (revised copy) |
| Chairman monitors "activity logs" | Audit Trail report (Chairman and Administrator) | done (revised copy) |
| (no role matrix) | Administrator sets each staff role's permissions in Role Permissions (2.8.4) | todo |

## 3. Modules and flows

| Area | Paper says | System now | Status |
|---|---|---|---|
| Documents | 3 in the scope, 5 in 1.1.1 (incl. Certificate to File Action) | 4: Clearance, Indigency, Residency, Barangay ID | done (revised copy) |
| Document request | Staff review, then release; tracker "submission / evaluation / completed" | No staff review. Online: instant if free, or when PayMongo confirms. Walk-in issued on the spot. Numbered copies, validity, revoke, QR verification page. | todo, adviser |
| Payment | Pay, then wait for an email to claim | Digital copy right after payment; Electronic Payment Acknowledgement email (not an Official Receipt) | todo |
| Court reservation | Staff approve/reject; red = booked, blue = event/holiday | No approval: paid = Confirmed. Staff cancel or reschedule; refunds are manual and tracked; reservation policy shown and accepted. Calendar colours differ. | todo, adviser |
| Registration | GPS + government ID | Plus email confirmation code, real OpenStreetMap boundary check, scroll-to-accept terms | todo |
| Login | Username and password | Plus one-time login codes, lockout, remembered devices, forgot password, change password/email | todo |
| Survey | Saved straight to the profile | Goes to a review queue with a duplicate check; the Secretary verifies and merges. Optional ID photo. BHW intake links a household. Status card for residents. | todo, adviser |
| Announcements | SMS when offline | Staff choose email and/or SMS per post; residents opt in per channel; up to 6 images | todo |
| Utilities | System Users, Activity Logs, Backup | Activity Logs withdrawn (Audit Trail instead); Backup is 2.8.3 | done (revised copy) |
| Household and Revenue | One module in the scope | Two separate modules (2.5, 2.6) | done (revised copy) |
| Reports | 5 + Audit Trail | 6 + Audit Trail (adds Deceased Residents); CSV and print-to-PDF export | todo |
| Residents | Add / update / archive | Plus weeding (deceased, moved out) | todo, adviser |
| Not in the paper | | Fees, Barangay Settings, data retention, signatures and seals, payment acknowledgement, notification bell, dark mode, RSS feed | todo |

## 4. Data dictionary

| Paper says | System now | Status |
|---|---|---|
| 10 tables | About 30. Not in the approved dictionary: `households`, `survey_submissions`, `user_access`, `payment_type`, `document_request_status`, `backup_logs`, `court_blocked_dates`, `otp_codes`, `trusted_devices`, `email_log`, `sms_log`, `login_attempts`, `role_permissions`, `feature_flags`, `document_signatories`, and more | todo, adviser |
| `resident_records.pob` (text) | `pob_city` + `pob_province` | todo |
| `users.password varchar(50)` | Hashed password in a wider column | todo |
| `announcements.announcement_title varchar(25)` | `varchar(100)` | todo |
| Typos: `civi_status`, `precint_no`, `Iname`, `ate_added` | | todo |
| Resident ERD has "Education Attained"; the dictionary does not | Not in the system | decide |
| Many extra columns on `resident_records` | Verification, GPS, weeding, notification flags, email verified date | todo |

## 5. Claims the paper makes that the system does not meet

- Vaccinated / unvaccinated and unemployed reports (problems, benefits). No such report.
- A printable personal information sheet per resident (2.2). Not found in the code.
- Figure 16: "the System User can access the information of many residents". No longer true for the Administrator.

## 6. Interview versus the paper (defense risks)

- Only one interview (the Barangay Captain). Court reservation conflicts, the chatbot and BHW survey workload were not asked about.
- He said no records were lost and he is not worried about digital privacy.
- He prefers walk-in because staff can question the person; his main problem is people who lie about living in the barangay.
- He said the barangay pays by check and holds no cash.
- PWD and senior citizen lists are kept by separate association presidents; the BHW has its own president.
- VAWC and minors' blotters are not readable even by the captain.
- The treasurer usually issues clearances; there is no treasurer role.

## 7. References

- Cited in the text but not in the list: UN E-Government Survey (2022), World Bank (2023), Luna & Reyes (2024), Palana (2022), Spinellis (2021).
- Name mismatches between text and list: Khatun / Fatema, Tejwok / Simon, Nagesh / Badu.
- Listed but never discussed: DILG LGUSS-BIMS.
