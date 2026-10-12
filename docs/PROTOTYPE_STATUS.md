# Prototype Status: Consultation Reference
Barangay Balibago, Lian RMS, current as of 2026-10-12

A snapshot of what runs in the system today, for walking the adviser and panel through a live demo.
`docs/MODULE_SPEC.md` has the full scope and `docs/guides/DEFENSE_DEMO_GUIDE.md` the demo script.
Sections 4 to 7 below were written for the 2026-09 consultation and are kept as they were; the
regression checklist (`docs/testing/REGRESSION_CHECKLIST.md`) is the current click-through.

Accounts are not listed here. On a fresh database follow `docs/guides/SETUP.md`: `create-admin.php`
makes the System Administrator and `seed-demo-data.php --yes` makes the other staff logins and sample
residents. Every login asks for a one-time code sent to the account's email (`docs/plans/OTP_PLAN.md`).

Role summary (`CLAUDE.md` has the full matrix): the System Administrator is an IT role (System Users,
Role Permissions, Backup & Restore, reads the Audit Trail) with no access to resident records. The
Chairman and Secretary do the records work (the Chairman also manages Barangay Employee records and reads the
Audit Trail). The Health Worker (BHW) collects census data.

---

## 1. WORKING: Record Management System (staff side)

Menu groups: Requests & Services, Census, Records, Reports, Settings, Administration. Items are
alphabetical inside each group, and a group shows only when a role may open at least one item.

| Module | Status | Notes |
|---|---|---|
| **Login, OTP, RBAC** | Working | Staff login (on the private `STAFF_HOST` when set), one-time code by email, lockout, role re-check every 60 seconds, permission matrix. |
| **2.1 Barangay Employee Records** | Working | CRUD with search. Chairman. |
| **2.2 Resident Records** | Working | CRUD, weeding (deceased or moved out), the reference pattern for the other CRUD modules. |
| **2.2.1 Resident Verification** | Working | Registration queue: ID image, GPS map with boundary tag, approve or reject with a reason. |
| **2.2.2 Census Review & BHW Intake** | Working | One queue for online, BHW and household-report submissions, suspected duplicates held in their own table until the Secretary decides, Verify & Merge or Reject. |
| **2.3 Document Request** | Working | Walk-in Issuance and Issued Documents. No staff review: online requests issue instantly, numbered copies with no print limit, QR per copy, revoke. |
| **2.3.1 Court Reservations** | Working | List, calendar, reschedule, cancel, tracked manual refunds, blocked dates. No approval step. |
| **2.3.2 Announcements** | Working | CRUD with images, optional email and SMS alerts. |
| **2.3.3 Payment Acknowledgements** | Working | Staff view, print and resend. |
| **2.4 Blotter Records** | Working | CRUD. |
| **2.4.2 Blotter Reasons** | Working | Predefined reasons for blotters, editable under Settings (add, rename, reorder, archive), plus Other. |
| **2.4.1 Dispute Settlement** | Working | Same format as Blotter Records; shown as Dispute Records in the menu. |
| **2.5 Household Records** | Working | CRUD plus members; the BHW can view, add and edit. |
| **2.5.1 Census Rounds** | Working | Open and close a round, give households to BHWs, field work visits, per-sitio progress. |
| **2.5.2 CBMR (Quarterly Report)** | Working | Counted figures plus typed totals, submit and reopen. |
| **2.6 Revenue Records** | Working | Read-only transactions with filters and totals. |
| **2.6.1 Fees & Validity** | Working | Peso fee and validity per document, court fee. |
| **2.6.2 Document Purposes** | Working | Predefined purposes per document. |
| **2.7 Reports** | Working | Ten reports plus the Audit Trail. Filterable, printable, CSV export, names in First, Middle and Last columns. |
| **2.8.1 System Users** | Working | Administrator. |
| **2.8.3 Backup & Restore** | Working | Encrypted backups (AES-256-GCM), automatic backups, restore. Administrator. |
| **2.8.4 Role Permissions** | Working | Matrix of module actions per role, plus the three resident e-service switches. Administrator. |
| **2.8.5 Barangay Settings** | Working | Shown as Barangay Information: contact block, court rules, letterhead seals, Punong Barangay signature. |
| **2.8.6 Sitios** | Working | The managed sitio list that every sitio field uses. |
| **Downtime copy** | Working | Lookups-only copy on a laptop from a downloaded backup for when the internet is down (`READ_ONLY_MODE=1`, restore script, banner). |
| **2.8.7 Data Retention Periods** | Working | Retention days per kind of personal data, with a preview before shortening. |
| **Public document verification** | Working | `modules/verify-document.php`: the page a copy's QR opens; shows only the status, document type, reference code, copy, release date and validity (no name, no purpose). |

---

## 2. WORKING: Residents Portal (public side)

| Feature | Status | Notes |
|---|---|---|
| **Home, Services, About, Announcements** | Working | Public. Service cards follow the e-service switches. Logged-in residents get a notification bell. |
| **Registration and verification** | Working | GPS check against the real barangay boundary, government ID upload, email code, consent modal for the Terms and Privacy Policy. |
| **Login, forgot password** | Working | Username or email, one-time code, remembered devices, password reset by emailed code. A weeded (deceased or moved out) resident cannot authenticate; the login says "User not found or incorrect password." like for any bad login. |
| **1.1.1 Document Request** | Working | Four documents, predefined purposes, instant issue (free or after PayMongo payment), duplicate rule while a document is still valid. |
| **1.1.2 My Documents** | Working | Active and history, "Print a copy" with no limit, payment acknowledgement. |
| **1.1.3 Census** | Working | The resident census form with status tracking, plus My Household for reporting household members. |
| **1.1.4 Court Reservation** | Working | Calendar, reservation policy, PayMongo payment, confirmed on payment. Residents cannot cancel. |
| **1.2 Chatbot** | Working | Rule-based FAQ assistant on every portal page. |
| **My Profile** | Working | Account details, notification choices, password and email change, remembered devices. |
| **Privacy Policy and Terms** | Working | Rendered from the same retention values as the staff setting. |
| **Installable app** | Working | Web manifest and offline page. |

---

## 3. Open items and adviser sign-offs

| Item | Status | Notes |
|---|---|---|
| PayMongo | Test mode | Real keys only on the live site; demo fees below the ₱100 minimum are walk-in only. |
| Staff host split | Built, needs live setup | `STAFF_HOST` in `.env` plus the subdomain and certificate (deployment guide, Step 8a). Not in the approved proposal. |
| Adviser sign-offs pending | Open | Administrator as IT role only; Activity Logs withdrawn; new tables (`households`, `survey_submissions`, `sitios`, `survey_rounds`, `cbmr_reports`, `dispute_settlements`, `document_signatories`, and others listed in `CLAUDE.md`); the BHW role additions; the submodule numbers 2.2.1 to 2.3.3, 2.5.2, 2.6.2, 2.8.7; the census rename; consent storage (built 2026-10-12: `resident_records.consent_version` and `consent_at`). |
| Security audit | Needs a fresh run | Audits below predate the census rounds, CBMR, Dispute Settlement and host-split code. |
| Withdrawn | n/a | 2.8.2 Activity Logs (the Audit Trail report reads the same `user_logs`). |

---
> Sections 4 to 7 are as written for the 2026-09 consultation (see the top of this file).

## 4. Security hardening (Phase 11  post-audit)

A full read-only security audit (the `qa-security-reviewer` agent) was run
over the whole codebase at commit `a2ada2a`. **No Critical findings.** All
three High findings are fixed and committed; the Medium/Low list has not
been worked through yet.

| Finding | Status | What changed |
|---|---|---|
| **H1  a BHW could finalize their own census submissions** | ✅ Fixed (`aa4cc40`) | `survey-review/controller.php` guarded the whole file with `[Admin, Secretary, BHW]` and had no per-action check, so `?action=decide` was reachable by a BHW  they could approve their own BHW-Intake submission straight into `resident_records`. `decide` is now gated `[Admin, Secretary]`; `intake` stays `[Admin, BHW]`. `review.php` renders the Verify/Reject form only for Admin/Secretary, so **a BHW now sees a submission read-only**  which is what CLAUDE.md's role table always said ("the Secretary verifies and finalizes resident data that BHWs collect"). |
| **H2  no login rate limiting** | ✅ Fixed (`e063a05`) | Both `modules/admin/login.php` and `modules/resident/login.php` now throttle through `includes/auth-helpers.php`: every failed attempt writes a row to the new `login_attempts` table (username + client IP), and `LOGIN_LOCKOUT_THRESHOLD = 5` failures inside a rolling `LOGIN_LOCKOUT_WINDOW_MINUTES = 15` window blocks that username+IP pair. Needs the `CREATE TABLE login_attempts` in §5. |
| **H3  sessions trusted a stale cached role** | ✅ Fixed (`e2390c4`) | `require_role()` trusted the `$_SESSION['user_access']` set at login and never re-checked it, so an archived or demoted staff member kept full access until the 30-minute idle timeout. `require_login()` now re-reads the live account at most once every 60s (`SESSION_REVALIDATE_SECONDS`): account gone or archived → session destroyed; role changed → session role refreshed, effective on the next guarded page. `require_resident_login()` does the parallel check against `resident_records` (archived, or no longer `Verified` → session destroyed). |
| **`.env.example` unreadable by `parse_ini_file()`** | ✅ Fixed (`0c437be`) | Not a vulnerability, but an unquoted `#` in a sample value made the loader choke  which broke the documented `.env` setup path for the PayMongo keys. |
| **Medium / Low findings** | ⬜ Pending | Not yet triaged or fixed  worth a second pass before the defense. Nothing on that list blocks the demo. |

Already in place before this pass (not audit fixes, just worth stating to
the panel): PDO prepared statements everywhere, `password_hash()` /
`password_verify()` (Argon2id), CSRF tokens on every state-changing form,
`htmlspecialchars()` on output, MIME-sniffed upload validation, `.htaccess`
execution blocks on `/uploads` and `/includes`, and `log_activity()` on
every state-changing action.

---

## 5. Mock data seeded for this consultation

The DB (`census_db`) had almost nothing in it (1 admin, 1 official, 1
household, 3 residents, 0 blotters, 0 document requests)  not enough
to make Reports or Revenue Records look like anything during a demo.
It's now seeded with:

| Table | Before | Now | What was added |
|---|---|---|---|
| `users` (staff logins) | 1 | 4 | `chairman`, `secretary`, `bhw` accounts (see §0) |
| `officials_staffs` | 1 | 7 | Secretary, Treasurer, 2 Kagawads, SK Chairperson, BHW staff |
| `households` | 1 | 5 | HH-002 through HH-005 across different sitios |
| `resident_records` | 3 | 15 | Mixed ages (including 4 seniors 60+, 2 minors), genders, civil statuses, voter statuses, and 2 more portal logins (see §0) |
| `blotters` | 0 | 5 | Statuses spread across Scheduled / Active / Settled |
| `document_request` | 0 | 7 | All 4 canonical doc types, statuses spread across Submitted / Evaluation / Completed. Now also writable in-app via 2.3 (walk-in intake). |
| `transactions` | 0 | 4 | Tied to the "Completed" requests above  ₱100 total, feeds Revenue Records. Now also written automatically when 2.3 releases a document. |
| `announcements` | 1 | 3 | 2 more realistic barangay announcements |

This makes every Report (Population, Gender, Voter Status, Senior
Citizen, Blotter) and Revenue Records show real, non-empty output. The
seed SQL isn't part of the git repo  it was run directly against the
local `census_db`  so if the DB ever gets reset/reimported from
`docs/DATABASE_SCHEMA.sql`, this data will need to be re-added.

**Schema changes since the original seed** (all reflected in
`docs/DATABASE_SCHEMA.sql`, all marked as proposed additions):
- Phase 8A added the table **`court_blocked_dates`** (barangay
  event/holiday closures  a gap in the original schema, which only
  tracked bookings, not staff-blocked days) and a generated
  **`court_reservations.slot_lock`** column + `uq_court_active_slot`
  UNIQUE index (the DB-level double-booking guard).
- Phase 8B added **`court_reservations.rejection_reason`** (`TEXT NULL`)
   staff must give a reason when rejecting, and the resident sees it
  in *My Reservations* (`user_logs` isn't resident-visible), same idea
  as `resident_records.rejection_reason`.
- Phase 9A added **`resident_records.last_seen_announcements`** (`DATETIME
  NULL`, for the notification bell  on `resident_records` not `users`
  because the bell is resident-only) and the table **`sms_log`** (one
  row per SMS the stub would have sent).
- Phase 10 added **`document_request.paymongo_link_id`** (`VARCHAR(64)
  NULL`) and **`document_request.paymongo_checkout_url`** (`VARCHAR(512)
  NULL`)  populated only when a resident pays a document fee through
  PayMongo test checkout; the webhook matches the payment back to the
  request by `paymongo_link_id`. Run against the local DB:
  ```sql
  ALTER TABLE document_request
    ADD COLUMN paymongo_link_id VARCHAR(64) NULL AFTER qr_code_value,
    ADD COLUMN paymongo_checkout_url VARCHAR(512) NULL AFTER paymongo_link_id;
  ```
- Phase 11 (security hardening  audit finding H2) added the table
  **`login_attempts`**  one row per failed login (staff or resident),
  keyed by username + client IP; `includes/auth-helpers.php` blocks a
  username+IP pair after 5 failures in 15 minutes. Transient security
  log, so no `date_added/date_modified/archive`. Run against the local DB:
  ```sql
  CREATE TABLE login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempt_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts_lookup (username, ip_address, attempt_time)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
  ```
- Phase 12B (module 2.8.3, Backup & Restore) added
  **`backup_logs.action`** (`VARCHAR(10)`, 'Backup'|'Restore') and
  **`backup_logs.method`** (`VARCHAR(20)`, 'mysqldump'|'PHP-native') 
  the table existed in the schema already but was never actually
  written to until this phase built the module, so this only matters
  for a DB whose `backup_logs` was created before Phase 12B (i.e. every
  local DB so far). Run against the local DB:
  ```sql
  ALTER TABLE backup_logs
    ADD COLUMN action VARCHAR(10) NOT NULL DEFAULT 'Backup' AFTER file_name,
    ADD COLUMN method VARCHAR(20) NOT NULL DEFAULT 'mysqldump' AFTER action;
  ```
- Resident **"weeding"** (Resident Records 2.2) added nine columns to
  **`resident_records`**  `residency_status ENUM('Active','Deceased','Moved Out')`
  plus `date_of_death` / `place_of_death` / `cause_of_death` /
  `moved_out_date` / `moved_out_to` / `status_remarks` and the
  `status_updated_by` / `status_updated_at` audit stamp. Records a
  resident's death or permanent move-out **without** archiving them:
  orthogonal to `archive` (which stays a soft-delete for mistakes), the
  record is kept but drops out of the current population, every resident
  report, and household member counts (each such query gains
  `AND residency_status = 'Active'`). Reversible from the Resident
  Records list ("Weed / change status"). New permission keys
  `residents.weed` and `report_deceased.view` (seed with
  `php scripts/migrations/migrate-permissions.php --apply`), new
  **Deceased Residents Report** (2.7). Run against the local DB:
  ```sql
  ALTER TABLE resident_records
    ADD COLUMN residency_status ENUM('Active','Deceased','Moved Out') NOT NULL DEFAULT 'Active' AFTER precinct_no,
    ADD COLUMN date_of_death     DATE         NULL AFTER residency_status,
    ADD COLUMN place_of_death    VARCHAR(150) NULL AFTER date_of_death,
    ADD COLUMN cause_of_death    VARCHAR(255) NULL AFTER place_of_death,
    ADD COLUMN moved_out_date    DATE         NULL AFTER cause_of_death,
    ADD COLUMN moved_out_to      VARCHAR(255) NULL AFTER moved_out_date,
    ADD COLUMN status_remarks    TEXT         NULL AFTER moved_out_to,
    ADD COLUMN status_updated_by INT          NULL AFTER status_remarks,
    ADD COLUMN status_updated_at DATETIME     NULL AFTER status_updated_by,
    ADD CONSTRAINT fk_resident_status_updated_by FOREIGN KEY (status_updated_by) REFERENCES users(id);
  ```
- `court_reservations`, `court_blocked_dates`, and `sms_log` are all
  empty  the demo creates bookings, blocks, and notifications live.
  Announcements has its 3 seed rows.

---

## 6. UI/UX polish added for this consultation

Small, low-risk improvements applied site-wide (not new features  same
pages, nicer to actually use in front of the panel):

| Change | Where |
|---|---|
| **Password show/hide toggle** (eye icon) | Every password field on every page  staff login, resident login, any future "add user" form. Applied automatically by `assets/js/ui.js`, no per-page markup needed. |
| **Double-submit protection** | Every state-changing (POST) form. The Save button disables itself and shows a small spinner the instant it submits, so an impatient double-click can't create the same record twice. |
| **Auto-dismissing success messages** | Green "✓ added/updated/archived successfully" banners now fade out after ~4 seconds instead of sitting on screen until you navigate away. Error banners are left alone  those still need to be read and dealt with. |
| **Status badges** | Barangay Employee (Active/Inactive) and Revenue Records (new "Request Status" column) now use the same colored pill-badge style Blotter Records and System Users already had, instead of plain text. |
| **Sidebar navigation consistency** | Every admin page shows the same sidebar in the same order. **Document Requests**, **Census Review**, **Court Reservations**, and **Announcements** were each added to every page's sidebar in the pass that built their module (Announcements after Court Reservations, for Admin/Chairman/Secretary). No more dead-end pages where a link you'd expect just isn't there. |
| **Contrast fix** | The "Scheduled" blotter status badge was white text on a near-white background (illegible)  recolored for readability. |
| **Chairman role-gating fix** | Blotter Records and Revenue Records were coded as Admin+Secretary only, silently excluding Chairman  a real bug against CLAUDE.md's role table ("Chairman = everything Secretary can do, plus the Audit Trail"). Fixed in both the `require_role()` guard and the sidebar link, everywhere both appear. (Resident Verification has an identical-looking restriction, but its own code comment explains that one is a deliberate RA 10173/PII-privacy narrowing, not a bug  left as-is.) |
| **Site-wide 404 page** | `/404.php`, wired in via `.htaccess`'s `ErrorDocument 404`, so any mistyped or missing URL gets a branded page instead of Apache's default, with a context-aware "go back" link (the staff member's first accessible page / Resident Home / Staff Login depending on who's looking at it). |
| **Activity Logs viewer withdrawn** | The Activity Logs sidebar link (was an in-progress placeholder) is gone  the **Audit Trail report** already covers it (§3). Module numbering unchanged (Backup & Restore stays 2.8.3). |

---

## 7. Suggested demo walkthrough (what actually works end-to-end)

**A. Staff side**
1. Log in at `modules/admin/login.php` (via `/staff`). Use **`chairman`**
   for steps 2–7  the records work is Chairman/Secretary now; the
   System Administrator is IT-only (System Users, Backup & Restore, Audit
   Trail) and is 403'd on everything below. Log in as `admin` at the end
   to show that narrowing.
2. Add a resident via **Resident Records** → show search/edit/archive.
3. Add a household via **Household Records** → view its members.
4. Add an official, add a blotter case  same CRUD pattern each time.
5. Open **Reports** → run the Population Report, then Blotter Report, Gender List, Voter Status, and Senior Citizen  all now show seeded data.
6. Open **Document Requests** → pick a Submitted request, **Move to Evaluation**, then **Approve & Release**. Show the QR code and open its public verification page. Hit **Print Document**. Also add a **walk-in request** to show manual intake.
7. Open **Revenue Records** → the transaction from the document you just released now appears alongside the 4 seeded ones.
8. Log in as `admin`, `chairman`, `secretary`, and `bhw` in turn to demonstrate role-based menu differences  point out which sidebar items disappear for each, and that login drops you straight onto your first accessible page (no dashboard). **`admin` sees only System Users, Role Permissions, Audit Trail, Backup & Restore** and is 403'd on every record module (the adviser revision  IT role, not a super-user). `chairman` and `secretary` land on Resident Records and see the CRUD set (minus Chairman's Census Review/Resident Verification/Court Reservations and Secretary's Officials & Staff); the **Audit Trail** is Admin/Chairman only. `bhw` lands on **Census Review**, which with the dashboard gone is now the only item in their sidebar. Every staff role's access is set in **Role Permissions** (2.8.4) and can be changed live.
9. As `secretary`, open **Census Review** → open **Possible Duplicates** and a held entry → point out the side-by-side against the matched resident → **Verify & Merge** it (pick "update existing" or "new resident"). Then open a non-flagged one and merge it as new  a fresh row appears in **Resident Records**. Try **Reject** on another with a reason. Then open the *same* submission as `bhw`  the decision form is gone and they get a read-only notice instead (audit finding H1, §4): a BHW collects, the Secretary finalizes.
10. As `bhw`, use **+ BHW Intake** to encode a census the way a BHW would after a house visit  it lands in the same Census Review queue as `BHW-Assisted`.
11. As `secretary` or `chairman`, open **Announcements** → **+ New Announcement** (title + details, optional image). It shows on the public page right away; the success banner says how many residents got the SMS fallback, and `sms_log` now has a row per verified resident with a number on file. Edit and archive it too  archived posts drop off the public page.

**B. Public/resident side**
1. Visit the Residents Portal home page (no login). The **chat bubble** (bottom-right) is on every page  click it, type "hello" for the menu, "how do I get a clearance" for the document-request pointer, and "asdkjfh" for the fallback. Works logged out.
2. Browse **Services**  all four cards now open real pages (Document Request, Request Tracker, Census, Court Reservation). Nothing in this card set is a "Coming Soon" stub any more.
3. **Register** a new resident account (GPS + ID upload).
4. Switch to the staff side, open the **Resident Verification** queue, approve (or reject with a reason) the pending account.
5. Go back to the portal and **log in** as that resident  show the gate: it fails until approved, succeeds after. (The seeded resident is already Verified; Pending and Rejected need a fresh registration.)
6. As a **Verified** resident (e.g. `juandelacruz`), open **Document Request** → submit one → land on **My Document Requests** (tracker) showing it as Submitted with a reference code.
7. Switch to staff, find that same request in **Document Requests**, **Move to Evaluation** then **Approve & Release**.
8. Back on the portal, refresh the tracker → now **Completed**, with a **Download Document** button and the same verification QR shown on the staff side.
9. Log in as a Pending or Rejected resident and try to open Document Request directly  the form is replaced with a clear status message, not a blank/broken page.
10. Log in as any resident (any verification status  Census deliberately doesn't gate on it) and open **Census**. Submit once with details that clearly match your own existing record (duplicate-check demo) and once as a made-up "new" person, then switch to staff and review both.
11. As a **Verified** resident, open **Court Reservation** → pick a green (open) day → submit a date/time/purpose → see it as **Pending** under *My Reservations*.
12. Switch to `secretary`, open **Court Reservations** → **Approve** that request (its day now shows red on the calendar). Have a second resident request an *overlapping* time the same day, then try to **Approve** that too → it's refused ("the court is already booked from … that day"). **Reject** one with a reason → the first resident sees it in *My Reservations*.
13. Still as staff, open **Manage Blocked Dates** → block a day for "Barangay Fiesta" → switch to the resident calendar and that day is red and unbookable.
14. Approving/rejecting the reservation in step 12 also logs an SMS row  check `sms_log` in phpMyAdmin ("Your court reservation for … has been approved.").
15. As a logged-in resident, watch the **notification bell** in the top bar: it shows an unread count for announcements posted since you last looked. Open it → the dropdown lists the 5 most recent, the badge clears, and it stays cleared on reload (persisted to `resident_records.last_seen_announcements`). Post a new announcement as staff, reload → the count is back to 1.

**C. Security talking points** (if the panel asks  details in §4)
1. Try the wrong password 5 times on either login page → the 6th attempt is refused outright for that username+IP for 15 minutes, before the password is even checked (`login_attempts` table).
2. With `bhw` logged in on one browser, archive that account from **System Users** as `admin` in another → the BHW's next page load drops them at the login screen (session revalidated against the live `users` row every 60s), instead of them keeping access until the idle timeout.
3. Point at the constants: PDO prepared statements everywhere, Argon2id password hashing, CSRF tokens on every POST form, `htmlspecialchars()` on output, MIME-sniffed uploads stored under a non-executable `/uploads`, and `log_activity()` on every state change  the write side of the Audit Trail report.

**D. What to say about the gap**
The core data-management half of the system (RMS: residents, households, officials, blotters, users, revenue, reports, the registration/verification pipeline, and the **document request workflow with QR issuance and public verification**) is functionally complete and demoable end-to-end  and so are **all four** resident-facing e-services now, each with its staff-side counterpart: document request + tracker, census + duplicate-check + verification, and court reservation (calendar → request → staff approve/reject, with a DB-level double-booking guard and a transaction-safe approval race check). **Announcements** now has its staff CRUD, the resident **notification bell** is wired to a persistent per-resident "seen" timestamp, an **SMS-fallback stub** (`sms_log`) is hooked into announcement posts and court reservation decisions, and the **rule-based FAQ chatbot** (1.2) is live on every resident page. Phase 11 then took a full security audit pass  no Critical findings, all three High ones fixed (§4). Phase 12 hardened deployment: forced HTTPS, an anonymized demo-data seeder for the public evaluation deployment (§3 gap notes aside), and  Phase 12B  **Backup & Restore** now works even on hosts that disable `shell_exec()`, falling back to a pure-PHP export/import automatically. What's left, all listed in §3: the PayMongo demo-fee caveat (test checkout needs a fee ≥₱100) and the audit's Medium/Low findings. (The separate Activity Logs viewer was dropped  the Audit Trail report covers it.)
