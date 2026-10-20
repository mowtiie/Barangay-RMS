# Paper text for the new evidence (interviews and pilot evaluation)

Letters and table numbers match the Updated paper (the test tables use Tables 37 to 89, so these start at Table 90).
Use this after you collect the evidence with `Evidence-Kit.docx`. Every [bracket] is a number or date from your
own sheets or from the tabulator output. If you collected less than planned, write the real numbers. Do not round
up and do not leave out low ratings.

## 1. Methodology: Data Gathering and Sampling
Add after "Conducted the Interview" in the Calendar of Activities (p. 49), as a new heading.

**Additional Interviews and Pilot Evaluation**

> On [date], the developers went to the Barangay Hall of Barangay Balibago, Lian, and conducted short interviews
> with [n] people: [the Barangay Secretary, the Barangay Treasurer, [x] Barangay Health Workers and [y] residents].
> The officials, staff and Health Workers were chosen because they do the work that the system supports, and the
> residents were those who were at the hall on that day. The interview guides are in Appendix C. Each person read a
> consent notice and signed it before the interview, and the answers are reported without names.
>
> On [date], [n] participants ([a] officials and staff, [b] Barangay Health Workers and [c] residents) tried the
> system on its live site, using demonstration accounts and sample data. Each person did the tasks of their role
> while the developers watched and marked each task as done, done with help, or not done (Appendix K). The person
> then rated 24 statements based on ISO/IEC 25010 from 5 (strongly agree) to 1 (strongly disagree). A statement
> that a person could not judge was left blank and was not counted. The means were interpreted with Table 91.

## 2. Results: Table 91 (interpretation scale)

| Mean | Interpretation |
|---|---|
| 4.21 to 5.00 | Excellent (strongly agree) |
| 3.41 to 4.20 | Very good (agree) |
| 2.61 to 3.40 | Fair (neutral) |
| 1.81 to 2.60 | Poor (disagree) |
| 1.00 to 1.80 | Very poor (strongly disagree) |

## 3. Results: User Acceptance (replaces the first paragraph on p. 186)

Paste Tables 90, 92 and 93 from `php docs/thesis/uat/uat-tabulate.php ratings.csv tasks.csv --separate-bhw`.

> The Punong Barangay accepted the system in a signed approval letter for its implementation, after the presentation
> of October 8, 2026 (Appendix G). In addition, [n] participants took part in a pilot evaluation on [date]
> (Table 90). They rated the system with a mean of [overall mean] overall, which is [interpretation] (Table 92). The
> highest rated characteristic was [highest] ([mean]) and the lowest was [lowest] ([mean]). Of the [t] tasks that
> were tried, [p] were done without help and [f] needed help or were not done (Table 93). [One sentence on what
> the residents rated lower than the staff, if they did, and why you think so.]
>
> The pilot is small and the participants were chosen because they were available at the hall, so the results show
> how these users found the system and cannot be generalized to the whole barangay.

Rules for the paragraph:
- If any task failed, name it and say what you changed or will change. A paper that reports a few failures and
  what was done about them is more credible than one with none.
- If a group is only one or two people, say "[x] Health Workers" and do not report that group's mean as a finding.
- Keep the sentence about the signed letter. The letter and the ratings are two separate pieces of evidence.

## 4. Replace the limitation paragraph in "Scope and Limitations"

If you collected the evidence, replace the paragraph from `Limitations-and-Appendices-DRAFT.md` with:

> **The evaluation is small and not representative**
>
> The needs of the barangay were gathered through an interview with the Barangay Captain on February 12, 2026 and
> through [n] short interviews on [date] (Appendix C). The system was evaluated in a pilot with [n] participants
> who were chosen because they were available, and the Punong Barangay accepted it in a signed approval letter
> (Appendix G). The results cannot be generalized to all residents or all barangays, and a larger evaluation is
> recommended.

## 5. Other places to change
- **Abstract (p. v):** after the sentence about the tests add: "In a pilot evaluation, [n] users rated the system
  [overall mean] out of 5 ([interpretation])." Keep "The barangay accepted the system (Appendix G)."
- **Conclusion:** add one sentence in the last paragraph: "[n] users in a pilot evaluation rated the system
  [interpretation] ([overall mean])."
- **Recommendations item 4:** change "A later study should ask more officials..." to "A larger evaluation than this
  pilot should ask more officials, Barangay Health Workers and residents..."
- **Appendix C (transcript):** add C-2 the interview guides and C-3 the consent notice (a blank copy; keep the signed sheets).
- **New Appendix K, Evaluation Tools and Results:** the blank questionnaire and the task checklists, then a summary
  of the observer sheets (no names). The signed approval letter stays in Appendix G. Keep the signed consent sheets
  and the filled forms in a folder in case the panel asks. Add Appendix K to the List of Appendices and the Table of
  Contents.
- **Interview findings:** add a short table in Results or in the Project Context that links each problem to what the
  people said ([n] of [N] said ...). Use only what they actually said.

## 6. If the numbers come out low
Report them. Then write which characteristic was low, what the users said (from the comment lines), and what
you changed or will change. Do not edit a rating, drop a low respondent, or ask someone to rate again.
