# Census updates for four parts of the paper (draft)

The paper (v9) already has these four parts, but they do not yet cover the census work
(survey rounds, house visits, the CBMR, sitios, the near-duplicate check). Appendix D is empty.
Each part below says where it goes and what to paste.

---

## 1. Methodology, Development (add after "Development approach")

**Census module**

After the records, e-services and reports were working, the developers added the census work that
the barangay does by hand: the household roster visit and the quarterly Community-Based Monitoring
System (CBMR) report. They built it in four steps. First, a Survey Round, which the Chairman or the
Secretary opens for a period and in which each Barangay Health Worker is given a range of household
numbers, with an optional sitio. Second, Field Work, a page where the Health Worker opens a household,
goes through a checklist, records the facilities, and sends changes to the members for review instead
of editing the records directly. Third, the review by the Secretary, who approves the visit changes
and sees a warning when two records look like the same person. Fourth, the quarterly CBMR, whose
totals are counted from the household and resident records and which the Health Worker completes and
submits.

The same rules as the other modules were applied: PDO prepared statements, a CSRF token on every form,
a permission check on every page and action, and a line in the audit trail for every change. The list
of sitios is kept in one table and shown as a drop-down on every form, so the seven sitios of the
barangay are spelled the same everywhere. The relevant code is in Appendix B.13 to B.17.

---

## 2. Appendix B, Relevant Source Code (add after B.12)

Comment-free copies are in `docs/thesis/source-code/includes/`. Paste each file under its heading, as
in B.1 to B.12.

**B.13 Survey rounds and household ranges.** A survey round lists the households to visit, and each
Health Worker gets a range of household numbers so that two workers do not visit the same house.
Files: `includes/survey-rounds.php`, `includes/round-assignments.php`.

**B.14 Field Work house visit.** The checklist of a visit, the saving of the facilities and the member
changes that are sent for review. File: `includes/field-work.php`.

**B.15 Near-duplicate check.** Compares names (spelling distance, sound and abbreviations) and birth
dates to warn when a new person looks like an existing one. File: `includes/duplicate-check.php`.

**B.16 Quarterly CBMR.** Counts the totals from the records and merges what two people typed so that
neither overwrites the other. File: `includes/cbmr.php`.

**B.17 Sitios list.** The managed list of sitios and the check that a submitted sitio is on the list.
File: `includes/sitios.php`.

Also: B.1 still has its comments in v9. Replace it with `docs/thesis/source-code/config/db.php`.

---

## 3. Appendix C, Evaluation Tool/Test Documents

**C.2 User Task Checklist: add four rows for the staff** (after S12).

| No. | Task | Expected result |
|---|---|---|
| S13 | Give a range of households to a Health Worker in a survey round | The range is saved and the worker sees only those households under My households |
| S14 | Do a house visit in Field Work and save it as surveyed | The household is marked surveyed and the visit is saved |
| S15 | Approve the changes from a house visit | The member changes appear in the resident records |
| S16 | Fill in and submit the quarterly CBMR | The totals are saved and the report is marked submitted |

Add S13 to S16 to the table of the Description and to the list for the Health Workers and the Secretary.
The tabulation tool already accepts S1 to S16 (`docs/thesis/uat/`).

**C.1 Questionnaire:** no change. The 24 statements already cover the census screens.

**C.3 Test Documents:** add that the manual tests of the census functions are in Table 66 and the
automated runs in `docs/thesis/testing`. Add the click-through steps `M4a` to `M4d` of
`docs/testing/REGRESSION_CHECKLIST.md` as an attachment.

---

## 4. Appendix D, Sample Input/Output/Reports (empty in v9)

The references show a filled form (input) beside the page or printout it produces (output). Use the
screenshots of `docs/thesis/figures/`, which come from the demo data (a made-up household, no real
resident). Put the figure number under each picture.

**D.1 Sample Input**

- Resident registration form: `fig-43-registration.jpg`
- Document request form: `fig-45-document-request.jpg`
- Walk-in issuance form: `fig-54-walkin-issuance.jpg`
- House visit checklist and household members (Field Work): `fig-59a-field-work-visit-checklist.jpg`, `fig-59b-field-work-visit-members.jpg`
- Quarterly CBMR form: `fig-60b-cbmr-form.jpg`
- Household form: `fig-61b-household-form.jpg`
- Blotter record form: `fig-ug-blotter-form.jpg`

**D.2 Sample Output**

- List of households to visit in a survey round: `fig-58-field-work-list.jpg`
- Quarterly CBMR list: `fig-60a-cbmr-list.jpg`
- Resident records list: `fig-52-resident-records.jpg`
- Issued documents and their numbered copies: `fig-46-my-documents.jpg`
- Announcements: `fig-50-announcements-chatbot.jpg`

**D.3 Sample Reports**

- Household Composition report: `fig-62a-household-composition-report.jpg`
- Educational Attainment report (list for the ALS): `fig-62b-educational-attainment-report.jpg`
- Audit Trail report: `fig-66-audit-trail.jpg`
- Revenue Records: `fig-ug-revenue.jpg`

**Still missing, add by hand:** the printed Barangay Clearance with its QR code and the Population
report with the print header. Open them as the Secretary (Document Requests, Print; Reports,
Population, Print) and take the picture; the browser tool stopped on the print dialog.

---

## Notes for you (not part of the paper)

1. The paper already has Development, Appendix B, C and D. The gaps are the census work and an empty
   Appendix D, which is why they looked missing.
2. Everything above is from the system as built. No numbers were invented.
3. After pasting B.13 to B.17, update the Table of Contents and the list of Appendix B in the front pages.
