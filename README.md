# Barangay Balibago, Lian RMS

A web-based Census Record Management System with an E-Services Portal
for Barangay Balibago, Lian, Batangas. BSIT capstone project
(STI College Balayan).

The system digitizes the barangay's census records and moves common
resident transactions online. It has two subsystems: a public
**Residents Portal** where residents request documents, reserve the
court, answer the census, and read announcements; and a
staff-facing **Record Management System** where barangay officials
manage those records and process the requests.

## Tech stack

- **Backend:** PHP (procedural, no framework)
- **Database:** MySQL / MariaDB, accessed through PDO prepared statements
- **Frontend:** vanilla HTML, CSS, and JavaScript (no build step)
- **Payments:** PayMongo API (test mode)
- **SMS:** Semaphore API  optional alert for urgent announcements (staff choose per post) and court reservation updates (confirmed, rescheduled, cancelled, refunded)
- **Email:** SMTP via PHPMailer (vendored, no Composer)  Electronic Payment Acknowledgements after PayMongo payments
- **Local dev:** XAMPP (Apache + MariaDB + PHP)

## Subsystems and modules

### 1.0 Residents Portal (public)

| Module | Description |
|---|---|
| 1.1.1 Document Request | Get a Barangay Clearance, Certificate of Indigency, Certificate of Residency, or Barangay ID online, issued instantly (free documents) or as soon as the PayMongo payment is confirmed; no staff review (2026-10 revision). Details come from the resident's verified record; purpose from a list or "Other"; no duplicate while the same document + purpose is still valid. |
| 1.1.2 Request Tracker | Now **My Documents** (2026-10 revision): "Print a copy" makes a numbered copy with its own QR code; there is no limit on how many copies a resident prints (2026-10, per adviser). Walk-in documents are listed read-only. |
| 1.1.3 Census | Resident census (plus **My Household**, 2026-10: a verified resident can report the people in their own household, reviewed by staff before anything changes); answers are reviewed by staff before being merged into the resident's record. Can include an optional ID photo (2026-10), used for the Barangay ID only after the reviewer approves it. Residents see their census's status (waiting / approved / not accepted, with the reviewer's reason), and saving again while one is pending updates it instead of filing a duplicate (2026-10). |
| 1.1.4 Court Reservation | Calendar of open / booked / blocked dates; residents pick a date, time, and purpose, agree to the reservation policy, and pay online. The reservation is confirmed as soon as payment goes through (2026-10 revision: no staff approval; see `docs/plans/COURT_REVISION_PLAN.md`). |
| 1.2 Chatbot | Rule-based FAQ assistant that answers common questions and points residents to the right e-service. It does not look up requests: it cannot check the status of a document request or a court reservation (adviser, 2026-10); residents use My Documents. |
| 1.3 Announcements | Barangay news and updates (up to 6 images each, with a gallery on the detail page), browsed one month at a time with a search, with an unread-notification bell for logged-in residents. Staff can also choose, per new announcement, to alert residents by email and/or SMS (2026-10); residents choose which channels they accept in My Profile. |
| 1.4 About | Barangay history, mission and vision, the public officials (Punong Barangay, Kagawads, SK Chairperson, Secretary, Treasurer: name, position and photo, read from Barangay Employee Records, 2026-10), and the purpose of the portal. |
| Registration & Verification | Residents sign up with an email code, then verify with a government-ID upload that staff compare by eye before the account gets full access. There is no location check (removed 2026-11, per the defense panel). |
| My Profile | View account details; opt in or out of SMS notifications for document requests, court reservations, and announcements, and of announcement emails; change your password or email address (2026-10, the new email is confirmed with a code) or phone number (2026-11, with your password). Empty fields are hidden, and ID, voter and health details stay masked until you press Show details. |
| Forgot password | "Forgot password?" on the login form: a 6-digit code is emailed, the resident enters it (six boxes, countdown timers, masked address), then sets a new password on a third step with a live length checklist and strength bar (2026-10). Email first, with a "text the code to my mobile number instead" option when the email isn't reachable (uses SMS credits, only on request). Same reply for unknown accounts, lockout on wrong codes, remembered devices signed out, security notice emailed. Staff passwords are reset by the System Administrator. See `includes/account-recovery.php`. |
| FAQ *(supporting page, 2026-10)* | Public, searchable questions about registering, documents, paying, the court, and privacy; answers quote live fees, hours and the court policy. Not in the approved proposal, confirm with the adviser. |
| Privacy Policy & Terms of Service | Legal/consent pages linked from the site footer; registration opens both in a read-then-accept modal (Terms, then Privacy) before the form unlocks. Both publish the data retention schedule. |
| One-time codes (OTP) | Registration confirms the resident's email with a 6-digit code. Login (residents and every staff role, System Administrator included) asks for a code after the password, sent by email with SMS as a fallback, unless the browser was remembered (30 days). Remembered devices can be signed out from My Profile, Staff Accounts or Resident Records. See `includes/otp.php` and `docs/plans/OTP_PLAN.md`. |
| Payment acknowledgement email | After paying a document or court reservation fee through PayMongo, the resident is emailed an Electronic Payment Acknowledgement (not an Official Receipt) and can view/print it from the request or reservation. Staff see the email's delivery status on the request/reservation and can resend it. See `includes/payment-acknowledgement.php`. |
| Data retention | A daily job permanently deletes or erases personal data on a published schedule (e.g. a released document's personal details and download expire after 30 days; ID photos are erased 30 days after verification), while keeping a minimal, auditable record. Every deletion is logged in the Audit Trail under the `system` account. Periods are configurable (within fixed bounds) by the Chairman/Secretary under Settings → Data Retention; shortening one previews how many existing records it would erase before saving. See `includes/data-retention.php`. |

### 2.0 Record Management System (staff)

| Module | Description |
|---|---|
| 2.1 Barangay Employee Records | Directory of barangay employees (officials and staff), past and present. Renamed from Officials & Staff (2026-10, per adviser). |
| 2.2 Resident Records | The core census record for every resident, with search, employment, education and sector details. No Add (2026-11): residents enter through Census Review, BHW Field Work or Walk-in Registration; confirm with the adviser. |
| 2.3 Document Request | Staff queue to review, approve, and release document requests; generates the verification QR code. A released document carries a "valid until" date (its document type's validity period, frozen at release); the public QR verification page marks an expired-but-genuine document accordingly and shows only what proves it is genuine (status, the holder's name, document type, reference code, copy, release and validity dates; never the purpose or any contact detail). **2026-10 revision:** staff no longer review online requests (they're issued automatically). A second tab, **Walk-in Issuance**, issues a walk-in on the spot (Resident Records autofill, predefined purpose, numbered copies each with its own QR code, amount collected recorded in Revenue, reprint), and the list became **Issued Documents** (Issued / Expired / Revoked filters; revoke with a reason, so the QR shows it as revoked; revoke & re-issue); see `docs/plans/DOCREQ_REVISION_PLAN.md`. **Printouts (2026-10):** the three certificates print as formal A4 certificates with per-document wording and a small QR; the Barangay ID prints as a real front-and-back ID card (staff photo or a paste-photo box, emergency contact). A Barangay Clearance can't be issued to a respondent in an unsettled blotter case (Punong Barangay's rule): online it's unavailable, and at walk-in staff can only proceed by confirming a different person with the same name (audit-logged). |
| 2.2.1 Resident Verification *(staff queue)* | Staff review of public registrations: the registration details, the government ID (shown only after a permission check), with search and a Status filter. An automatic ID check (image quality, and with Tesseract the wording, number and name) shows a verdict in the queue and an ID Check card on the review page. Approve, or reject with a reason (quick reasons from Settings, Rejection Reasons, or typed) that is emailed to the resident and shown on their next login. Chairman + Secretary. |
| 2.2.2 Census Review & BHW Intake *(staff)* | One queue for online, BHW-assisted and household-report census submissions, with a Possible Duplicates holding table (a suspected duplicate waits there, apart from the queue, until the Secretary decides). Review side by side, then Verify & Merge or Reject with a reason. BHW Census Intake encodes a household's members in a row. Chairman + Secretary decide; the BHW collects. |
| 2.2.3 Walk-in Registration *(new, 2026-11)* | A resident at the hall who wants a website account is registered by the Chairman or Secretary (own menu item). The BHW sets up a household member's account inside Field Work instead: intake searches the household's members first, offers an account to anyone without one, and can add a new person with a record and account at once (a guardian's consent for a child). Original ID checked in person, account Verified at once, a one-time temporary password on a printable slip, and a forced password change at first login. Not in the approved data dictionary (`resident_records.must_change_password`); confirm with the adviser. |
| 2.3.1 Court Reservations *(staff)* | List and calendar of reservations. No approval step (paid = Confirmed); staff reschedule or cancel, mark a refund Refunded, and block dates. Chairman + Secretary. |
| 2.3.2 Announcements *(staff)* | Add, edit and archive announcements with images (a live card preview beside the form); optionally email and/or SMS residents who accept that channel, after a confirmation. Chairman + Secretary. |
| 2.3.3 Payment Acknowledgements *(staff view)* | The Electronic Payment Acknowledgement on a request or reservation: delivery status, printable copy, and resend to the resident's current email. |
| 2.4 Blotter Records | Barangay blotter / incident reports. A tick box records that the complainant paid the filing fee (default ₱15, set under Fees & Validity), which shows in Revenue Records. |
| 2.4.2 Blotter Reasons *(new, 2026-10)* | Settings, Blotter Reasons: the predefined reasons a blotter is filed under (add, rename, reorder, archive), plus "Other". The blotter form picks a reason from this list instead of free text. Chairman + Secretary. |
| 2.8.8 Civil Statuses *(new, 2026-11)* | Settings, Civil Statuses: the civil status drop-down (Single, Married, Widowed, Separated, Annulled) used on every form, filter and report, editable by the Chairman and Secretary (add, rename, reorder, archive). Renaming updates every record that has it. |
| 2.8.9 Religions *(new, 2026-11)* | Settings, Religions: the religion drop-down on the census, Resident Records, Barangay Employee and BHW intake, editable by the Chairman and Secretary (add, rename, reorder, archive). Others type their religion under "Other". Renaming updates every record that has it. |
| 2.4.1 Dispute Settlement | Disputes recorded without opening a full blotter case (2026-10, per adviser). Same format as Blotter Records: list with search and status filter, add/edit, archive. Chairman + Secretary. |
| 2.5 Household Records | Households and their members. The BHW can view, add and edit households (not archive); `scripts/migrations/migrate-bhw-households.php` grants this on an existing database. |
| 2.5.1 Census Rounds *(new, 2026-10)* | The one-time household sweep a DILG request triggers: the Chairman schedules a round (he or the Head BHW closes it), BHWs mark each household counted as its roster is confirmed, and closing the round freezes the per-sitio household totals. Households without a mother or female guardian are counted from the roster (position in the family). Needs `migrate-survey-rounds.php`. |
| 2.5.2 CBMR | The quarterly Community Based Monitoring Report, under Reports in the menu: counted figures from the roster plus typed totals (no per-person health data). BHW or Secretary enters and submits; Chairman or Secretary can reopen. |
| 2.6 Revenue Records | Every document and court fee collected, with service, transaction ID (DOC-/CRT-year-number), particulars, who paid, the payment method used (E-Wallet, Credit/Debit Card, Cash, Bank Transfer) and amount; searchable by ref code, transaction ID or name. |
| 2.6.1 Document Fee & Validity Settings | The Chairman (`document_settings.fees`; the Secretary keeps Document Purposes) sets the peso fee and the validity period (months; 0 = never expires) for each of the four documents, plus the court reservation fee  previously hardcoded constants. Shown to staff as "Fees & Validity". A document's validity is frozen at release, so changing the period only affects documents released afterward. Also covers **Settings → Document Purposes** (2026-10): the predefined purposes offered per document, plus "Other" with typed text. |
| 2.6.2 Document Purposes | The predefined purposes offered per document, plus "Other". Add, rename, reorder, archive; existing requests keep their wording. |
| 2.7 Reports | Population, Gender List, Voter Status, Vaccination, Employment (unemployed list), Educational Attainment (the ALS list), Household Composition, Senior Citizen, Deceased Residents, Blotter, and Audit Trail reports, (the quarterly CBMR is 2.5.2, also under Reports in the menu), each filterable, printable, and exportable to CSV/PDF. The **Audit Trail** report is the audit log of every state-changing action (login, add/edit/archive, document release, …)  filterable by user and date, Admin/Chairman only. |
| 2.8.1 Staff Accounts | Manage staff accounts and roles. |
| ~~2.8.2 Activity Logs~~ | Withdrawn (2026-09)  the Audit Trail report (2.7) is the audit-log viewer; a separate Utilities screen over the same `user_logs` table was redundant. Logging itself is unchanged. |
| 2.8.3 Backup & Restore | Encrypted database backups (Backup Now, schedule status, history with Download) and a Danger-zone restore. |
| 2.8.4 Role Permissions | The Administrator sets, in a matrix, which module/action each staff role (Chairman/Secretary/BHW) may perform, plus on/off switches for the three resident e-services. Data-driven  access checks read the `role_permissions` table. Seed/reset with `scripts/migrations/migrate-permissions.php`. |
| 2.8.5 Barangay Settings | Chairman/Secretary edit barangay-wide values that were previously hardcoded: the public contact block and office hours (shown on About/Privacy Policy/Terms/the chatbot), the court reservation rules (opening/closing time, how far ahead residents can book, how long an unpaid online booking holds its slot, and the reservation policy's reschedule notice and free-reschedule limit), and the letterhead seals. The Punong Barangay's name and **uploaded signature** (2026-10, Chairman only by default) print on all four documents; each document keeps the signatory it was issued under. |
| 2.8.7 Data Retention Periods *(new, 2026-10)* | Settings, Data Retention: how many days each kind of personal data is kept, within limits, with a preview before shortening. Chairman only by default. |
| 2.5.3 Sitio Health Workers *(new, 2026-10-12)* | Each sitio has one Health Worker, assigned by the Head BHW, whom only the Chairman names; the Secretary and Chairman can only view the sitios. A household belongs to its sitio's Health Worker. Needs `migrate-sitio-bhw.php`. Not in the approved data dictionary; confirm with the adviser. |
| 2.8.6 Sitios *(new, 2026-10)* | The barangay's list of sitios (Settings, Sitios), managed by the Chairman/Secretary. Every sitio field (households, residents, officials, census, walk-in issuance) is a drop-down of this list; renaming a sitio updates every record that uses it. Not in the approved data dictionary; confirm with the adviser. |
| My Profile | Each signed-in staff member has the same two-tab page as a resident (2026-11): **My Details** (name, username, role, contact info; the name, username and role stay managed by the System Administrator) and **Security**, where they change their own password, email address (a code goes to the new address) and phone number, and sign out remembered devices. Each change signs out remembered devices, emails the old address a notice, tells the Chairman (email and phone) and goes to the Audit Trail. |

### Roles

System Administrator, Barangay Chairman, Barangay Secretary, Barangay
Health Worker (data collection only), and Resident. Every module is
gated by role.

The **System Administrator is an IT role, not a super-user** (adviser
revision, 2026-09): it can manage staff accounts (2.8.1), run Backup &
Restore (2.8.3), and read the Audit Trail  nothing else. The records
work is done by the Barangay Chairman and Secretary, and the Chairman
independently reviews the Audit Trail. See `CLAUDE.md` for the full
matrix.

### Access

The Residents Portal is the site root. Staff reach the Record Management
System login at **`/staff`** (a redirect to `modules/admin/login.php`), a
short address to hand staff. No resident page links to it (2026-10, per
adviser). On the live site, `.env` `STAFF_HOST` puts the staff system on its
own private host name (for example `staff.balibago-rms.online`): that host serves
only the staff side, and the public host returns 404 for `modules/admin/` and
`/staff`. See `docs/guides/SETUP.md` and Step 8a of
`docs/guides/DEPLOYMENT_GUIDE.md`.

## Documentation

- `docs/guides/SETUP.md`  local XAMPP setup
- `docs/guides/ENV.md`  the `.env` file: every setting, values per environment, keeping it safe
- `docs/guides/DEPLOYMENT_GUIDE.md`  step-by-step deployment to a live domain: hosting, DNS, database, HTTPS, email, cron jobs
- `docs/MODULE_SPEC.md`  full functional spec for every module
- `docs/DATABASE_SCHEMA.sql`  database schema
- `docs/ROADMAP.md`  build order
- `CLAUDE.md`  project conventions
