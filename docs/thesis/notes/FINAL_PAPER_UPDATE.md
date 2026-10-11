
### 11. Possible duplicates move to a temporary table (adviser, 2026-10-12)
- A census entry that looks like a duplicate is no longer marked with `duplicate_flag` in `survey_submissions` (the column was
  dropped). It is held in a new table `survey_duplicates` (38 tables now) until the Secretary decides on the Possible Duplicates page: not a
  duplicate (moves to the review queue), merge into the existing resident, or reject. A resident updating their own record is not a duplicate.
  Decided rows keep no answers and are deleted on the retention schedule.
- Paper: add `survey_duplicates` to the data dictionary and the full ERD, remove `duplicate_flag` from the survey_submissions dictionary, update
  the census data flow diagram (a branch to the temporary table) and the Census Review screenshots; the thesis test `suite_survey.py` expected a flag
  and needs a test for the temporary table.
