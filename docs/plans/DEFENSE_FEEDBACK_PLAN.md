# Defense Feedback Plan (2026-11)

**Status:** IN PROGRESS. G9/D2 (Downtime Copy removal) is done; tick each item in section 12 as it lands. Nothing here is approved; every row waits for the group (and the adviser where marked).
**Sources:** the group's defense notes (panelist feedback) and a groupmate's analysis of the resident forms
(2026-11-07). Both are kept outside the repo; this file is the working list.
**Rule:** if a row conflicts with an approved revision in `CLAUDE.md`, it is listed under "Decisions needed" and is **not**
done until someone decides. Any new table or column is "not in the approved data dictionary, confirm with adviser".

## 1. How rows are labelled

| Label | Meaning |
|---|---|
| UI | Page text, layout or behaviour only. No schema change. |
| DATA | New or changed column, lookup or setting. Needs `db-architect` and a migration. |
| NEW | New module or page. Needs permissions-catalog entries and a role decision. |
| CONFLICT | Undoes or changes something already recorded as approved. Needs a decision first. |
| QUESTION | The note is unclear. Ask the person who wrote it. |

## 2. General feedback

| # | Note | Label | What I found in the code or docs |
|---|---|---|---|
| G1 | Better analysis of which form fields are required | UI | A review of every form, not one change. Red asterisk for required fields (groupmate). |
| G2 | No "divorced" in the Philippines, use annulment; make the drop-down maintainable | DATA | Civil status list is a constant today; "maintainable" means a Settings lookup like Blotter Reasons. Document printouts that show civil status are affected. |
| G3 | "Province of Birth" becomes "Place of Birth" | UI or DATA | See D1: the 2026-10 split already made `pob_city` + `pob_province`. |
| G4 | Postal Code field | DATA | Where it goes (resident address, household, document printouts) is not stated. |
| G5 | Vaccination: date and brand of the vaccine | DATA | Today `vaccination_status` is one 0 to 3 value. Changes the Vaccination Report and the census form. |
| G6 | Position field: "Other" shows a new text field | UI | Applies to the Barangay Employee Records position. Not the same as the family role (see C4). |
| G7 | Walk-in resident registration module for BHW, with temporary password and forced change at first login | NEW | Staff accounts already have `users.must_change_password`; the resident side needs the same. New permission, BHW role, new use of the 2.2.1 verification path. See D5. |
| G8 | PayMongo: E-Wallet and Credit/Debit Card | UI or DATA | Done in code 2026-11-08 (Checkout Sessions, see `PAYMONGO_CHECKOUT_PLAN.md`); manual test still to do (regression checklist). Ties to M1. |
| G9 | Remove the Downtime Copy module | CONFLICT | See D2. **Done 2026-11-07** (decided by the group; the adviser has not signed off). |
| G10 | Blotter payment of 15 pesos for the complainant "sometimes" | QUESTION | When is it charged, by whom, and is it paid online or at the hall? It would also need a Revenue entry. |
| G11 | Page updates automatic, no manual refresh | QUESTION | Which pages? A small timed refresh of queues (verification, requests, notifications) is cheap; live push is not. |

## 3. Registration and Login

| # | Note | Label | Notes |
|---|---|---|---|
| A1 | Email OTP happens after registration | UI | Today the email is confirmed with a code before the rest of the form opens (paper: Registration Module). This reverses the order. Check with `docs/plans/OTP_PLAN.md`. |
| A2 | Every registration field alerts when it loses focus | UI | Client-side validation, mirrored by the server. |
| A3 | Proper ID validation (for example BIR, PAG-IBIG) | DATA | `docs/plans/ID_VALIDATION_PLAN.md` already exists (PROPOSED, NOT BUILT, waiting on its section 11). This note raises its priority. Revised 2026-11-08: see `ID_VALIDATION_PLAN.md` section 14 (recommended answers, how others validate IDs, per-ID checkers, revised phases). |
| A4 | Remove the maps secondary verification | CONFLICT | See D3. |
| A5 | Remove the "confirm code" button in the OTP 2FA step | UI | Likely auto-submit when the last digit is typed. Check the no-JavaScript fallback. |

## 4. Resident Verification (staff)

| # | Note | Label | Notes |
|---|---|---|---|
| V1 | Search filter | UI | Use `render_filter_bar()` like the other lists. |
| V2 | Filter for Approved and Rejected | UI | The list defaults to the pending queue; history via the status filter (list default-filter convention). |
| V3 | Remove the left selection box and multi-selection | UI | Also drops the bulk toolbar on this page. |
| V4 | Remove the top Review button and the "Approve & review next" button | UI | |
| V5 | Quick, maintainable rejection reasons | DATA | A small lookup edited from Settings, like Blotter Reasons. New table, confirm with adviser. |
| V6 | Notify the rejected resident of the reason by email or SMS | UI | The mail and SMS helpers exist; the resident must have agreed to contact. |

## 5. Resident Records

| # | Note | Label | Notes |
|---|---|---|---|
| R1 | Remove "Active" from the status filter; move Status filter beside search | UI | |
| R2 | Remove the add-resident function | CONFLICT | See D4. Depends on G7. |
| R3 | Maybe leave out view, edit, weed, archive | QUESTION | The note itself is a maybe. See D4. |

## 6. Document Requests, Revenue

| # | Note | Label | Notes |
|---|---|---|---|
| Q1 | Walk-in asks only for the needed information | UI | Per document type; the printouts need the saved address, sex, civil status, photo and emergency contact (MODULE_SPEC 2.3), so list the needed fields per document first. |
| Q2 | "Paid by" becomes "Payment Method" | UI | |
| Q3 | Move "Issued today" into Issued Documents | UI | |
| Q4 | Maybe remove the waive-fee feature | CONFLICT | See D6. |
| M1 | Revenue: payment type shows E-Wallet, Credit/Debit Card, Cash, not "PayMongo" | DATA | Needs the payment method from PayMongo to be stored. Pair with G8. |
| M2 | Rename the Source column | UI | New name not given. |
| M3 | Better transaction ID format | DATA | Needs a format decision. Existing IDs must keep working. |
| M4 | Change the Detail column name and content format | UI | New format not given. |
| M5 | Remove the status column | UI | Check what refunded or voided rows rely on it. |
| M6 | Show the person for each transaction | UI | A resident name is personal data; staff-only, as the table already is. |

## 7. Court Reservation

| # | Note | Label | Notes |
|---|---|---|---|
| T1 | Better layout and user experience | UI | |
| T2 | Better cancellation policy | CONFLICT | The balanced no-refund policy was signed off (`COURT_REVISION_PLAN.md` section 13). Changing it needs adviser sign-off and an update to that plan. |
| T3 | Better UI for accepting the terms | UI | |
| T4 | Friendlier start and end time messages | UI | Groupmate's wording: "Please select a date and time that has not yet passed." in place of "The new time must be in the future." |
| T5 | Maybe price by reserved time | QUESTION | Changes the fee model (one flat fee today, set in Fees and Validity). |
| T6 | Maybe a minimum or maximum reserved time | QUESTION | Could be a Settings value. Depends on T5. |

## 8. Groupmate's resident-form analysis (Census, My Household, resident account)

| # | Suggestion | Label | Notes |
|---|---|---|---|
| C1 | Red asterisk on required fields | UI | Same as G1. |
| C2 | "Province of Birth" becomes "Place of Birth" | UI | Same as G3. |
| C3 | Merge city and province of birth into one Place of Birth (for example "Batangas, Balayan") | QUESTION | See D1. |
| C4 | Role in the family: remove "Other", keep "Other relative" with no text box | DATA | `POSITION_LEVELS` in `includes/census-fields.php` has both. Existing records saved as `Other` need a migration. |
| C5 | "Which family in the house" becomes "How many people usually reside in this household" | QUESTION | See D7. |
| C6 | OFW checkbox: needed, or a drop-down? | QUESTION | See D8. |

## 9. Decisions needed

| # | Question | My read |
|---|---|---|
| D1 | Place of Birth: merge `pob_city` and `pob_province` into one field, or keep both under one label? **Interim 2026-11-07: kept both, labelled "Place of Birth (City/Municipality)" and "Place of Birth (Province)" (G3, C2). C3 decided 2026-11-08: keep both columns, show one "Place of Birth" block in forms and one combined value in views.** | Keeping both under one "Place of Birth" label is cheaper and keeps document printouts and reports intact. Merging touches residents, document requests, officials, the census and the printouts, plus the paper. |
| D2 | Downtime Copy: remove the module? **DECIDED 2026-11-07: remove.** | CLAUDE.md and the paper (2.6.4) record it as an adviser-requested revision. If removed: `.env` `READ_ONLY_MODE`, `includes/read-only.php`, the restore script, the guide, the menu item and the paper section all go. If the concern is cost or complexity, hiding the menu item is a smaller step. Needs the adviser. |
| D3 | Maps secondary verification: remove from registration only, from staff review only, or both? **DECIDED 2026-11-07: both, and the stored GPS columns and the retention wording go too. Done 2026-11-07.** | The real Balibago boundary check was built on 2026-10-04 and the paper mentions OpenStreetMap and Leaflet. "Secondary" may mean the staff-side map step; ask the panelist what they saw. |
| D4 | Resident Records: remove add (and maybe view, edit, weed, archive)? | Resident Records is the reference CRUD module. Removing add makes sense only once G7 (walk-in registration) exists, because residents then enter through registration. View is needed by every other module; edit, weed and archive are the data-quality tools. |
| D5 | Walk-in resident registration: which role, which fields, and does it still need the ID and map review? | Role is BHW (from the note). Starting point: a short form, temporary password, forced change at first login, and the same verification queue. Needs a permission key and an adviser check, since BHW access is already marked "confirm with adviser". |
| D6 | Waive-fee: remove? | Check what the audit trail and Revenue rely on it for before removing. A waived fee may be needed for indigent residents. |
| D7 | Family numbering: keep `family_no` and add a head-count, or replace it? | Keep `family_no`: `includes/cbmr.php` counts families with it (`COUNT(DISTINCT family_no)`) and the household members list sorts by it. Add the head-count as a separate field if wanted. |
| D8 | Sector flags (PWD, Solo parent, OFW, Out-of-school youth): keep checkboxes? | Keep: they are yes/no markers used for counts and filters. A drop-down per flag only helps if "No" must differ from "not answered"; check the columns allow NULL first. Ask the groupmate what "necessary" meant. |

## 10. Suggested order

1. **Words and labels (no data change):** G3 (label only), G1/C1 red asterisks, A2, A5, Q2, Q3, T3, T4, R1, V1 to V4.
2. **Quick lookups and small fields:** G2 (civil status list), G4, G5, C4, V5, M1 to M6 once the names and format are given.
3. **Plans that already exist:** A3 ID validation (answer its section 11 first).
4. **New work:** G7 walk-in registration module after D4/D5, A1 after checking `OTP_PLAN.md`, G8 with M1.
5. **Policy changes:** T2, T5, T6, G10 once the rules are written down.
6. **Conflicts:** D2, D3, D4, D6 stay untouched until decided.

## 11. Paper impact

Most rows change the paper: Scope and Limitations, the module sections 2.3.x, 2.4.x and 2.6.4, the Registration and Login
text, the Data Dictionary tables for any changed column, the Users Guide and screenshots. After each batch is committed, run
`/paper-sync` (Phase 2A index) and merge its report.

## 12. Progress checklist

Tick an item here in the same commit that does it. Decisions D1 to D8 are tracked in section 9.

- [x] D2 / G9 Downtime Copy removed (code, files, docs; the paper and its diagrams still list it, see below)
- General: [x] G1, [x] G2, [x] G3, [x] G4, [x] G5, [x] G6, [x] G7 (Walk-in Registration module for the Secretary, no BHW; MODULE_SPEC 2.2.3), [x] G8, [x] G10, [x] G11
- Registration and Login: [x] A1, [x] A2, [ ] A3, [x] A4, [x] A5
- Resident Verification: [x] V1, [x] V2, [x] V3, [x] V4, [x] V5, [x] V6
- Resident Records: [x] R1, [ ] R2, [ ] R3
- Document Requests: [x] Q1, [x] Q2, [x] Q3, [ ] Q4
- Revenue: [x] M1, [x] M2, [x] M3, [x] M4, [x] M5, [x] M6
- Court Reservation: [x] T1, [x] T2, [x] T3, [x] T4, [ ] T5, [ ] T6
- Groupmate's resident-form items: [x] C1, [x] C2, [x] C3, [x] C4, [x] C5, [x] C6

**General critique, split processes (2026-11-08):** the panel said the flow works but the processes are split or shared across modules. Planned, not built: `docs/plans/PROCESS_INTEGRATION_PLAN.md` (resident hub, links between records, task-grouped sidebar, one intake path with G7, R2, R3).

**Downtime Copy removal, what changed:** deleted `includes/read-only.php`, `scripts/tools/downtime-restore.php`, `docs/guides/DOWNTIME_COPY.md`; removed the guard from `includes/init.php`, the banner from the admin navbar and staff login, the read-only branches in backup, retention, OTP, queued email and report export (the "Data source" line), the banner CSS, `READ_ONLY_MODE` from `.env.example` and `docs/guides/ENV.md`, and `config/downtime.json` from `.gitignore`; updated CLAUDE.md, MODULE_SPEC, README, the deployment guide, the before-defense checklist, the defense Q&A and the regression checklist.
**Still to do for the paper (not edited by this change):** 2.6.4 Downtime Copy and the Utilities text in the manuscript, the hierarchy figures `Fig04` and `Fig05`, `docs/thesis/extracts/` drafts, `docs/thesis/notes/MODULE_LIST_PAPER_VS_SYSTEM.md`, and the Appendix B code copies. Run `/paper-sync`.

## 13. Login, registration and registration review: working plan (2026-11-07)

Decided with the group on 2026-11-07:

- **A4 / D3:** remove the maps check from both the registration form and the staff review page (and the stored coordinates). This undoes the real-boundary
  check built on 2026-10-04 (`includes/location-check.php`, `docs/plans/` location notes, the paper's OpenStreetMap and Leaflet text), so
  it needs adviser sign-off like D2. Open question for that phase: also drop the GPS columns and the retention rule, or keep the
  columns and stop collecting.
- **V4:** with the selection box and toolbar gone (V3), the first name in each row links to the review page.
- **V6:** email only for now. **Later option: SMS.** `sms_notify_resident()` already runs on a decision (stub), so adding SMS means
  switching the Semaphore sender on and agreeing the Semaphore credit cost. The resident must have agreed to contact.
- **A1:** the lighter version for now: keep the email code first (`docs/plans/OTP_PLAN.md` section 1) and make it read as a short
  first step. **Later option: the full reversal** (submit the form, then enter the code). It would store an ID photo and GPS point
  for an unproven address, so it needs a short purge window for unverified rows and a change to the OTP plan and the paper's
  Registration Module text.

Phases, each its own commit with the checklist ticked in the same commit:

| Phase | Items | State |
|---|---|---|
| 1 Review queue UI | V1 to V4 | Done 2026-11-07 |
| 2 Login and registration UI | A5, A2, red asterisks on these forms | Done 2026-11-07. A5: the login code step has no Verify button, the sixth digit submits (Enter also works). A2: `data-required-blur` on the register form shows "This field is required." on leaving an empty required field. Red `*` is applied to every label ending in `*` (app-wide, `initRequiredMarks()`); G1/C1 stay open until each form's required fields are reviewed. |
| 3 Rejection reasons | V5 (new lookup table and Settings page), V6 (email) | Done 2026-11-07. `rejection_reasons` table (not in the approved data dictionary), Settings > Rejection Reasons (`rejection_reasons.edit`, Chairman and Secretary), `migrate-rejection-reasons.php --apply` must be run on each database. Email via `rejection_notify_email()`; the stored `rejection_reason` text is unchanged. SMS stays the existing stub. |
| 4 Maps removal | A4 | Done 2026-11-07. Removed: the registration location step, the queue Location column, the review map and badge, `includes/location-check.php`, `assets/js/location-map.js`, the vendored Leaflet, the boundary GeoJSON, `migrate-location-check.php`, the four `gps_*` columns (schema file and `migrate-drop-location.php --apply`, DESTRUCTIVE), the retention rule and policy wording about location. The privacy and terms text changed but `POLICY_VERSION` stays 1 (there is no re-consent flow); decide whether to bump it. |
| 5 Registration order | A1 (lighter version, then the full reversal) | Done 2026-11-07. Register is now three cards: Confirm your email, Your details, Your ID. The last two are dimmed and `inert` until the email code is confirmed (changing the email locks them again). The code is still asked first, so the full reversal (submit, then code) is not built; see the A1 note above. |
| 6 Separate plans | A3 (`ID_VALIDATION_PLAN.md` section 11 first), G7 walk-in registration (D4/D5 first) | |

**A1 update (2026-11-07): the full reversal is built.** The lighter version (Phase 5) was replaced the same day at the group's
request. Residents fill in the whole form, press Register, and are taken to a Confirm Your Email page; the account is created
only when the code is right (`includes/resident-registration.php`, `modules/resident/register-confirm.php`). No schema change:
the validated details wait in the session and the ID photo in `uploads/id-verification/pending/` (swept after an hour), so nothing
about an unproven address reaches the database or the staff queue. Paper impact: the Registration Module text and the OTP flow
diagram now run submit, then code.

**G1 / C1 audit (2026-11-07):** every label ending in `*` now shows a red mark app-wide (`initRequiredMarks()`). A scan of every form found no label marked `*` without a matching `required` field, and none the other way on a form that mixes required and optional fields (single-purpose forms such as login, code entry and password change mark nothing, since every field is required). Conditional fields (Other boxes, emergency contact, date of death) are required only when shown. C1 is therefore done. G1 stays open for the part that needs a decision: which fields should be required that are optional today (for example gender, civil status and sitio on the census, date of birth on a walk-in). Tell me the fields and I will make them required on the form and the server.

**G1 decisions (2026-11-07):** Gender, Civil status and Sitio are now required on the resident Census and the BHW intake; Civil status on My Household (its sitio comes from the household) and on the admin Resident form (gender and sitio already were). On a walk-in, a typed-in applicant needs Date of birth, Civil status and Sitio (all printed on the documents), and Sex when the document is a Clearance or Barangay ID; a picked resident's details still come from Resident Records. Checked and left optional on purpose: house number (some houses have none), contact number (children and many elders have no phone), occupation and ID number (not everyone has them), the sector checkboxes and house number (see the follow-up below). Say so if any of these should be required too.

**G1 follow-up (2026-11-07):** Religion and Nationality are now required on the resident Census, the BHW intake and the admin Resident form (not on My Household, which does not ask for them). Nationality was already prefilled with Filipino. Religion is a type-or-choose box with common religions and **None**; a newborn or anyone with no religion is recorded as None, and the form says so under the box. Older resident records with a blank religion need a value the next time they are edited.

**Voter, sector and house number (2026-11-07, decided with the group):** Voter status is required for a person aged 18 or older (a younger person cannot be a voter, so it stays blank for them), and Precinct number is required when the person is Registered (`input_voter_errors()`, `initVoterRules()`; Census, BHW intake and Resident Records). The four sector checkboxes stay optional: unticked means No, and forcing an answer would collect more health-related data than needed (PWD is sensitive under RA 10173), which is the cheaper side of D8. House number stays optional on the person because the household record already requires its own household number and many houses have no number.

**T1 (2026-11-07, light polish, no flow changes):** on the resident booking page the end time can no longer be earlier than the start time (the end box's minimum follows the start), and a summary line shows the chosen slot ("Sat, Nov 14, 2:00 PM to 4:00 PM (2 hours)") or the same friendly error as T4; My Reservations wraps cleanly on a phone; the staff list has a shorter lead line. This also fixes the read-tick on the policy step (T3), which showed a stray character. If a particular page still looks wrong to you, name it and what bothers you and I will redo that page.

**Revenue M1 to M6 (2026-11-08):** answers given: Service (M2), `DOC-2026-000123` / `CRT-2026-000045` built from the row id and payment year so old rows keep working (M3), Particulars = document and purpose, or the court date and time (M4), Status removed with a small Refunded or Refund due tag kept on court rows (M5), a Paid By column with the payer's name (M6, staff-only), and the payment type shows E-Wallet or Credit/Debit Card from G8 (M1). Payments recorded before G8 still say PayMongo.

**ID validation A3 (2026-11-08):** phases 1 to 5 done (GD on, `id_screenings` table and migration, `.env` settings, setup notes; image checks C1 to C3 and C8, text checks C4 to C6 and census match C10 with Tesseract, and the "Not an ID" refusal at registration). plus the staff ID Check card, queue filter, hand-check step, retention rule and policy text. Measured results are in `docs/thesis/testing/id-screening-results.md` (plan 14.11). Left unticked until the click-through in the regression checklist is done against MySQL, like G8.

**Resident form items C3, C5, C6 (2026-11-08):** C3 answered "yes" to the combined display: the forms show one "Place of Birth" label with the city and province inputs side by side, views and printouts already read "City, Province", and no column changed. C5: the head-count belongs to the household, so `households.usual_residents` was added (optional, on the household form and view; not in the approved data dictionary, confirm with the adviser) and the person-level question was relabeled "Family number in the household" because the quarterly report counts families from `family_no` (D7). C6: closed as kept, the sector markers stay optional checkboxes (D8).

**Court policy T2 (2026-11-08):** the panel asked for the cancellation and rescheduling policy to be stated and shown in full. The rules are unchanged (the balanced policy of `COURT_REVISION_PLAN.md` section 4), but the text is now written out in full paragraphs under headings, shown in full on the booking form instead of three short bullets and a Read button, and used by the dialog, the Terms and the FAQ. It still reads the notice-days and reschedule-limit settings. Wording is new, so show it to the adviser.

**Blotter fee G10 (2026-11-08):** answered as "a checkbox saying the blotter record needed a 15 peso payment, paid by the complainant". Built as a tick box on the blotter form (shown while the Blotter fee in Fees & Validity is above 0), stored as `blotters.fee_amount` and `fee_paid_at` (not in the approved data dictionary, confirm with the adviser), frozen at the amount collected, and counted in Revenue Records as service Blotter (cash, `BLT-` ID) so the money is not left out of the revenue total. Counter only, no online payment.

**Automatic refresh G11 (2026-11-08):** you asked for the pages to be picked. Staff: Resident Verification, Document Requests and Court Reservations (every 45 s, with the bell). Residents: a request Awaiting Payment and My Reservations with a Pending Payment (every 15 s). It reloads only when the content changed and the person is idle; otherwise it shows a note. Background checks do not extend the idle timeout. No schema change. Other pages (Revenue, Blotters, Census, the Tracker list) were left out on purpose; adding one is a single `data-autorefresh` attribute.

**Automatic, not interval (2026-11-08):** the panelist asked for updates without a timer. The staff lists now use server push (Server-Sent Events, `modules/shared/events.php`): a change shows within a few seconds. WebSockets are not possible on the shared host (no persistent process), so say "server push using Server-Sent Events" to the panel. The timed refresh stays as the fallback. Staff only, capped by `SSE_MAX_CONNECTIONS` (default 8, host-tested at 10) to stay under the host's process limit; residents keep the 15 second check. Plan: `docs/plans/AUTOREFRESH_SSE_PLAN.md`.

**BHW feedback, Dave (2026-11-13):** Census Review and the Census Round household list lose their check boxes (a row opens its review or visit); Census Review shows one Place of Birth and None or a household count for PWD, solo parent, OFW and out-of-school youth, and Field Work shows the same counts; the Census Round and Field Work filters read Not completed / Completed / All and Assigned fieldwork (Mine, Everyone, Unassigned); Blotter Records and the Blotter Report filter by Active, Scheduled, Settled, Unsettled (Unsettled is Scheduled plus Active) and the list shows one name column per party; Household Records gets Small, Medium, Large and Custom range, no All statuses, no Family column in the member table, and a required usual-residents field; Resident Verification and the resident reports open a record from anywhere on the row; the Audit Trail drops the Actor Type filter; the menu item reads Dispute Settlement Records. Marking households counted in bulk is gone with the check box, so Field Work has a Remove counted mark button. **Still open:** Dave's text file for the "which family in the house" wording (the per-member family number is unchanged), and what "use User and staff" means for the Audit Trail filter (residents-only and system-only filtering is no longer on the page).
