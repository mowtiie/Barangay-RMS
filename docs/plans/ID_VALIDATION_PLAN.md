# ID Validation Plan (2026-10, head panelist's critique)

**Status:** IN PROGRESS (2026-10-24; revised 2026-11-08 for defense item A3). Answers in section 14.1 accepted; all five phases built 2026-11-08. Open: a click-through against MySQL, and a check on real card photos.
**Modules affected:** 1.1 Registration (resident), 2.2.1 Resident Verification (staff),
Data Retention, Privacy Policy and Terms, `.env`.

> This answers the head panelist's critique: the registration upload must be
> checked to be a real ID, and the ID itself must be checked for being fake.
> It replaces the position in `docs/plans/ID_BACK_PHOTO_PLAN.md` section 4
> ("we do not claim a photo proves it"): the system now screens the photo, but
> still does not claim to prove authenticity (section 2). Every schema change is
> **not in the approved data dictionary, so confirm it with the adviser**
> (section 9).

---

## 1. What happens today

- `handle_id_document_upload()` (`includes/helpers.php`) checks the real MIME
  type (JPG, PNG, PDF), the size, and stores the file under
  `uploads/id-verification/` with a random name. It does not look at what the
  picture shows.
- Registration (full reversal, 2026-11) keeps the details in the session and the ID photo in
  `uploads/id-verification/pending/` until the emailed code is confirmed; only then is the account created
  (`register_create()`). The GPS location check was removed 2026-11.
- The Secretary compares the ID by eye in
  `modules/admin/resident-verification/review.php`.
- The ID photo and location are erased 30 days after the decision
  (`retention_rules()`).

So today a selfie, a screenshot of anything, or a blank JPEG passes the upload,
and the only defence against a forged ID is the Secretary's eyes.

## 2. What can honestly be promised

| Question | What the system can do | What it cannot do |
|---|---|---|
| Is this a photo of an ID? | Read the text, find a card shape and a face, and compare with the chosen ID type. Reliable enough to block clear misses. | Be right on every glare-covered or angled phone photo. |
| Is the ID fake? | Catch low-effort fakes: edited images, a name or birthdate that does not match what was typed, a wrong number format, the same ID reused on another account, a PhilSys QR code with a bad signature. | Prove authenticity. Only the issuing agency can. A careful forgery of the right format passes any photo check. |

Wording for the defense: **layered screening with staff as the final decision**,
the same model real e-KYC services use. Do not say "verifies that the ID is
genuine".

## 3. Decisions log (proposed, to be confirmed)

| # | Decision | Reason |
|---|---|---|
| V1 | Screening runs on the server after upload. The browser never decides. | A browser check can be bypassed. |
| V2 | Local engine first: PHP GD for image checks, Tesseract (command line) for text. No cloud service in this plan. | Resident IDs stay on the server (RA 10173), no recurring cost, matches the approved stack. A vendor API is a future upgrade (section 10). |
| V3 | Tesseract is optional. If it is missing, or `shell_exec` is disabled, the text checks are skipped and the registration is **flagged for manual review**, never blocked. | Shared hosting often cannot run it. Registration must keep working. |
| V4 | Only a **clear "this is not an ID"** result may block submission (for example an unreadable or blank image, or no text at all). Everything else only **flags** the registration. | A false rejection of a real resident is worse than a flag the Secretary reviews. |
| V5 | Store the checks and score, **not the extracted text or the ID number**. | Collect only what is needed (RA 10173). |
| V6 | The staff queue shows the score and the plain-language reasons. The Secretary still approves or rejects. | Human final decision. |
| V7 | Screening data is erased with the ID photo (same retention rule). | No longer kept than the photo. |
| V8 | PDF uploads are not screened (no rasterizer on shared hosting). They are flagged "not screened, check by eye". Residents are asked to upload a photo (JPG or PNG) instead. | Keeps the engine simple. |

## 4. The checks

Each check returns **pass**, **fail** or **skipped**, plus a one-line reason for staff.

| # | Check | Engine | Notes |
|---|---|---|---|
| C1 | **Image quality** | GD | At least 600 px on the long side, not too dark or bright, a blur measure (variance of a Laplacian filter) above a threshold. |
| C2 | **Card shape** | GD | Aspect ratio close to an ID card (about 1.4 to 1.7), or a passport page. Tolerant, because phone photos are cropped loosely. |
| C3 | **Edit traces** | `exif` | JPEG metadata naming editing software (Photoshop, GIMP, Canva) is a flag, not a block. Missing EXIF is normal and passes. |
| C4 | **Contains ID text** | Tesseract | Expects keywords for the chosen ID type (for example "REPUBLIKA NG PILIPINAS", "PHILIPPINE IDENTIFICATION", "LAND TRANSPORTATION OFFICE", "SOCIAL SECURITY SYSTEM", "PASSPORT"). A table in `includes/id-screening-rules.php`. For "Other", only check that there is enough text. |
| C5 | **ID number format** | Tesseract | A regex per type (PhilSys 16 digits, driver's license `A12-34-567890`, and so on) searched in the text. Skipped for types with no stable format. |
| C6 | **Name and birthdate match** | Tesseract | Fuzzy match (normalized, tolerant of 1 to 2 character misreads) of the typed last name, first name and birthdate against the text. Mismatch is a strong flag. |
| C7 | **Face present** | GD heuristic or a small detector if one is bundled | A face-sized skin region in the expected corner. This is the weakest check, so it only adds a note and never fails on its own. Drop it if it cannot be made reliable. |
| C8 | **Duplicate use** | PHP/SQL | SHA-256 of the image bytes, and a hash of the normalized ID number found by C5 (salted, kept only while the photo is kept). A match on another active account is a strong flag. |
| C9 | **PhilSys QR signature** | Optional, section 6 | Only if a QR can be decoded server-side and the PSA allows the check. |

## 5. Result and policy

- Score: weighted sum of passes (strong checks C4, C6, C8, C9 weigh more).
- Verdict:
  - **Looks valid**: no fails.
  - **Needs attention**: one or more fails or skips on checks that could be wrong.
  - **Not an ID**: C1 fails badly, or C4 finds no text at all.
- Resident-facing behaviour (confirm in section 11, question 2):
  - *Not an ID*: registration is refused with a clear message ("We could not read an
    ID in this photo. Retake it flat, in good light, with all four corners visible.").
    The resident can retry.
  - *Needs attention*: submission goes through. The queue shows an amber flag.
- Staff queue: the review page shows a **Screening** panel (verdict, score, each
  check with its reason). The list gets a filter and a column for the verdict, so the
  Secretary can look at flagged registrations first. The Secretary may still approve.
- Every screening writes one resident audit row via `log_resident_activity()`
  ("ID screened, verdict X"), without the extracted text.

## 6. PhilSys QR check (optional, last phase)

- The PhilSys National ID has a digitally signed QR. The PSA's PhilSys Check
  verifies the signature with a public key and reports verified, deactivated, or
  unreadable/tampered.
- Two open points before this is promised: the QR payload format and key
  distribution, and whether the PSA allows a third-party app to run the check
  (not confirmed). Ask the adviser or the PSA.
- Cheaper fallback with no development: the review page shows a link and short
  instruction for the Secretary to scan the resident's uploaded QR with
  verify.philsys.gov.ph. Covers one of the eight ID types.

## 7. Where it plugs in

| Where | Change |
|---|---|
| `includes/id-screening.php` (new) | `screen_id_document(string $path, array $claim): array`, runs C1 to C8 and returns checks, score and verdict. Pure functions, no output. |
| `includes/id-screening-rules.php` (new) | Per-ID-type keyword and number-format table. |
| `includes/helpers.php` | `handle_id_document_upload()` unchanged. Screening is a separate call so the upload security stays in one place. |
| `modules/resident/register.php` | After the upload is stored in `pending/`, call the screener before the code is emailed; refuse on *Not an ID* (nothing stored, no email sent). Keep the result with the pending registration. |
| `includes/resident-registration.php` | `register_create()` saves the `id_screenings` row in the same transaction as the account. |
| `modules/admin/resident-verification/index.php`, `review.php` | Verdict column and filter, Screening panel. |
| `includes/data-retention.php` | Erase the screening row with the ID photo; update the rule text (the Privacy Policy and Terms render from it). |
| Privacy Policy and Terms | They read `retention_rules()`; add one sentence that the ID is automatically checked on the server and that no one outside the barangay receives it. |
| `.env.example`, `docs/guides/ENV.md` section 4 | `ID_SCREENING` (blank = on, `0` = off), `TESSERACT_PATH` (blank = skip text checks), `ID_SCREENING_BLOCK` (blank = on, `0` = flag only). |
| `docs/MODULE_SPEC.md`, `README.md`, `CLAUDE.md`, `docs/DATABASE_SCHEMA.sql`, `docs/testing/REGRESSION_CHECKLIST.md` | Record as a 2026-10 revision. |
| `docs/thesis/testing/suite_register.py` | New tests, section 8. |

## 8. Tests

Build a small fixture set under `docs/thesis/testing/fixtures/id/` using
**synthetic or consenting-volunteer samples only**, never real residents' IDs:

- a good ID photo for each major type (mock-ups with fake data are fine);
- a blank image, a selfie, a screenshot of a web page, a very blurry photo, a tiny image;
- an ID with the name edited, an image saved from an editor (EXIF), the same image
  uploaded twice on two accounts;
- a PDF (not screened, flagged);
- Tesseract missing and `shell_exec` disabled (text checks skipped, registration still works);
- the retention job erases the screening row with the photo.

Record the measured result in the manuscript honestly: how many fixtures were
flagged or blocked correctly and how many real-looking ones were wrongly
flagged. The panel will respect a stated limit more than a claimed perfect score.

## 9. Schema (not in the approved data dictionary, confirm with adviser)

New table `id_screenings`, one row per registration:

| Column | Type | Notes |
|---|---|---|
| `id` | INT PK | |
| `resident_id` | INT, FK `resident_records.id` | UNIQUE |
| `verdict` | ENUM('Looks valid','Needs attention','Not screened') | "Not an ID" is refused at the form and never stored |
| `score` | TINYINT UNSIGNED | 0 to 100 |
| `checks` | JSON | per check: key, result, short reason. No extracted text, no ID number. |
| `image_hash` | CHAR(64) NULL | duplicate check, indexed |
| `idnum_hash` | CHAR(64) NULL | salted, indexed, erased with the photo |
| `engine` | VARCHAR(40) | for example `gd+tesseract-5` or `gd-only` |
| `date_added`, `date_modified`, `archive` | per project convention | |

Migration: `scripts/migrations/migrate-id-screening.php --apply`, same style as the other
`migrate-*.php` scripts; same table in `docs/DATABASE_SCHEMA.sql`.

## 10. Not in this plan

- A cloud ID-verification service (forgery detection, liveness, face match). It is the
  only way to get real tamper detection, but it sends gov-ID photos to a third party
  (needs a vendor agreement, a Privacy Policy sentence, deletion on the vendor's side
  within the 30-day rule, and adviser approval). The engine is split behind
  `screen_id_document()` so a vendor can be added later without touching the form.
- A selfie holding the ID (more personal data, see `ID_BACK_PHOTO_PLAN.md`).
- Back-of-ID photo (separate open note).

## 11. Questions to settle

1. Hosting: can the deployed host run `shell_exec` with Tesseract installed? If not, text
   checks only run on the laptop copy and the live site screens with image checks C1 to C3 and C8.
2. When the verdict is *Not an ID*, should registration be **refused** (recommended, V4) or only flagged?
3. Is a cloud verification service acceptable to the adviser as the stronger option,
   given the data-sharing cost (section 10)?
4. Should PhilSys QR checking be promised to the panel (section 6) or stated as future work?

## 12. Build phases

| Phase | Scope |
|---|---|
| 1 | Migration + table + `.env` settings + docs recorded as a 2026-10 revision. Local Tesseract install notes in `docs/guides/`. |
| 2 | `includes/id-screening.php`: image checks C1 to C3 and duplicate check C8, with `register.php` wiring and the *Not an ID* refusal. |
| 3 | Text checks C4 to C6 (Tesseract), rules table, graceful skip when unavailable. |
| 4 | Staff queue: verdict column, filter, Screening panel; audit rows; retention rule + Privacy Policy and Terms text. |
| 5 | Fixture set, tests, measured results for the manuscript, regression checklist; full click-through. Optional: C7 face note, section 6. |

## 13. For the adviser (sign-off list)

1. Layered screening with staff as final decision, not a claim of authenticity (section 2).
2. Server-side local engine, no data leaves the barangay (V2).
3. Block only on "not an ID"; flag everything else (V4).
4. New table `id_screenings` (section 9), not in the approved data dictionary.
5. Hash of the ID number kept only while the photo is kept (V7).

## 14. Revision 2026-11-08 (defense item A3): recommended answers and findings

### 14.1 Recommended answers to section 11 (awaiting confirmation)

1. **Hosting:** keep Tesseract optional (V3). Ask the host whether `shell_exec` and Tesseract are available. If not, the live site runs the image checks only and the text checks are shown from the laptop copy.
2. **"Not an ID":** refuse it (V4). Only a blank, tiny or text-free image blocks; everything else flags.
3. **Cloud verification service:** not now. Present it as the next tier (section 10).
4. **PhilSys QR:** do not promise automatic checking. Staff-assisted step now (14.4), signature verification as future work.

### 14.2 Environment (checked 2026-11-08)

- Laptop: PHP GD was off and is now **on** (`extension=gd` in `C:\xampp\php\php.ini`, Apache restart needed). `exif` is on. `shell_exec` is available. No Imagick. Tesseract is **not installed yet**: install notes in `docs/guides/TESSERACT_SETUP.md`.
- Live host (Namecheap cPanel): `shell_exec`, `exec` and `proc_open` allowed; GD and exif on; Tesseract **not installed** (`sh: tesseract: command not found`). The live site runs the image checks plus the census match and skips the text checks; `TESSERACT_PATH` stays blank there.

### 14.3 How others validate IDs (so the defense can place this plan)

PayMongo's own business verification (KYC) takes a photo of a valid physical government ID and a liveness check, reviewed by PayMongo with manual review for unclear cases ([KYC](https://developers.paymongo.com/docs/kyc), [verification requirements](https://docs.paymongo.com/docs/account-settings-verification-requirements), [accepted IDs](https://docs.paymongo.com/docs/account-settings-kyc-accepted-ids)). Philippine banks and fintechs follow the usual e-KYC flow:

1. capture the ID and read it with OCR;
2. authenticity checks (edits, glare, screen photos, format);
3. a live selfie with a liveness check;
4. a face match between the selfie and the ID photo;
5. a database or signature check (PhilSys QR through PhilSys Check, which the BSP has said institutions may use);
6. human review of borderline cases.

This plan covers 1, 2 and 6 locally. **Not covered: 3 and 4 (liveness, face match) and 5 (signature check).** They are what a cloud vendor (Verihubs, Shufti, Entrust and similar sell them per check) adds, and they are the strongest defence against someone using another person's ID. State this as the next tier, not a gap that was missed. Vendor accuracy claims are unverified.

### 14.4 Online checkers per ID type

No Philippine agency offers a free public service where an application sends an ID number and gets "genuine" back. What exists:

| ID type | Online check | Automate? | What this plan does |
|---|---|---|---|
| PhilSys ID | PhilSys Check (verify.philsys.gov.ph): scan the QR; a built-in public key checks its signature ([PSA](https://rsso07.psa.gov.ph/content/authentication-philid-cards-can-be-accessed-using-philsys-check), [PIA](https://pia.gov.ph/regions/everything-you-need-to-know-about-the-ephilid/)) | No public API found. Scraping the site is fragile and may breach its terms. A photo or screenshot may not scan. | Review page shows a short instruction and a link; the Secretary scans the QR from the uploaded image or the card and ticks "PhilSys QR checked by staff" (audit-logged). Local QR decoding as a cross-check is optional, section 14.5. |
| Driver's License | LTO LTMS portal or SMS (sources disagree on what is current); digital licenses carry a QR ([LTO NCR](https://lto.gov.ph/news/lto-ncr-online-drivers-license-card-inquiry/)) | No | Keyword and number-format check (`A12-34-567890`). |
| Voter's ID/Certification | COMELEC Precinct Finder (name and place of registration; Active or Inactive and precinct). The address differs between sources, confirm before linking ([guide](https://www.serbisyo.ph/blog/how-to-check-your-voter-status-and-precinct-online)) | No API found. A failed lookup does not prove the person is unregistered. | Review page link plus "checked by staff". Cross-check against the barangay's own voter data on file. |
| Senior Citizen ID | OSCA card, or the Digital NSCID in the eGov PH app ([NCSC page](https://www.ncsc.gov.ph/ncsid), accepted as a screenshot); no public lookup | No | Manual staff step (2026-11 feedback): compare name, birth date and age; if in doubt, see the live Digital ID in the eGov PH app or ask the OSCA. |
| Passport, UMID, Postal ID, Other | None found | No | Local screening only. |

### 14.5 Local cross-checks (no data leaves the barangay)

- **Census match:** compare the registrant's typed name and birthdate with the census and household record for the same address, and flag a mismatch. This is a new check (call it C10), added to `screen_id_document()`'s claim data. It uses data the barangay already holds.
- **PhilSys QR decode (optional):** read the QR from the uploaded photo and check that it decodes, looks like a PhilSys payload and agrees with the typed name and birthdate. Needs a QR-reading library or tool, and the payload format is unconfirmed (section 6). It does **not** verify the PSA signature and must not be described as doing so.
- Ask the PSA, once, whether a third-party application may run the signature check and be given the key. That is the only route to full automation.

### 14.6 Possible change to the ID type list (needs the user's choice)

`GOV_ID_TYPES` has 8 entries. The panel named BIR and Pag-IBIG as examples. **Decided 2026-11-08: keep the 8 for now.** Candidates to add, each with its keyword and number-format rule: SSS, GSIS, PhilHealth, TIN/BIR, Pag-IBIG, PRC. Not decided; adding them changes the registration drop-down and `includes/id-screening-rules.php`.

### 14.7 Revised phases

| Phase | Scope |
|---|---|
| 1 (done 2026-11-08) | GD enabled, install notes (`docs/guides/TESSERACT_SETUP.md`), `id_screenings` table and `migrate-id-screening.php`, `.env` settings, docs recorded. Tesseract itself is installed by hand on the laptop. |
| 2 (done 2026-11-08) | Image checks C1 to C3 and duplicate check C8 in `includes/id-screening.php`, wired into `register.php` before the code is emailed; the "Not an ID" refusal; the result is saved with the account (`id_screening_save()`). |
| 3 (done 2026-11-08) | Text checks C4 to C6 with Tesseract, rules table (`includes/id-screening-rules.php`), graceful skip; census match C10; ID-number hash for the duplicate check. No extra ID types (14.6). |
| 4 (done 2026-11-08) | Staff queue: verdict column and filter, ID Check card, PhilSys and voter "checked by staff" step, audit rows, retention rule, Privacy Policy and Terms sentence. |
| 5 (done 2026-11-08, see 14.11) | Generated fixtures, a test script, measured results, regression checklist. Optional PhilSys QR decode not built. |

### 14.8 Phase 2 notes (built 2026-11-08)

- **Refused (Not an ID):** the file cannot be read as an image, the long side is under 300 px, or the picture is blank (brightness spread under 6). Only while `ID_SCREENING_BLOCK` is not `0`.
- **Flagged (Needs attention):** long side under 600 px, too dark or too bright, blurry (Laplacian variance under 100 on a 500 px copy; was 25, raised in phase 5, see 14.11), proportions outside 1.2 to 1.9, editing software named in the JPEG metadata, or the same image on another active account.
- **Deviation from V3, to confirm:** a skipped check (a PDF, a PNG for C3, text checks without Tesseract) does not by itself turn the verdict to *Needs attention*, because on the live host every registration would otherwise be flagged. The check list still shows what was skipped. A PDF is *Not screened*.
- **Thresholds are provisional.** They were tried on synthetic images only (sharp, blurred, blank, tiny, dark, square, PNG, PDF, damaged). Phase 5 re-measures them on realistic sample photos before any number goes in the manuscript.
- **Retention:** the `id_screenings` row (with the image hash) is not erased with the ID photo yet. That is phase 4; until then it holds no text or ID number.
- If the `id_screenings` table does not exist yet, registration still works; the result is simply not saved (logged with `error_log()`). Run `migrate-id-screening.php --apply`.

### 14.9 Phase 3 notes (built 2026-11-08)

- **C4** looks for the wording of the chosen ID type (keywords in `ID_SCREEN_RULES`, tolerant of a one or two letter misread). If it is missing but another type's wording is there, the reason says so. "Other" only needs readable text. **If Tesseract reads fewer than 3 real words, the photo is refused as Not an ID** (same switch, `ID_SCREENING_BLOCK`).
- **C5** looks for the number format of PhilSys (16 digits), driver's license (`A12-34-567890`), passport and UMID (12 digits). Postal ID, voter's ID and senior ID have no rule and are skipped. The formats are from published descriptions and must be checked against real sample cards in phase 5. A hash of the number (HMAC with `ID_HASH_SALT`) goes in `id_screenings.idnum_hash`; C8 now also fails when another active account has the same number.
- **C6** checks the typed first and last name against the ID text. **Registration does not ask for a birth date, so the plan's birthdate comparison became C10 (below).**
- **C10** (census match): if the census holds a resident with the same first and last name and a birth date, that birth date should appear on the ID (common printed forms are tried). No such census record: skipped. This needs the ID text, so it is skipped wherever Tesseract is missing.
- **Live host consequence:** without Tesseract the live site runs C1 to C3 and C8 only; C4 to C6 and C10 show as skipped. Phase 4 can still show the Secretary the census record's name and birth date beside the ID for a check by eye (no OCR needed).
- The text is read through `proc_open` with a 25 second limit, a downsized copy for very large photos, and is held in memory only. Nothing read from the ID is stored or logged.
- Tried on generated cards with real Tesseract 5.4 (right ID, wrong chosen type, wrong name, non-ID text, no text, census date match). Real phone photos still have to be measured in phase 5.

### 14.10 Phase 4 notes (built 2026-11-08)

- **Queue** (`modules/admin/resident-verification/index.php`): an ID Check column (sortable) and an ID check filter (All results, Looks valid, Needs attention, Not screened). Both are hidden while the `id_screenings` table does not exist, so the queue works before the migration is run.
- **Review page**: an ID Check card with the verdict, score, each check and its note; the census record(s) with the same name and their birth date for a comparison by eye (this works without Tesseract, so the live host gets it too); and, for PhilSys ID and Voter's ID/Certification, the hand-check instruction with a button the Secretary presses once done. Columns `staff_checked_by` and `staff_checked_at` were added to `id_screenings` (the migration adds them to a table that already exists); the press is audit-logged. The PhilSys link is verify.philsys.gov.ph; the voter check names COMELEC's Precinct Finder without a link until the address is confirmed.
- **Retention**: the screening row is deleted with the ID photo (and before a rejected registration is deleted, because of the foreign key). The retention text says "the result of the automatic check", and the Privacy Policy and Terms got the sentence from 14.9's wording. `POLICY_VERSION` is now 2 and `POLICY_LAST_UPDATED` is November 8, 2026.
- Also removed the stale "and the coordinates" wording from the ID photo retention rule (the location check is gone).
- **Not tested against MySQL** in this session (the database was down): the queue join, the filter, the card, the hand-check button and the retention delete are checked by `php -l` only. Click-through is in the regression checklist.

### 14.11 Phase 5: tests and measured results (2026-11-08)

- **Script:** `php docs/thesis/testing/id-screening-test.php [--write]` draws 55 cards and non-IDs with GD (invented names and numbers, no real ID; nothing is stored in the repo, the images go to the system temp folder) and runs `screen_id_document()` on each, first with Tesseract and then image-checks-only (the live host). `--write` saves `docs/thesis/testing/id-screening-results.md`, the table for the manuscript. It needs GD with FreeType and, for the text run, `TESSERACT_PATH`.
- **Groups:** acceptable photos (7 ID types, each as a clean scan, a tilted phone photo on a table, slightly soft, 700 px at JPEG quality 55, light noise); poor photos; not an ID (blank, tiny, damaged, a shopping list, a web page screenshot, a selfie-like portrait); wrong claim (wrong ID type chosen, another person's name); edit traces (EXIF naming Photoshop or Canva, and a phone camera app that must pass); a PDF.
- **Result:** all 35 acceptable photos read as Looks valid and none was refused, with and without Tesseract. Everything in the other groups was flagged, refused or left as Not screened as expected. Without Tesseract, the wrong-type and wrong-name cards are **not caught**, and the three non-ID images (shopping list, web page, selfie-like portrait) are flagged (not refused) only because their sharpness or brightness trips the image check, which is luck and not detection; the results file lists this.
- **What the first runs found (fixed):** (1) Tesseract's sparse mode skipped the heading on a colored band, so the wording check failed on about two thirds of good cards; the text is now read twice, sparse and automatic mode, and the results combined. (2) A 16-digit PhilSys number split by a space in OCR (`901 2`) failed the format check; spaces between digits are now closed up before matching. (3) The blur limit of 25 let a very blurred card through (text unreadable from about 12 blur passes, variance about 80); it is now 100.
- **Limits to state in the manuscript:** the cards follow the same description the rules were written from, so the text checks look better here than on real cards; real phone photos have different sharpness values, so the blur and brightness limits are untested on them (they only flag); the PhilSys, driver's license, passport and UMID number formats and all keyword lists still need a look at real sample cards; the duplicate check (C8) and the database parts are covered by the click-through in the regression checklist, not by this script. Detection of a skilled forgery is not claimed.
- **Time:** about 0.5 to 0.9 seconds per photo with Tesseract (two reads), under 0.1 second without.
