# Back-of-ID Photo at Registration: Decision Notes

**Status:** PROPOSED, NOT BUILT (2026-10-08). Waiting for the adviser's view.
**Nothing here is built.** The question: should a resident also upload a photo
of the **back** of the government ID when registering?

A new column would be **not in the approved data dictionary**: confirm with
the adviser before building anything (CLAUDE.md, "Working agreements").

## 1. What happens today

- Registration asks for the **ID type** (`GOV_ID_TYPES` in
  `includes/constants.php`: PhilSys ID, Driver's License, Passport, UMID,
  Postal ID, Voter's ID/Certification, Senior Citizen ID, Other) and **one
  photo or scan** of the ID (`id_document`, JPG, PNG or PDF, up to 5 MB).
- `handle_id_document_upload()` in `includes/helpers.php` checks the real file
  type (not the name or the browser's claim) and stores the file under
  `uploads/id-verification/` with a random name. The path is saved in
  `resident_records.id_document_path`.
- The Barangay Secretary sees it on the registration review page
  (`modules/admin/resident-verification/review.php`), served by `serve-id.php`
  only to a logged-in staff member who may review registrations.
- The location check (GPS point inside the barangay boundary), the email code
  and the Secretary's decision are the other checks.
- The data retention rule "ID photos and registration locations" erases the
  photo and the location 30 days after the decision (the period can be set
  between 7 and 365 days). The ID type, the verifier and the date stay.

## 2. What a back photo would and would not add

| It could help | It does not help |
|---|---|
| Some IDs print the address, a signature, a barcode or a QR code on the back, so the reviewer can see more of the proof of residency. | It does not make a fake ID easier to spot. The reviewer still looks at a picture, and a fake front can come with a fake back. |
| A reviewer can ask for a clearer picture of the part that proves the address. | It does not replace the location check or the email code. |

## 3. Options

| Option | What it means | Good | Bad |
|---|---|---|---|
| **A. Keep the front only** (today) | No change. | Least personal data, nothing new to defend, no schema change. | If an ID shows the address only on the back, the reviewer cannot see it. |
| **B. Optional back photo** | A second upload that a resident may skip. | Helps where the back matters, and nobody is forced to give more data. | Still a new column and policy text; some residents will upload it "just in case", so more data is kept than needed. |
| **C. Required only for ID types that need it** | The form asks for the back only when the chosen ID type puts proof of residency on the back. | Easiest to defend: the extra data is collected only where it has a purpose. | A small list of ID types to keep correct; more form logic. |
| **D. Required for every ID** | Always two uploads. | Simple rule. | Hardest to defend (the panel's "why do you need this?" has a weak answer); more steps for residents on a phone. |

**Recommendation: A.** The benefit is small and it adds a privacy question.
If the adviser wants it, choose **C**, and use **B** only if C is too much
work. Avoid D.

## 4. Questions the panel may ask, and short answers

| Question | Suggested answer |
|---|---|
| Why do you need the back of the ID? (RA 10173: collect only what is needed) | We collect it only for the ID types that print the address or other proof of residency on the back, and only to check that the resident lives in the barangay. |
| Who can see it? | Only the staff who review registrations, through a private link that needs a login. It is stored outside public view and is never shown to other residents. |
| How long do you keep it? | It is erased 30 days after the Secretary decides, together with the front photo and the location. The Privacy Policy shows this period. |
| How do you know the ID is real? | We do not claim a photo proves it. The Secretary compares the ID with the details given, and the registration also needs an email code and a location inside the barangay boundary. Documents can still be issued in person at the barangay hall (walk-in issuance), where the Secretary sees the resident. |
| What if a resident has no smartphone or cannot upload two photos? | They can go to the barangay hall, where the Secretary can check the ID in person, add the resident record and issue documents at the counter. |
| Why not a selfie holding the ID? | It collects the resident's face as well, which is more personal data than the system needs. |

## 5. If the adviser approves (design)

Schema (not in the approved data dictionary, so flag it):

- `resident_records.id_document_back_path VARCHAR(255) NULL`, next to
  `id_document_path`. A migration script `scripts/migrations/migrate-id-back.php` in the
  same style as the other `migrate-*.php` scripts, and the same column in
  `docs/DATABASE_SCHEMA.sql`.

Code (for option C; B is the same without the type rule):

| Where | Change |
|---|---|
| `includes/constants.php` | A list of the ID types that need the back (to be agreed with the adviser). |
| `modules/resident/register.php` | A second file field `id_document_back`, shown or required by the chosen ID type; the same server-side check as the front (`handle_id_document_upload()` reused, with its "required" message made a parameter). |
| `modules/admin/resident-verification/review.php` and `serve-id.php` | Show the back beside the front; `serve-id.php?id=N&side=back`, with the same login and permission check. |
| `includes/data-retention.php` | Erase the back file together with the front (`retention_unlink_id_file()` for both paths) and clear the new column. Update the rule's text, which the Privacy Policy and Terms render from. |
| Privacy Policy and Terms | They already render from `retention_rules()`; add one sentence that both sides of the ID may be collected and why. |
| `docs/MODULE_SPEC.md`, the data dictionary in the manuscript (Table 2, `resident_records`), the full ERD box, `docs/testing/REGRESSION_CHECKLIST.md` | Add the new column and the new check. |
| `docs/thesis/testing/suite_register.py` | New tests: back required for the listed ID types, refused for a wrong file type or an oversized file, erased by the retention job, private to staff. |

Effort: about half a day including the tests and the document updates.

## 6. Questions for the adviser

1. Do you want a back-of-ID photo at all, or is the front enough?
2. If yes: required for every ID, required only for some ID types, or optional?
3. Which ID types print the proof of residency on the back?
4. Is 30 days after the decision still the right period for both photos?

## 7. Next steps

1. Ask the adviser the questions in section 6 and record the answer here.
2. If the answer is "front only", close this note (nothing to build).
3. If the answer is "yes", build section 5, run the test suite (`docs/thesis/testing/run_all.py`)
   and update the manuscript's Table 2 and Appendix B.
