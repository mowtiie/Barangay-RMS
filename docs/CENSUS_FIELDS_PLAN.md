# Census Fields: What We Collect and What May Be Missing

**Status (2026-10-08):** PARTLY BUILT. Employment status, educational attainment and the PWD / solo parent / OFW / out-of-school-youth flags are in
Resident Records, the survey and BHW intake, with a Vaccination and an Employment report (`includes/census-fields.php`,
`scripts/migrate-census-fields.php`). Still parked: indigenous / 4Ps, relationship to the household head, and anything else
that waits for the real census form.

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
  (small ENUM or TINYINT flags, short VARCHARs), a `scripts/migrate-*.php`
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
