# ID Validation Plan (2026-10, head panelist's critique)

**Status:** PROPOSED, NOT BUILT (2026-10-24). Waiting for the answers in section 11.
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
- `modules/resident/register.php` also requires a GPS point (checked against the
  Balibago boundary) and an email code.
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
| `modules/resident/register.php` | After a successful upload, call the screener; refuse on *Not an ID*; store the result inside the same transaction as the account. |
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
