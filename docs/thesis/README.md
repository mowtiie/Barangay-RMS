# docs/thesis/: Capstone Paper Workspace

Everything for the written paper (documentation research paper) lives here.

| File | What it is |
|---|---|
| `Web-Based-Census-Record-Management-with-E-Services-Portal.docx` | The paper. **Git-ignored** and blocked from the web. |
| `TODO.md` | The checklist: what to gather, what to edit, what evidence to produce. |
| `PAPER_VS_SYSTEM.md` | Every place the paper and the built system disagree, with a status. |
| `README.md` | This file. |

## Rules for this folder

1. **The manuscript stays out of git.** `.gitignore` skips `.docx`, `.doc`,
   `.pdf` and a `_private/` subfolder here. The paper contains the proponents'
   contact details and interview material.
2. **Nothing here is served by the website.** `.htaccess` denies all web
   access. Keep it.
3. **Markdown notes are tracked**, so keep them free of phone numbers,
   addresses and names of private individuals.
4. **Edit a copy with tracked changes**, never the only copy. Save revisions as
   `...-revised.docx` next to the original (still git-ignored; later replaced by `EDITED - Claude changes v3.docx`).
5. Raw interview recordings, signed forms, panel comments and survey results
   go in `_private/` or, better, outside the project folder.

## Folder layout

```
docs/thesis/
  paper/            the current manuscript (latest version only)
  paper/archive/    the original and earlier versions
  extracts/         parts pulled out of the paper: Implementation Plan, Test Tables,
                    Development and Dates text, User Acceptance Letter
  template/         Manuscript.docx, the school template the paper follows
  planning/         Gantt chart workbooks
  diagrams/         draw.io sources for every figure
  source-code/      comment-free code copies for Appendix B
  testing/          automated test tooling
  ACR/, references/ git-ignored, kept locally
```

All .docx, .doc and .pdf files in any of these folders are git-ignored.

## Older suggested layout (create folders when needed)

```
docs/thesis/
  figures/       diagram sources and exports (ERD, DFD, hierarchy), screenshots
  evidence/      test results, evaluation tallies (no personal data)
  _private/      git-ignored: recordings, signed forms, panel comments
```

## Where the facts come from

- `CLAUDE.md`: current rules, roles and every revision with its date.
- `docs/MODULE_SPEC.md`: module-by-module description.
- `docs/DATABASE_SCHEMA.sql`: the data dictionary and ERD source.
- `docs/ROADMAP.md`, `docs/PROTOTYPE_STATUS.md`: build progress.
- `docs/REGRESSION_CHECKLIST.md`, `docs/TESTING_GUIDE.md`: test cases.
- `docs/SQLI_AUDIT.md`: security evidence.
- `docs/OTP_PLAN.md`, `COURT_REVISION_PLAN.md`, `DOCREQ_REVISION_PLAN.md`,
  `CENSUS_FIELDS_PLAN.md`: the revision plans behind the changes.
