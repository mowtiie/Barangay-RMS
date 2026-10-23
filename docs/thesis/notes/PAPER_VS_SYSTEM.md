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
| BHW inputs and updates resident information in their "purok" | BHW: census intake and household view/add/edit. Cannot edit resident records. "Sitio", not purok. | done (revised copy) |
| Chairman monitors "activity logs" | Audit Trail report (Chairman and Administrator) | done (revised copy) |
| (no role matrix) | Administrator sets each staff role's permissions in Role Permissions (2.8.4) | todo |

## 3. Modules and flows

| Area | Paper says | System now | Status |
|---|---|---|---|
| Documents | 3 in the scope, 5 in 1.1.1 (incl. Certificate to File Action) | 4: Clearance, Indigency, Residency, Barangay ID | done (revised copy) |
| Document request | Staff review, then release; tracker "submission / evaluation / completed" | No staff review. Online: instant if free, or when PayMongo confirms. Walk-in issued on the spot. Numbered copies with no print limit (adviser, 2026-10-11), validity, revoke, QR verification page. | todo, adviser |
| Payment | Pay, then wait for an email to claim | Digital copy right after payment; Electronic Payment Acknowledgement email (not an Official Receipt) | todo |
| Court reservation | Staff approve/reject; red = booked, blue = event/holiday | No approval: paid = Confirmed. Staff cancel or reschedule; refunds are manual and tracked; reservation policy shown and accepted. Calendar colours differ. | todo, adviser |
| Registration | GPS + government ID | Plus email confirmation code, real OpenStreetMap boundary check, scroll-to-accept terms | todo |
| Login | Username and password | Plus one-time login codes, lockout, remembered devices, forgot password, change password/email | todo |
| Census | Saved straight to the profile | Goes to a review queue with a duplicate check; the Secretary verifies and merges. Optional ID photo. BHW intake links a household. Status card for residents. | todo, adviser |
| Announcements | SMS when offline | Staff choose email and/or SMS per post; residents opt in per channel; up to 6 images | todo |
| Utilities | System Users, Activity Logs, Backup | Activity Logs withdrawn (Audit Trail instead). The paper's Figure 5 already shows only System Users 2.8.1 and Backup and Restore 2.8.2, so the paper keeps 2.8.2 (the system numbers it 2.8.3) | done (revised copy) |
| Household and Revenue | One module in the scope | Two separate modules (2.5, 2.6) | done (revised copy) |
| Reports | 5 + Audit Trail | 6 + Audit Trail (adds Deceased Residents); CSV and print-to-PDF export | todo |
| Residents | Add / update / archive | Plus weeding (deceased, moved out) | todo, adviser |
| Census Rounds (2.5.1) | Not in the paper | A scheduled household sweep (a DILG request triggers it). The Chairman schedules and closes a round (the Head BHW can also close it); the BHW does the house visits and marks each household counted; the Secretary only views progress and approves the member changes a visit proposes. Closing freezes the totals. | todo, adviser |
| Field Work (house visit) | Not in the paper | BHW screen per household: toilet, water and garbage, members' role, family, education and work. Member changes go to the Secretary for review; facilities save directly. | todo, adviser |
| Sitio Health Workers (2.5.3) and Head BHW | Not in the paper (it mentions a BHW per "purok") | Each sitio has one BHW. The Head BHW assigns them, and the Chairman names the Head BHW. A household belongs to its sitio's BHW. Adds `sitios.bhw_user_id` and `users.is_head_bhw`. | todo, adviser |
| CBMR (2.5.2) | Not in the paper | Quarterly Community Based Monitoring Report. Population, household and facility lines are counted from the roster; health lines (pregnancy, nutrition, immunization, TB and so on) are totals the BHW or Secretary types, with no per-person health data. Submitting freezes it. Adds `cbmr_reports`. | todo, adviser |
| BHW access | BHW inputs and updates resident information | Beyond the approved role table: household view/add/edit, Field Work, CBMR, marking households counted, a read-only resident record (roster fields only) and the Household Composition and Educational Attainment reports. The adviser's approval is not on file. | adviser |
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

- ~~Vaccinated / unvaccinated and unemployed reports~~ Built 2026-10-08 (Vaccination Report, Employment Report). Update the paper report lists and drop them from the Recommendations.
- A printable personal information sheet per resident (2.2). Not built (not chosen): reword the paper or keep it as a recommendation.
- ~~Educational attainment, PWD / sector flags~~ Built 2026-10-08 (new columns, flagged for the adviser).
- Figure 16: "the System User can access the information of many residents". No longer true for the Administrator.

## 6. Interview versus the paper (defense risks)

- Only one interview (the Barangay Captain). Court reservation conflicts, the chatbot and BHW census workload were not asked about.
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

## 8. The figures themselves (checked 2026-10-07, all 27 diagram images)

Style: Chen entity diagrams (box plus attribute ovals), tiny ERDs (two boxes, a diamond, crow's-foot ends), Yourdon-style DFDs (one external entity, 3 or 4 numbered processes, one data store), box-chart hierarchies. All are raster pictures with no source file.

| Figure | What the picture shows | Problem |
|---|---|---|
| 1 to 4 (hierarchies) | Modules 1.0 to 2.8 | Old module set: no role permissions, fees, settings. "Administrative Records" (2.1) is called Officials and Staff in the text. Figure 2 has Chatbot but the text says the sections are Home, Services, Announcements, About. |
| 5 (Utilities) | System Users 2.8.1, Backup and Restore 2.8.2 | Already two modules; the old text said three (with Activity Logs). The revised text now matches the picture. |
| 7 (Resident) | Includes Education Attained and Recorded Date | Dictionary and system have neither; it omits Occupation, House No. and Precinct No., which the dictionary has. |
| 8, 9, 11, 13 | Entity attributes | Much shorter than the real tables (no status, reference code, payment, QR, refund, and so on). |
| 12 (Blotter) | Time Filed, Incident Location, Type of Complaint, and Address and Contact Number for both parties | None of these exist in the dictionary or the system (it has names, title, description, status, date filed). Decide: add the fields or redraw. |
| 14 to 17 (ERDs) | Resident-Request-Barangay Document; Resident-View-Announcement; Staff-Access Information-Resident; Staff-PostUpdate-Announcement | Figures 16 and 17 have the same caption but show different things. "Barangay Staff" in the ERDs is "System User" elsewhere. Fine as conceptual diagrams. |
| 18 (Context) | Four entities (Secretary, Chairman, Resident, Administrator) | No BHW, no PayMongo, no email or SMS. The Administrator gets a "Database" flow. |
| 19 (Administrator DFD) | One process, Add New System User | Text says add, update and archive; no role permissions or backup. |
| 20 (Resident records DFD) | Add resident, Select Resident, Generate Resident Profile, Print Resident Profile | Confirms the paper promises a printable resident profile; the system has none (see section 5). |
| 22 (Blotter DFD) | Add New Blotter | Text says records can be exported to PDF; the picture shows no export. |
| 23 (Online document request) | Secretary views, approves or rejects, generates and releases | Outdated: there is no staff review now. Resident, payment through PayMongo and instant issue are missing. |
| 25 (Reports DFD) | Starts with Add New Resident Record | Odd for a reports flow; should start at Select Type of Report. |
| 26 (Resident document DFD) | Send application, Track, Print/Save | The text describes QR verification, which the picture does not show. |
| Missing entirely | | No DFD for registration and verification, login and codes, court reservation, census or BHW intake, chatbot, payment, or backup. |
| Gantt chart | Proposal-phase rows only (February to June) | No rows for development, testing or deployment, although the paper uses RAD. The "15th week of February" text does not match the chart. |


## 9. Numbering difference: Utilities

The paper numbers Utilities 2.8.1 System Users, 2.8.2 Backup and Restore,
2.8.3 Role Permissions, 2.8.4 Settings (no gap where Activity Logs was). The
system's docs (`docs/MODULE_SPEC.md`, `README.md`, `CLAUDE.md`) keep the older
2.8.3 Backup and Restore, 2.8.4 Role Permissions, 2.8.5 Barangay Settings. Both
refer to the same pages; only the numbers differ. Say so if a panelist asks.
