# Final paper update (2026-10-10)

New file: `paper/Web-Based Census Record Management with E-Services Portal Final.docx`.
The file it was made from (`... Updated.docx`) is in `paper/archive/`.

## What changed

| Item | Result |
|---|---|
| Table of Contents | Rebuilt. Real page numbers for every entry, including the four testing levels. Front pages are now lower-roman (i, ii, ...) as in `template/Manuscript.docx`; the footer used to print arabic numbers. |
| List of Figures | Rebuilt: Figures 1 to 124, all with page numbers. All captions were renumbered in document order (the old numbers had gaps and repeats). |
| List of Tables | Rebuilt: Tables 1 to 73. The old list was a Word TOC field with stale entries (it would have turned into a heading list on "Update Field"); it is now plain text. |
| List of Appendices | Page numbers filled. The sitios appendix heading said E-4 twice; the second is now E-5. |
| Data dictionary | `resident_records` (+2 columns), `households` (+4 columns), and 5 new tables, Tables 32 to 36: `sitios`, `survey_rounds`, `survey_round_households`, `survey_round_ranges`, `cbmr_reports`. The database now has 36 tables. |
| Diagrams | New and changed draw.io files in `diagrams/`, with PNG previews in `diagrams/previews/`. All are in the paper (Figures 10, 17, 19 to 23, 31 to 33). `Full-ERD-All-Tables.drawio` now has 36 tables (it is not a paper figure). |
| Testing | Rewritten as Unit, Integration and System Testing, every table in the school template format (Functionality, Expected Outcome, No. of times tested, Result: Pass/Fail). User Acceptance is a short section: it reports the approval letter (Appendix F) and the automated results, with no ratings. |
| Conclusions | Checked against the system and the tests; items 8 to 10 changed (see below). |

Page numbers are typed in, not fields. If you edit the paper, re-check them (or ask for a re-run).
The pictures of the new diagrams are my own renders; to get the draw.io look, open the `.drawio`,
export PNG, then right-click the picture in Word and choose Change Picture.

## Testing numbers (all real, from the 2026-10-08/09 automated run)

| Level | Functions | Runs | Pass |
|---|---|---|---|
| Unit | 175 | 1292 | 1292 |
| Integration | 6 | 18 | 18 |
| System (access control, security, performance, backup and restore, payment webhook) | 25 | 180 | 180 |
| Total | 206 | 1490 | 1490 |

Correction: the old text said "226 functions". The tables only ever held 206 rows (some groups were
merged into one table). The 1490 runs are unchanged.

## What goes in the `[ ]`

The user acceptance tables were removed because no user ratings exist. Two brackets remain in the last
sentence of Implementation Results: `[domain]` (the live address, see `docs/guides/DEPLOYMENT_GUIDE.md`) and
`[date]` (the day the system was opened on it). If the adviser asks for ratings later, collect real answers,
put them in `uat/ratings.csv` and `uat/tasks.csv` (delete the made-up FAKE rows first), run
`php docs/thesis/uat/uat-tabulate.php`, and add the tables back.

## Conclusions: what I checked

- Items 1 to 7 match the system and the test tables. No change.
- Item 8 listed six reports. The system has ten (vaccination, employment, household composition and
  educational attainment were missing). It now lists all of them and says which were tested.
- New item 9: census recording (survey rounds, field work, CBMR, sitios). It had no conclusion.
- Item 9 became 10. The test count now says unit, integration and system, and the last sentence cites the approval letter.
- Recommendations: the bullet "add the vaccinated and unemployed reports" was wrong (they exist). It now
  asks for automated tests of the census functions and the four newer reports.

## Still open (not done)

- **The census functions and the four newer reports have no automated test results.** The suites in
  `testing/` do not cover them, and I could not run new ones: the local MariaDB hung while I started a
  baseline run and is stopped (see below). Until they are run, Conclusion 8 and 9 say they are not part of the
  automated run. If you want them in Unit Testing,
  say so after MariaDB is back.
- The objectives (Chapter 1) have no census objective, and Scope and Limitations does not describe the
  survey round, field work, CBMR or the two newer reports. Conclusion 9 has no matching objective.
- The questionnaire and the task checklist have no appendix in the list (A to I). The paper mentions them
  without a letter. `appendices/build-appendices.php` can build it (Appendix C text is there).
- Table 44's title still says "the six operational reports".
- Figures 76 and 78 (Appendix samples) have the same title, "Resident Registration Form".
- Comment 54 says the automated tests were run by Claude, not by hand. Keep that statement if the school
  requires it, and keep the scripts and `results.json` as evidence.
