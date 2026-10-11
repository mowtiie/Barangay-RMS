# Final paper update (2026-10-10)

New file: `paper/Web-Based Census Record Management with E-Services Portal Final v2.docx` (the first `Final.docx` was open in Word and could not be replaced; v2 supersedes it).
The file it was made from (`... Updated.docx`) is in `paper/archive/`.

## What changed

| Item | Result |
|---|---|
| Table of Contents | Rebuilt. Real page numbers for every entry, including the four testing levels. Front pages are now lower-roman (i, ii, ...) as in `template/Manuscript.docx`; the footer used to print arabic numbers. |
| List of Figures | Rebuilt: Figures 1 to 124, all with page numbers. All captions were renumbered in document order (the old numbers had gaps and repeats). |
| List of Tables | Rebuilt: Tables 1 to 73. The old list was a Word TOC field with stale entries (it would have turned into a heading list on "Update Field"); it is now plain text. |
| List of Appendices | Page numbers filled. The sitios appendix heading said E-4 twice; the second is now E-5. |
| Data dictionary | `resident_records` (+2 columns), `households` (+4 columns), and 5 new tables, Tables 32 to 36: `sitios`, `survey_rounds`, `survey_round_households`, `survey_round_ranges`, `cbmr_reports`. The database now has 36 tables. |
| Diagrams | New and changed draw.io files in `diagrams/`, with PNG previews in `diagrams/previews/`. All are in the paper (Figures 10, 17, 19 to 23, 31 to 33). `Full-ERD-All-Tables.drawio` now has 36 tables (it is not a paper figure). |
| Testing | Rewritten as Unit, Integration and System Testing, every table in the school template format (Functionality, Expected Outcome, No. of times tested, Result: Pass/Fail). User Acceptance is a short section: it reports the approval letter (Appendix F) and the automated results, with no ratings. |
| Objectives and scope | New objective for census recording, a Census Recording Module in Scope, the household facts and family roles in Household Records, and the Household Composition and Educational Attainment reports in the reports list. |
| Conclusions | Checked against the system and the tests; items 8 to 10 changed (see below). |

Page numbers are typed in, not fields. If you edit the paper, re-check them (or ask for a re-run).
The pictures of the new diagrams are my own renders; to get the draw.io look, open the `.drawio`,
export PNG, then right-click the picture in Word and choose Change Picture.

## Testing numbers (all real, one clean run on 2026-10-10)

| Level | Functions | Runs | Pass |
|---|---|---|---|
| Unit | 266 | 1712 | 1712 |
| Integration | 6 | 18 | 18 |
| System (access control, security, performance, backup and restore, payment webhook) | 25 | 180 | 180 |
| Total | 297 | 1910 | 1910 |

Every table is generated from `testing/results.json`. The run now includes the census functions (sitios,
census rounds, field work, quarterly CBMR) and the four newer reports (`testing/suite_census.py`).
Several older tests had gone stale after later code changes and were updated, not the system: forms now
accept only listed sitios, Revenue now includes court fees, voter status has two spellings, the intake form pins
a household, and the seeded data issues documents to the test resident. No defect in the system was found.

## What goes in the `[ ]`

The user acceptance tables were removed because no user ratings exist. Two brackets remain in the last
sentence of Implementation Results: `[domain]` (the live address, see `docs/guides/DEPLOYMENT_GUIDE.md`) and
`[date]` (the day the system was opened on it). If the adviser asks for ratings later, collect real answers,
put them in `uat/ratings.csv` and `uat/tasks.csv` (delete the made-up FAKE rows first), run
`php docs/thesis/uat/uat-tabulate.php`, and add the tables back.

## Conclusions: what I checked

- Items 1 to 7 match the system and the test tables. No change.
- Item 8 listed six reports. The system has ten (vaccination, employment, household composition and
  educational attainment were missing). It now lists all of them and says which were tested.
- New item 9: census recording (census rounds, field work, CBMR, sitios). It had no conclusion.
- Item 9 became 10. The test count now says unit, integration and system, and the last sentence cites the approval letter.
- Recommendations: the bullet "add the vaccinated and unemployed reports" was wrong (they exist). It now
  asks for automated tests of the census functions and the four newer reports.

## Still open (not done)

- The questionnaire and the task checklist have no appendix in the list (A to I).
- Figures 76 and 78 (Appendix samples) have the same title, "Resident Registration Form".
- Comment 54 says the automated tests were run by Claude, not by hand. Keep that statement if the school
  requires it, and keep the scripts and `results.json` as evidence.
- The local MariaDB crashed during this work because three system tables were corrupt. They were restored
  from XAMPP's clean copies (backups in `C:\xampp\mysql_backup_2026-10-10`). Stop MySQL from the XAMPP panel,
  not by ending the process, so it does not happen again.

## Changes after 2026-10-10 (adviser, 2026-10-11 and 12)

Both are in the code and the guides. The paper and the extracts need these edits (the extracts under
`extracts/` are already updated; the .docx is not).

### 1. No print limit for online documents
- Online copies stay numbered, each with its own QR, but are unlimited. The setting "Printable copies per online
  document" and the staff action "Grant an extra copy" (permission `document_requests.grant_copy`) were removed.
- The duplicate rule no longer lifts when copies run out; a new request for the same document and purpose still
  waits until the first one is past its validity.
- Paper: wherever it says "copies allowed", "copies left", "Copy 2 of 3" or "extra copy" (Description of the
  Prototype, Users Guide, the document request tests), say there is no limit. Walk-in issuance keeps its limit of 10.
- Data dictionary, Table 5 `document_request`: `copies_allowed` is now a marker (0 = numbered copies, no limit; NULL =
  old single download). `copies_granted` is no longer used. No column was added or dropped.
- Tests: any test that expects the limit message or the Grant action will now fail; update or retire them.

### 2. Staff login is private
- No resident page links to the staff login. The "Barangay staff? Sign in here" line is gone from the login
  modal and login page (Description of the Prototype: removed).
- New `.env` setting `STAFF_HOST` (e.g. `staff.yourdomain.com`): the staff system answers only on that host and the
  public host returns 404 for `modules/admin/` and `/staff`. The webhook and QR verify page stay public. New file
  `includes/host-split.php` (listed under B.3). Blank = one host (local).
- Paper: Users Guide step 2 and the login steps no longer say `/staff`. In the security discussion add that the
  staff address is unlisted (not secret, since SSL certificates are public) and that the real protection is the
  login lockout, Argon2id, and the emailed one-time code.
- Not in the approved proposal: say so, and get the adviser's sign-off on the written note.
- Check live: the staff host reaches the login, the public host returns 404 for it, and resident login, QR verify
  and the PayMongo webhook still work (deployment guide, Step 8a).
- Appendix B: `source-code/` copies of `document-online.php`, `verify-document.php`, `admin/login.php` were
  refreshed and `host-split.php` added; re-paste them.

### 3. Dispute Settlement module (adviser, 2026-10-12)
- New module 2.4.1, same format as Blotter Records, for disputes recorded without a full blotter case. New table
  `dispute_settlements` (37 tables now): complainant and complainee names, title, description, status (Scheduled,
  Active, Settled), date filed, and the standard `date_added`, `date_modified`, `archive`. Not in the approved data
  dictionary: add as a new table (Tables 32 to 36 list the newer ones) and to the full ERD.
- Access: Chairman and Secretary. It is not part of the Blotter Report or the Barangay Clearance blotter check.
- Paper: add it to the scope and the modules list, the Records menu in the Users Guide, the Description of the
  Prototype, and a system test. Research notes on the blotter versus Katarungang Pambarangay (RA 7160 Sec. 399 to
  422) are in the chat history; cite the primary text, not the commentary sites.

### 4. Names split into First, Middle and Last in every table (2026-10-12)
- Issued Documents, the Walk-in "Issued today" table, all report screens (Population, Gender, Voter Status, Senior
  Citizen, Vaccination, Employment, Education, Deceased, Blotter), and the staff-name columns (Announcements "Posted By",
  Court blocked dates "Blocked By", reschedule history "Staff", Backup history "By", Census Rounds "Covered By" and the
  assignment list) now show separate name columns.
- Paper: retake the screenshots of these pages and update any table that lists a single "Name" column.

### 5. Side menu reorganized (2026-10-12)
- Staff menu groups: Requests & Services, Census, Records, Reports, Settings, Administration (System Administrator).
  Items inside each group are alphabetical. CBMR moved from Reports to Census and is now just "CBMR". Blotter Records and
  Dispute Records (the Dispute Settlement module) sit in Records with Revenue. "Barangay" in Settings is now
  "Barangay Information". Labels are plural (Residents, Households).
- Paper: update the side-menu descriptions and retake the screenshots that show the menu. Menu paths in the
  Users Guide draft were updated.
