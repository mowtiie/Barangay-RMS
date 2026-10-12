# Census Fields: What We Collect and What May Be Missing

**Status (2026-10-08):** PARTLY BUILT. Employment status, educational attainment and the PWD / solo parent / OFW / out-of-school-youth flags are in
Resident Records, the survey and BHW intake, with a Vaccination and an Employment report (`includes/census-fields.php`,
`scripts/migrations/migrate-census-fields.php`). Still parked: indigenous / 4Ps, relationship to the household head, and anything else
that waits for the real census form.

**Update (2026-10-09):** the barangay's real forms arrived (`docs/thesis/forms/`).
They change the plan: see **section 7** (survey revamp into a household roster,
household-composition report, quarterly CBMR). Draft for documentation only;
nothing in section 7 is built or approved.

**Original status:** PARKED (2026-10-07). Waiting for a sample of the barangay's
actual census form (the DILG **RBI** Form A / Form B, plus whatever the
adviser expects). **Nothing here is built.** Resume by comparing that form
field by field with `resident_records` and the survey (see "Next steps").

Every new column below is **not in the approved data dictionary**: confirm
with the adviser before adding any (CLAUDE.md, "Working agreements").

## 1. What the system collects today

`resident_records` (and the survey, which feeds it through
`survey_field_labels()` in `includes/survey.php`):

| Group | Fields |
|---|---|
| Identity | first / middle / last name, date of birth, gender (Male / Female), civil status |
| Background | religion, nationality, place of birth (city + province), occupation (free text) |
| Contact and address | contact number, email (records only, not the survey), government ID number, sitio, house number, household (`household_id`) |
| Voter | voter status, precinct number |
| Health | vaccination status (records only: 0-3, not in the survey) |
| Other | ID photo (optional, survey), residency status (Active / Deceased / Moved Out) |

Senior citizen is derived from the date of birth, not stored.

## 2. Validation (done 2026-10-07)

`includes/input-validation.php`, applied to the survey, BHW intake,
Resident Records and registration: names (letters only, 50), Philippine
contact number (normalized to `09XXXXXXXXX`), date of birth (1900 to today),
email (50, the column size), ID number format, free-text length caps, and
"a survey for this person is already waiting". Committed as `0613460`.

## 3. Candidate additions, and how well each is supported

**Important: when these were first suggested (2026-10-07) no source had been
checked; they came from general knowledge.** A quick web search afterwards
supported some and not others. Searches only returned summaries, not the
forms themselves, so treat "supported" as "worth confirming on the real
form", not as proof.

| Candidate | Evidence found | Confidence |
|---|---|---|
| **PWD, OFW, Solo Parent, Out-of-School-Youth flags** | A 2024 RBI Form A sample lists them next to employment status; CBMS also captures solo parents, PWDs, Indigenous Peoples | Fairly good |
| **Employment status** (employed / unemployed), beyond free-text occupation | Same RBI Form A sample | Fairly good |
| **Indigenous person, 4Ps beneficiary** | CBMS covers Indigenous Peoples; CBMS is being used to update the 4Ps list. Not seen on the RBI form | Medium (CBMS, not RBI) |
| **Relationship to household head / household-head marker** | RBI Form B is filled by the household head, so likely. Exact fields not confirmed | Medium |
| **Educational attainment** | Not confirmed on the official RBI form; CBMS covers education | Low until the form is checked |
| **Income range, blood type, years of residency, owner/renter** | Not confirmed. Came from memory of CBMS-style surveys | Unverified |
| **Emergency contact** | Already collected for IDs (walk-in issuance). Our own idea for the survey, not from a census form | Our suggestion |
| **Email in the survey** | Lets a survey link to a portal account. Our own idea | Our suggestion |
| **Vaccination status in the survey** | Column already exists in `resident_records` | Easy, no schema change |

Sources seen (summaries only):

- DILG RBI Form A sample: https://www.scribd.com/document/754329539/Rbi
- DILG MC 2005-069, maintenance of records of all inhabitants: https://batasnatin.com/laws/mc-2005-069
- 2021 memorandum on a unified database of all inhabitants: https://loon.gov.ph/wp-content/uploads/2024/12/2021-009-Establishing-a-Unified-Data-Base-of-All-Inhabitants.pdf
- CBMS overview (Surigao City): https://surigaocity.gov.ph/?p=315
- CBMS and the 4Ps list (PNA): https://alpha.pna.gov.ph/articles/1220542

Also noted from the RBI summaries: Form A is filled by residents aged 15
and over who have lived in the barangay at least 6 months; Form B is the
household head's.

## 4. Questions to settle with the form and the adviser

1. Which form does the barangay really use: RBI Form A / B, a local
   template, or both? Which fields does the panel expect to see?
2. Are the sector flags (PWD, solo parent, OFW, OSY, 4Ps, indigenous) kept
   as yes/no flags, or does the barangay need ID numbers (PWD ID etc.)?
3. Is a household head recorded per household (a flag on the resident, or a
   `head_resident_id` on `households`), and is "relationship to head" a
   fixed list?
4. Sex: the system has Male / Female only. Does the form need more?
5. Age rule: Form A is for 15 and over. Do children get recorded some
   other way (through the household head)?
6. Are any of these sensitive enough (disability, 4Ps, indigenous status)
   that RA 10173 asks for extra care (who may see them, retention)?

## 5. How it would be built, once the list is settled

- **Schema:** one migration adding the chosen columns to `resident_records`
  (small ENUM or TINYINT flags, short VARCHARs), a `scripts/migrations/migrate-*.php`
  with a dry run, and the `docs/DATABASE_SCHEMA.sql` update. Flag every
  column as "not in the approved data dictionary".
- **Survey:** add the fields to `survey_field_labels()` and
  `validate_survey_input()` (reuse `includes/input-validation.php`), the
  resident survey sections, and BHW intake. The review page's side-by-side
  table and the merge in `survey-review/controller.php` already loop over
  `survey_field_labels()`, so new keys flow through.
- **Resident Records:** the add/edit form, the view page, and
  `validate_resident_input()`.
- **Reports:** only if the panel wants them (e.g. a PWD or solo-parent
  list); the Reports filter engine is `includes/report-filters.php`.
- **Retention / privacy:** census records are never deleted by the
  retention job; new sensitive flags should be listed in the Privacy
  Policy's "what we collect".

## 6. Related ideas parked in the same conversation

- **Offline census entry for BHWs** (a service-worker form that queues
  entries on the phone and syncs later into the existing survey queue). Not
  started. The privacy trade-off (personal data sitting on a phone until it
  syncs) is the main design question. Fallbacks: a printable paper form, or
  export/import files.
- **More work moved from the Secretary to the BHW.** Done so far: BHW
  household view/add/edit, household-linked intake, bulk "Verify clean ones",
  "Approve & review next". Not done (needs the adviser): BHW deciding
  routine survey submissions, and a BHW "recommend" step on registrations.

## Next steps (tomorrow)

1. Get the census form sample from the barangay.
2. Compare it field by field with section 1 and the candidates in section 3.
3. Agree the final field list and the six questions in section 4 with the
   adviser.
4. Then build section 5 in one pass (migration, survey, intake, Resident
   Records, validation), with checklist steps.

## 7. Revision 2026-10-09: the barangay's real forms (DRAFT, not built)

Source files, in `docs/thesis/forms/` (scans, rotated, handwriting is hard
to read in places):

| File | What it is |
|---|---|
| `Survey Template.pdf` p.1 | "Data of Household" roster, one row per person: household number, barangay, complete address, number of households (families), name, position in family, age, civil status, occupation, contact number. Prepared by the Barangay Secretary, noted by the Captain. |
| `Survey Template.pdf` p.2 | Per-sitio household-composition summary: households without a mother / female guardian, without a father / male guardian, each with female children, male children, or a male / female companion, plus a total. |
| `Survey 1 - Filled.pdf` | Roster filled in for Sitio Aplaya: 19 people in about 7 households. |
| `Survey 2 - Filled.pdf` | The p.2 summary for Aplaya (all guardian-type counts 0). |
| `CBMR Report.jpg` | Quarterly Community Based Monitoring Report (health and sanitation tally). Only the first page was supplied; it ends at TB cured, so there may be more. |

### 7.1 Decisions (user, 2026-10-09)

1. Scope: both the roster survey and the CBMR.
2. The survey becomes a **household roster** (one household, many members),
   not one person per submission.
3. Filled in **both** door to door (BHW) and on the resident portal, to keep
   data current.
4. **One head per household**, marked on the roster.
5. The page-2 summary is a **report computed from the roster**, visible to all
   staff (see 7.4 for the role conflict).
6. The CBMR is **filled in by BHWs, quarterly**.
7. Keep the existing extras (employment, education, sector flags) where they
   help the reports, and make **highest educational attainment** solid: the
   barangay reports on ALS (Alternative Learning System) for out-of-school
   youth and adults (OSYA).
8. Store **date of birth**, compute age (the form's "age" column).

Follow-up decisions (user, 2026-10-09):

9. **One head per household** (not per family). A household can hold two
   families, so each member also carries a **family number** (see 7.2).
10. **Companion = live-in partner** (provisional).
11. Report access is **Chairman, Secretary and BHW**; the System Administrator
    stays excluded (still needs adviser confirmation for the BHW).
12. CBMR health items are **totals only**, no per-person health records,
    for Data Privacy Act (RA 10173) compliance (see 7.5).

### 7.2 Roster survey: what changes

- New per-member field: **position in the family** (Head, Spouse, Partner,
  Son, Daughter, Parent, Other relative, Other). A fixed list, with exactly
  one Head per household (validated).
- New per-member field: **family number** within the household (default 1;
  2 for a second family living in the same house, and so on). Not in the
  approved data dictionary.
- Household grouping becomes the main survey flow. BHW intake already pins a
  household and adds members in a row ("Save and add another member"), so
  extend that; the resident portal submits the household once and adds
  members.
- **Name clash to resolve.** On the paper form, "household number" means *how
  many families live in the house*. In our schema `households.household_number`
  is a unique ID string. Keep ours as the ID. The **number of families** is
  *calculated* from the members' family numbers, never typed, so it cannot
  disagree with the roster. The barangay says two families sometimes share
  a household; the sample shows "1" per row, i.e. one family per house.
- Already built and kept: employment status, educational attainment, PWD /
  solo parent / OFW / OSY flags (`includes/census-fields.php`).
- **ALS (decided 2026-10-09).** The barangay does not decide who is
  out of school; it gives the ALS (DepEd) teachers a report with **highest
  educational attainment** and they handle the rest. So: no ALS flag, no
  computed out-of-school status, no "currently attending school" field.
  Instead:
  - Refine `EDUCATION_LEVELS` so a dropout is distinguishable from a
    graduate: Elementary, High school (junior) and Senior high school each
    split into undergraduate / graduate; keep No formal education,
    Vocational / technical, College (undergraduate / graduate) and
    Postgraduate. Existing values need mapping in the migration (an old
    "High school" has no undergraduate / graduate information).
  - An **Educational Attainment report** (7.3a). The existing `is_osy` flag
    stays as is, optional, and is not extended.
  - Research (2026-10-09): DepEd's ALS serves out-of-school youth and
    adults (RA 11510 defines adult as 18+; DepEd Order 001 s.2026 also names
    out-of-school children in special cases). PSA's out-of-school youth is
    15-24, not attending school, no college or post-secondary course, not
    working. No ALS age range was confirmed, so the report filters by a
    chosen age range instead of hardcoding one.
- Duplicate / fraud check and the staff review-and-merge keep working per
  member, since they loop over `survey_field_labels()`.

### 7.3 Household-composition report (form page 2)

A computed report (Reports filter engine, with CSV and print like the other
reports), per sitio and overall, from the roster. It needs to know who the
head, spouse / partner and children are, which is why the position field
comes first.

**Correction (2026-10-09, after reading the form header upright).** Earlier
text here said the form also has "without father / male guardian" columns.
It does not: **every column is about households without a mother or female
guardian**. The six columns on the form are:

| Form column | Derived from the roster |
|---|---|
| Total number of households | households with at least one active member |
| Without mother or female guardian | no female member whose position is Head, Spouse or Partner |
| ... with female children | and at least one Daughter |
| ... with female children, with male companion | and a male member whose position is **Partner** |
| ... with male children | and at least one Son |
| ... with male children, with male companion | and a male Partner |

Provisional definitions (confirm with the barangay): a female **Parent**
(a grandmother) is not counted as a female guardian; "companion" is read as
a live-in partner. A household with both sons and daughters counts in both
children columns. Only active residents count (deceased, moved-out and
archived are left out, so a household whose mother died moves into the
"without" columns).

A household where **no one has a position recorded** cannot be classified,
so it counts in the total but in none of the other columns, and is shown as
"not yet classified" (otherwise every household with blank data would look
like it has no mother).

**Built 2026-10-09:** `modules/admin/reports/household-composition.php`,
`includes/household-composition.php`, permission
`report_household_composition.view` (Chairman, Secretary, BHW), sidebar entry.
The report also shows Families (counted from family numbers).

Counted per household (decided 2026-10-09). A per-family breakdown is
possible later, since each member has a family number.

Layout (from the filled sample): **one row per household** in a sitio, with a
count in each guardian / children / companion column, then a total row for the
sitio (and the barangay). Page 2 is therefore a list of households, not only a
set of totals.

### 7.3a Educational Attainment report (for ALS)

A list report on the Reports filter engine, with CSV and print and the usual
export logging. Filters: education level (reuse
`census_education_filter()`), age range (from date of birth), sitio.
Columns: name, age, highest educational attainment, sitio, contact number;
nothing more.

**Built 2026-10-09:** `modules/admin/reports/education.php`, permission
`report_education.view` (Chairman, Secretary, BHW), sidebar entry. Filters:
education (every level, the older unsplit values, or Not recorded), age
range and age group, sitio, name. Ordered least schooling first, not recorded
last; older unsplit values sort after the current levels because they do not
say whether the person finished.

Privacy: handing the list to ALS / DepEd is sharing personal data with a
third party under RA 10173. Keep it to those columns, let the Chairman or
Secretary decide who receives it, and rely on the export being logged to
`user_logs`. Same access as the other new reports (7.4).

### 7.4 Permissions

Decided: Chairman, Secretary and BHW. "All staff" was clarified as these
three; the System Administrator is IT-only with **no** access to resident or
household data and stays excluded. New `permission_modules()` entry (report
access via `require_permission()`), default Chairman + Secretary + BHW. The
BHW having reports is **not in the approved role table**: confirm with the
adviser (as with the other BHW additions).

### 7.5 CBMR (quarterly, BHW)

**Built 2026-10-09** (`modules/admin/cbmr/`, `includes/cbmr.php`,
`scripts/migrations/migrate-cbmr.php`, table `cbmr_reports`). Differences from the sketch
below: one `typed_data` JSON column instead of one column per total; every
total must be entered (0 allowed) before submit; "Reopen" is a separate
permission (`cbmr.reopen`) with a required, logged reason; derived "houses"
counts only households with an active member. Typed health items follow the
totals-only decision. The bell reminds about the most recent finished quarter
only, so a skipped old quarter does not nag forever. Sub-total checks (for
example prenatal check-up counts vs pregnant women) are reminders, never
blocks.

Header: barangay, municipality, province, quarter, submitted by. Items on the
page supplied:

- Population, houses, families, houses with toilet (sanitary / unsanitary),
  houses without toilet.
- Water supply source: safe, for follow-up, danger.
- Married women of reproductive age (15-49) and adolescents (10-25), by sex
  and civil status.
- Pregnant women (prenatal check-up, TT doses), high-risk women, post-partum
  mothers, breastfeeding mothers.
- Family planning acceptors by method, and current users / drop-outs.
- Children 0-6 by age band and sex, nutritional status, fully immunized
  children.
- Maternal and infant deaths.
- Garbage disposal (with cover, without cover, burning / garbage truck,
  none).
- Communicable disease control: TB patients, TB cured (more may follow).

Roughly three kinds of item:

1. **Derivable from the roster** (population, families, age / sex / civil
   status counts, children by age band). Computed, never typed.
2. **Household facts** (toilet, water source, garbage disposal). Collect once
   per household on the roster, then count.
3. **Health items about individuals** (pregnancy, family planning, nutrition,
   immunization, deaths, TB). The open design question.

**Decision for item 3 (2026-10-09): totals only.** The BHW types the
quarterly totals; the system stores no named person's pregnancy,
contraception, nutrition, immunization or TB status. That is health data,
which RA 10173 treats as sensitive personal information; per-person storage
would need a legal basis or consent, access limits and a retention rule.
Aggregates give the barangay the report it actually submits with far less
exposure. The BHW's own logbook and the health center stay the source
records.

Safeguards:

- Own permission (e.g. `cbmr.view` / `cbmr.edit` / `cbmr.submit`): BHW
  enters, Chairman and Secretary view and finalize, Administrator none.
- Status draft, then submitted. A submitted report is locked; a later
  correction is a logged amendment.
- Every create, edit, submit, print and export is logged with
  `log_activity()` (Audit Trail).
- Report at barangay level only. Do **not** break health totals down by
  sitio or household: a count of 1 in a small area identifies a person.
- Derived items (roster) are read-only; the typed items are separate.
- Add the CBMR to the Privacy Policy's "what we collect". Aggregate totals
  are not personal data, so no retention rule is needed.
- Per-person health tracking, if ever wanted, is a separate feature that
  needs the adviser's approval first.

Build sketch: a `cbmr_reports` table (one row per quarter, status draft /
submitted, `submitted_by`) with typed totals, the derived items filled in
automatically, printable in the barangay's layout. Not in the approved data
dictionary.

### 7.6 Open questions

Settled 2026-10-09: head per household, family number per member, totals-only
CBMR (and it is a single page), Chairman + Secretary + BHW access, companion
means live-in partner (confirmed), page 2 counted per household, ALS handled
by an Educational Attainment report only, and the adviser has approved the BHW
access and the new columns and tables (user's word; no date or document
recorded here).

Portal roster (decided): a **verified** resident may add members of **their
own household** only; nothing goes live, each member enters the existing
survey review queue as pending, marked "reported by the household head", and a
BHW or the Secretary verifies it (the duplicate / fraud checks and the merge
already apply). Minimal fields for others (name, date of birth, sex, civil
status, position, family number, occupation, education, optional contact), no
ID numbers, no sensitive flags unless the person provides them. Adults with
their own account register themselves. A head cannot edit a verified record
directly; an edit is a proposal that goes through review.

**Built 2026-10-09** (`modules/resident/household/`, `includes/household-roster.php`,
sidebar link "My Household", same e-service switch as the survey). How the
points above were settled while building:

- **Who may report.** A verified resident whose record is linked to an
  active household. If the household has a recorded, active Head, only that
  Head may; if no Head is recorded yet, any verified member may and the report
  says so ("no head is recorded") so the reviewer can check. The household,
  sitio and house number come from the reporter's own record, never the form.
- **Stored as** a Pending survey submission with `submitted_via = 'Household'`
  (so it cannot collide with the resident's own survey), with `_household_id`,
  `_reported_by` (Head / Member) and `_reporter_id` kept in its JSON.
- **A report about someone already on file is a proposed edit**: the existing
  duplicate check flags it, and on approval **only the filled-in fields are
  written** (`survey_update_fields()`), never a blank over religion, voter
  details, the sector markers or an ID number the head was never asked for.
- **Review.** The queue labels it "Household report"; the review page says it
  was reported by someone else and to check it with the household; "Verify
  clean ones" never approves a household report in bulk.
- **Limits.** At most 20 reports waiting per resident; one Head per household
  is checked when sending and again at review; a second pending survey for the
  same name and date of birth is refused.
- **Privacy.** Not asked: ID number, photo, voter details, sector or health
  markers. The Privacy Policy lists it, the retention rule for reviewed survey
  submissions now names it, and the resident's own action is logged under
  their resident id.
- **Not built:** the Head does not see the other members' details back (only
  the status of their own reports), by design.

Still open:

1. Dates / records for the adviser's approval, if the panel asks for them.
2. A stable ALS definition of age, only if the barangay wants one fixed in
   the report instead of a filter.

### 7.7 Suggested build order, once approved

1. Migration: position in family, family number, household facility fields
   (toilet, water source, garbage disposal), finer education levels (7.2); `docs/DATABASE_SCHEMA.sql` update; flag every
   addition as "not in the approved data dictionary".
2. Roster survey (BHW intake first, then the portal), validation, review and
   merge.
3. Household-composition report and Educational Attainment report (7.3,
   7.3a), plus their permission.
4. CBMR: derived items, household facts, BHW-entered totals, quarterly
   workflow and print layout.
5. Privacy Policy "what we collect", `README.md` module tables, and the
   regression checklist.

### 7.8 Data gathering: household rounds and the quarterly CBMR (draft 2026-10-09)

**Two different rhythms.** Per the barangay: the household survey is done
**once, when DILG requests it**; the CBMR is done **every quarter, always**.

**Sitio.** In both filled samples the sheets are **per sitio** ("Sitio
Aplaya" written at the top, Balibago in the Barangay column), and page 2 is a
per-sitio summary. So the roster is gathered and printed sitio by sitio
(`sitio` already exists on `households` and `resident_records`). The CBMR
header has only barangay / municipality / province, so it is **barangay-wide**,
which also fits the privacy rule of no sitio breakdown for health totals
(7.5). Page 2's numbered rows (1-19) are **19 households** (user,
2026-10-09): one row per household. The filled roster sample covers only some
of those households; the rest of the data is not available.

#### Households: a survey round (one-time, on a DILG request)

**Built 2026-10-09** (`modules/admin/survey-rounds/`, `includes/survey-rounds.php`,
`scripts/migrations/migrate-survey-rounds.php`, tables `survey_rounds` and
`survey_round_households`). Choices made while building: coverage is an
**explicit "mark surveyed"** per household (a household whose roster did not
change files no survey, so coverage cannot be inferred from submissions);
only households with at least one active member count, matching the
composition report and the CBMR; one round open at a time; closing freezes
aggregates only (counts and sitio names). Permissions `survey_rounds.view /
mark / manage`: BHW view and mark, Chairman and Secretary all.

The roster itself lives permanently in the household and resident records. A
**survey round** is a wrapper around a campaign: a name, start and target end
dates, a status.

1. **Schedule a round** (Chairman or Secretary), e.g. "DILG request 2026".
2. **Gather.** BHWs go door to door with the roster form (one household,
   members, one head, family numbers, household facilities). Residents may
   also submit their household on the portal; those enter the same review
   queue as pending (7.6, "Portal roster").
3. **Track coverage per sitio:** each household shows "surveyed in this
   round" or "not yet", so a BHW sees which households and sitios are left.
   Households not visited keep their existing data.
4. **Verify** with the existing survey review and merge (BHW or Secretary).
5. **Close the round.** The household-composition report (7.3) is produced
   per sitio and for the barangay, and its **totals are frozen** (aggregates
   only, no personal data) so the DILG submission cannot change when
   residents are edited later.

Between rounds the roster stays editable (portal, BHW), so data stays
current; a round is only the time of a full sweep. Portal submissions stay
open at all times, not only during a round (decided 2026-10-09). A round
covers **every household** (decided 2026-10-09), so coverage means "all
households surveyed".

#### CBMR: quarterly, always

1. One report per quarter (Q1 to Q4 of each year), one per quarter allowed.
2. The BHW starts a draft; the system fills the **derived** items (population,
   houses, families, age / sex / civil-status counts, children 0-6 by band)
   from the roster, and the **household facts** (toilet, water source,
   garbage disposal) from the households.
3. The BHW types the **health totals** (7.5, totals only).
4. **Submit and lock:** derived and typed figures are frozen together; a
   correction is a logged amendment.
5. Chairman and Secretary review and print. A staff notification-bell alert
   (queue-depth style, like the existing ones) flags a quarter whose report is
   not submitted.

**Deadlines (proposed default; the barangay named the reports Q1-Q4 but gave
no dates, and these dates are not from a source).** Quarters follow the
calendar year (Q1 Jan-Mar, Q2 Apr-Jun, Q3 Jul-Sep, Q4 Oct-Dec). The draft
opens on the quarter's first day. The report is due **10 days after the
quarter ends**. A reminder shows from 7 days before the due date. A report
submitted after the due date is **flagged late, not blocked**. The 10 days
should be a Barangay Settings value (2.8.5), so the barangay can change it
without code.

#### Keeping the quarterly numbers fresh between rounds

- BHWs can edit household facilities **at any time**, not only in a round
  (they already have household view / add / edit).
- Day-to-day upkeep drives accuracy: approving registrations and survey
  submissions, and marking deceased / moved-out residents (already excluded
  from counts).
- Show "facilities last updated" on each household, so a stale household is
  visible before a quarter's report is built.

#### New items (not in the approved data dictionary)

- `survey_rounds`: name, dates, status, frozen per-sitio totals.
- Per-household "surveyed in round" coverage (link to the round).
- `cbmr_reports`: one row per quarter, status, typed totals, frozen figures.
- Household facility fields and their "last updated" date.

### 7.9 Open questions for the gathering plan

Settled (user, 2026-10-09): the portal is always open; a round covers every
household; page 2's rows are households; the CBMR is barangay-wide; BHWs are
not assigned to sitios (so a round shows every BHW all sitios); quarterly
deadlines use the proposed default in 7.8 (10 days after quarter end,
adjustable in settings).

Still open:

1. Does DILG hand over a form (RBI Form A / B) or only ask for the roster
   and totals? If a form, the round's output should match it.
2. The 10-day deadline is my default; replace it with the barangay's real one
   if they have one.
