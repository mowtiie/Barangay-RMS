# Prototype Status — Consultation Reference
Barangay Balibago RMS — as of 2026-09-01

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

---

## 1. WORKING — Record Management System (staff side)

| Module | Status | Notes |
|---|---|---|
| **Login & RBAC** | ✅ Working | `modules/admin/login.php`. Session-based, role guard on every page. All 5 roles enforced. |
| **2.1 Officials & Staff Records** | ✅ Working | Full CRUD (add/edit/archive/search), Active/Inactive shown as a colored badge. Admin + Chairman only. |
| **2.2 Resident Records** | ✅ Working | Full CRUD — this is the reference pattern all other CRUD modules copy. Admin/Chairman/Secretary. |
| **2.5 Household Records** | ✅ Working | Full CRUD + view household members. Admin/Chairman/Secretary. |
| **2.4 Blotter Records** | ✅ Working | Full CRUD. Admin + Secretary. |
| **2.8.1 System Users** | ✅ Working | Admin-only CRUD for staff login accounts (`users` table, `user_access` roles). |
| **2.6 Revenue Records** | ✅ Working | Read-only view of `transactions` — search, date-range filter, summary cards, per-document breakdown, a colored "Request Status" badge column, pagination all functional. Seeded with 4 sample transactions (₱100 total) so it isn't empty for the demo — nothing in the app itself creates these yet, since the document-release flow (2.3) doesn't exist (see §3). Admin + Secretary. |
| **2.7 Reports (all six)** | ✅ Working | Population, Gender List, Voter Status, Senior Citizen, Blotter, and Audit Trail reports — all built, filterable, printable. Audit Trail is Admin/Chairman only; the other five also open to Secretary. |
| **Resident Verification queue** | ✅ Working | `modules/admin/resident-verification/` — staff review list, approve/reject with reason, view uploaded gov-ID. This is how a public registration (§2) gets turned into a usable resident login. |

## 2. WORKING — Residents Portal (public side)

| Feature | Status | Notes |
|---|---|---|
| **Home / Services / About / Announcements pages** | ✅ Working | Public, no login required. Services page lists the 4 e-services as cards. |
| **Registration** | ✅ Working | `register.php` — GPS capture + government-ID upload, creates a `resident_records` row with `verification_status = Pending`. |
| **Resident Login** | ✅ Working, gated | Logs in against `resident_records`. Blocked with a specific message unless staff has approved the account in the Verification queue above (Pending → "check back later", Rejected → shows reason). |

## 3. NOT WORKING / NOT BUILT YET

| Feature | Status | Notes |
|---|---|---|
| **Document Request — resident side** (submit a request for the 4 canonical docs) | ❌ Not built | Services page button → "Coming Soon" placeholder. |
| **Request Tracker** | ❌ Not built | Same — "Coming Soon" placeholder. |
| **Survey** (BHW/duplicate-check workflow) | ❌ Not built | Same — "Coming Soon" placeholder. |
| **Court Reservation** | ❌ Not built | Same — "Coming Soon" placeholder. |
| **2.3 Document Request — staff side** (review/approve/release + QR generation) | ❌ Not built | No `modules/admin/document-requests` yet. The `document_request`/`transactions` rows Revenue Records and the reports show right now (§4) were seeded directly in the DB — nothing in the app itself writes to those tables yet. |
| **1.2 Chatbot** | ❌ Not built | |
| **Announcements — staff-side CRUD** | ❌ Not built | Resident-facing announcements page exists and reads the table, but there's no admin UI to create/edit announcements yet — only seed/manual DB rows. |
| **2.8.2 Activity Logs viewer** | ❌ Not built | The write side (`includes/activity-logger.php`, `log_activity()`) is wired into every CRUD module already — actions ARE being logged to `user_logs`. There's just no admin page to *view* them yet. The sidebar link now opens an in-progress placeholder (shows the live row count from `user_logs`) instead of 404ing. Admin + Chairman. |
| **2.8.3 Backup & Restore** | ❌ Not built | Sidebar link now opens an in-progress placeholder instead of 404ing. Admin only. |
| **PayMongo payment integration** | ❌ Not built | Depends on Document Request existing first. |
| **BHW-specific data-collection views** | ❌ Not built | BHW role exists in the role table/schema but has no dedicated screens yet — only the general CRUD modules, which BHWs shouldn't have full access to per the role table. |
| **Notifications (resident-facing)** | ❌ Not built | |

---

## 4. Mock data seeded for this consultation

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
| `document_request` | 0 | 7 | All 4 canonical doc types, statuses spread across Submitted / Evaluation / Completed |
| `transactions` | 0 | 4 | Tied to the "Completed" requests above — ₱100 total, feeds Revenue Records |
| `announcements` | 1 | 3 | 2 more realistic barangay announcements |

This makes every Report (Population, Gender, Voter Status, Senior
Citizen, Blotter) and Revenue Records show real, non-empty output. The
seed SQL isn't part of the git repo — it was run directly against the
local `census_db` — so if the DB ever gets reset/reimported from
`docs/DATABASE_SCHEMA.sql`, this data will need to be re-added.

---

## 5. UI/UX polish added for this consultation

Small, low-risk improvements applied site-wide (not new features — same
pages, nicer to actually use in front of the panel):

| Change | Where |
|---|---|
| **Password show/hide toggle** (eye icon) | Every password field on every page — staff login, resident login, any future "add user" form. Applied automatically by `assets/js/ui.js`, no per-page markup needed. |
| **Double-submit protection** | Every state-changing (POST) form. The Save button disables itself and shows a small spinner the instant it submits, so an impatient double-click can't create the same record twice. |
| **Auto-dismissing success messages** | Green "✓ added/updated/archived successfully" banners now fade out after ~4 seconds instead of sitting on screen until you navigate away. Error banners are left alone — those still need to be read and dealt with. |
| **Status badges** | Officials & Staff (Active/Inactive) and Revenue Records (new "Request Status" column) now use the same colored pill-badge style Blotter Records and System Users already had, instead of plain text. |
| **Sidebar navigation consistency** | Every one of the 27 admin pages now shows the same 11-item sidebar in the same order (Resident Verification, Revenue Records, and Reports were previously missing from most pages — only 5-6 pages had the full set). No more dead-end pages where a link you'd expect just isn't there. |
| **Contrast fix** | The "Scheduled" blotter status badge was white text on a near-white background (illegible) — recolored for readability. |
| **Chairman role-gating fix** | Blotter Records and Revenue Records were coded as Admin+Secretary only, silently excluding Chairman — a real bug against CLAUDE.md's role table ("Chairman = everything Secretary can do, plus Activity Logs"). Fixed in both the `require_role()` guard and the sidebar link, everywhere both appear. (Resident Verification has an identical-looking restriction, but its own code comment explains that one is a deliberate RA 10173/PII-privacy narrowing, not a bug — left as-is.) |
| **Site-wide 404 page** | `/404.php`, wired in via `.htaccess`'s `ErrorDocument 404`, so any mistyped or missing URL gets a branded page instead of Apache's default, with a context-aware "go back" link (Dashboard / Resident Home / Staff Login depending on who's looking at it). |
| **Activity Logs & Backup and Restore placeholders** | Both sidebar links used to 404 (see §3) — they now open proper in-progress pages, styled like every other admin page (full sidebar, correct role gating), explaining what's live already (Activity Logs' write side) versus what's still to come. |

---

## 6. Suggested demo walkthrough (what actually works end-to-end)

**A. Staff side**
1. Log in at `modules/admin/login.php` as Admin (or another role, to show gating).
2. Add a resident via **Resident Records** → show search/edit/archive.
3. Add a household via **Household Records** → view its members.
4. Add an official, add a blotter case — same CRUD pattern each time.
5. Open **Reports** → run the Population Report, then Blotter Report, Gender List, Voter Status, and Senior Citizen — all now show seeded data.
6. Open **Revenue Records** → shows the 4 seeded transactions and the ₱100 total; explain that in the real flow these rows get created automatically when staff release a document (2.3), which isn't built yet.
7. Log in as `chairman`, `secretary`, and `bhw` in turn to demonstrate role-based menu differences — point out which sidebar items disappear for each (System Users, Activity Logs, Backup & Restore, Officials & Staff, etc.).

**B. Public/resident side**
1. Visit the Residents Portal home page (no login).
2. Browse **Services** — click one of the four e-service cards to show the "Coming Soon" placeholder (honest about what's not built yet).
3. **Register** a new resident account (GPS + ID upload).
4. Switch to the staff side, open the **Resident Verification** queue, approve (or reject with a reason) the pending account.
5. Go back to the portal and **log in** as that resident — show the gate: it fails until approved, succeeds after. (Or skip straight to this with the pre-seeded `michaelv` / `ricodp` / `mariasantos` accounts from §0 to show all three states without waiting on a fresh registration.)

**C. What to say about the gap**
The core data-management half of the system (RMS: residents, households, officials, blotters, users, revenue, reports, and the registration/verification pipeline) is functionally complete and demoable end-to-end. The e-services half (document requests, tracker, survey, court reservation, chatbot) and the two remaining Utilities pages (Activity Logs viewer, Backup/Restore) are the next build phases (7–9 in the roadmap) and are intentionally stubbed with "Coming Soon" rather than left broken or missing.
