# Prototype Status — Consultation Reference
Barangay Balibago RMS — as of 2026-09-04

This is a snapshot of what actually runs in the prototype right now,
for walking the adviser/panel through a live demo. Cross-check against
`docs/ROADMAP.md` (build order) and `docs/MODULE_SPEC.md` (full scope)
if something here looks out of date by the time of the consultation.

**These are local dev credentials for demo purposes only.** They live
in the local `census_db` database on this machine, not in a committed
seed script — rotate or remove every one of them before this ever
touches a shared/public deployment.

---

## 0. Login credentials (local dev DB only)

| Role | URL | Username | Password |
|---|---|---|---|
| System Administrator | `modules/admin/login.php` | `admin` | `Admin@123` |
| Barangay Chairman | `modules/admin/login.php` | `chairman` | `Chairman@123` |
| Barangay Secretary | `modules/admin/login.php` | `secretary` | `Secretary@123` |
| Barangay Health Worker | `modules/admin/login.php` | `bhw` | `BHW@123` |
| Resident (Verified — can log in) | `modules/resident/login.php` | `juandelacruz` | `Resident@123` |
| Resident (Verified — can log in) | `modules/resident/login.php` | `michaelv` | `Resident@123` |
| Resident (Pending — blocked, shows "pending" message) | `modules/resident/login.php` | `ricodp` | `Resident@123` |
| Resident (Rejected — blocked, shows rejection reason) | `modules/resident/login.php` | `mariasantos` | `Resident@123` |

The `admin` account and the `juandelacruz`/`mariasantos` resident
accounts already existed in the DB before this consultation pass —
their original passwords were Argon2id hashes we can't reverse, so all
three were **reset** to the values above so they have known passwords
for the demo. `chairman`, `secretary`, `bhw`, `michaelv`, and `ricodp`
are brand-new accounts added for this pass (that Chairman/Secretary/BHW
role tier had no logins to demo before).

**2026-09-01, Phase 7A pass:** every credential in the table above had
stopped matching its documented password (all 4 staff + all 5 resident
accounts) — this local `census_db` apparently never got (or lost) the
reset described above. Re-reset all nine to the values documented here
so the table is accurate again. Since this data isn't in committed seed
SQL (see the warning above), it can drift again on a DB reset/reimport —
if a login here ever stops working, that's very likely why.

---

## 1. WORKING — Record Management System (staff side)

> **RBAC revision (2026-09, per adviser):** the "Admin + …" role notes in
> the rows below are **stale**. The System Administrator is now an IT
> role only — System Users, Backup & Restore, and reading the Audit Trail
> — and is **403'd on every record module and operational report**. The
> records work is Chairman + Secretary. `CLAUDE.md` has the current
> matrix; the code (`require_role()` + sidebars) matches it.

| Module | Status | Notes |
|---|---|---|
| **Login & RBAC** | ✅ Working | `modules/admin/login.php`. Session-based, role guard on every page. All 5 roles enforced. Hardened in Phase 11 (see §4): failed logins are rate-limited per username+IP, and a live session re-checks its role against the DB every 60s so an archived or demoted account loses access almost immediately. **2026-09:** System Administrator narrowed to an IT role (no record-module access) — see the note above. |
| **2.1 Officials & Staff Records** | ✅ Working | Full CRUD (add/edit/archive/search), Active/Inactive shown as a colored badge. Admin + Chairman only. |
| **2.2 Resident Records** | ✅ Working | Full CRUD — this is the reference pattern all other CRUD modules copy. Admin/Chairman/Secretary. |
| **2.5 Household Records** | ✅ Working | Full CRUD + view household members. Admin/Chairman/Secretary. |
| **2.4 Blotter Records** | ✅ Working | Full CRUD. Admin + Secretary. |
| **2.8.1 System Users** | ✅ Working | Admin-only CRUD for staff login accounts (`users` table, `user_access` roles). |
| **2.8.3 Backup & Restore** | ✅ Working | `modules/admin/utilities/backup-restore.php` (Phase 12B). Export the whole database to a `.sql` file, or restore from one — `includes/backup-helper.php` picks between a real `mysqldump`/`mysql` shell-out and a pure-PHP fallback (`SHOW CREATE TABLE` + `SELECT *`, hand-written `INSERT`s / a quote-aware statement splitter for restore) depending on whether `shell_exec()` actually works on the host, not just whether the function exists — verified with a real `disable_functions=shell_exec` test, not just the `.env` override used to demo the fallback. A visible "Using: mysqldump" / "Using: PHP-native backup" badge shows which one is active. Every backup/restore is logged to `backup_logs` (file, action, method) and `user_logs`; restoring ALWAYS takes an automatic safety backup of the current database first and refuses to proceed if that fails. Verified round-trip with full-database checksums (not just row counts) on both backends. Files live in `uploads/backups/` (deny-all `.htaccess`, same treatment as gov-ID scans) and are only ever reachable through the role-gated `backup-download.php`. Admin only. |
| **2.3 Document Request (staff side)** | ✅ Working | `modules/admin/document-requests/`. Queue with status/channel filters + search, walk-in intake, edit-before-release, and the forward-only workflow **Submitted → Evaluation → Completed**. Completing a request auto-generates its QR verification token, marks the fee **Paid**, and writes the `transactions` row (feeds Revenue Records). Reject archives with the reason logged. Printable issued document (`print.php`) carries the QR. Admin / Chairman / Secretary. |
| **Public document verification** | ✅ Working | `modules/verify-document.php?code=…` — no login. The page a released document's QR points at; shows document type, ref code, name issued to, purpose, release date for a genuine document, or a clear "no match" otherwise. QR codes render as inline SVG (vendored `includes/lib/qrcode.php`, MIT) — no GD extension needed. |
| **2.6 Revenue Records** | ✅ Working | Read-only view of `transactions` — search, date-range filter, summary cards, per-document breakdown, a colored "Request Status" badge column, pagination all functional. Seeded with 4 sample transactions (₱100 total); **the app now also creates these automatically** when staff release a document via 2.3. Admin + Secretary. |
| **2.7 Reports (all six)** | ✅ Working | Population, Gender List, Voter Status, Senior Citizen, Blotter, and Audit Trail reports — all built, filterable, printable. Audit Trail is Admin/Chairman only; the other five also open to Secretary. |
| **Resident Verification queue** | ✅ Working | `modules/admin/resident-verification/` — staff review list, approve/reject with reason, view uploaded gov-ID. This is how a public registration (§2) gets turned into a usable resident login. |
| **1.1.3 Survey Review** | ✅ Working | `modules/admin/survey-review/`. Pending-queue + side-by-side comparison against any existing resident the duplicate/fraud check matched (name+DOB or gov-ID number), with an explicit "genuinely new resident" vs. "update to resident #N" radio — never auto-merged. Reject requires a reason (logged, no dedicated column — same pattern as Document Request's reject). `bhw-intake.php` lets a BHW encode the same survey for someone visited in person (`submitted_via = 'BHW-Assisted'`). Queue is Admin / Secretary / BHW (deliberately not Chairman — same PII-narrowing rationale as Resident Verification); BHW intake itself is Admin/BHW only. **Finalizing (Verify & Merge / Reject) is Admin + Secretary only** — a BHW sees the review page read-only, since the Secretary is the one who verifies what BHWs collect (tightened in Phase 11, audit finding H1 — see §4). **This is still BHW's first real admin-side module** — previously BHW had a dashboard and nothing else. |

## 2. WORKING — Residents Portal (public side)

| Feature | Status | Notes |
|---|---|---|
| **Home / Services / About / Announcements pages** | ✅ Working | Public, no login required. Services page lists the 4 e-services as cards. Announcements list is fed by the staff CRUD (§1). Logged-in residents also get an unread-count notification bell in the top bar (see below). |
| **Registration** | ✅ Working | `register.php` — GPS capture + government-ID upload, creates a `resident_records` row with `verification_status = Pending`. |
| **Resident Login** | ✅ Working, gated | Logs in against `resident_records`. Blocked with a specific message unless staff has approved the account in the Verification queue above (Pending → "check back later", Rejected → shows reason). |
| **1.1.1 Document Request (resident side)** | ✅ Working | `modules/resident/document-request/`. Verified residents only (a clear "pending verification" / "not approved" message replaces the form otherwise). Pre-fills from the resident's own `resident_records` row (same row as their login — see the module's header comment), submits into the exact same `document_request` table and `Submitted` status the staff queue (2.3) reads. |
| **1.1.2 Request Tracker** | ✅ Working | `tracker.php` — the resident's own requests, newest first, with a status badge; click through to `view.php` for full detail + a live progress indicator. Once **Completed**: QR code (their own reference copy) + a **Download Document** button (`download.php`, browser print-to-PDF of the same letterhead sheet staff print from). Ownership is enforced in the SQL `WHERE` clause, not just hidden UI — verified via a direct URL-guessing test. |
| **1.1.3 Survey** | ✅ Working | `modules/resident/survey/`. Any logged-in Resident, Verified or not (deliberately not gated the way Document Request is — see the module's header comment). Pre-fills from the resident's own record but stays fully editable. Submits into `survey_submissions` as `Pending` — never touches `resident_records` directly; a Secretary/BHW has to review it first (see §1's Survey Review). |
| **1.1.4 Court Reservation (resident side)** | ✅ Working | `modules/resident/court-reservation/`. Verified residents only (same gate as Document Request). Month calendar colour-codes each day — red for barangay-blocked (event/holiday) or already-Approved, blue for has-Pending-request, green for open — then a booking form for date + time range + purpose, saved as `Pending`. **Double-booking is stopped at the database**, not in PHP: `court_reservations` got a generated `slot_lock` column + UNIQUE index so two residents racing the identical slot can't both win (the loser's INSERT fails with a duplicate-key error → "just booked, pick another"); time-range *overlap* against an Approved reservation is checked in the same transaction. Verified with a true 3-way parallel race — only one row survived. My Reservations shows Pending/Approved/Rejected + the rejection reason once staff decide. |
| **1.1.4 Court Reservation — staff side** | ✅ Working | `modules/admin/court-reservations/`. Admin + Secretary. Pending queue with inline Approve / Reject-with-reason, plus a read-only month calendar (the *same* `court_render_calendar()` the resident view uses). **Approve does a transaction-safe conflict re-check** — `SELECT … FOR UPDATE` on all of that date's rows, so two staff approving overlapping requests at the same instant serialise: the second blocks, re-reads, and is refused with a clear message. Verified with a true 3-way parallel approve race — one approved, two blocked. `blocked-dates.php` is a small add/remove CRUD over `court_blocked_dates`. Approving/rejecting sends the resident an SMS via `send_sms_notification()` (Phase 9A — logged to `sms_log`, see §1's Announcements row). |
| **1.2 Chatbot** | ✅ Working | `modules/resident/chatbot/` — a floating "Barangay Assistant" bubble on every resident-facing page (added via `partials/footer.php`), no login required. Rule-based keyword matcher (`includes/chatbot-rules.php`) covering greetings, document requests, request tracking, court reservation, survey, registration/verification, announcements, and hall contact info — each response links to the relevant page; anything unmatched gets a "visit the barangay hall" fallback. AJAX POST to `chatbot/controller.php` returns the reply as JSON (CSRF-checked, but a pure lookup — no DB, no login). Matches the thesis's "rule-based/keyword matching is sufficient; no external LLM" note. |
| **1.3 Announcements — staff-side CRUD** | ✅ Working | `modules/admin/announcements/` (Phase 9A). Same list/create/edit/archive shape as Blotters — Admin / Chairman / Secretary, PDO prepared statements, CSRF, `log_activity()`, soft-delete via `archive`, optional JPG/PNG image (MIME-sniffed by the shared `handle_image_upload()`). Posts show on the public page immediately. Posting also fires an **SMS fallback** to every verified resident with a number on file — `includes/sms-helper.php`'s `send_sms_notification()` sends via **Semaphore** (real API call, `.env` `SEMAPHORE_API_KEY`/`SEMAPHORE_SENDER_NAME`; blank key = logged but not actually sent) and always writes one row per message to `sms_log` regardless of send outcome (no delivery-status column yet — see the module's own notes). Court Reservation approve/reject uses the same helper. |
| **Notification bell (resident-facing)** | ✅ Working | Bell in the resident portal top bar (was a Phase-6A shell, now wired up in Phase 9A). Unread badge = announcements posted after `resident_records.last_seen_announcements` (new column — persists across devices, replacing the old session-only timestamp). Opening the bell POSTs to `announcements-seen.php` (CSRF-checked) which bumps that column to `NOW()`, so the count clears; visiting the full announcements list does the same. In-app notifications beyond announcements (e.g. a dedicated feed for reservation decisions) aren't built — that status is on My Reservations. |

---

## 3. PARTIAL / NOT BUILT — the remaining gaps

| Item | Status | Notes |
|---|---|---|
| **PayMongo payment integration (test mode)** | ✅ Working (build), ⚠️ demo-blocked by fee amounts | Phase 10. Resident picks "PayMongo (Test Mode)" on a document request → lands back on their own request page (not sent to PayMongo directly — Links has no redirect-back), which offers a **Complete Payment** button opening the real PayMongo test checkout in a new tab; `includes/paymongo-helper.php` creates the payment link (Links API, keys from `.env`). `modules/webhooks/paymongo-webhook.php` (public, signature-verified) marks `transac_status = Success` and writes the `transactions` row on `link.payment.paid` — the only event PayMongo Links emits; there's no `link.payment.failed`, so an abandoned/declined attempt just leaves the request at `Pending`, which the same "Complete Payment" button already treats as retryable (the link stays reusable, unlike a single-use Checkout Session). Staff can't move a PayMongo request to Evaluation until payment is confirmed ("Awaiting payment confirmation"). Phase 5A's release flow skips inserting a second `transactions` row when the webhook already made one. **Demo caveat:** the demo fees (₱50/₱30/₱0) are below PayMongo's ₱100 Links minimum, so a real test checkout only completes once `DOCREQ_FEES` in `includes/document-fees.php` is bumped to ≥₱100. Needs a public HTTPS webhook URL (ngrok) + `PAYMONGO_*` keys in `.env`. |
| **BHW-specific data-collection views** | ⚠️ Partial | BHW now has one real screen — **Survey Review** + **BHW Intake** (Phase 7B). No other BHW-specific data-collection views yet. |
| **2.8.2 Activity Logs viewer** | ✂️ Withdrawn (2026-09) | The separate Utilities viewer was dropped — it duplicated the **Audit Trail report** (2.7), which reads the same `user_logs` table and is fully built (filter by user + date, printable, Admin/Chairman only). The write side (`includes/activity-logger.php`, `log_activity()`) is unchanged and still wired into every module. Module numbering is left as-is (Backup & Restore stays 2.8.3). Flagged for adviser confirmation — the written spec still lists a standalone Activity Logs module. |

---

## 4. Security hardening (Phase 11 — post-audit)

A full read-only security audit (the `qa-security-reviewer` agent) was run
over the whole codebase at commit `a2ada2a`. **No Critical findings.** All
three High findings are fixed and committed; the Medium/Low list has not
been worked through yet.

| Finding | Status | What changed |
|---|---|---|
| **H1 — a BHW could finalize their own survey submissions** | ✅ Fixed (`aa4cc40`) | `survey-review/controller.php` guarded the whole file with `[Admin, Secretary, BHW]` and had no per-action check, so `?action=decide` was reachable by a BHW — they could approve their own BHW-Intake submission straight into `resident_records`. `decide` is now gated `[Admin, Secretary]`; `intake` stays `[Admin, BHW]`. `review.php` renders the Verify/Reject form only for Admin/Secretary, so **a BHW now sees a submission read-only** — which is what CLAUDE.md's role table always said ("the Secretary verifies and finalizes resident data that BHWs collect"). |
| **H2 — no login rate limiting** | ✅ Fixed (`e063a05`) | Both `modules/admin/login.php` and `modules/resident/login.php` now throttle through `includes/auth-helpers.php`: every failed attempt writes a row to the new `login_attempts` table (username + client IP), and `LOGIN_LOCKOUT_THRESHOLD = 5` failures inside a rolling `LOGIN_LOCKOUT_WINDOW_MINUTES = 15` window blocks that username+IP pair. Needs the `CREATE TABLE login_attempts` in §5. |
| **H3 — sessions trusted a stale cached role** | ✅ Fixed (`e2390c4`) | `require_role()` trusted the `$_SESSION['user_access']` set at login and never re-checked it, so an archived or demoted staff member kept full access until the 30-minute idle timeout. `require_login()` now re-reads the live account at most once every 60s (`SESSION_REVALIDATE_SECONDS`): account gone or archived → session destroyed; role changed → session role refreshed, effective on the next guarded page. `require_resident_login()` does the parallel check against `resident_records` (archived, or no longer `Verified` → session destroyed). |
| **`.env.example` unreadable by `parse_ini_file()`** | ✅ Fixed (`0c437be`) | Not a vulnerability, but an unquoted `#` in a sample value made the loader choke — which broke the documented `.env` setup path for the PayMongo keys. |
| **Medium / Low findings** | ⬜ Pending | Not yet triaged or fixed — worth a second pass before the defense. Nothing on that list blocks the demo. |

Already in place before this pass (not audit fixes, just worth stating to
the panel): PDO prepared statements everywhere, `password_hash()` /
`password_verify()` (Argon2id), CSRF tokens on every state-changing form,
`htmlspecialchars()` on output, MIME-sniffed upload validation, `.htaccess`
execution blocks on `/uploads` and `/includes`, and `log_activity()` on
every state-changing action.

---

## 5. Mock data seeded for this consultation

The DB (`census_db`) had almost nothing in it (1 admin, 1 official, 1
household, 3 residents, 0 blotters, 0 document requests) — not enough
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
| `transactions` | 0 | 4 | Tied to the "Completed" requests above — ₱100 total, feeds Revenue Records. Now also written automatically when 2.3 releases a document. |
| `announcements` | 1 | 3 | 2 more realistic barangay announcements |

This makes every Report (Population, Gender, Voter Status, Senior
Citizen, Blotter) and Revenue Records show real, non-empty output. The
seed SQL isn't part of the git repo — it was run directly against the
local `census_db` — so if the DB ever gets reset/reimported from
`docs/DATABASE_SCHEMA.sql`, this data will need to be re-added.

**Schema changes since the original seed** (all reflected in
`docs/DATABASE_SCHEMA.sql`, all marked as proposed additions):
- Phase 8A added the table **`court_blocked_dates`** (barangay
  event/holiday closures — a gap in the original schema, which only
  tracked bookings, not staff-blocked days) and a generated
  **`court_reservations.slot_lock`** column + `uq_court_active_slot`
  UNIQUE index (the DB-level double-booking guard).
- Phase 8B added **`court_reservations.rejection_reason`** (`TEXT NULL`)
  — staff must give a reason when rejecting, and the resident sees it
  in *My Reservations* (`user_logs` isn't resident-visible), same idea
  as `resident_records.rejection_reason`.
- Phase 9A added **`resident_records.last_seen_announcements`** (`DATETIME
  NULL`, for the notification bell — on `resident_records` not `users`
  because the bell is resident-only) and the table **`sms_log`** (one
  row per SMS the stub would have sent).
- Phase 10 added **`document_request.paymongo_link_id`** (`VARCHAR(64)
  NULL`) and **`document_request.paymongo_checkout_url`** (`VARCHAR(512)
  NULL`) — populated only when a resident pays a document fee through
  PayMongo test checkout; the webhook matches the payment back to the
  request by `paymongo_link_id`. Run against the local DB:
  ```sql
  ALTER TABLE document_request
    ADD COLUMN paymongo_link_id VARCHAR(64) NULL AFTER qr_code_value,
    ADD COLUMN paymongo_checkout_url VARCHAR(512) NULL AFTER paymongo_link_id;
  ```
- Phase 11 (security hardening — audit finding H2) added the table
  **`login_attempts`** — one row per failed login (staff or resident),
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
  **`backup_logs.method`** (`VARCHAR(20)`, 'mysqldump'|'PHP-native') —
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
  **`resident_records`** — `residency_status ENUM('Active','Deceased','Moved Out')`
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
  `php scripts/migrate-permissions.php --apply`), new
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
  empty — the demo creates bookings, blocks, and notifications live.
  Announcements has its 3 seed rows.

---

## 6. UI/UX polish added for this consultation

Small, low-risk improvements applied site-wide (not new features — same
pages, nicer to actually use in front of the panel):

| Change | Where |
|---|---|
| **Password show/hide toggle** (eye icon) | Every password field on every page — staff login, resident login, any future "add user" form. Applied automatically by `assets/js/ui.js`, no per-page markup needed. |
| **Double-submit protection** | Every state-changing (POST) form. The Save button disables itself and shows a small spinner the instant it submits, so an impatient double-click can't create the same record twice. |
| **Auto-dismissing success messages** | Green "✓ added/updated/archived successfully" banners now fade out after ~4 seconds instead of sitting on screen until you navigate away. Error banners are left alone — those still need to be read and dealt with. |
| **Status badges** | Officials & Staff (Active/Inactive) and Revenue Records (new "Request Status" column) now use the same colored pill-badge style Blotter Records and System Users already had, instead of plain text. |
| **Sidebar navigation consistency** | Every admin page shows the same sidebar in the same order. **Document Requests**, **Survey Review**, **Court Reservations**, and **Announcements** were each added to every page's sidebar in the pass that built their module (Announcements after Court Reservations, for Admin/Chairman/Secretary). No more dead-end pages where a link you'd expect just isn't there. |
| **Contrast fix** | The "Scheduled" blotter status badge was white text on a near-white background (illegible) — recolored for readability. |
| **Chairman role-gating fix** | Blotter Records and Revenue Records were coded as Admin+Secretary only, silently excluding Chairman — a real bug against CLAUDE.md's role table ("Chairman = everything Secretary can do, plus the Audit Trail"). Fixed in both the `require_role()` guard and the sidebar link, everywhere both appear. (Resident Verification has an identical-looking restriction, but its own code comment explains that one is a deliberate RA 10173/PII-privacy narrowing, not a bug — left as-is.) |
| **Site-wide 404 page** | `/404.php`, wired in via `.htaccess`'s `ErrorDocument 404`, so any mistyped or missing URL gets a branded page instead of Apache's default, with a context-aware "go back" link (the staff member's first accessible page / Resident Home / Staff Login depending on who's looking at it). |
| **Activity Logs viewer withdrawn** | The Activity Logs sidebar link (was an in-progress placeholder) is gone — the **Audit Trail report** already covers it (§3). Module numbering unchanged (Backup & Restore stays 2.8.3). |

---

## 7. Suggested demo walkthrough (what actually works end-to-end)

**A. Staff side**
1. Log in at `modules/admin/login.php` (via `/staff`). Use **`chairman`**
   for steps 2–7 — the records work is Chairman/Secretary now; the
   System Administrator is IT-only (System Users, Backup & Restore, Audit
   Trail) and is 403'd on everything below. Log in as `admin` at the end
   to show that narrowing.
2. Add a resident via **Resident Records** → show search/edit/archive.
3. Add a household via **Household Records** → view its members.
4. Add an official, add a blotter case — same CRUD pattern each time.
5. Open **Reports** → run the Population Report, then Blotter Report, Gender List, Voter Status, and Senior Citizen — all now show seeded data.
6. Open **Document Requests** → pick a Submitted request, **Move to Evaluation**, then **Approve & Release**. Show the QR code and open its public verification page. Hit **Print Document**. Also add a **walk-in request** to show manual intake.
7. Open **Revenue Records** → the transaction from the document you just released now appears alongside the 4 seeded ones.
8. Log in as `admin`, `chairman`, `secretary`, and `bhw` in turn to demonstrate role-based menu differences — point out which sidebar items disappear for each, and that login drops you straight onto your first accessible page (no dashboard). **`admin` sees only System Users, Role Permissions, Audit Trail, Backup & Restore** and is 403'd on every record module (the adviser revision — IT role, not a super-user). `chairman` and `secretary` land on Resident Records and see the CRUD set (minus Chairman's Survey Review/Resident Verification/Court Reservations and Secretary's Officials & Staff); the **Audit Trail** is Admin/Chairman only. `bhw` lands on **Survey Review**, which with the dashboard gone is now the only item in their sidebar. Every staff role's access is set in **Role Permissions** (2.8.4) and can be changed live.
9. As `secretary`, open **Survey Review** → open a `Possible Duplicate`-flagged submission → point out the side-by-side against the matched resident → **Verify & Merge** it (pick "update existing" or "new resident"). Then open a non-flagged one and merge it as new — a fresh row appears in **Resident Records**. Try **Reject** on another with a reason. Then open the *same* submission as `bhw` — the decision form is gone and they get a read-only notice instead (audit finding H1, §4): a BHW collects, the Secretary finalizes.
10. As `bhw`, use **+ BHW Intake** to encode a survey the way a BHW would after a house visit — it lands in the same Survey Review queue as `BHW-Assisted`.
11. As `secretary` or `chairman`, open **Announcements** → **+ New Announcement** (title + details, optional image). It shows on the public page right away; the success banner says how many residents got the SMS fallback, and `sms_log` now has a row per verified resident with a number on file. Edit and archive it too — archived posts drop off the public page.

**B. Public/resident side**
1. Visit the Residents Portal home page (no login). The **chat bubble** (bottom-right) is on every page — click it, type "hello" for the menu, "how do I get a clearance" for the document-request pointer, and "asdkjfh" for the fallback. Works logged out.
2. Browse **Services** — all four cards now open real pages (Document Request, Request Tracker, Survey, Court Reservation). Nothing in this card set is a "Coming Soon" stub any more.
3. **Register** a new resident account (GPS + ID upload).
4. Switch to the staff side, open the **Resident Verification** queue, approve (or reject with a reason) the pending account.
5. Go back to the portal and **log in** as that resident — show the gate: it fails until approved, succeeds after. (Or skip straight to this with the pre-seeded `michaelv` / `ricodp` / `mariasantos` accounts from §0 to show all three states without waiting on a fresh registration.)
6. As a **Verified** resident (e.g. `juandelacruz`), open **Document Request** → submit one → land on **My Document Requests** (tracker) showing it as Submitted with a reference code.
7. Switch to staff, find that same request in **Document Requests**, **Move to Evaluation** then **Approve & Release**.
8. Back on the portal, refresh the tracker → now **Completed**, with a **Download Document** button and the same verification QR shown on the staff side.
9. Log in as `ricodp` (Pending) or `mariasantos` (Rejected) and try to open Document Request directly — the form is replaced with a clear status message, not a blank/broken page.
10. Log in as any resident (any verification status — Survey deliberately doesn't gate on it) and open **Survey**. Submit once with details that clearly match your own existing record (duplicate-check demo) and once as a made-up "new" person, then switch to staff and review both.
11. As a **Verified** resident, open **Court Reservation** → pick a green (open) day → submit a date/time/purpose → see it as **Pending** under *My Reservations*.
12. Switch to `secretary`, open **Court Reservations** → **Approve** that request (its day now shows red on the calendar). Have a second resident request an *overlapping* time the same day, then try to **Approve** that too → it's refused ("the court is already booked from … that day"). **Reject** one with a reason → the first resident sees it in *My Reservations*.
13. Still as staff, open **Manage Blocked Dates** → block a day for "Barangay Fiesta" → switch to the resident calendar and that day is red and unbookable.
14. Approving/rejecting the reservation in step 12 also logs an SMS row — check `sms_log` in phpMyAdmin ("Your court reservation for … has been approved.").
15. As a logged-in resident, watch the **notification bell** in the top bar: it shows an unread count for announcements posted since you last looked. Open it → the dropdown lists the 5 most recent, the badge clears, and it stays cleared on reload (persisted to `resident_records.last_seen_announcements`). Post a new announcement as staff, reload → the count is back to 1.

**C. Security talking points** (if the panel asks — details in §4)
1. Try the wrong password 5 times on either login page → the 6th attempt is refused outright for that username+IP for 15 minutes, before the password is even checked (`login_attempts` table).
2. With `bhw` logged in on one browser, archive that account from **System Users** as `admin` in another → the BHW's next page load drops them at the login screen (session revalidated against the live `users` row every 60s), instead of them keeping access until the idle timeout.
3. Point at the constants: PDO prepared statements everywhere, Argon2id password hashing, CSRF tokens on every POST form, `htmlspecialchars()` on output, MIME-sniffed uploads stored under a non-executable `/uploads`, and `log_activity()` on every state change — the write side of the Audit Trail report.

**D. What to say about the gap**
The core data-management half of the system (RMS: residents, households, officials, blotters, users, revenue, reports, the registration/verification pipeline, and the **document request workflow with QR issuance and public verification**) is functionally complete and demoable end-to-end — and so are **all four** resident-facing e-services now, each with its staff-side counterpart: document request + tracker, survey + duplicate-check + verification, and court reservation (calendar → request → staff approve/reject, with a DB-level double-booking guard and a transaction-safe approval race check). **Announcements** now has its staff CRUD, the resident **notification bell** is wired to a persistent per-resident "seen" timestamp, an **SMS-fallback stub** (`sms_log`) is hooked into announcement posts and court reservation decisions, and the **rule-based FAQ chatbot** (1.2) is live on every resident page. Phase 11 then took a full security audit pass — no Critical findings, all three High ones fixed (§4). Phase 12 hardened deployment: forced HTTPS, an anonymized demo-data seeder for the public evaluation deployment (§3 gap notes aside), and — Phase 12B — **Backup & Restore** now works even on hosts that disable `shell_exec()`, falling back to a pure-PHP export/import automatically. What's left, all listed in §3: the PayMongo demo-fee caveat (test checkout needs a fee ≥₱100) and the audit's Medium/Low findings. (The separate Activity Logs viewer was dropped — the Audit Trail report covers it.)
