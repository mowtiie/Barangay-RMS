# Test numbers: fix for the Final Candidate (fix 1)

The automated tests were re-run on **21 October 2026** against the current code. Result: **329 functions and
scenarios, 2097 runs, 2097 passed, 0 failed.** The rebuilt tables are identical to the ones from 18 October, so
`paper/Test-Tables.docx` is already correct. Only the Candidate has stale numbers.

| Level | Functions or scenarios | Runs | Passed |
|---|---|---|---|
| Unit testing | 298 | 1899 | 1899 |
| Integration testing | 6 | 18 | 18 |
| System testing | 25 | 180 | 180 |
| Total | 329 | 2097 | 2097 |

## What to change in `Final Candidate.docx`

1. **Testing section (p. 143 to the end of Table 89, just before "User Acceptance").** Replace the whole
   thing with the contents of `paper/Test-Tables.docx` (Table 37 to Table 89, 53 tables). Its opening text says
   "329 functions and scenarios were run 2097 times", and Table 37 has the numbers above. The Candidate still has
   327 and 2092 here.
2. **Abstract (p. v).** Replace "297 functions and scenarios were run 1910 times" with
   "329 functions and scenarios were run 2097 times". Remove the red color.
3. **Implementation Results (p. 215).** Replace "The unit tests covered 296 functions in 1894 runs" with
   "The unit tests covered 298 functions in 1899 runs". The sentences about the 6 scenarios (18 runs) and the
   25 system functions (180 runs) are already right.
4. **Conclusion (pp. 217 and 219).** Already says 329 and 2097. No change.
5. **Check.** Search the document for `296`, `1894`, `327`, `2092`, `297` and `1910`. None may remain in the
   testing text.

## What the re-run showed (for the defense)

The re-run found **no defect in the application.** The first attempt had 29 failing runs, all in tests that had not
been updated for later changes:
- **Forgot Password** is now three steps (send, verify the code, choose the password). The tests still went
  straight from sending to resetting.
- **Resident Profile** is now in three tabs, so the tests had to open the right tab for what they check.
- **Test passwords** had no symbol, so the stricter password rule refused the step that restores the test
  account's password, and the failure spread to the later profile and integration tests.

All three were fixed in the tests (`suite_system.py`, `suite_more.py`, `run_all.py`), and the full suite then
passed. If a panelist asks whether the results are still valid after the late changes, this is the answer: the
suite was re-run on the final code on 21 October 2026, and the tests were updated where the screens changed.

You can add one sentence to Testing Approach: "The tests were last run on 21 October 2026."
