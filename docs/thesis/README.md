# docs/thesis/: Capstone Paper Workspace

Everything for the written paper (documentation research paper) lives here.

## Folder layout

```
docs/thesis/
  paper/            the current manuscript (latest version only)
  paper/archive/    the original and earlier versions
  extracts/         drafts not yet in the paper, as markdown and Word files:
                      Implementation-Plan-and-Results-FINAL-DRAFT.md, Development-DRAFT.md,
                      Objectives-and-Recommendations-DRAFT.md, Appendix-Updates-DRAFT.md
                      (kept in step with the system, see notes/FINAL_PAPER_UPDATE.md), the Evidence
                      Kit, and the diagram descriptions. The sections already merged into the paper
                      (Users Guide, Description of Prototype, Conclusion, Synthesis, data dictionaries,
                      test tables, references) were removed on 2026-10-24; rebuild the tables with
                      testing/build-test-tables.php and the references with build-references.php
  template/         Manuscript.docx, the school template the paper follows
  notes/            working notes (tracked):
                      TODO.md                          the checklist: what to gather, edit and prove
                      PAPER_VS_SYSTEM.md               every place the paper and the built system
                                                       disagree, with a status
                      REFERENCE_AUDIT.md               check of every citation
                      DICTIONARIES_AND_DIAGRAMS.txt    the plan for every figure (the data dictionaries are in extracts/)
                      FINAL_PAPER_UPDATE.md            running list of what changed in the system and
                                                       the paper, newest items last: edit the .docx from it
  diagrams/         draw.io sources for every figure
  figures/          screenshots used in the Users Guide and the prototype description. Some
                    show the old labels (survey, Officials & Staff, the old menu): retake them
  appendices/       the build script and staging for the code and sample-output appendices
  source-code/      comment-free code copies for Appendix B (regenerate with strip-comments.php
                    after the code changes)
  testing/          automated test tooling that produced the Chapter 4 results (see the note
                    on its results below)
  uat/              tabulation of the user acceptance test answers (ratings.csv and tasks.csv
                    are filled in locally from the templates)
  forms/            the barangay's own paper forms: the Data of Household roster (blank and
                    filled samples) and the CBMR report. They are the source for the household
                    roster, the Household Composition report and the CBMR
  planning/         Gantt chart workbooks
  ACR/              the group's ACR PDFs, by date range (git-ignored, kept locally)
  references/       summaries (CONTEXT-*.md) of earlier groups' capstones, plus three photos that cannot be recreated
                    (git-ignored, kept locally; the other photos were deleted 2026-10-24)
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

## Test results are older than the system

`testing/results.json` and the Chapter 4 tables come from the run of 10 October 2026. Since then the
system changed in ways that touch the tests: online documents have no print limit, the survey became
the census, names are split in the tables, the chatbot no longer checks status, the verification page
no longer shows a name, Officials & Staff became Barangay Employee, and Dispute Settlement was
added. Re-run `testing/run_all.py` and update the tables before quoting the old pass counts.

## Where the facts come from

- `CLAUDE.md`: current rules, roles and every revision with its date.
- `README.md` and `docs/MODULE_SPEC.md`: the module list and the module-by-module description
  (numbered submodules, the staff menu).
- `docs/guides/`: setup, deployment, `.env` settings, the census workflow and the defense demo script.
- `docs/DATABASE_SCHEMA.sql`: the data dictionary and ERD source.
- `docs/ROADMAP.md`: build progress.
- `docs/testing/REGRESSION_CHECKLIST.md`, `docs/testing/TESTING_GUIDE.md`: test cases.
- `docs/testing/SQLI_AUDIT.md`: security evidence.
- `docs/plans/OTP_PLAN.md`, `docs/plans/COURT_REVISION_PLAN.md`, `docs/plans/DOCREQ_REVISION_PLAN.md`,
  `docs/plans/CENSUS_FIELDS_PLAN.md`: the revision plans behind the changes.
