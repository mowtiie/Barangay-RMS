# Paper notes

Hand-written lookup notes for the paper sync agent (`docs/plans/PAPER_SYNC_AGENT_PLAN.md`, Phase 2A, decision I3).
One block per section the impact map names. The block title is the heading text exactly as the paper prints it
(numbers included), so a renumbered section is found by its title.

Use: find a section by its title, then read the real text from the slice in `paper-index.json`.
**A note is never quoted as "the paper says".** `Claim` is a short reminder written on 2026-11-07 from `v3g`; it may be stale.
`Source` lists the repo files that decide whether the section is still true. `Claim: not summarized yet` means nobody has
read that section for this file.

Format: `## <heading text>`, then `- Claim:` and `- Source:` lines.

## Scope and Limitations
- Claim: lists the resident modules (Services, Document Request, Tracker, Census, Court Reservation, Chatbot, Announcements, Registration, Login) and the user types. Admin is an IT role with no record access; the Chairman alone sets fees and validity, retention, the signature, rounds and the Head BHW.
- Source: CLAUDE.md (roles table, module map), docs/MODULE_SPEC.md, includes/permissions-catalog.php

## Requirements Documentation
- Claim: introduces Figure 1 and two subsystems, the Resident Page and the Record Management System; the hierarchy figures 2 to 11 follow.
- Source: includes/admin-sidebar.php (admin_nav_items()), includes/resident-sidebar.php, docs/thesis/diagrams/README.md

## 1.0 Residents Portal
- Claim: residents register, request documents, reserve the court, take the census, read announcements.
- Source: includes/resident-sidebar.php, modules/resident/portal/

## 2.0 Record Management System
- Claim: staff platform; access is divided by role (Administrator handles only staff accounts, permissions, backup and restore).
- Source: includes/admin-sidebar.php, includes/permissions-catalog.php, CLAUDE.md (roles table)

## 1.1 Services
- Claim: overview of document requests, tracker, census, court reservations; a switched-off service shows as temporarily unavailable.
- Source: includes/permissions-catalog.php (eservice.* flags), includes/role-guard.php (require_feature)

## 1.2 Chatbot
- Claim: rule-based keyword matcher; does not check request or reservation status.
- Source: includes/chatbot-rules.php, includes/faq.php

## 1.3 Announcements
- Claim: posts with up to six images; residents notified in the portal and optionally by email or SMS.
- Source: modules/resident/portal/, includes/mail-helper.php, includes/sms-helper.php

## 1.4 About
- Claim: barangay information, history, purpose, contact details.
- Source: includes/barangay-settings.php

## 1.1.1 Document Request
- Claim: filled from the verified record; issued when payment is confirmed or at once if free; four documents (Certificate of Indigency, Barangay Clearance, Certificate of Residency, Barangay ID); valid for a set period.
- Source: includes/constants.php, includes/document-*.php, includes/paymongo-helper.php, docs/plans/DOCREQ_REVISION_PLAN.md

## 1.1.2 Request Tracker
- Claim: My Documents shows awaiting payment, issued or revoked; view and print issued documents.
- Source: includes/document-*.php

## 1.1.3 Census
- Claim: residents answer the census and report their household under My Household; duplicates checked, staff verify before records are joined.
- Source: includes/survey*.php, docs/guides/CENSUS_WORKFLOW.md

## 1.1.4 Court Reservation
- Claim: reserve and pay online; confirmed when payment is confirmed, no staff approval.
- Source: includes/court-reservations.php, docs/plans/COURT_REVISION_PLAN.md

## 2.1 Requests & Services
- Claim: staff pages for announcements, court reservations and documents.
- Source: includes/admin-sidebar.php

## 2.2 Census
- Claim: checks census entries and supports the BHW household roster visits.
- Source: includes/admin-sidebar.php, includes/field-work.php

## 2.3 Records
- Claim: residents, households, blotters, revenue, officials and staff.
- Source: includes/admin-sidebar.php

## 2.4 Reports
- Claim: reports based on resident data; leads to the Reports figure.
- Source: includes/report-*.php, includes/admin-sidebar.php

## 2.5 Settings
- Claim: used by the Chairman and the Secretary, not the Administrator.
- Source: includes/permissions-catalog.php, includes/barangay-settings.php

## 2.6 Utilities
- Claim: Backup and Restore, Role Permissions, Staff Accounts, Downtime Copy.
- Source: includes/backup-helper.php, includes/admin-sidebar.php

## 2.1.1 Announcements
- Claim: Chairman and Secretary post, edit, archive; editing does not re-alert residents.
- Source: includes/mail-helper.php, includes/sms-helper.php

## 2.1.2 Court Reservations
- Claim: list and calendar, close dates, cancel or reschedule; refunds outside the system, marked afterwards.
- Source: includes/court-reservations.php, docs/plans/COURT_REVISION_PLAN.md

## 2.1.3 Document Requests
- Claim: view online issuances, revoke, issue walk-ins with numbered copies and a verifiable QR code.
- Source: includes/document-*.php, includes/qr.php, modules/verify-document.php, docs/plans/DOCREQ_REVISION_PLAN.md

## 2.1.3.1 Payment Acknowledgements
- Claim: shows the emailed Electronic Payment Acknowledgement, delivery state, print or resend; not an Official Receipt.
- Source: includes/payment-acknowledgement.php, includes/mail-helper.php

## 2.2.1 Census Review
- Claim: one queue (online, BHW intake, household reports); duplicates held; Secretary or Chairman verifies and merges or rejects.
- Source: includes/survey*.php, docs/guides/CENSUS_WORKFLOW.md

## 2.2.2 Census Rounds
- Claim: Chairman schedules; BHWs mark households counted in Field Work; Chairman or Head BHW closes the round.
- Source: includes/field-work.php, includes/round-assignments.php, CLAUDE.md (BHW and Head BHW rows)

## 2.2.3 Sitio Health Workers
- Claim: one BHW per sitio; only the Head BHW assigns; the Chairman names the Head BHW.
- Source: includes/sitios.php, includes/round-assignments.php

## 2.3.1 Blotter Records
- Claim: each blotter has a reason; unsettled blotters are checked when a Barangay Clearance is issued.
- Source: includes/document-*.php, CLAUDE.md (2.4, 2.4.2)

## 2.3.2 Dispute Records
- Claim: disputes without a full blotter; not in the Blotter Report; no effect on Barangay Clearance.
- Source: CLAUDE.md (2.4.1 Dispute Settlement), docs/MODULE_SPEC.md

## 2.3.3 Households
- Claim: members, roles, facility facts; BHWs can view, add and edit.
- Source: includes/census-fields.php, modules/admin/households/

## 2.3.4 Barangay Employee Records
- Claim: officials and staff including past administrations; Chairman only.
- Source: includes/official-terms.php, modules/admin/officials/

## 2.3.5 Resident Verification
- Claim: ID and map location reviewed; approve, or reject with a reason; only approved residents use e-services.
- Source: includes/permissions-catalog.php, CLAUDE.md (2.2.1)

## 2.3.6 Residents
- Claim: resident records with employment, education, sector details; can be marked deceased or moved out without deleting.
- Source: includes/census-fields.php, CLAUDE.md (resident weeding)

## 2.3.7 Revenue
- Claim: transactions from document applications and court reservations.
- Source: includes/paymongo-helper.php, CLAUDE.md (2.6 Revenue Records)

## 2.4.1 Audit Trail Report
- Claim: log of actions with who and when; filter by user and date; only the Chairman and the Administrator can open it.
- Source: includes/activity-logger.php, modules/admin/reports/audit-trail.php

## 2.4.2 Blotter Report
- Claim: blotter cases with parties, reason, status, date filed; filter, CSV, print.
- Source: includes/report-*.php

## 2.4.3 CBMR Report
- Claim: quarterly report; counts from records, health totals typed in as totals only; draft until submitted.
- Source: includes/cbmr.php

## 2.4.4 Deceased Residents Report
- Claim: residents marked deceased with date, place and cause; filter by date of death.
- Source: includes/report-*.php

## 2.4.5 Educational Attainment Report
- Claim: active residents by highest attainment (the ALS list); filter by level, age, sitio; BHW can open it.
- Source: includes/report-*.php, includes/permissions-catalog.php

## 2.4.6 Employment Report
- Claim: residents by employment status; opens on unemployed; students, retirees, homemakers not counted unemployed.
- Source: includes/report-*.php

## 2.4.7 Gender List Report
- Claim: residents by gender with male and female counts.
- Source: includes/report-*.php

## 2.4.8 Household Composition Report
- Claim: households by family make-up; by sitio or household; BHW can open it.
- Source: includes/report-*.php, includes/permissions-catalog.php

## 2.4.9 Population Report
- Claim: all residents with demographics.
- Source: includes/report-*.php

## 2.4.10 Senior Citizen Report
- Claim: senior citizens with demographics.
- Source: includes/report-*.php

## 2.4.11 Vaccination Report
- Claim: residents by vaccination status with counts; filter by sitio, gender, age.
- Source: includes/report-*.php

## 2.4.12 Voter Status Report
- Claim: voters and non-voters with counts.
- Source: includes/report-*.php

## 2.5.1 Barangay Information
- Claim: contact details, court booking hours, seals, Punong Barangay name and signature (Chairman only for the signature).
- Source: includes/barangay-settings.php, includes/document-signatory.php

## 2.5.2 Blotter Reasons
- Claim: predefined reasons the Chairman and Secretary can add, rename, reorder, archive; filed blotters keep their wording.
- Source: CLAUDE.md (2.4.2 Blotter Reasons)

## 2.5.3 Data Retention
- Claim: Chairman sets how long personal data is kept before it is erased.
- Source: includes/data-retention.php (retention_rules()), modules/admin/data-retention/

## 2.5.4 Document Purposes
- Claim: purposes list with Other for a typed purpose; Secretary and Chairman maintain it.
- Source: CLAUDE.md (2.6.2 Document Purposes)

## 2.5.5 Fees and Validity
- Claim: Chairman sets the fee and validity of each of four documents and the court fee.
- Source: CLAUDE.md (2.6.1), includes/constants.php

## 2.5.6 Sitios
- Claim: list of sitios used by every sitio field.
- Source: includes/sitios.php, modules/admin/sitios/

## 2.6.1 Backup and Restore
- Claim: back up the database and restore after hardware or server problems.
- Source: includes/backup-helper.php, modules/admin/utilities/

## 2.6.2 Role Permissions
- Claim: Administrator toggles each role's actions per module and the resident e-service flags; changes are audited; Administrator access is fixed.
- Source: includes/permissions-catalog.php, includes/permissions.php, modules/admin/permissions/

## 2.6.3 Staff Accounts
- Claim: Administrator adds, edits, archives staff accounts; temporary password; Chairman notified.
- Source: docs/plans/STAFF_ACCOUNTS_PLAN.md, includes/auth-helpers.php

## 2.6.4 Downtime Copy
- Claim: read-only laptop copy for lookups when the internet is down; saves refused.
- Source: includes/read-only.php, docs/guides/DOWNTIME_COPY.md

## Data Privacy
- Claim: cites RA 10173; collects only what is needed; resident records visible only to the Chairman, Secretary and BHWs (household data); Administrator cannot open them.
- Source: includes/data-retention.php, includes/permissions-catalog.php, CLAUDE.md (Security and compliance)

## Standard Cybersecurity
- Claim: prepared statements, CSRF tokens, escaped output, hashed passwords (8 to 64 characters with extra rules), double validation, server-side role checks, upload checks.
- Source: includes/auth-helpers.php, includes/csrf-token.php, includes/html-sanitizer.php, docs/testing/SQLI_AUDIT.md

## Testing
- Claim: unit, integration and system testing following ISO/IEC 25010; counts and tables come from results.json only.
- Source: docs/thesis/testing/results.json, docs/thesis/testing/build-test-tables.php

## Entity Diagram
- Claim: not summarized yet.
- Source: docs/DATABASE_SCHEMA.sql, docs/thesis/diagrams/

## Entity Relationship Diagram
- Claim: not summarized yet.
- Source: docs/DATABASE_SCHEMA.sql, docs/thesis/diagrams/

## Data Flow Diagram
- Claim: not summarized yet.
- Source: docs/thesis/diagrams/ (Fig38 to Fig65), docs/thesis/notes/DICTIONARIES_AND_DIAGRAMS.txt

## Description of Prototype
- Claim: not summarized yet.
- Source: modules/, docs/thesis/figures/

## Residents Portal
- Claim: not summarized yet.
- Source: modules/resident/, docs/thesis/figures/

## Record Management System
- Claim: not summarized yet.
- Source: modules/admin/, docs/thesis/figures/

## Objectives
- Claim: not summarized yet.
- Source: docs/MODULE_SPEC.md, CLAUDE.md (module map)

## PayMongo API
- Claim: not summarized yet.
- Source: includes/paymongo-helper.php, modules/webhooks/

## PHP, HTML, CSS and JavaScript
- Claim: not summarized yet.
- Source: CLAUDE.md (tech stack)

## PHPMailer
- Claim: not summarized yet.
- Source: includes/mail-helper.php

## Semaphore SMS
- Claim: not summarized yet.
- Source: includes/sms-helper.php

## OpenStreetMap and Leaflet
- Claim: not summarized yet.
- Source: CLAUDE.md (location verification), includes/census-fields.php

## Testing Approach
- Claim: not summarized yet.
- Source: docs/thesis/testing/results.json

## Unit Testing
- Claim: not summarized yet.
- Source: docs/thesis/testing/results.json, docs/thesis/testing/functionality_names.py, docs/thesis/testing/build-test-tables.php

## User Acceptance
- Claim: not summarized yet.
- Source: docs/thesis/uat/

## Not needed
Headings that do not follow the system's code, so the check does not ask for a note. Exact heading text, one per line.
- APPROVAL SHEET
- ACKNOWLEDGEMENTS
- ABSTRACT
- TABLE OF CONTENTS
- INTRODUCTION
- Project Context
- Purpose and Description
- Review of Related Literature/Studies/Systems
- METHODOLOGY
- Technical Background
- Laptop (with at least 12th Gen Intel Core i7-1255u 1.70GHz CPU and 16GB of RAM)
- Visual Studio Code
- PhpMyAdmin
- XAMPP
- Web Browser
- Version Control Software (e.g., Git)
- Requests and Services consist of three sub-modules: Announcements, Court Reservations, and Document Requests
- Phase 1: Requirements Planning
- Phase 2: User Design
- Phase 3: Rapid Construction
- Phase 4: Cutover
- Development
- Anti-Copyright Infringement
- Anti-Plagiarism
- Implementation Plan
- Implementation Results
- CONCLUSION
