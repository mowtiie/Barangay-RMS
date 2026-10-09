# docs/thesis/: Capstone Paper Workspace

Everything for the written paper (documentation research paper) lives here.

## Folder layout

```
docs/thesis/
  paper/            the current manuscript (latest version only)
  paper/archive/    the original and earlier versions
  extracts/         parts pulled out of the paper: Implementation Plan, Test Tables,
                    Development and Dates text, User Acceptance Letter
  template/         Manuscript.docx, the school template the paper follows
  notes/            working notes (tracked):
                      TODO.md                          the checklist: what to gather, edit and prove
                      PAPER_VS_SYSTEM.md               every place the paper and the built system
                                                       disagree, with a status
                      REFERENCE_AUDIT.md               check of every citation
                      DICTIONARIES_AND_DIAGRAMS.txt    data dictionaries and the plan for every figure
  diagrams/         draw.io sources for every figure
  source-code/      comment-free code copies for Appendix B
  testing/          automated test tooling that produced the Chapter 4 results
  forms/            the barangay's own paper forms: the Data of Household roster (blank and
                    filled samples) and the CBMR report. They are the source for the household
                    roster, the Household Composition report and the CBMR
  planning/         Gantt chart workbooks
  ACR/              the group's ACR PDFs, by date range (git-ignored, kept locally)
  references/       photos of another group's capstone, kept as a reference only (git-ignored, kept locally)
```

## Rules for this folder

1. **The manuscript stays out of git.** `.gitignore` skips `.docx`, `.doc`,
   `.pdf` and a `_private/` subfolder here, so every Word and PDF file in any of
   the folders above is git-ignored. The paper contains the proponents'
   contact details and interview material, and the filled forms contain residents'
   names and phone numbers. **This also means the PDFs in `forms/` are not in the
   repository**: only `forms/CBMR Report.jpg` (a blank form) is tracked, so keep a
   copy of the others elsewhere.
2. **Nothing here is served by the website.** `.htaccess` denies all web
   access. Keep it.
3. **Markdown notes are tracked**, so keep them free of phone numbers,
   addresses and names of private individuals.
4. **Edit a copy with tracked changes**, never the only copy. Put the new version
   in `paper/` and move the one it replaces into `paper/archive/`.
5. Raw interview recordings, signed forms, panel comments and survey results
   go in `_private/` or, better, outside the project folder.

## Where the facts come from

- `CLAUDE.md`: current rules, roles and every revision with its date.
- `docs/MODULE_SPEC.md`: module-by-module description.
- `docs/DATABASE_SCHEMA.sql`: the data dictionary and ERD source.
- `docs/ROADMAP.md`, `docs/PROTOTYPE_STATUS.md`: build progress.
- `docs/testing/REGRESSION_CHECKLIST.md`, `docs/testing/TESTING_GUIDE.md`: test cases.
- `docs/testing/SQLI_AUDIT.md`: security evidence.
- `docs/plans/OTP_PLAN.md`, `docs/plans/COURT_REVISION_PLAN.md`, `docs/plans/DOCREQ_REVISION_PLAN.md`,
  `docs/plans/CENSUS_FIELDS_PLAN.md`: the revision plans behind the changes.
