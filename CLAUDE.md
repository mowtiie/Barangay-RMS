# Web-Based Census Record Management System with E-Services Portal
Barangay Balibago, Lian, Batangas  BSIT Capstone (STI College Balayan)

## What this is
A two-subsystem web app: a public **Residents Portal** and a staff-facing
**Record Management System**, digitizing barangay census records and
offering e-services (document requests, court reservations, online census,
announcements, chatbot). Full functional spec lives in
`docs/MODULE_SPEC.md`; the database lives in `docs/DATABASE_SCHEMA.sql`.
**Read both before building or changing any module**  don't re-derive
scope from memory or ask to have the thesis re-pasted.

## Tech stack  fixed, do not swap without asking first
- Frontend: HTML, CSS, JavaScript  vanilla, no framework/bundler.
- Backend: PHP  procedural or light OOP, **no framework** (no Laravel/Symfony/Composer-heavy stack). This matches the approved proposal.
- Database: MySQL/MariaDB via phpMyAdmin.
- Local dev: XAMPP (Apache + MariaDB + PHP).
- Payments: PayMongo API, **test mode** during demo/defense.
- Deployment target: shared PHP/MySQL hosting, registered domain, SSL/HTTPS.
- Version control: Git.

> If a task seems to need a framework or a JS build step, stop and flag it
> instead of introducing one  the panel/adviser expects the stack above.

## Roles & access (this gates almost every feature  check it first)
| Role | Can access |
|---|---|
| **System Administrator** | **IT role only, NOT a super-user** (adviser revision 2026-09): staff user accounts (2.8.1), Backup & Restore (2.8.3), and the Audit Trail report (read  for troubleshooting). **No** access to any resident / household / blotter / document / revenue / officials record, resident verification, census review, announcements, or the operational reports. |
| **Barangay Chairman** | Everything the Secretary can do, **plus** Barangay Employee records and the Audit Trail report. **No** user accounts, **no** backup/restore. |
| **Barangay Secretary** | Resident/household/blotter/document/revenue records, resident verification, census review, the five operational reports, announcements, court reservations. **No** Officials records, **no** Audit Trail, **no** system config. Verifies and finalizes resident data that BHWs collect. Sees Census Round progress but does **not** do Field Work or mark households counted (BHW only, 2026-10-23); approves the member changes a visit proposes. |
| **Barangay Health Worker (BHW)** | Data-collection modules only (and, 2026-10-12, a read-only resident record, `residents.detail`, limited to the roster fields (no contact details, ID number, voter or health records) and to residents of the households the BHW covers in the open round, opened from a household's member list; not in the approved role table, confirm with the adviser): Census intake + review, and (2026-10, to take work off the Secretary) **Household Records view/add/edit** (not archive). Intake can pin a household and add its members in a row ("Save and add another member"). Also (2026-10-09, household roster work): marks households counted in a **Census Round** (`survey_rounds.view/mark`; scheduling a round is the Chairman only, closing it the Chairman or Head BHW (2026-10-12)), enters and submits the quarterly **CBMR** (`cbmr.view/edit/submit`; totals only, no per-person health data), and can open two reports, **Household Composition** and **Educational Attainment** (the ALS list). **No** document processing, the other operational reports, system config, or audit trail. *None of this is in the approved role table: the user reported on 2026-10-09 that the adviser approved it, but no document is on file, so confirm before defense.* Also (2026-11, user decision) sets up a website account for a household member during **Field Work** (`census_account.register`, `survey-rounds/account.php`; a child needs a guardian's name and consent). From the household's intake the BHW searches that household's members first; someone not found can be added with a record and account at once (`new-member.php`, no Secretary review of that record). Not in the approved role table, confirm with the adviser. |
| **Resident** | Public portal: register (gov-ID verification), request documents, track requests, reserve the court, take the census, view announcements, use the chatbot. |

Every new endpoint/page: gate it explicitly, never rely on hiding a menu
link. For an **operational module** (records, services, reports), add a
`permission_modules()` entry in `includes/permissions-catalog.php` and
gate with `require_permission('module.action')` (page top, and the top
of each controller `case`). Only the Administrator-fixed things
(Staff Accounts, Role Permissions, Backup & Restore, Audit Trail) use
`require_role([...])`. There is no dashboard  after login (and anywhere
that used to point at one) staff go to `admin_landing_url()`, their own
My Profile page for every role (`includes/admin-sidebar.php`).

> REVISION (2026-09, per adviser): the System Administrator was previously
> "everything, all modules." The adviser required that the Administrator
> NOT have full system access (least privilege / separation of duties /
> RA 10173 data minimisation  an IT administrator has no reason to see a
> resident's PII, a blotter, or a financial record). Every operational
> module's `require_role([...])` and sidebar had `ROLE_ADMIN` removed;
> only Staff Accounts, Backup & Restore, and the Audit Trail keep it. The
> Chairman independently reviews the Audit Trail, including the
> Administrator's own actions. Confirm with the adviser before defense 
> the written proposal still says Admin = full access.

## Canonical document list  exactly these four, this order
1. Barangay Clearance
2. Certificate of Indigency
3. Certificate of Residency
4. Barangay ID

Do **not** add "Certificate to File Action" back in  it was removed in the
approved revisions. If any old draft text or comment still lists three
documents, that's stale  the four above are canonical.

## Module map (post-revision  see docs/MODULE_SPEC.md for full detail)
**1.0 Residents Portal**
- 1.1 Services → Document Request · Request Tracker · Census · Court Reservation
  > REVISION (2026-10, per adviser): no staff approval for court
  > reservations  paid = `Confirmed`; staff cancel or reschedule, refunds
  > are manual and tracked (`refund_status`); residents can't cancel, with
  > a disclosed reservation policy. Plan, schema and phases:
  > `docs/plans/COURT_REVISION_PLAN.md` (all 5 phases done 2026-10-06; adviser
  > sign-offs in its §13). Permission `court_reservations.manage` replaced
  > `.decide`.
- 1.2 Chatbot
- 1.3 Announcements
- 1.4 About (also lists the public officials, 2026-10)
- Supporting public page (no module number, like the Privacy Policy and Terms): the **FAQ** (`faq.php`, `includes/faq.php`, 2026-10);
  No new tables; not in the approved proposal, confirm with the adviser.

**2.0 Record Management System**  Chairman + Secretary do the records
work here; the System Administrator does NOT (see the role table above).
- 2.1 Barangay Employee Records (formerly Officials & Staff, renamed 2026-10 per adviser)  Chairman only
- 2.2 Resident Records  Chairman + Secretary. **No Add** (2026-11, user decision): residents enter through Census Review, BHW Field Work or Walk-in Registration; the proposal says add/update/archive, confirm with the adviser.
  - 2.2.1 Resident Verification (staff queue: ID review, approve/reject)
  - 2.2.2 Census Review & BHW Intake (staff review, Verify & Merge)
- 2.2.3 Walk-in Registration *(new, 2026-11, defense panel G7)*  own module (`modules/admin/walk-in-registration/`, `resident_walkin.register`, Chairman + Secretary): registers a resident at the hall, Verified at once, temporary password + forced change at first login (`resident_records.must_change_password`, not in the approved data dictionary, confirm with adviser)
- 2.3 Document Request (Walk-in Issuance + Issued Documents, QR generation)  Chairman + Secretary
  > REVISION (2026-10, per adviser): no staff review  online requests
  > issue instantly (free, or when PayMongo confirms payment), walk-ins
  > are issued on the spot from a Walk-in Issuance tab (2026-10 printout
  > redesign: certificates vs a real ID card, small QR, Clearance blotter
  > check, saved address/sex/civil status/photo/emergency contact; see
  > MODULE_SPEC 2.3), with numbered
  > copies (online: no print limit, adviser 2026-10), predefined purposes, and revoke. Decisions, schema and
  > phases: `docs/plans/DOCREQ_REVISION_PLAN.md` (all phases done 2026-10-05; adviser sign-offs in its §15). Walk-in vs
  > online is `document_request.channel`, NOT `resident_id IS NULL`;
  > release date is `docreq_issued_on()`, NOT `date_modified`.
- 2.3.1 Court Reservations (staff) · 2.3.2 Announcements (staff) · 2.3.3 Payment Acknowledgements (staff view)
- 2.4 Blotter Records  Chairman + Secretary
- 2.4.2 Blotter Reasons *(new, 2026-10-12, per adviser)*  predefined, staff-editable reasons for blotters (Settings,
  `blotter_reasons.edit`); `blotter_reasons` table + `blotters.reason_id` are not in the approved data dictionary, confirm with adviser.
- 2.4.1 Dispute Settlement *(new, 2026-10, per adviser)*  disputes recorded
  without becoming a full blotter; same format as Blotter Records; Chairman +
  Secretary (`dispute_settlements.*`). `dispute_settlements` table is not in
  the approved data dictionary, confirm with adviser.
- 2.5 Household Records  **separate module**, do not re-merge with Revenue  Chairman + Secretary (+ BHW view/add/edit, 2026-10)
- 2.5.2 CBMR, under Reports in the menu
- 2.5.3 Sitio Health Workers *(new, 2026-10-12, per the Chairman)*  each sitio has one BHW (`sitios.bhw_user_id`), set only by the
  **Head BHW** (`users.is_head_bhw`, one BHW at a time). Only the **Chairman** names the Head BHW (`sitio_bhw.head`, on that same
  page, not in Staff Accounts). The Secretary and Chairman view only the sitio list (`sitio_bhw.view`). Assigning is not a role
  permission: gated by `is_head_bhw()` / `require_head_bhw()` in `includes/sitios.php`. A household belongs to its sitio's BHW
  (household-number ranges were removed 2026-10-12); only the Chairman schedules a round (the Chairman or the Head BHW closes it). Column and flag are not in the
  approved data dictionary, confirm with adviser.
- 2.6 Revenue Records  **separate module**, transactions tied to document fees  Chairman + Secretary
- 2.6.1 Document Fee Settings *(new, 2026-09)*  the **Chairman** (`document_settings.fees`,
  2026-10-12 least-privilege review; the Secretary keeps Document Purposes) sets the
  peso fee for each of the four documents (₱50 online by default), the court reservation fee (₱100), the walk-in fee per copy (₱10, whatever the document; staff cannot change or waive it, and E-Wallet or Bank Transfer at the counter goes through a PayMongo checkout) and the blotter fee (₱15 by default, counted in Revenue Records when ticked on a blotter),
  previously hardcoded constants. Shown to staff as "Fees". Not the
  System Administrator  resident-facing service content, not IT config.
- 2.7 Reports  Population, Gender List, Voter Status, Vaccination, Employment, Senior Citizen, Deceased Residents, Blotter (Chairman + Secretary);
  **Audit Trail** report (the audit-log viewer  filterable + printable) is **Admin + Chairman only**
- 2.8 Utilities → 2.8.1 Staff Accounts (renamed from System Users 2026-10-13, confirm with the adviser) · ~~2.8.2 Activity Logs~~ (withdrawn) · 2.8.3 Backup and Restore
  > REVISION (2026-09): the standalone **2.8.2 Activity Logs** viewer was
  > withdrawn  it duplicated the Audit Trail report, which reads the same
  > `user_logs` table. Logging (`log_activity()` / `user_logs`) is unchanged.
  > Numbering is kept (2.8.3 stays 2.8.3) so it still lines up with the
  > written spec. Confirm the withdrawal with the adviser.
- 2.8.4 Role Permissions  the System Administrator toggles each staff
  role's access to each module/action in a matrix, plus on/off flags for
  the resident e-services.
  Catalog + per-role defaults: `includes/permissions-catalog.php`; lookup +
  `has_permission()`: `includes/permissions.php`; `require_permission()` /
  `require_feature()`: `includes/role-guard.php`; a (role, key) with no stored row
  takes its default from the catalog (`permission_grants_with_defaults()`), a stored row always wins; optional row seed:
  `scripts/migrations/migrate-permissions.php --apply`.
  **Complete (Phases A–E).** Operational guards are
  `require_permission('module.action')` reading `role_permissions`; the
  admin sidebar is one permission-driven function (`render_admin_sidebar()`
  in `includes/admin-sidebar.php`, driven by `admin_nav_items()`  a flat
  list where an item with `children` is a collapsible `<details>` group;
  **Reports** is one, holding the ten report pages + Audit Trail, and
  there is no longer a `reports/index.php` menu page). Menu groups
  (2026-10-12): Requests & Services, Census, Records, Reports, Settings,
  Utilities; items alphabetical; CBMR sits under Reports;
  the matrix UI is `modules/admin/permissions/` (Admin-only via
  `require_role`, logs every toggle); and the three resident e-service
  pages (document-request / court-reservation / census  the `index.php`
  form and `controller.php` submit of each) call
  `require_feature('eservice.*')`, with `services.php` showing a disabled
  "Temporarily unavailable" card when a flag is off. Tracker / view /
  download / my-reservations stay open regardless (a resident can always
  check what they already filed). Still `require_role`: Staff Accounts,
  Backup & Restore, the 2.8.4 page itself, and the Audit Trail
  (`[ROLE_ADMIN, ROLE_CHAIRMAN]`).
- 2.8.5 Barangay Settings *(new, 2026-09)*  Chairman/Secretary edit a
  small, fixed list of barangay-wide values that were previously
  hardcoded constants: the public contact block (shown on About/Privacy
  Policy/Terms/the chatbot) and the court reservation booking window.
  Catalog: `includes/barangay-settings.php`; not the System
  Administrator, same reasoning as 2.6.1.
  > 2026-10: also the letterhead seals and the Punong Barangay's name +
  > uploaded signature (permission `barangay_settings.signature`, default
  > Chairman only). The signatory is versioned (`document_signatories`)
  > and frozen per document (`document_request.signatory_id`), like
  > validity; helpers in `includes/document-signatory.php`. New table +
  > column are not in the approved data dictionary, confirm with adviser.
- Staff host (2026-10, per adviser): no resident page links to the staff login.
  With `.env` `STAFF_HOST` set, the staff system answers only on that private
  host name and the public host 404s `modules/admin/` and `/staff`
  (`includes/host-split.php`). Blank = one host (local dev). Not in the
  approved proposal, confirm with adviser.
- 2.8.7 Data Retention Periods and 2.6.2 Document Purposes are Settings pages (see MODULE_SPEC); the 2.2.1 to 2.3.3, 2.5.2, 2.6.2, 2.8.7 numbers are not in the approved spec, confirm with the adviser.
- Registration location check (GPS point, Balibago boundary map, Location column): **removed 2026-11, per the defense panel** (`docs/plans/DEFENSE_FEEDBACK_PLAN.md` A4, D3). Residents are verified by ID photo and email code only. The written paper still describes it; confirm with the adviser.
- Downtime copy: **removed 2026-11, per the defense panel** (`docs/plans/DEFENSE_FEEDBACK_PLAN.md` G9, D2). The written paper still describes it as 2.6.4; confirm with the adviser.
- 2.8.9 Religions *(new, 2026-11, census review)*  Chairman/Secretary edit the religion drop-down (`religions.edit`, `modules/admin/religions/`,
  `includes/religions.php`); "Other (please specify)" keeps typed answers. The `religions` table is not in the approved data dictionary, confirm with adviser.
- 2.8.6 Sitios *(new, 2026-10)*  Chairman/Secretary manage the barangay's
  list of sitios (`barangay_settings.edit`); every sitio field is a drop-down
  of it (`includes/sitios.php`, `sitio_resolve()` validates). The `sitios`
  table is not in the approved data dictionary, confirm with adviser.

## Database conventions
- One database, InnoDB engine, `utf8mb4`.
- Every record table has `date_added`, `date_modified`, `archive`
  (soft delete  `archive IS NULL` means active).
- Real foreign keys, not just int columns with an implied relationship.
- Passwords via `password_hash()` / `password_verify()` only  never
  plaintext, never MD5/SHA1 (the thesis data dictionary lists
  `password VARCHAR(50)`; treat that as wrong and store a proper hash
  in a wider column instead).
- **All SQL through PDO prepared statements.** No string-concatenated
  queries anywhere, no exceptions.
- Every state-changing action (add/update/archive/login/document
  release/reservation approval/etc.) writes a row to `user_logs` via the
  shared `log_activity()` helper (`includes/activity-logger.php`)  never
  per-module copy-paste. This log surfaces to staff through the **Audit
  Trail report** (2.7, Admin/Chairman only).
  A **resident's** own action uses `log_resident_activity()` from the same
  file (2026-10): `user_logs` has `user_id` (staff, incl. the `system`
  account) and `resident_id` (resident), at most one set. Never pass a
  `resident_records.id` to `log_activity()`. Only document requests use
  it so far; registration / court / census still `error_log()`.
- Two tables in the schema are **proposed additions**, not in the
  original data dictionary: `households` and `survey_submissions`
  (plus small lookup tables: `user_access`, `payment_type`,
  `document_request_status`, `backup_logs`). They're needed to satisfy
  the revisions (Household split out, BHW-verified census workflow).
  Confirm with the adviser before defense if the panel expects the ERD
  to match 1:1; the SQL comments flag each one.

## Security & compliance  non-negotiable
- RA 10173 (Data Privacy Act of 2012): collect only what's needed,
  restrict resident PII to authorized roles, log access to sensitive
  records.
- CSRF token on every state-changing form.
- Escape all output (`htmlspecialchars`)  never echo raw user input.
- Server-side re-validation of uploads (gov-ID photos, profile pics):
  extension + MIME + size, store outside the web root or block
  execution via `.htaccess`.
- Data retention (2026-10, per adviser): personal data is permanently
  deleted/erased on the schedule in `retention_rules()`
  (`includes/data-retention.php`), the one list both the daily job and
  the published Privacy Policy/Terms read. Rule: erase personal details,
  keep the auditable fact (who/what/when); never delete anything with a
  payment, census/blotter records, or `user_logs`. Every deletion logs
  its own `user_logs` row in the same transaction, attributed to the
  archived `system` account (`includes/system-actor.php`). This is the
  one place hard deletes are allowed; everything else still soft-deletes
  via `archive`. New kind of personal data → add a rule there.
  Periods are configurable (Settings → Data Retention,
  `modules/admin/data-retention/`, permission `data_retention.edit`,
  default Chairman only since the 2026-10-12 least-privilege review) within each rule's min/max; shortening
  applies to existing records, so it previews the effect before saving.- PayMongo: test-mode keys only during development/demo; real keys
  never committed  use a `.env` file and add it to `.gitignore`.
- `.env`: every setting is documented in `docs/guides/ENV.md`. A new setting
  goes in `.env.example` AND `docs/guides/ENV.md` §4, with blank = a safe
  default (on/off switches: only `0` means off).

## Working agreements for Claude Code
- Check `docs/MODULE_SPEC.md` and `docs/DATABASE_SCHEMA.sql` before
  scoping a new module.
- Once a CRUD module's pattern is set (Resident Records is the
  reference implementation), reuse it exactly for the next similar
  module (Household, Officials, Blotters) rather than redesigning 
  flag it if something forces a deviation.
- If a request conflicts with the approved revisions in this file,
  say so instead of quietly changing scope.
- Don't add tables beyond what's in `docs/DATABASE_SCHEMA.sql` without
  flagging it as "not in the approved data dictionary  confirm with
  adviser."
- See `docs/ROADMAP.md` for build order and which model/subagent fits
  each phase.
- Commit messages: no `Co-Authored-By: Claude` (or any AI) trailer, on
  this or any other repo (2026-09 instruction). This project's history
  had that trailer stripped from all 150 commits that carried it via a
  full rewrite + force-push  don't reintroduce it going forward,
  including in this repo's own default attribution template.
- The barangay is **Barangay Balibago, Lian** (several barangays are named
  Balibago). Never name it as a bare "Balibago" in anything a person reads
  (page text, titles, e-mails, SMS, messages, labels): use `BARANGAY_NAME`
  ("Barangay Balibago, Lian") or `BARANGAY_NAME_FULL` ("..., Lian, Batangas")
  from `includes/constants.php`. The official letterhead (Province of
  Batangas / Municipality of Lian / Barangay Balibago) already names Lian on
  the line above, so it stays. File names, the domain and e-mail addresses
  are identifiers, not names (2026-10 instruction).
- Keep `README.md`'s module tables in sync whenever a module is added,
  renumbered, completed, or withdrawn (2026-09 instruction)  it drifts
  easily since it's a separate file from `docs/MODULE_SPEC.md`. When
  touching a module, check `README.md` against the actual code (module
  directories, `docs/MODULE_SPEC.md`'s numbering) rather than trusting
  either doc blindly  this file's own module map has gone stale before
  too (missing 2.6.1 and 2.8.5 until this same pass caught it).
- **Comments only when really needed** (2026-10-09 instruction). Write code
  that explains itself. Keep a comment only for what the code cannot say: a
  non-obvious reason, a hidden constraint or gotcha (a one-time migration, why
  a check exists, a security or RA 10173 rule), or a pointer to the plan in
  `docs/plans/`. No file-header essays (at most one to five lines), no comment
  that restates the code, no dated changelog or "what changed in revision X"
  narration (that belongs in `docs/plans/` and `git log`), no docblock that
  only repeats a function's signature. Fix or delete a comment you find
  stale. This overrides the usual "match the surrounding comment density".
- **No em-dashes** (2026-10-09 instruction). Do not use the em-dash character
  in anything you write: chat replies, code, comments, commit messages, docs,
  or text users read (chatbot answers, flash messages, e-mails, page copy).
  Use a comma, colon, period or parentheses, or split the sentence. The one
  exception is a lone `—` standing for an empty value in a table cell.
- **Prompts and notifications** (2026-10-18). Ask first (`data-confirm`, with `data-confirm-label` naming the action and
  a consequence in plain words) only when an action cannot be undone or reaches other people (money, access, a merge into
  records, a resident notified, a document issued, pay-and-submit). Reversible actions never get a dialog: archive in the list
  toolbar uses `no_confirm` plus Undo (`undo_permission` in `bulk_archive_records()`, `includes/undo.php`), and a routine
  Save just shows a toast. A short plain success message becomes a toast in `ui.js`; errors, long messages and anything the
  user must read stay as an `.alert` banner; form validation errors stay as the inline list. Add the unsaved-changes warning
  (`data-warn-unsaved`) to long add/edit forms.
