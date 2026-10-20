# User acceptance test: tabulation

Turns the answers of the user acceptance test (Appendix C) into the numbers of the paper: Table 90
(participants), Table 92 (mean per ISO/IEC 25010 characteristic with the interpretation of Table 91),
Table 93 (checklist tasks) and the values for the brackets in Implementation Results.

## Steps

1. Copy `ratings.template.csv` to `ratings.csv` and `tasks.template.csv` to `tasks.csv`.
2. **ratings.csv**: one row per participant. `respondent` is a code (P01, P02, never a name),
   `group` is `staff` (officials and staff), `bhw` (Barangay Health Worker) or `resident`, and `q1` to
   `q24` are the ratings from 1 (strongly disagree) to 5 (strongly agree), in the order of the
   questionnaire. Statements 1 to 3 are Functional suitability, 4 to 6 Performance efficiency,
   7 to 9 Compatibility, 10 to 12 Usability, 13 to 15 Reliability, 16 to 18 Security,
   19 to 21 Maintainability and 22 to 24 Portability (the ranges in Table 92).
3. **tasks.csv**: one row per task a participant tried. `task` is `S1` to `S16` (staff) or `R1` to `R8`
   (residents), and `result` is `pass` (done without help), `fail` or `help` (needed help). Fail and
   help are both counted as Fail in Table 93.
4. Run, from this folder:
   ```
   php uat-tabulate.php
   php uat-tabulate.php --separate-bhw     (Health Workers in their own column of Table 92)
   php uat-tabulate.php my-ratings.csv my-tasks.csv > results.md
   ```
5. Copy the tables into Word and the values into the brackets of Implementation Results.

Rows with a missing or invalid rating, a repeated respondent or an unknown task are listed at the top
of the output and left out, so check that list before you use the numbers.

## Try it first

`ratings.sample.csv` and `tasks.sample.csv` hold **made-up** answers (respondents FAKE01 to FAKE15), only
to show what the tool prints. Never use them in the paper.
```
php uat-tabulate.php ratings.sample.csv tasks.sample.csv
```

## Notes

- The Health Workers are counted with the officials and staff in Table 92 because the table has two
  groups. Use `--separate-bhw` if the panel wants them apart.
- The checklist is S1 to S16 and R1 to R8. S13 to S16 are the census tasks (survey round ranges, house visit,
  approve visit changes, CBMR). They are in `docs/thesis/extracts/Appendix-Updates-DRAFT.md` for Appendix C.
- `ratings.csv`, `tasks.csv` and `results.md` are git-ignored because they are the participants'
  answers. Keep a copy with the signed forms.
