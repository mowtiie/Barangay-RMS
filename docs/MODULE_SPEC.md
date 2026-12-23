# Module Spec (post-revision)
This is the working spec, the thesis text plus every change from
`Proposal_Revisions_PasteReady.md` already merged in. Treat this file,
not the original PDF, as the source of truth while building.

---

## 1.0 Residents Portal (public-facing)

> REVISION (2026-11, design review of the top bar): the signed-in portal's top bar is one 62px row at every width
> (`header.navbar--portal`). It shows the logo and "Barangay Balibago, Lian" (two lines on a narrow phone), the bell, and
> the menu button below 768px. From 600px the theme switch, the username (an icon only between 600 and 767px) and Log out
> sit in the bar; below 600px they are an **Account** block at the bottom of the menu, under the page links. Every control
> is 44px, and the menu button reports whether it is open. The staff bar is unchanged.

### 1.1.1 Document Request
Resident fills out an application for one of the **four canonical
documents**: Barangay Clearance, Certificate of Indigency, Certificate
of Residency, Barangay ID. Pays via E-wallet or bank transfer
(PayMongo, test mode during demo). On submit, creates a
`document_request` row with status "Submitted."

> REVISION (2026-10, per adviser, confirm; `docs/plans/DOCREQ_REVISION_PLAN.md`
> Phase 5). No staff review: a verified resident's document is **issued
> instantly**, on submit when the document is free, or the moment
> PayMongo confirms payment (the webhook). Details come from the
> resident's own verified record (read-only on the form). PayMongo is the
> only online payment; a document whose fee is below PayMongo's ₱100
> minimum, or with PayMongo unconfigured, is "request it at the barangay
> hall". The purpose is picked from a list or typed under "Other". A
> new request is refused while the same document + purpose is still
> valid with copies left (or awaiting payment). An unpaid request can be
> cancelled. Submitting goes straight to the PayMongo checkout in the same tab (no confirmation dialog, no separate Pay button);
> PayMongo returns to the request page, which waits for the payment and updates itself. Statuses: Awaiting Payment → Issued (stored `Completed`) →
> optionally Revoked.

### 1.1.2 Request Tracker
Resident views their request(s) and sees status: **Submission →
Evaluation → Completed**. Once "Completed," resident can download a
digital copy of the released document.

> REVISION (2026-11, defense panel design review): the Document Request page is two tabs, **Request a Document**
> (the form on the left, a live "Your document" card on the right with fee, validity, who it is issued to and the
> button, which appears once a document is chosen) and **My Documents** (cards with a large "Valid until" date and a
> Print button; tags only for what needs attention, such as "Expires in 12 days" or "Issued at the hall"). The request
> details page is one panel: Payment, Dates (including when the details are erased) and a full-width Print button at
> the bottom. Empty required fields turn red with a message, on leaving the field and on submit.
> REVISION (2026-10, Phase 5): now **My Documents**, at the bottom of the
> Document Request page. Each issued online document can be printed as
> many times as needed. **Print** opens a printable sheet with its own QR code (each print is recorded behind the
> scenes, and a print page expires after 15 minutes). There is no print limit (adviser, 2026-10), and the resident
> screens and the printed sheet no longer say "copy".
> Printing stops when the document expires, its details are erased (data retention), or it
> is revoked. Walk-in documents issued to
> the resident are listed read-only.

### 1.1.3 Census
Resident answers the same census a BHW would normally collect
house-to-house. **New requirement:** before being finalized into
`resident_records`, every submission must:
1. Be checked against existing resident records for duplicate/fraudulent entries.
2. Be reviewed and verified by the Barangay Secretary or an assigned BHW.
Store raw answers in `survey_submissions` with `verification_status =
Pending` until a Secretary/BHW verifies it; only then merge into
`resident_records`. Seniors / non-tech residents can still be counted
in person by a BHW, who encodes on their behalf (`submitted_via =
'BHW-Assisted'`).

> ADDITION (2026-10-09): **My Household.** A verified resident whose
> record is linked to a household can report the people in that household
> from the portal (`modules/resident/household/`, `submitted_via =
> 'Household'`). Only the recorded Head may, or any verified member while no
> Head is recorded. Only a minimal set of fields is asked (name, date of
> birth, gender, civil status, position in the family, family number,
> occupation, employment, education, optional mobile number): never an ID
> number, photo, voter or sector / disability information. It is stored as a
> Pending submission like any other; staff review it, a report about
> someone already on file is a proposed edit that writes only the filled-in
> fields, and "Verify clean ones" never approves it in bulk. See
> `docs/plans/CENSUS_FIELDS_PLAN.md` 7.6.

> ADDITION (2026-10): **ID photo.** A census can carry an optional
> 1×1-style photo (the resident uploads it online, or the BHW takes it
> at the visit). It stays unreviewed in `uploads/survey-photos/`
> (deny-all; staff see it embedded) and is used only if the reviewer
> ticks "I checked the ID photo" when verifying: it is then copied in as
> the resident's Resident Records photo, the one the Barangay ID card
> prints (2.3). Deciding the submission deletes the uploaded file either
> way; the `survey_reviewed` retention rule catches any left over. Its
> path lives in `submitted_data` JSON (`_photo`), so **no schema change**.

> REVISION (2026-11, design review of the resident page): the form is six numbered cards (Personal information,
> Background, Contact and address, Work, education and sectors, Voter information, ID photo) in the same 920px column and
> card style as My Profile, with a sticky Submit bar on phones. An **Approved** census shows only its status card and a
> "My details changed" button that opens the form; Waiting and Not accepted open it at once. Empty required fields turn
> red with a message. **Postal code** is now required (4 digits, numbers only). **Nationality** is a drop-down: Filipino,
> Dual citizen (asks for the other citizenship, saved as "Dual citizen (United States)") or Other (please specify).
> **Religion** is a drop-down of the usual choices plus Other (please specify); the list is a fixed one for now and becomes
> a staff-edited Settings list under `docs/plans/RELIGION_SETTINGS_PLAN.md` (new table, confirm with the adviser).
> The voter rules are unchanged: status from age 18, precinct number for a registered voter.

> REVISION (2026-11, design review of My Household): two tabs, **Report a person** (three numbered cards, red messages on
> empty required fields, a sticky Send bar on phones) and **Reports sent** (a count on the tab; each report shows the
> name, role, a status chip, the dates and, for Not accepted, the reason). After sending, the resident lands on Reports
> sent. A resident who cannot report sees one notice and no tabs. The notes about the census and about correcting
> someone already on file were removed from the page; staff still compare a repeat report with the record.
> A report that was **Not accepted** has a **Send again** button that opens the form filled with its answers (own reports only); it files a new report and keeps the old one.

### 1.1.4 Court Reservation
Calendar shows real-time availability: booked dates, dates blocked for
barangay events/holidays, and open dates. Resident picks a date/time
slot, states a purpose, submits. Staff approve or reject
(`court_reservations.status`). Resident is notified by SMS and an
in-app notification.

> REVISION (2026-10, per adviser): the staff approve/reject step is
> removed. The page has two tabs, **Reserve the Court** and **My Reservations** (Active / Past & closed). The booking page shows the calendar beside a short date, time and purpose panel, then the full policy as cards (Cancelling and refunds first), then one checkout card with the summary, the agreement and the button; reserved and closed days carry a cross, not only a colour. **Proceed to Payment** goes straight to the PayMongo checkout in the same tab (no confirmation dialog, no Pay Now button); PayMongo returns to My Reservations, which waits for the payment and updates itself. The resident reads the **full reservation policy** (2026-11, defense panel T2: shown in full on the booking form under headings for payment, cancelling, rescheduling, emergencies and a barangay-initiated change, not as a short bullet list; the same text is in the Terms, the FAQ and the My Reservations dialog) and accepts it, then pays through
> PayMongo; the reservation is **Confirmed** as soon as payment is
> confirmed. If the court becomes unavailable, staff **cancel** or
> **reschedule** it after talking with the resident; refunds are done
> manually outside the system and tracked as Refund due → Refunded.
> Residents cannot cancel or get a refund on their own (one free
> reschedule with notice; staff exceptions for valid reasons). Full detail:
> `docs/plans/COURT_REVISION_PLAN.md`. All five phases done 2026-10-06; adviser
> sign-offs pending (that plan's §13).

### My Profile (staff, 2026-11)
Every staff role has the same page as the resident's (`modules/admin/profile/`, shared styling `assets/css/profile.css` and shared pieces in `includes/profile-ui.php`): a header card, then **My Details** (Contact and Role and account, read-only) and **Security** (change password, change email with a code sent to the new address, change phone, remembered devices). The self-service logic is `includes/staff-self-service.php` (posts to `profile/account.php`): the current password is required and a wrong one counts toward the login lockout, a change signs out remembered devices and emails the old address, an email or phone change also notifies the Chairman, and every change is in the Audit Trail. The name, username and role are still changed only by the System Administrator in Staff Accounts. The staff photo is still set there too (as for residents, who cannot change theirs). Self-service email and phone change for staff is a 2026-11 user decision; confirm with the adviser.

### My Profile (resident)
Supporting page in the resident menu, no module number. Three tabs:
- **My Details** (read-only, from the verified record): Contact, Personal information, Residency, Government ID and
  voting, Health, as cards with a tinted title band and a chevron, all starting open. A field with no value is not
  shown; one line under the group lists what is not on record. The two sensitive groups carry a lock icon and are
  masked until the group's own button is pressed (they hide again after 15 seconds). Email and phone number have a
  Change link to Security. Colours: profile-only tokens (`--p-*`), a pale-green Verified chip and a darker green
  for buttons and switches so the text reads at 4.5:1 or better; the global green is unchanged.
- **Notifications**: the four SMS and email switches, each reading On or Off. Save stays disabled until a switch
  changes, and leaving with unsaved changes warns.
- **Security**: change password, change email (confirmed with a code sent to the new address) and
  **change phone number** (2026-11, new: current password and the new number, no code; the old email gets the usual
  notice and remembered devices are signed out). The phone change is not in the approved spec, confirm with the
  adviser. Each of these is its own card, as are Sign-in details (email and phone) and the Remembered Devices list.

### 1.2 Chatbot
Automated FAQ assistant embedded in the resident portal, answers
common questions, guides users through the document-request flow,
reduces direct staff contact for basic inquiries. (Scope-appropriate
implementation: rule-based/keyword matching is sufficient; no external
LLM API is assumed by the thesis.)

> REVISION (2026-10, per adviser): the chatbot **cannot check the status** of a
> document request or a court reservation. The reference-code lookup that used to
> answer "Your Barangay Clearance request is ..." was removed, so the chatbot reads no
> request or reservation data (it only reads the public contact block from Barangay
> Settings). A status question gets a short reply pointing to My Documents and the
> Barangay Hall.

### 1.3 Announcements
Barangay Chairman/Secretary post announcements, shown on the resident
page. Residents get a drop-down notification in the top bar when
logged in; SMS fallback when they're offline/not logged in.

> REVISION (2026-11, design review): the **Announcements** sidebar item (a megaphone icon) is where a resident browses
> the news; the top-bar **bell** is the alert. The bell lists the resident's own waiting document and court updates
> first, then the five latest announcements (new ones marked with a dot), each opening its own page, and keeps its count
> until the announcements are opened. Both show the same unread number. Opening the list clears it; opening one
> announcement clears it and anything posted before it. A signed-in resident reads announcements inside the portal
> (sidebar and bell stay); visitors get the public pages. The old bell "seen" endpoint (`announcements-seen.php`) is gone.

> REVISION (2026-11, announcements revamp, `web-design-reviewer` audit): **The list** (`announcements.php`) shows one month
> at a time. It opens on the current month (or the newest month with posts), and a "‹ November 2026 ›" control moves to the
> older or newer month; its menu lists only months that have posts, with no "Any month" and no counts. Typing in the search
> looks across **every month** and greys the month control out while a search is on. A post with a photo shows it with a
> calendar date tile; a text-only post has no picture area and starts with its date as a line of text. A post newer than the
> resident's last visit (a visitor sees the last 7 days) carries a green **New** tag. Each card ends in "Read more", the RSS
> link is a labelled button, and the pager keeps the search or month and has 44 px targets. **The post page**
> (`announcements-view.php`) is a centred 820 px column: a header with the date tile, an "Announcement" label and the title, then
> the text in a readable column (about 68 characters wide), a **Copy link** button, and **Newer** / **Older** links underneath.
> There is no Print button, no "More announcements" list and no featured card (tried and removed). The date tile and date
> line come from `includes/announcement-display.php`.

### 1.4 About
Static info: barangay history, mission/vision, purpose of the portal. Since 2026-10 it also lists the public
officials (`includes/public-officials.php`): active, in-term Punong Barangay, Kagawads, SK Chairperson, Secretary and
Treasurer from `officials_staffs`, showing name, position and photo only. Other staff and SK members are never listed.

> REVISION (2026-11, design review, `docs/plans/PUBLIC_SITE_PLAN.md`): the public pages use one wording: **Log in** and
> **Create account** (header, login dialog and login page identical; "Services" / "Our services"; sentence-case labels).
> Home has the two buttons in the hero with a "Verify a document" link, and each service card ends in a link named for the
> job ("Request a document", "Take the census", "Reserve the court"). The registration page opens with a **What you need**
> card, drops the small caption headings, and shows the Terms dialog only from the **Read and accept** bar (not on
> arrival). About features the Punong Barangay above the other officials, and Mission, Vision and the portal note share
> one card. The phone menu has 48px rows and full-width buttons; header, footer and form targets are at least 44px.
> The footer phone number still comes from Barangay Settings; the mock value in the mock-up is not in the app. The
> Services and About links are not highlighted while scrolling Home (only Home is marked).

> CHANGES AFTER THE BUILD (2026-11, defense review): the Home hero has **no buttons and no "Verify a document" link** (the header
> carries Create account and Log in, and the "Verify a Document" service card remains). The registration page has **no "What you
> need" card**, and the Terms dialog **opens on arrival** (the Read and accept bar still reopens it). About shows **History beside
> a stack of Mission and Vision** in two equal columns, then About this portal as a tinted full-width strip, then the officials.
> Between 768 and 1023 px the header buttons stay on one line.

### FAQ (supporting public page, no module number; 2026-10, not in the approved proposal, confirm with the adviser)
`faq.php` (content in `includes/faq.php`): public, no login, no new tables, live search, FAQPage structured data. Answers
quote live settings (document fees and validity, office hours, court policy) so they cannot drift. The chatbot points to it.

### Registration (feeds all of the above)
Resident signs up with name/contact/email/username/password, then must
verify via an **uploaded valid government ID**
(PhilSys, Driver's License, Passport, UMID, Postal ID, Voter's
ID/Certification, Senior Citizen ID, or other recognized gov't ID).
Only after verification does the resident get full e-services access.

> 2026-10: the Government ID Type list has an **Other** option that asks the resident to specify the ID (stored as
> `Other: <text>` in the existing `id_document_type` column). Register stays disabled until the form
> is complete (consent, ID, passwords). Since 2026-11 (feedback A1, full reversal) the email code is asked **after** the form is submitted, on `register-confirm.php`, and the account is created only when the code is right; the details wait in the session meanwhile. The GPS location check built in 2026-10 was removed in 2026-11 (defense panel); the paper still describes it.
> A resident checks an approval by trying to log in (the login already says pending / not approved with the reason).

> REVISION (2026-10, per adviser): consent is no longer a single "I have
> read and agree" checkbox. Opening the registration page first shows a
> two-step modal, **Terms of Service**, then **Privacy Policy**, and each
> step's "I Agree" only enables once that document has been scrolled to
> its end. The form stays locked (inert) until both are accepted; "I Do
> Not Agree" leaves the page. The server independently requires both
> acceptances (`accepted_terms` + `accepted_privacy`) on submit. Consent
> is still not stored per account, adding a `terms_accepted_at` column
> to `resident_records` is a schema change pending adviser sign-off.

---

## 2.0 Record Management System (staff-facing, role-gated)

> REVISION (2026-09, per adviser): the **System Administrator does NOT
> have access to the record modules below** (2.1–2.7 operational
> reports). The Administrator is an IT role, staff user accounts
> (2.8.1), Backup & Restore (2.8.3), and reading the Audit Trail only.
> The records work is done by the Barangay Chairman and Secretary. The
> earlier written spec treats the Administrator as a full super-user;
> confirm this narrowing with the adviser.

#### Staff top bar (2026-11)
The staff top bar (`includes/admin-navbar.php`) follows the resident bar: the barangay seal, "Barangay Balibago, Lian" and a "Records Management System" line (hidden on a phone), 62 px tall. The brand links to My Profile (`admin_landing_url()`), the page every staff role lands on after login. The bell, theme toggle, profile chip and Log out are unchanged.

#### Staff menu (2026-10-12)
**Behaviour (2026-11, drawer audit):** the sidebar opens expanded (it collapses to the icon rail only when the user chooses it, with the
**Collapse menu** row at the bottom of the sidebar), and only one group is open at a time (the group holding the current page, else
the last one opened). Group headers are small uppercase labels, the group holding the current page is tinted, and pages sit under a
guide line. Rows are 40 px (44 px on a phone or touch screen); the sidebar is 264 px wide with an edge shadow. The sidebar has
`aria-label="Main menu"` and the current page carries `aria-current="page"`. The menu carries no pending counts (tried and removed,
2026-11): waiting work shows only on the top-bar **bell**, whose numbers come from `staff_queue_counts()`
(`includes/staff-notifications.php`). Between 768 and 1023 px the menu is the 64 px rail and opening it
floats the full menu over the page with a dimmed backdrop (Escape or a click outside closes it; not saved). Below 768 px the menu is one
drawer that slides in from the left over the page with a backdrop; the theme switch, the user's name and Log out are an **Account** block at its bottom.
The sidebar only hides links; access is each page's own check.

The sidebar is permission-driven: a group shows only when at least one of its items is allowed for the signed-in
role, and items inside a group are alphabetical. "Dispute Settlement Records" (renamed from "Dispute Records", 2026-11) is module 2.4.1 Dispute Settlement.
- **Requests & Services:** Announcements (2.3.2), Court Reservations (2.3.1), Document Requests (2.3)
- **Census:** Census Review (2.2.2), Census Rounds (2.5.1)
- **Records:** Blotter Records (2.4), Dispute Settlement Records (2.4.1), Households (2.5), Barangay Employee (2.1), Resident Verification (2.2.1), Residents (2.2), Revenue (2.6), Walk-in Registration (2.2.3)
- **Reports:** Audit Trail, Blotter, CBMR (2.5.2), Deceased Residents, Educational Attainment, Employment, Gender List, Household Composition, Population, Senior Citizen, Vaccination, Voter Status (2.7)
- **Settings:** Barangay Information (2.8.5), Blotter Reasons (2.4.2), Civil Statuses (2.8.8), Data Retention (2.8.7), Document Purposes (2.6.2), Fees & Validity (2.6.1), Rejection Reasons (2.2.1), Sitios (2.8.6)
- **Utilities** (System Administrator only): Backup & Restore (2.8.3), Role Permissions (2.8.4), Staff Accounts (2.8.1)

The submodule numbers 2.2.1, 2.2.2, 2.2.3, 2.3.1 to 2.3.3, 2.5.2, 2.6.2 and 2.8.7 are new in this document; they are not in the
approved written spec, so confirm the numbering with the adviser.

### 2.1 Barangay Employee Records *(renamed 2026-10, per adviser)*
Shown as **Barangay Employee** in the menu. Formerly called Officials & Staff (and Administrative Records in the written
spec). The table and URLs keep the old names (`officials_staffs`, `modules/admin/officials/`).
Barangay Chairman can add/update/archive officials & staff (past and
present), with name, position (a drop-down of the common positions; **Other** shows a box to type one), active/inactive status.
Term length is checked per position (`includes/official-terms.php`): elected officials (Punong Barangay, Kagawad, SK) up to
5 years (RA 12326, 2026; the 2023 incumbents serve 2023 to 2028), the appointed Barangay Secretary and Treasurer up to 4 years,
other positions up to 5. The 4-year Secretary and Treasurer limit comes from the barangay; no fixed term was found in the Local
Government Code (Sections 394, 395), confirm with the adviser.

### 2.2 Resident Records
Secretary can update/archive resident profiles; includes full
personal info and a search function.

> REVISION (2026-11, user decision): **no Add**. A resident enters the
> records through Census Review (an online census or a BHW intake that the
> Secretary verifies and merges), BHW Field Work, or 2.2.3 Walk-in
> Registration; Resident Records only edits, weeds and archives them. The
> approved proposal says add/update/archive, so confirm with the adviser.

> NOTE (2026-10): the original proposal also listed "printable individual
> profile sheets". That was **not built**: a resident's printed output is
> the issued documents (2.3). The paper's Recommendations list the
> information sheet as future work.

**Census details (2026-10).** Beyond identity, address and voter data,
a resident record now holds **employment status** (Employed,
Self-employed, Unemployed, Student, Retired, Homemaker), **highest
education reached** and four yes/no **sector flags** (person with
disability, solo parent, overseas Filipino worker, out-of-school youth).
They are entered in Resident Records and collected by the online census
and BHW intake (the review/merge loops them like every other census
field; a census filed before they existed never blanks them on an
existing record). Option lists and validation: `includes/census-fields.php`.
Columns are **not in the approved data dictionary, confirm with the
adviser** (`scripts/migrations/migrate-census-fields.php`). Disability is sensitive
personal information (RA 10173): a yes/no marker only, visible to staff
who can open Resident Records, never printed or shown on the portal.

**Place of birth (2026-10, per adviser; shown as one "Place of Birth" since 2026-11, defense panel C3).** Captured as two fields,
**City/Municipality** (free text) and **Province** (a fixed list of the
Philippine provinces plus Metro Manila and "Outside the Philippines"),
instead of one free-text field, everywhere it appears: Resident Records,
Barangay Employee, both Document Request forms, the online census and
BHW intake. Columns `pob_city` / `pob_province` replace `pob` on
`resident_records`, `document_request` and `officials_staffs` (schema
change, adviser-requested); shared helpers in
`includes/place-of-birth.php`. Existing data is converted by
`scripts/migrations/migrate-split-place-of-birth.php`.
**Weeding (residency status).** Separate from archive (which is a
soft-delete for encoding mistakes / duplicates), staff can mark a
resident **Deceased** (with date / place / cause of death) or
**Moved Out** (with date + destination), or restore them to **Active**.
A weeded record is kept and stays linked to its household and past
documents, but is excluded from the current population, every resident
report, and household member counts. The list has a Status filter beside the search box
(Current residents by default, Deceased, Moved Out, All). A weeded resident with a
portal account **cannot authenticate** (2026-10-12, per adviser): the account is skipped by the login, the forgot-password reset, the one-time
code step and the live session check, so it behaves exactly like an account that does not exist. The portal login answers "User not found or
incorrect password." for a wrong password, an unknown account and a weeded account alike, so nobody can tell them apart. Weeding also signs out the
resident's remembered devices and clears their unused login codes, and a sign-in attempt on a weeded account writes "Failed sign-in on a Deceased
(or Moved Out) account (refused)" to the Audit Trail (a resident actor), visible to staff only. Restoring to Active gives access back. Every status change is written to
the Audit Trail. Permission key `residents.weed` (default: Chairman +
Secretary).

#### Read-only View pages *(2026-10-12, per adviser)*
The lists show a trimmed set of columns, so each main list now has a **View** button that opens the whole record read-only
(`includes/record-view.php`): Residents, Blotter Records, Dispute Settlement Records, Barangay Employee, Households (Announcements has its own read-only page, see 2.3.2). A
View page needs the module's `view` permission and offers Edit only to those who also have `edit`. Opening a resident,
blotter, dispute or barangay employee record writes a "Viewed ... record #id" line to the Audit Trail (ids only, no names;
the "Exports and views" action filter). Reports link the name to the resident's View page for anyone allowed to open it, and a
household's member list links each name the same way. New permission `residents.detail` ("Open a resident's full record,
read-only"), default Chairman, Secretary and **Health Worker**. The BHW sees the roster fields only (no contact details, ID number,
voter or health records) and only residents of the households of the sitios it covers (with no sitio assigned yet, every
household), normally from the household's Members page, and still has no access to the Residents list. This widens the BHW role
beyond the approved role table; confirm with the adviser.

### 2.2.1 Resident Verification *(staff queue)*
Staff review of public registrations (`modules/admin/resident-verification/`; permissions `resident_verification.view` and
`.decide`, default Chairman and Secretary). The list shows Pending registrations by default, with a search box and a Status filter for Approved and Rejected; the first name opens the review page (no selection boxes or bulk actions). The review page
shows the registration details, the government ID image (served only through `serve-id.php` after a permission check; the
upload folder is deny-all). **Approve** gives the resident full e-services; **Reject** needs a reason, picked from quick reasons (**Settings, Rejection Reasons**, `modules/admin/rejection-reasons/`, permission
`rejection_reasons.edit`, default Chairman and Secretary) or typed. The reason is emailed to the resident (when mail is configured) and
they also see it on their next login attempt. The `rejection_reasons` table is not in the approved data dictionary; confirm with the adviser. Every decision goes to the Audit Trail.


**ID screening (defense panel A3, 2026-11, in progress).** The uploaded ID photo is to be checked on the server at registration (image checks, optional text reading, duplicate and census match) and the verdict shown to staff, who still decide. Built so far: the `id_screenings` table, `.env` settings, setup notes, and the image checks (quality, card shape, edit traces, same image on another account) run at registration before the code is emailed; a photo that is clearly not an ID (unreadable, tiny, blank) is refused with a message, anything else only gets a flag. Where Tesseract is installed the text on the ID is read too: its wording against the chosen ID type, the number format, the typed name, and the birth date of a matching census record; a photo with no readable text is refused. Without Tesseract those checks are shown as skipped. The review page has an **ID Check** card: the verdict and score, each check with its note, the census record(s) with the same name and their birth date (to compare by eye, no OCR needed), and, for a PhilSys ID or a Voter's ID, a hand check (PhilSys Check for the QR code, COMELEC's Precinct Finder) that the Secretary ticks once done (audit-logged; PhilSys Check has no public interface a program can use). The queue has an ID Check column and filter. The screening is erased with the ID photo (Data Retention, ID photos), and the Privacy Policy and Terms say so (policy version 2). The table is not in the approved data dictionary; confirm with the adviser. Plan: `docs/plans/ID_VALIDATION_PLAN.md`.

### 2.2.2 Census Review and BHW Intake *(staff)*
The staff side of the resident census (1.1.3) at `modules/admin/survey-review/` (permissions `survey_review.view`, `.intake`,
`.decide`). Online submissions, BHW-assisted ones and household reports from residents wait in one queue. An entry that looks like
a resident already on file, or like an entry already waiting, does not enter that queue: it is held in a temporary table,
`survey_duplicates`, and listed under **Possible Duplicates** (`duplicates.php`, `duplicate.php`) until the Secretary decides:
**Not a duplicate** (it moves to the review queue), **Merge into the existing resident**, or **Reject** with a reason. A
resident's own update of their own record is not a duplicate. A decided entry keeps no answers and is deleted on the
retention schedule. `survey_duplicates` is not in the approved data dictionary; confirm with the adviser. **Review** compares a submission side by side with the matching resident; **Verify & Merge** adds a new
resident or updates the existing one, and **Reject** needs a reason shown to an online submitter. The BHW can encode a
household's members one after another from **BHW Census Intake** ("Save and add another member"). The Chairman and Secretary
decide; the BHW collects but does not merge. Reviewed submissions are erased on the retention schedule.

> ADDITION (2026-11, BHW feedback): the queue has no check boxes. The first name is a link and clicking anywhere on a row opens its
> review; the page keeps only **+ BHW Intake** for the BHW. The **Verify clean ones** bulk button was removed from the page (the
> controller action is still there). The review page shows **one Place of Birth row** (city and province together) and, for PWD,
> solo parent, OFW and out-of-school youth, **None** or **how many active members of the household** carry the marker: the
> Submitted column counts the household as it will be once this entry is approved, the Existing column as it is now.

### 2.2.3 Walk-in Registration *(staff, defense panel G7, 2026-11)*
A separate module at `modules/admin/walk-in-registration/` (sidebar: Records, Walk-in Registration; permission `resident_walkin.register`, default Chairman and Secretary; the BHW sets up accounts inside Field Work instead, see the end of this section). A resident at the Barangay Hall who wants a website account is registered by staff. The Secretary checks the original ID, types name, email, mobile number, a username the resident picks and the ID type, and ticks that the ID was checked and that the resident agreed to the Terms and Privacy Policy (the button stays off until both are ticked). No ID photo is stored. The account is created **Verified** straight away (`verified_by` is the Secretary), so it skips the Resident Verification queue and shows there under Approved. The system makes a one-time temporary password, shown once on a printable slip. The resident logs in as usual (email code included), then `modules/resident/first-login.php` forces a new password before any portal page opens (`resident_records.must_change_password`, cleared on change; remembered devices are signed out). Both steps go to the Audit Trail. The column is not in the approved data dictionary; confirm with the adviser, as well as the Secretary registering accounts. Migration: `scripts/migrations/migrate-resident-walkin.php`. If a census record with the same first and last name has no account yet, the form lists it (birth date and sitio) and the Secretary must pick it or "None of these"; picking one attaches the account to that record (no second record, its roster details are kept) and the Audit Trail names the record. Records that already have an account are never offered.

**Account setup during the census (2026-11, user decision).** In Field Work each member card has a **Website account** row: "Has an account", or a **Set up account** button for the BHW (`census_account.register`, default BHW only; not in the approved role table, confirm with the adviser). It opens `modules/admin/survey-rounds/account.php` for that member of the open round. The account attaches to the member's existing record and is active at once, with the same temporary-password slip and forced change at first login as the walk-in. Email and mobile number are prefilled from the record and the username is suggested. The BHW ticks that an original ID was checked and that the resident agreed to the Terms and Privacy Policy. **A child (under 18) needs a parent or guardian:** their full name is required, kept in `resident_records.guardian_consent_name` (not in the approved data dictionary; confirm with the adviser), and the ID may be the guardian's. A member with no birth date on file is treated as an adult. One email can belong to one account only.

**Find the person first (intake from Field Work).** When the BHW opens the BHW intake from a household in Field Work ("Add a member who is not listed"), the page starts with a search of that household's members only. Picking someone shows whether they have an account: with none, it offers **Set up account** (the step above) or **Just update census details**; with one, it says so. A person not in the list gets two choices: **Add person and create account** (`survey-rounds/new-member.php`: name, birth date, gender, email, mobile number, username, ID and consent ticks, guardian for a child) which creates the resident record **and** the account at once, with no Secretary review of that record first (user decision 2026-11; role in the family and other details are then set from the member card, which still goes to the Secretary), or **Add through the census form only**, the old 26-field form that goes to the Secretary with no account. "Save and add another member" goes straight back to the form. **Required in the BHW form** (2026-11, user decision): besides the usual required fields, **Place of Birth** (city or municipality and province), **Highest education reached** ("No formal education" for a child not yet in school) and **Employment status** from age 15, and **Role in the family** whenever the person goes into a household (always when one is pinned from Field Work). The Voter status and Precinct rules are unchanged (from age 18 and when Registered). The marks appear as the birth date or household is entered; the server repeats every rule (`validate_survey_input()`'s `$require`), and the resident's own online census and My Household keep their old rules. After a refused save the page jumps to the list of problems and marks each field. **The census form** (2026-11 audit) is in sections (Household, Who they are, Address, Work and education, Family, Does the resident have any of these?, Voter and ID). With a household pinned from Field Work it shows the household as a read-only header and no household picker, sitio or postal code (they come from the household); the primary button is **Save and add another member** and the other is **Finish household**. Opened from the menu with no household, it keeps the picker, sitio and postal code, with **Submit Census** as the primary button.

### 2.3 Document Request (staff side)
Secretary reviews incoming requests, approves/rejects, and releases
documents. Walk-in requests can be added manually by the Secretary and
printed directly. **Every released document gets a unique QR code**
that links to a verification page confirming authenticity.

> REVISION (2026-10, per adviser): the public verification page shows only what
> proves the document is genuine, in the manner of DTI's business name search: a
> status banner (Genuine, Genuine but expired, or Revoked), the document type, the
> reference code, which numbered copy was scanned, the release date and the
> validity date. The first version never showed the name of the person; since
> 2026-10-13 (`c09163f`) the page shows the holder's **full name** again, as **Issued
> to**, so whoever checks can compare it with the paper. It still never shows the
> purpose or any contact detail, and the page does not read those columns. Confirm
> with the adviser that the name may show (RA 10173). Whoever checks compares the
> name, code and dates with the paper in hand. The rate limit on guessed reference
> codes is unchanged.

> REVISION (2026-11, design review, `web-design-reviewer` audit of `modules/verify-document.php`): there are five states, each
> a coloured banner with an icon: **Genuine document** (green), **Genuine, but expired** (amber), **Revoked: not valid** (red),
> **No matching document** (amber, because a mistyped code is not proof of a forgery) and **Too many attempts** (slate). The
> result card lists Issued to (20 px), Document, Reference code (18 px monospace), Date released and Valid until, with one
> divider line across both columns, then a bordered **Compare it with the paper** callout and a "Checked on" time (people
> screenshot it as proof). On a revoked document the details are dimmed to 60% and Valid until is struck through, so the
> whole card reads as not valid. On No match, the "Checked on" line sits above a divider and the retry form. The landing page
> has the code box (capitals as you type, a pasted link is reduced to its code, a "Go" key on phones) and two hints: scan the
> QR code with a phone camera, and **What you will see** (only the name, the document, its reference code and the dates; never
> the purpose or any contact details). The page's quiet text is the theme text at 75% so it passes AA contrast in both themes.

> REVISION IN PROGRESS (2026-10, per adviser, confirm;
> `docs/plans/DOCREQ_REVISION_PLAN.md`). Document Requests is now two tabs:
> **Walk-in Issuance** (default, `walkin.php`, permission
> `document_walkin.issue`) and **Issued Documents** (`index.php`, a log
> of every issued document, online and walk-in: Issued / Expired /
> Revoked / Awaiting review filters, copies, amount, valid-until). From a
> document's detail page staff can **Reprint** a walk-in and **Revoke**
> it with a reason (`document_requests.revoke`): its QR codes then show
> "Revoked: not valid", no more copies print, the resident is told, and
> it's not a refund. **Revoke & re-issue** reopens Walk-in Issuance with
> the same details. Issued documents can't be archived or edited. A
> walk-in is **issued on the spot**,
> with no Submitted/Evaluation steps: staff look the person up in
> Resident Records (autofill; their details are re-read server-side) or
> type them in, pick the document and purpose, and record copies and the
> payment method. The amount is the **walk-in fee per copy** (Fees & Validity, `walkin_copy_fee`, ₱10 by default,
> whatever the document) × copies, shown and computed on the server; staff cannot change or waive it (2026-11, user
> decision; the waiver and its reason field were removed). **Cash** issues on the spot. **E-Wallet** or **Bank Transfer**
> makes a PayMongo Checkout Session limited to that method (GCash, Maya and GrabPay; or BPI, UnionBank and Landbank
> online banking): the request waits as Awaiting Payment, `walkin-pay.php` shows its QR code for the resident to scan,
> and the webhook issues it with its numbered copies when PayMongo confirms; Cancel payment archives an unpaid one.
> Issue & Print (Cash) creates the
> document, its **numbered copies** ("Copy 1 of 2", each with its own QR
> code, `document_copies`), and the Revenue row in one transaction. Staff
> can reprint ("Reprint, Copy 3") from the document's page in Issued Documents (filter Issued: Today). The QR
> verification page says which copy was scanned. Walk-ins are no longer
> free (replaces the earlier "walk-in is free" rule for new walk-ins).
> Online requests are issued automatically (Phase 5, see 1.1.1); staff no
> longer review them, so the old edit / advance / reject actions are gone.

> REVISION (2026-10, printed documents, confirm with adviser;
> `includes/document-print.php`). Two layouts instead of one generic
> sheet:
> - **Certificates** (Clearance, Indigency, Residency): A4, formal
>   letterhead with the seals, "TO WHOM IT MAY CONCERN", standard
>   Philippine barangay wording written per document
>   (`docreq_certificate_paragraphs()`), the issue line ("Issued this 5th
>   day of October, 2026…"), the Punong Barangay's signature, and a slim
>   bottom strip with the **QR made smaller per the adviser (~2 cm)**,
>   ref no., copy number and validity. The full verify URL is no longer
>   printed.
> - **Barangay ID**: a real card, 85.6 × 54 mm, front and back side by
>   side on A4 with cut lines, one copy per page. Front: seals, name,
>   address, birth date, sex, civil status, ID no. (ref code), valid
>   until, and the **Resident Records photo** (staff-uploaded only), or
>   an "affix 1×1 photo here, stamped by the barangay" box when there is
>   none. Back: emergency contact, issue date, a ~1.5 cm QR, holder's
>   signature line, the Punong Barangay's signature, "if found, return".
>
> **Walk-in asks only what is printed (2026-11, defense panel, feedback Q1).** The form has the name, date of birth,
> house no., sitio and civil status for every document; **Sex** appears only for the Clearance (it says him/her) and the
> Barangay ID; the emergency contact only for the ID. Place of birth, contact number and email are no longer asked or
> saved for a walk-in (none is printed or sent).
>
> The wording only claims what the system can back up. A **Clearance**
> says "based on the records of this office, has no pending case": before
> one is issued, the system looks for an open (not Settled) blotter whose
> respondent has the same first and last name (Punong Barangay, 2026-10-05
> interview: a respondent in an unsettled case cannot get a Clearance;
> Settled cases do not block). Online, a match makes the
> Clearance unavailable ("please request it at the barangay hall");
> at Walk-in Issuance, staff can proceed only by confirming the applicant
> is a **different person** than the respondent in the listed case(s); the
> case numbers are written to the Audit Trail. Otherwise the case must be
> settled first
> (blotters are stored by name only, so a match can be a
> different person). An **Indigency** says "as declared by the applicant
> and per the records of this office".
>
> New details saved on each request when it's made (like dob/pob):
> address (house no. + sitio), sex, civil status, the ID photo link, and
> for a Barangay ID only an **emergency contact** (name + number, asked
> on both request forms). Six new `document_request` columns, **not in
> the approved data dictionary** (`scripts/migrations/migrate-document-details.php`);
> erased with the other personal details by the `docreq_released`
> retention rule.

### 2.3.1 Court Reservations *(staff side)*
`modules/admin/court-reservations/` (permissions `court_reservations.view`, `.manage`, `.blocked_dates`, default Chairman and
Secretary). A list and calendar of reservations. There is no approve or reject: a paid reservation is Confirmed when PayMongo
confirms payment (`docs/plans/COURT_REVISION_PLAN.md`). Staff can **reschedule** (same date lock and conflict check as booking),
**cancel** after talking with the resident, and mark a cancelled paid reservation **Refunded** once it is paid back outside the
system (`refund_status` Due, then Refunded). **Blocked dates** lets staff close the court for events and holidays. Each change is
logged, and the reschedule history is kept on the reservation.

### 2.3.2 Announcements *(staff side)*
`modules/admin/announcements/` (permissions `announcements.view/add/edit/archive`, default Chairman and Secretary). Add, edit and
archive announcements with up to 6 images. A new announcement always shows on the portal; staff can also tick **Email** and/or
**SMS**, which reaches only residents who enabled that channel in My Profile. Editing never re-alerts. Archive is a soft delete.

> REVISION (2026-11, announcements revamp): **The list** has a search (title or text) and a **Posted** filter (All time, Last 7
> days, Last 30 days, This year), and three columns: **Announcement** (a thumbnail, the title, a "3 photos" chip and a one-line
> excerpt), **Posted by** (one full name) and **Posted** (the date, with "Edited ..." under it when edited). **The form** asks
> first when a new post would alert residents: ticking Email and/or SMS and pressing Save opens "Alert residents?" naming the
> channel and the number of residents who will get it ("Post and alert residents"); it does not ask when no resident has that
> channel on, or on edit. From 1100 px wide a **How residents will see it** card beside the form shows the real card (cover,
> date, title, excerpt) as you type; the photo field is a drop zone, new photos show thumbnails with a Cover badge on the first,
> and Save and Cancel stay at the bottom of the screen. **The View page** (`view.php`) is its own layout, not the generic
> record page: the post as residents see it (date header, text, a photo grid with the cover marked) and a **Posting** card
> (posted by, posted, last edited, photo count), with Edit for staff who may edit.

### 2.3.3 Payment Acknowledgements *(staff view)*
A panel on a document request or court reservation (`modules/admin/payment-acknowledgements/`) shows the Electronic Payment
Acknowledgement (not an Official Receipt), its email delivery status, a printable copy, and **Resend**. A resend always goes to the
resident's current account email, never an address typed by staff, and is logged. It follows the permission of the record it
belongs to.

### 2.4 Blotter Records
Secretary manages blotter/complaint records: active, settled, and
scheduled cases. The list filters by **Active**, **Scheduled**, **Settled** or **Unsettled** (Scheduled plus Active, the default;
2026-11, BHW feedback) and shows ID, Status, Date Filed, Complainant, Complainee (one full name each) and Reason; the Blotter
Report uses the same four statuses. A blotter that needed the complainant's filing fee
(₱15 by default, set by the Chairman under Fees & Validity as "Blotter";
2026-11, defense panel G10) has a checkbox saying the fee was paid in cash.
Ticking it records the amount and time (`blotters.fee_amount`, `fee_paid_at`;
not in the approved data dictionary, confirm with the adviser), writes an
Audit Trail line, and counts the payment in Revenue Records as service
"Blotter" with a `BLT-2026-000123` transaction ID. Unticking it removes it.
The fee is paid at the counter only, not online.

### 2.4.1 Dispute Settlement *(new, 2026-10, per adviser)*
A record of disputes that are written down without becoming a full blotter
case. Same format as Blotter Records (complainant, complainee, title,
description, status Scheduled / Active / Settled, date filed), same list,
search, add/edit and archive (soft delete), Chairman + Secretary
(`dispute_settlements.*`). It is not read by the Barangay Clearance blotter
check, and the Blotter Report does not include it. Table
`dispute_settlements` is not in the approved data dictionary, confirm with
the adviser. Migration: `scripts/migrations/migrate-dispute-settlements.php`.

### 2.5 Household Records: *separate module (post-revision)*
Lists households and their members. Each household has a household
number; selecting one shows its resident list. Includes a search
function. **Does not** absorb revenue/transaction data (see 2.6). A household also records **how many people usually live
there** (2026-11, defense panel C5: `households.usual_residents`, optional, 1 to 60; not in the approved data dictionary, confirm with the adviser).
It can differ from the members listed. It is a **required** field on the household form (2026-11, BHW feedback). On a person, the old "Which family in the house" is now **Family number in the household**
(1 unless a second family lives there); the quarterly report still counts families from it.
The list filters by size (**Small** 1 to 3, **Medium** 4 to 6, **Large** 7+, or a **Custom range** with a From and To) and by Status (Active or Archived,
no "All statuses"); the member table no longer shows the Family column.

### 2.8.8 Civil Statuses *(new, 2026-11, per the defense panel)*
There is no divorce in the Philippines, so the civil status list is now Single, Married, Widowed, Separated and **Annulled**, and it is
editable under **Settings, Civil Statuses** (`modules/admin/civil-statuses/`, permission `civil_statuses.edit`, default Chairman and
Secretary): add, rename, reorder and archive. `CIVIL_STATUSES` (`includes/civil-statuses.php`) is built from the `civil_statuses` table on
every request, so every form, filter, report and check follows the list. Renaming a status renames it on every resident, Barangay Employee,
document and waiting census submission that has it; archiving only stops it being offered. The migration turns every stored Divorced into
Annulled. The `civil_statuses` table is not in the approved data dictionary; confirm with the adviser.

### 2.8.9 Religions *(new, 2026-11, census review; `docs/plans/RELIGION_SETTINGS_PLAN.md`)*
Religion is a drop-down on the resident Census, the Resident Records form, Barangay Employee and the BHW intake, and the list is
editable under **Settings, Religions** (`modules/admin/religions/`, permission `religions.edit`, default Chairman and Secretary): add,
rename, reorder and archive. `RELIGIONS` (`includes/religions.php`) is built from the `religions` table on every request (the ten starting
religions if the table is missing). A person whose religion is not listed picks **Other (please specify)** and types it (required then);
the typed text is saved as the religion, and nothing is added to the list automatically. A record whose older value is no longer listed
shows it under Other, so editing does not blank it. Renaming a religion renames it on every resident, Barangay Employee and waiting
census submission that has it, and the edit form says how many records that is. Religion stays required for residents (`None` for no
religion). The `religions` table and the `religions.edit` permission are not in the approved data dictionary; confirm with the adviser.

**Vaccine date and brand (2026-11, defense panel).** Next to the vaccination status, Resident Records records the **date and
brand of the latest dose** (`resident_records.vaccine_date`, `vaccine_brand`; a drop-down of common brands plus Other). They are
optional, shown only for a vaccinated status (partial, full, booster) and cleared otherwise. The Vaccination Report gains Vaccine
Brand and Date of Latest Dose columns and a Vaccine brand filter, and the resident's own profile shows them. Barangay Employee
records keep the status only. Not in the approved data dictionary; confirm with the adviser.

**Postal code (2026-11, defense panel).** `resident_records.postal_code` (4 digits, optional, prefilled 4216 for Lian,
Batangas) is on the Resident Records form, the Census and the BHW intake, and is shown on the resident's view page. A document request
keeps its own copy (`document_request.postal_code`, frozen at issue like the address) and the Barangay ID prints it after the place
("..., Barangay Balibago, Lian, Batangas 4216"). Both columns are not in the approved data dictionary; confirm with the adviser.

**Household roster fields (2026-10-09).** Each member has a **position in
the family** (Head, Spouse, Partner, Son, Daughter, Parent, Other relative) and a **family number** (1, or 2 for a second family in the same
household); a household has **one Head**. A household also records its
toilet, water source and garbage disposal, with the date they were last
updated (the CBMR counts them). See `docs/plans/CENSUS_FIELDS_PLAN.md` section 7.

### 2.5.1 Census Rounds *(new, 2026-10-09; not in the approved data dictionary)*
The one-time household sweep a DILG request triggers (`includes/survey-rounds.php`,
`modules/admin/survey-rounds/`). The roster lives permanently in the household
and resident records; a **round** is a wrapper around a campaign.

- The **Chairman schedules** a round (the Secretary cannot; the Chairman or the Head BHW closes it, 2026-10-12) (name, start date, target end
  date). Only one round is scheduled (not yet closed) at a time. Staff see "Schedule" and "Scheduled"; the stored status stays Open (adviser, 2026-10-12).
- BHWs gather as always (BHW intake, and the resident portal stays open all the
  time). A household is **marked counted** once its roster is confirmed as
  complete. Marking is explicit because a household whose roster did not
  change files no census. The round page shows overall and per-sitio progress
  and a household list that opens on **Not completed** (Show: Not completed, Completed, All), with whether a Head
  and every member's position are recorded. The list has no check boxes: a row opens that household's Field Work visit
  (2026-11, BHW feedback), where **Save and mark counted** marks it and **Remove counted mark** undoes it.
- **Sitio Health Workers** (2.5.3, 2026-10-12, per the Chairman; `modules/admin/sitio-bhw/`, column
  `sitios.bhw_user_id`, flag `users.is_head_bhw`, both not in the approved data dictionary): each sitio has one
  Health Worker, chosen by the **Head BHW**, a Health Worker account the **Chairman** names on the same page
  (`sitio_bhw.head`; one at a time). Only the Head BHW can change the sitios; the Secretary and Chairman can
  view (`sitio_bhw.view`, also the BHW). A household belongs to its sitio's Health Worker, which decides "Mine"
  in Field Work (it guides and does not block: others' households show their owner and warn before editing one)
  and who may open a resident (read-only resident record), in and outside rounds. Household-number ranges per
  round were removed (2026-10-12): the sitio is the only rule. Facilities edited by two people at once are
  merged by field, and a clash on the same field saves nothing.
  Needs `migrate-sitio-bhw.php` then `migrate-permissions.php --apply`; `drop-round-ranges.php --apply` removes the old table.
- **Field Work** (`fieldwork.php`, `includes/field-work.php`) is the BHW's way through a round: household cards by sitio,
  then one screen per visit with a "what is left" checklist, facilities (saved directly), members' role, family,
  education and work (each change becomes a Pending BHW-Assisted submission for the Secretary, never a direct edit),
  and **Save and mark counted**, which opens the next household. The household list is filtered by **Show** (Not completed,
  Completed, All) and **Assigned fieldwork** (Mine, with the signed-in Health Worker's name; Everyone; Unassigned). A
  **Household counts** box shows PWD, solo parent, OFW and out-of-school youth as **None** or the number of members.
- A round covers **every household** that counts: non-archived, with at least
  one active resident (the same households the Household Composition report
  and the CBMR count). Households not visited keep their existing data.
- **Closing** the round freezes the totals (aggregates and sitio names only, no
  personal data): coverage and the household-composition counts per sitio and
  for the barangay, so the submission to DILG cannot change when residents are
  edited later. A closed round is read-only and printable.
- Permissions `survey_rounds.view / mark / manage`: BHW view and mark (Field Work and marking households
  counted are the BHW's only); Chairman view and manage; Secretary view only (the Secretary still opens a
  household from Census Review to approve the changes a visit proposed); not the System Administrator
  (the BHW having this is outside the approved role table). Existing databases need
  `scripts/migrations/migrate-secretary-no-fieldwork.php --apply`.

### 2.5.2 CBMR *(Reports menu)*
The quarterly Community Based Monitoring Report (`modules/admin/cbmr/`; permissions `cbmr.view`, `.edit`, `.submit`, `.reopen`).
It is listed under **Reports** in the sidebar but is not one of the operational reports. The full description of its lines is in
2.7. In short: the BHW or Secretary starts a quarter and enters the typed totals, then **Submit** freezes the counted figures and
locks it; the Chairman or Secretary can **Reopen** with a logged reason. Totals only, with no per-person health data.

### 2.6 Revenue Records: *separate module (post-revision)*
Collections record of every fee paid: document fees (`transactions`) and court reservation fees
(`court_reservation_transactions`), shown together. Columns (2026-11, defense panel M1 to M6): **Service**
(Document or Court Reservation), **Transaction ID** (`DOC-2026-000123` or `CRT-2026-000045`: service, year paid and the row
number, built from the existing id so old rows need no migration), **Ref Code**, **Particulars** (the document and its
purpose, or "Court reservation, Nov 14, 2026, 2:00 PM to 4:00 PM"; a court payment that was refunded or is owed a refund carries a
small tag), **Paid By** (the person's name, staff-only like the rest of the page), **Payment Type**, **Amount** and
**Transaction Date**. There is no Status column. The payment type is the method actually used: E-Wallet or Credit/Debit Card
for an online payment (see 2.6.1, Online checkout), Cash, E-Wallet or Bank Transfer at the counter, and `PayMongo` on payments made
before the method was recorded.
The list searches by reference code, transaction ID or name, and filters by period (Today, This week, This month, This year or a
custom range) and payment type. At the counter, "Payment Method" is a label that staff record for how the fee was received; the
system does not process an e-wallet or bank payment.

### 2.6.1 Document Fee & Validity Settings *(new, 2026-09/2026-10: confirm with adviser)*
Chairman/Secretary edit the peso fee for each of the four canonical
documents (2.3/1.1.1). Previously a hardcoded constant
(`includes/document-fees.php`'s `DOCREQ_FEES`) that nobody could change
without a code deploy; now `document_type.fee_amount` (a proposed
schema addition, not in the original data dictionary, flagged in
`docs/DATABASE_SCHEMA.sql`), edited through this one small page instead
of a full CRUD module, the four document types themselves stay fixed
(CLAUDE.md: "do not add a 5th"), only the fee is editable.

A fee of ₱0 is allowed (free document, still logged in Revenue
Records); a nonzero fee below the online minimum (₱1, `PAYMONGO_MIN_AMOUNT_CENTAVOS`, PayMongo's documented minimum;
2026-11, was ₱20) can't be paid online and is requested at the hall instead. Defaults (2026-11, user decision): ₱50 for
each document online, ₱100 for the court reservation, ₱10 per copy for a walk-in (`scripts/migrations/migrate-default-fees.php`
sets an existing database to them).

**Online checkout (2026-11, defense panel G8/M1).** Online payments use a PayMongo **Checkout Session** (not a
payment link) that offers E-Wallets (GCash, Maya, GrabPay) and Credit/Debit Card. The webhook records the method
actually used: `transactions.payment_type` is `E-Wallet` or `Credit/Debit Card` (the `Credit/Debit Card` `payment_type` row
is new; confirm with the adviser). Older payments keep `PayMongo`. Plan: `docs/plans/PAYMONGO_CHECKOUT_PLAN.md`.

Every change is written to the Audit Trail
(`log_activity()`), same as a Role Permissions edit.

> REVISION (2026-09, confirmed with barangay officials, further
> deviation from the written proposal, on top of the one already
> pending adviser sign-off above): **a document requested in person at
> the barangay hall is free.** The fee set on this page only ever
> applies to an **online** (resident-portal) request; a staff-encoded
> walk-in (2.3) is always ₱0 regardless of what's set here. Channel was
> read from `document_request.resident_id` (`NULL` = walk-in), see
> the earlier walk-in-is-free plan (removed 2026-10-09, in git history); since the 2026-10 revision it's
> the `document_request.channel` column, and the 2026-10 revision's
> Phase 3 replaces "walk-in is free" with the amount actually collected
> (`docs/plans/DOCREQ_REVISION_PLAN.md` §5.2). Confirm with the adviser before
> defense, same as the fee-editing feature itself.

**Document purposes** *(new, 2026-10, per adviser, confirm)*, the
purpose on a request is no longer a blank text field: residents and
staff pick from a predefined list for the chosen document, or **Other**
and type it. Chairman/Secretary maintain the list on **Settings →
Document Purposes** (`modules/admin/document-purposes/`, standard
index/form/controller/_form CRUD; add, rename, reorder, archive), under
`document_settings.edit` (the Secretary keeps this one; changing fees is the separate `document_settings.fees`). Table
`document_purpose` (proposed addition, seeded with the list in
`docs/plans/DOCREQ_REVISION_PLAN.md` §8). A request stores `purpose_id`
(NULL = Other) **and** a snapshot of the label in `docreq_purpose`, so
renaming or archiving a purpose never changes an issued document. A
purpose's document is fixed once created. Shared helpers:
`includes/document-purposes.php`; dropdown behaviour: `initPurposeSelect()`
in `assets/js/ui.js`.

Permission key `document_settings.fees` (2026-10-12 least-privilege review; before that `document_settings.edit`), default: **Chairman
only**, the Secretary keeps Document Purposes, deliberately **not** the System Administrator. Document
pricing is a barangay revenue/policy decision, the same category of
thing the 2026-09 "not a super-user" revision already excludes the
Administrator from (see the role table at the top of this file); giving
Admin control here would reopen exactly the access the revision closed.
Catalog entry lives in `includes/permissions-catalog.php` alongside the
other operational modules, this is a `require_permission()` module,
not a `require_role()` one, so it's part of the ordinary matrix (2.8.4),
unlike Staff Accounts/Backup/Audit Trail which stay hardcoded.

**Document validity** *(new, 2026-10, per adviser)*, the same page also
sets how many months an **issued** document stays valid for its purpose
(0 = never expires), in `document_type.validity_months` (another
proposed schema addition, flagged in `docs/DATABASE_SCHEMA.sql`). This
is a different question from **data retention** (2.7/2.8.5-adjacent 
how long we keep the request's own personal data, `includes/data-
retention.php`): validity is about the paper document's legal/policy
lifespan, retention is about our database. Seeded: Barangay Clearance /
Certificate of Indigency / Certificate of Residency = 6 months,
Barangay ID = 36 months.

A document's validity is **frozen onto its own row** the moment it's
released (`document_request.validity_months_at_release`, set in
`handle_advance()` alongside `qr_code_value`), changing the setting on
this page only applies to documents released **after** the change, a
document already in someone's hands keeps the period it was promised.
Shown on the printed/downloaded document, the resident's and staff's
request detail pages, and checked on the public QR verification page
(`modules/verify-document.php`), which marks an otherwise-genuine
document "Genuine, but expired" past its validity date, distinct from
"not found" (not genuine) and unaffected by data retention having
already scrubbed the request's other personal fields. See
`includes/document-validity.php`.

### 2.4.2 Blotter Reasons *(new, 2026-10-12, per adviser)*
The predefined reasons a blotter is filed under, edited under **Settings, Blotter Reasons** (`modules/admin/blotter-reasons/`, permission
`blotter_reasons.edit`, default Chairman and Secretary). Add, rename, reorder and archive, like Document Purposes. The blotter form now has a
required **Reason** drop-down of the active reasons plus **Other** (the reason is typed), replacing the free-text case title. A blotter stores
the chosen `reason_id` and the wording in `blotter_title`, so renaming or archiving a reason never changes a blotter already filed; an
older blotter shows its title as an "Other" reason when edited. The Blotter list and report show the column as **Reason**. A starting list
of twelve reasons is seeded (noise, physical altercation, threats, theft, boundary dispute and so on). New table `blotter_reasons` and
column `blotters.reason_id` are not in the approved data dictionary; confirm with the adviser. Dispute Records still use a free-text title.

### 2.6.2 Document Purposes
`modules/admin/document-purposes/` (permission `document_settings.edit`, default Chairman and Secretary). The predefined purposes
offered for each of the four documents, plus "Other" with typed text. Add, rename, reorder and archive. Archiving never changes
existing requests: each keeps its purpose id and a snapshot of its wording; an archived purpose is just no longer offered.

### 2.7 Reports
Generated from stored data, filterable, printable, and exportable to
**CSV** and **PDF**. Reached from the **Reports** group in the sidebar
(a collapsible list, there is no separate Reports landing page); each
report is a page of its own and is individually permissioned (2.8.4).

**Columns on screen (2026-10-12, data minimisation, per adviser).** Each report shows only the columns its
purpose needs; the others are optional and hidden until picked from the column picker. Hidden by default: Gender List
(Civil Status, Email, Contact Number, House No., Voter Status), Voter Status (Civil Status, Email, Contact Number, Gender),
Senior Citizen (Civil Status, House No., Voter Status), Population (Email, House No., Voter Status), Employment (Civil Status,
Occupation, Education), Vaccination (Contact Number), Deceased Residents (Place of Death, Cause of Death, Remarks) and the
Blotter Report (Description). The CSV export keeps every column. The same pass trimmed the lists: Revenue shows no payer name
(search is by reference code), Issued Documents no purpose, copies or amount, Resident Verification no email, Household
members no contact or occupation, Court Reservations no purpose, and Residents no contact column.

**Filters (2026-10).** A filter applies as soon as you change it (dropdowns, tick boxes and dates at once; the name
and age boxes after a short pause, or at once on Enter); there is no Apply button. The Period list (Today, This week,
This month, Last month, This year, Last year, Custom range) fills the dates. Each report shows at most four main filters; the less
common ones are under **More filters** (grouped in Population and Employment). The toggle names the hidden filters that
are on, or counts them when there are more than two. A report with no match says so and offers **clear all filters**. The chosen sort and optional
columns survive a filter change. Every resident report has a **Name** search (first or last name, either order).
Also: Population adds Age group, Employment, Education and Sector (PWD, solo parent, OFW, out-of-school youth);
Gender List adds Age group; Senior Citizen adds Voter Status, Civil Status and Sector; Vaccination adds Age group
(including Under 5); Employment adds Age group, Education and Sector; Deceased Residents adds Cause of death. The
Audit Trail adds **Search** (text in the description), **Activity** (Logins and access, Added,
Edited, Archived or blocked, Decisions, Exports and views, Backups and maintenance, or Everything except
logins) and **User type** (Anyone, Staff, Residents, System). The Action groups match the first word of the description
that log_activity() writes, and the same match gives each row its **Activity** tag. Entries are grouped under a day
heading with only the time in each row (when sorted by Date/Time, newest first by default); on a phone each entry is a stacked card.

**Navigation (2026-10).** Each report shows a breadcrumb (Reports > Population Report) instead of a Back button, which
used to land on the first sidebar page. On the resident reports (Population, Gender List, Voter Status, Senior
Citizen, Vaccination, Employment, Deceased Residents) the Name opens that resident in Resident Records, and so does a click anywhere on the row (2026-11, BHW feedback), and on the
Audit Trail a resident actor ("Resident #13") does too, but only for staff who may edit residents
(`residents.edit`). Without that permission (the System Administrator, for one) the names stay plain text.

**Print and export (2026-10).** One **Print or save as PDF** button opens the letterhead printout in the same
compact columns the screen shows (names in First, Middle and Last columns, optional columns as chosen), in landscape
when the table is wide. **Printout layout (2026-10-12):** the letterhead has the barangay seal (and the municipal seal when
uploaded); a details box under the title says **who printed it** (name and username), their **role**, the **date and time**, the
Total records, the Filters applied, the Sorted by line and the Breakdown, one line each; a confidentiality note (RA 10173) follows. The table has a **No.** column, numbers right-aligned,
dates on one line, a bold Total row and the header repeating on every page. The end has **Prepared by** (the person who printed it)
and **Noted by, Punong Barangay** (the current name from Settings) signature lines, left blank to sign by hand, and a footer line;
page numbers and a running footer show where the browser supports print margin boxes. **Export CSV** is a small menu: **Data only** (column headings and rows,
ready for Excel or a pivot table) or **With report details** (letterhead, filters and totals above the data). Both
CSVs carry every column in the on-screen sort order. Each export is logged to the Audit Trail with its kind.

**On-screen layout (2026-10 UI pass, `includes/report-view.php`).** Every report page opens with its
title, the total ("43 residents"), an optional breakdown line and a chip for each active filter
(click the x to drop one). Names are one column ("Last, First M."); optional columns such as Email are
hidden until ticked in the **Columns** box; every header sorts the whole report (not just the page);
dates never wrap and long text is clamped to three lines. A reversed range (age 60 to 20, or a start date
after the end date) is reported above the table and not applied. The CSV and PDF exports always carry
every column (separate first / middle / last names, email) in the sort order chosen on screen.

Every report's CSV and PDF export carries a metadata header, barangay
letterhead, report title, who generated it (name + role), when, the
filters applied, and the record count. (This block used to also show on
the report page itself; that on-screen panel was removed 2026-09-10 
the screen now shows just the filter bar + table, and the metadata is
export-only.) Export is handled by the shared
`includes/report-export.php` (`report_meta()` + `handle_report_export()`);
PDF is the browser "Save as PDF" route off an auto-opened print dialog
(no PDF library bundled, same as the document printout). Each export writes a `user_logs` row (RA 10173: resident PII
leaving the system is logged).
- **Population Report**, full resident list + demographics.
- **Gender List Report**, filtered by Male/Female.
- **Voter Status Report**, filtered by Voter/Non-Voter.
- **Vaccination Report** (2026-10), vaccinated / partially / not
  vaccinated / not recorded, with a count for each; filter by sitio,
  gender, age. Uses the existing `vaccination_status` column.
- **Employment Report** (2026-10), residents by employment status with a
  count per status; opens on the **Unemployed** list, "All" shows
  everybody. Students, retirees and homemakers are not counted as
  unemployed. Uses `employment_status` (see 2.2).
- **CBMR** (2026-10-09), the barangay's Community Based
  Monitoring Report, one per calendar quarter for the whole barangay (no sitio
  breakdown). Lines are of two kinds, in the paper form's order: **counted**
  from the roster (population, houses, families, toilet / water / garbage
  facilities per household, women of reproductive age, adolescents, children
  0 to 6) and **typed totals** the BHW enters (pregnancy, family planning,
  nutrition, immunization, maternal / infant deaths, TB). Typed health items
  are **totals only**: no resident is named against a health condition
  (RA 10173). A report is a Draft until submitted; submitting needs every
  total entered, freezes the counted figures next to the typed ones and locks
  it. A Chairman or Secretary can reopen it with a logged reason. Due 10 days
  after the quarter ends (Barangay Settings, `cbmr_due_days`); a later one is
  marked late, not blocked; the staff bell reminds when the last finished
  quarter is not submitted. Permissions `cbmr.view / edit / submit / reopen`
  (BHW: view, edit, submit; Chairman and Secretary: all four; not the System
  Administrator). Table `cbmr_reports` (not in the approved data
  dictionary). `modules/admin/cbmr/`, `includes/cbmr.php`.
- **Educational Attainment Report** (2026-10-09), active residents with
  their highest educational attainment: the list the barangay gives ALS
  (Alternative Learning System, DepEd), whose teachers decide who to enrol.
  Filters: education level (or Not recorded), age range and age group, sitio,
  name. Least schooling first. Columns are kept to name, age, education,
  sitio and contact number (no date of birth, address or ID), and every
  export is logged. Chairman, Secretary and BHW (permission
  `report_education.view`); not the System Administrator. See
  `docs/plans/CENSUS_FIELDS_PLAN.md` 7.2 and 7.3a.
- **Household Composition Report** (2026-10-09), page 2 of the barangay's
  "Data of Household" form, counted from the roster (position in the family,
  gender, household): households **without a mother or female guardian**,
  with female children, with female children and a male companion, with male
  children, with male children and a male companion. Two layouts: **By
  sitio** (the form, plus a total row) and **Each household** (which
  households make up each count). A household where no one has a position
  recorded yet is counted in the total but reported as "not yet classified",
  never as having no mother. Chairman, Secretary and BHW (permission
  `report_household_composition.view`); not the System Administrator. The
  BHW having reports is outside the approved role table. See
  `docs/plans/CENSUS_FIELDS_PLAN.md` section 7.3 and `includes/household-composition.php`.
- **Senior Citizen Report**, senior residents + demographics.
- **Deceased Residents Report**, residents marked Deceased (2.2 weeding):
  name, DOB, age at death, date / place / cause of death, filterable by
  date-of-death range. A barangay mortality list.
- **Blotter Report**, complainant, complainee, description, status, date filed.
- **Audit Trail Report**, the audit log itself: login activity, data
  updates, document processing, every mutating action across every
  module. Filterable by user and date range, printable. System
  Administrator + Barangay Chairman only. Implementation: each mutating
  action writes to `user_logs` through **one shared helper function**
  (`log_activity()`), never per-module logging.

  > REVISION (2026-09): the revision's separate **2.8.2 Activity Logs**
  > Utilities viewer has been withdrawn, it read the same `user_logs`
  > table as this report and duplicated it. The logging helper and
  > `user_logs` are unchanged; this report is the single viewer.
  > Confirm with the adviser (the earlier written spec lists a
  > standalone Activity Logs module under Utilities).

### 2.8 Utilities
- **2.8.1 Staff Accounts**, Administrator adds/edits/archives staff
  accounts and access rights. **Safeguards (2026-10-12, `docs/plans/STAFF_ACCOUNTS_PLAN.md`):**
  - **Temporary passwords.** The administrator types a temporary password; the account is flagged
    (`users.must_change_password`) and the person must choose their own at first login. A password the administrator
    resets later is temporary too (not on their own account). A staff "Forgot your password?" page
    (`modules/admin/forgot-password.php`) resets it with an emailed 6-digit code.
  - **First-login screen** (`modules/admin/first-login.php`): before any page opens, staff agree to the **staff
    responsibilities notice** (`includes/staff-notice.php`: confidentiality under RA 10173, own account only, role-limited
    access, Audit Trail, careful handling, report incidents) and, if the password is temporary, replace it. The agreement
    (version, date) is stored on the account and logged; raising `STAFF_NOTICE_VERSION` shows it again to everyone. The
    gate is in `require_login()`. Columns `must_change_password`, `notice_version`, `notice_acknowledged_at` are not in the
    approved data dictionary, confirm with the adviser.
  - **Last administrator:** nobody can change their own role, and the last active System Administrator cannot be archived or
    demoted (single and bulk).
  - **Chairman notices:** every active Chairman is emailed when a staff account is created, its role or email changes, a
    temporary password is set, remembered devices are signed out, or accounts are archived (best effort; the action
    never waits on the email). Not in the approved spec, confirm with the adviser.
- **2.8.2 Activity Logs**, *withdrawn (2026-09), see the Audit Trail
  Report note above.* Numbering left as-is so the rest still matches
  the written spec.
- **2.8.3 Backup and Restore**, Administrator triggers a database
  export (`mysqldump` or a phpMyAdmin export) and can restore from a
  backup file if needed. Record each backup event in `backup_logs`.
  Since 2026-11 (security review) every backup uses the built-in key
  (`.env` `BACKUP_ENCRYPTION_KEY`) only: the custom-passphrase option was
  removed, and download and restore accept only files encrypted with that
  key, so the IT-only Administrator can neither read a backup nor restore
  hand-written SQL. Confirm with the adviser.
  Page layout (2026-11, defense revision): **Backup Now** sits in the page
  header. A status strip below it shows Next backup, green when
  the newest backup is within the interval, amber when older than 1.5 times
  the interval (168 hours if the schedule is off), red when there is no
  backup or no key. **Backup history** is a four-column table (Date, Backup
  tag with scheduled or pre-restore safety, File, Made by) with a Download
  button per row (`backup-download.php`, audited; only files encrypted with
  the built-in key). Restore is a separate **Danger zone** in three steps:
  choose the `.sql.enc` file, tick "I understand this replaces all current
  data", then Restore Now (confirm dialog; a safety backup is taken first).
  The schedule is editable on the page (Administrator only, 2026-11): an
  "Automatic backups" card (below the history, above the Danger zone) sets how often (Off, 6 or 12 hours, every day,
  every 2 days, every week) and how many scheduled backups to keep (1 to
  60). The values are saved in `barangay_settings` (`backup_interval_hours`,
  `backup_retain_count`) and every change is written to the Audit Trail. A
  saved value wins over `.env` (`BACKUP_AUTO_INTERVAL_HOURS`,
  `BACKUP_AUTO_RETAIN`, default 14), which stays the starting default. A
  restore brings back the schedule saved in that backup. Lowering the number kept asks first (the next scheduled backup deletes the older ones for good). The two rows are
  not in the approved data dictionary, confirm with the adviser.
- **Downtime copy**: removed 2026-11, per the defense panel. The written paper still lists it as 2.6.4; confirm with the adviser.
- **2.8.4 Role Permissions** *(new, 2026-09, confirm with adviser)* 
  the Administrator manages, in a matrix, which staff role (Chairman /
  Secretary / BHW) may perform which action (view / add / edit / archive
  / process / decide / …) on which module, plus global on/off flags for
  the three resident e-services (Document Request, Court Reservation,
  Census). The System Administrator row is NOT in the matrix, its
  access is fixed in code (Staff Accounts, Backup & Restore, this module,
  and reading the Audit Trail), which is what keeps the "Administrator
  is not a super-user" rule from being editable away. Every change is
  written to `user_logs`. Backed by the `role_permissions` and
  `feature_flags` tables; the catalog of modules/actions and the
  per-role defaults live in `includes/permissions-catalog.php`.
  Page layout (2026-11, defense revision): **Resident e-services** first
  (public on/off switches), then **Staff permissions** (search, then the
  matrix with larger module names and indented actions, switch labels read
  "Role: Module, Action"). On a phone the role is chosen with three tabs and
  each action is one row with one switch. **Reset to defaults** is at the
  bottom, a quiet outline button with a confirm. One Save bar covers both.

  > STATUS: **built and working** (Phases A–E). Infrastructure, the
  > `require_permission()` swap on every operational page/action, the
  > permission-driven sidebar, the matrix UI
  > (`modules/admin/permissions/`), and the resident e-service flags 
  > `require_feature('eservice.*')` gates the document-request /
  > court-reservation / census forms + submits, `services.php` shows a
  > disabled card when a service is off, and the "Request Tracker" and
  > "My Reservations" pages stay open so a resident can still check
  > something they already filed.

- **Near-duplicate check** (`includes/duplicate-check.php`, 2026-10). Besides the exact match on name and birth
  date or ID number, a census, BHW intake or household report is treated as a possible duplicate when a person on file or a waiting
  entry has a similar last name, a similar first name and a close birth date (typo, swapped day and month,
  one day or one year off, abbreviation). It never blocks anything: the entry is moved to the `survey_duplicates`
  holding table (replacing the old `duplicate_flag` column) and the Secretary decides on the Possible Duplicates page. Resident Records asks for confirmation before adding a look-alike.

- **2.8.7 Data Retention Periods** *(new, 2026-10, per adviser)*, Settings, Data Retention
  (`modules/admin/data-retention/`, permission `data_retention.edit`, default Chairman only since the 2026-10-12 review; not the System
  Administrator). Sets how many days each kind of personal data is kept, within each rule's minimum and maximum. Shortening a period
  shows a preview of how many existing records the new value would erase before it is saved. The published Privacy Policy and Terms
  read the same values. The rules and the daily job are described under *Data retention & automatic deletion* below.
- **2.8.6 Sitios** *(new, 2026-10; not in the approved data dictionary, confirm with the adviser)*
  The barangay's list of sitios (`sitios` table, `includes/sitios.php`,
  `modules/admin/sitios/`), managed by the Chairman and Secretary
  (`barangay_settings.edit`). Every sitio field is a drop-down of the active
  names, so everyone spells them the same way; while the list is empty the
  fields stay free text. Households, residents and officials still store the
  sitio **name** as text, so old records and the reports keep working.
  Renaming a sitio updates every record that uses it; a sitio that active
  households or residents still use cannot be hidden; a record that holds an
  older value keeps it until someone changes it. Applied to an existing
  database with `scripts/migrations/migrate-sitios.php --apply`, which fills the
  list from the names already in use.

- **2.8.5 Barangay Settings** *(new, 2026-09, confirm with adviser)* 
  Chairman/Secretary edit a small, fixed list of barangay-wide values
  that were previously hardcoded PHP constants: the public contact
  block (phone/email/address shown on About, Privacy Policy, Terms of
  Service, and the chatbot's "contact" answer) and the court
  reservation booking window (opening/closing time, replacing
  `COURT_HOUR_OPEN`/`COURT_HOUR_CLOSE`). Also (2026-10-12) an optional
  privacy contact person and number (`privacy_contact_name`,
  `privacy_contact_phone`), named in the Privacy Policy as who to write to
  about personal data; blank sends residents to the Barangay Hall. Backed by the `barangay_settings`
  key/value table (a proposed addition, like `role_permissions` and
  `feature_flags`); the catalog of keys/defaults lives in
  `includes/barangay-settings.php`. Every change is written to
  `user_logs`.

  This is deliberately **not** a general-purpose settings framework 
  the catalog is the whole list of editable keys, the same discipline
  as the permission catalog. The barangay's official document
  letterhead ("Republic of the Philippines / Province of Batangas ·
  Municipality of Lian / Barangay Balibago") was *not* added here: it's
  fixed government document formatting, not something staff should
  casually edit through a form, so it stayed a code-level constant 
  just de-duplicated (`report_org_lines()` in `includes/report-
  export.php`, now reused by `includes/document-print.php` too, instead
  of two hardcoded copies).

  Permission key `barangay_settings.edit`, default: **Chairman +
  Secretary**, deliberately **not** the System Administrator, same
  reasoning as 2.6.1: this is resident-facing service content/rules,
  not IT infrastructure. A `require_permission()` module in the 2.8.4
  matrix, not a `require_role()` one.

  > REVISION (2026-10, confirm with adviser): **document signatory and
  > letterhead seals.** The page also holds the Punong Barangay's name
  > and an **uploaded signature image**, printed on all four documents
  > (online copies and walk-ins), plus an optional **barangay seal** and
  > **municipal seal** printed left/right of the letterhead text (the
  > text itself stays the fixed `report_org_lines()`). The signatory is
  > versioned in a new table `document_signatories`, and each issued
  > document records the one it was issued under
  > (`document_request.signatory_id`), so documents issued before an
  > election keep their own signatory. Both are **not in the approved
  > data dictionary** (`scripts/migrations/migrate-signatories.php`). The name and
  > signature are their own permission, `barangay_settings.signature`,
  > default **Chairman only**. Images are PNG/JPG/WebP ≤ 2 MB in
  > `uploads/document-images/` (deny-all, embedded as data URIs only).
  > Legal basis to confirm: RA 8792 recognises electronic signatures;
  > whether a printed signature image is acceptable on barangay
  > certificates is the LGU's call. The page now also has live previews,
  > preset dropdowns for the court numbers, and the shared save bar. 

---

## Data retention & automatic deletion *(new, 2026-10, per adviser: cross-cutting)*
Personal data that has served its purpose is permanently deleted or
erased on a fixed schedule ("insuring security and less storage
management"), and the schedule is published to residents in the Terms
of Service (section 6) and the Privacy Policy ("How Long We Keep It").
Not a menu module: a daily job (`scripts/cron/run-data-retention.php` via
cron, with a staff-login fallback) driven by `retention_rules()` in
`includes/data-retention.php`, which the policy pages also render from.

| Data | After | What happens / what stays |
|---|---|---|
| Rejected/withdrawn document requests (no payment) | 30 days | Deleted. |
| Released document requests | 30 days after release | DOB/POB/email/contact/purpose/payment link erased; download + reprint expire. Ref code, type, name, release date, fee kept (QR verification + Revenue Records keep working). |
| Rejected registrations | 30 days | Deleted (account + ID photo + location). |
| ID photo of reviewed registrations | 30 days after the decision | Erased; ID type, verifier and date kept. |
| Reviewed census submissions | 30 days | Deleted (approved answers already merged into the resident record). |
| Unpaid court reservations (expired, or cancelled/rejected before payment) | 30 days after the reserved date | Deleted. Any reservation with a payment, including cancelled and refunded ones, is kept. |
| `sms_log` | 90 days | Deleted. |
| `login_attempts`, `document_verify_attempts` | 7 days | Deleted. |

Never on the schedule: census/household records, blotters, revenue
transactions, officials, and `user_logs` itself.

The periods in the table are the **defaults**. Staff with
`data_retention.edit` (default **Chairman only** since the 2026-10-12 least-privilege review, adjustable in
the 2.8.4 matrix; not the System Administrator) change them under
**Settings → Data Retention** (`modules/admin/data-retention/`), within
fixed per-rule bounds (7–365 days for most rules, 30–365 for the SMS
log, 1–30 for failed attempts) so nothing can be set to "delete now" or
"keep forever". Values are stored as `retention_days_<rule>` rows in
`barangay_settings` (no schema change), and the Privacy Policy / Terms
render from them, so the published schedule always matches. **Shortening
a period applies to existing records** (decided 2026-10), so it goes
through a preview first: a dry run showing how many existing records
the next run would erase *because of* the change, then Confirm & save.
Every change is logged to the Audit Trail (old → new).
**Auditability** (the design rule: erase the personal details, keep the
fact that something happened, who did it and when): every erasure /
deletion writes its own `user_logs` row (record #id, no PII) in the same
DB transaction as the change, so nothing is erased without a trace; each
run ends with a "Data retention run" summary row; anything with a
payment is never deleted. All of it is attributed to an archived
`system` account (`includes/system-actor.php`), never to a person,
scheduled backups now use it too. There is no staff "purge now" button.

No schema change (a Completed request's release date is its
`date_modified`, which can't change after completion and which the job
never touches). Confirm with the adviser: the periods above, and the
one non-person `system` row in `users`. `.env` `DATA_RETENTION_ENABLED=0`
turns it off, for demo databases only.

---

## Automatic page refresh *(new, 2026-11, defense panel G11: cross-cutting)*
A page marks the part it wants kept current with `data-autorefresh="<seconds>"` (`initAutoRefresh()` in `assets/js/ui.js`).
It then fetches itself quietly in the background and, if that part's text or links changed, reloads once the person is idle.
While they are typing, have a dialog open or have a row selected, a note ("This page has new information. Refresh now") appears
instead, so nothing they are doing is lost. Checks pause while the browser tab is hidden and stop after repeated failures.
- **Staff, every 45 seconds:** the Resident Verification queue, the Document Requests list and the Court Reservations list. The
  notification bell is refreshed from the same check.
- **Residents, every 15 seconds, only while something is waiting for payment:** a document request page that says Awaiting Payment,
  and My Reservations while a reservation is Pending Payment. After PayMongo sends the resident back, the page updates itself when the
  payment comes through.
- The background request carries the header `X-Auto-Refresh`. The server then does **not** extend the 30-minute idle timeout, does
  not use up a flash message, and does not mark court updates as seen, so leaving a page open cannot keep a session alive or hide a
  message. A signed-out tab is sent to the login page. No schema change; it adds one request per open page per interval.
- **Server push on the staff lists (Server-Sent Events, 2026-11).** The three staff lists also listen to `modules/shared/events.php`
  (`includes/sse.php`). The stream sends only an event name, never data. About every 2 seconds the server compares a cheap
  signature of the list's table (row count, newest id, newest change, status checksum) with the one the page was drawn with, and sends
  `changed` when it differs; the page then runs the same check as above, so the idle-or-note rule and the bell still apply. A stream
  lasts about 25 seconds, then the page reconnects. It is staff only and capped by `.env` `SSE_MAX_CONNECTIONS` (default 8, lock files
  in `uploads/.sse/`); a page that gets no slot, a browser without `EventSource`, or a failed stream falls back to the timed check, which
  also stays on as a 5-minute safety net while the stream is live. Residents stay on the 15 second check. Stream requests never extend
  the idle timeout. Not WebSockets: shared hosting cannot run a persistent socket server.

## Private staff address *(new, 2026-10, per adviser: cross-cutting)*
No resident page links to the staff login. With `.env` `STAFF_HOST` set, the staff system answers only on that private
host name, and the public host returns 404 for `modules/admin/` and `/staff` (`includes/host-split.php`). Blank means one
host, for local development. Not in the approved proposal, confirm with the adviser.

## Deployment notes (from revisions)
- Shared PHP/MySQL hosting, registered domain, **SSL/HTTPS required**.
- For the proposal/evaluation demo: deploy publicly using
  **anonymized sample data**, do not expose real resident PII during
  defense (RA 10173 compliance).
- **PayMongo runs in test mode** during the demo so the full payment
  flow can be shown without moving real money.
- A true production rollout (real resident data) needs a dedicated,
  access-controlled hosting environment, call this out explicitly in
  the Scope and Limitations section of the paper, and don't let the
  demo deployment quietly become "the" deployment.
