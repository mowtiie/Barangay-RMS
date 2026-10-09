# Capstone Paper: To-Do

Paper: `Web-Based-Census-Record-Management-with-E-Services-Portal.docx` (this
folder; Word/PDF files are git-ignored, see README.md).
Tick a box when done. Details for the paper-vs-system items are in
`PAPER_VS_SYSTEM.md`. Last updated 2026-10-07.

## Done so far (the `...-revised.docx` copy was replaced on 2026-10-08 by `EDITED - Claude changes v3.docx`)

Open the revised copy in Word, then Review > Track Changes: review each
change (Accept / Reject) and answer the 7 comments. The original is untouched.

- [x] Typos: "bargain", "Abouts", "purok" -> "sitio", and the dictionary slips
      in the contents lines (`civi_status`, `precint_no`, `Iname`,
      `ate_added`, `vaccinations_status`, `created_date_created`).
- [x] Technical Background and Resources: SQL Server / SSMS replaced by
      MySQL/MariaDB with phpMyAdmin; PHP, PHPMailer, Semaphore SMS and
      OpenStreetMap/Leaflet added; "cloud storage" and "dedicated web server"
      replaced by protected upload folders and shared hosting with SSL.
- [x] Four documents (Services scope, 1.1.1, requirements analysis);
      Certificate to File Action removed.
- [x] Roles: BHW added to the security objective and the requirements analysis;
      backup is the Administrator's; Administrator described as IT-only;
      BHW text says sitio and household entry.
- [x] Activity Logs -> Audit Trail (Utilities text, "2 modules", component
      list). Backup and Restore keeps the paper's number 2.8.2, which matches
      Figure 5 (the system itself numbers it 2.8.3).
- [x] Household and Revenue split into two scope modules (Revenue now also
      mentions court reservations).
- [x] Reference audit (`REFERENCE_AUDIT.md`): "Nagesh" -> "Badu" in the text,
      "Devvelopment" fixed, and 10 comments on citations that could not be
      confirmed.
- [ ] Open each citation marked "could not confirm" in `REFERENCE_AUDIT.md`
      (Khatun/Fatema, Tejwok/Simon, Bithay, Gas & Regla, Luna & Reyes,
      World Bank 2023, Palana, Spinellis, Mustafeez, ITU Online, and
      Freiberger which was not checked) and fix or remove it; add the
      confirmed ones that are missing from the list (UN E-Government Survey
      2022; draft entries are in the audit).
- [x] Data dictionaries: all 31 tables are in the manuscript (Tables 1 to 31, paper layout).
- [x] First batch of diagrams drafted as editable draw.io files in `diagrams/` (9 entity diagrams,
      the context diagram, Figures 23 and 26). Open them in diagrams.net, check, export as PNG.
- [x] Second batch drafted (20 files: Figures 14-17 ERDs, four new ERDs, Figures 19-22, 24, 25, 27 and
      five new flow diagrams). Check them in diagrams.net; arrows and labels may need nudging.
- [x] Full ERD drafted from the live database: `diagrams/Full-ERD-All-Tables.drawio` (31 tables, 48 relationships).
      Open in diagrams.net, spread the boxes so the lines do not cross, export as PNG for the appendix.
- [x] LGUSS-BIMS paragraph written (Related Literature).
- [ ] Still to do by hand in Word: update the table of contents (right-click >
      Update Field), re-check the hierarchy diagrams (Figures 1 to 5) and the
      "15th week of February" comment, then answer the 7 comments.
- [ ] The tracked changes leave the paper's other sections unchanged: see the
      rest of this list.

## A. Get from outside the project (blocks some edits)

- [ ] The barangay's actual census form (RBI Form A / Form B), then compare it
      with `docs/plans/CENSUS_FIELDS_PLAN.md` and settle the field list.
- [ ] More interviews. The paper rests on one (the Barangay Captain). Add the
      **Secretary**, the **BHW president**, the **treasurer**, and a few
      **residents** (court reservation, chatbot, online requests, survey).
- [ ] Adviser sign-offs (every item flagged "confirm with adviser" in
      `CLAUDE.md` and `docs/DATABASE_SCHEMA.sql`; list them in one email):
  - [ ] Administrator is IT-only (not a super-user).
  - [ ] No staff review for documents; no staff approval for court reservations.
  - [ ] Four documents (Certificate to File Action removed).
  - [ ] Activity Logs withdrawn; Audit Trail report instead.
  - [ ] BHW can view/add/edit households.
  - [ ] New tables and columns not in the approved dictionary.
- [ ] Answer "how do PayMongo payments reach the barangay's bank account, and
      does that fit how the barangay handles money?" (the captain said they
      use checks and hold no cash).
- [ ] Decide how to handle **VAWC / minors' blotters** (the captain said even
      he can't read them; the system lets the Chairman and Secretary).
- [ ] If the resource person is related to a proponent, state it in the paper.
- [ ] Research the DILG **LGUSS-BIMS** (already in the references, never
      discussed) and write how this system differs.

## B. Edit the paper (by section)

Use tracked changes on a copy. See `PAPER_VS_SYSTEM.md` for the exact
differences.

**Front matter**
- [ ] Update the table of contents (headings and page numbers).
- [x] (v8) Final paper: title page and endorsement now say Oral Defense and NAME OF PROPONENTS, as in Manuscript.docx (tracked changes). Still to confirm: the real date of the Oral Defense on the page after the endorsement form (now "December, 2026").
- [x] (v9) Template fixes from Manuscript.docx: Figures list before Tables list plus a new List of Notations; the Table of Contents now lists the front pages; Project Context is a sub-heading; "Design of Software, System, Product, and/or Processes"; appendices re-lettered (Letter A-2, Transcript A-3, Sample Input/Output D, User's Guide E placeholder, Vitae F); body paragraphs no longer indented; references alphabetized, APA, hanging indent, double spaced, italic titles, "Retrieved from". Still open: write Appendix E (User's Guide), Requirements Analysis + Requirements Documentation (storyboard), Fatema initials, Date of Oral Defense.
      (title page, endorsement form, approval sheet).

**Chapter 1: Introduction**
- [ ] Project Context: back each problem with the interview, or soften those
      the interview doesn't support (data loss, privacy, court conflicts,
      chatbot).
- [ ] Add the missing sources cited in the text: UN E-Government Survey (2022),
      World Bank (2023), Luna & Reyes (2024).
- [x] Objectives updated to the built system (security, backup, court, e-services, reports) in the revised copy.
- [x] Scope and Limitations updated in the revised copy (document request and tracker, survey, court,
      announcements, registration, login, user roles, records, Deceased Residents Report, one
      "Additional Features" block, new limitations: offline, test payments / hosting).
      Still open: the vaccinated / unemployed reports (you will build them; then add them to the
      reports list and the report descriptions).

**Chapter 1: Review of Related Literature**
- [ ] Fix citation names so the text and reference list match (Khatun / Fatema,
      Tejwok / Simon, Nagesh / Badu).
- [x] LGUSS-BIMS and RA 10173 added to the Related Literature (with a synthesis line and three reference entries; `[date retrieved]` and a BIMS feature-list check are left in brackets).
- [ ] Still open: confirm each name mismatch by opening the links (Khatun/Fatema, Tejwok/Simon) and the unconfirmed sources in `REFERENCE_AUDIT.md`.

**Chapter 2: Methodology**
- [x] Technical Background and Resources: past tense, plus new Resources entries for PHP/HTML/CSS/JS,
      PHPMailer, Semaphore SMS, OpenStreetMap/Leaflet (comment: they still need cited sources).
- [x] Calendar of Activities: development, testing and deployment entries added with [bracketed] dates to fill in.
- [x] Requirements Analysis and Definition: roles (incl. BHW), Administrator scope, module descriptions updated.
- [x] Hierarchy diagrams (Figures 1 to 5 + a new Reports figure) drawn as draw.io files in `diagrams/`; the text
      under them is updated in the revised copy. Still to do: replace the five pictures, insert the Reports picture
      (caption is "Figure 5A" for now), and renumber every figure caption once all the new figures are placed.
- [ ] Decide where the staff-side Announcements, Court Reservations and Survey Review sit in the Record Management
      System tree (they are not in Figures 1 / 4; they have no module number in the spec).
- [x] RAD section: four phases rewritten from the commit history (comment 19: confirm events, fill in [dates] and other interviews).
- [ ] Add data gathering and sampling (who was interviewed, how, when).

**Design**
- [x] Design section text in the revised copy: descriptions under every entity diagram, ERD and flow diagram
      rewritten to match the redrawn diagrams; 18 new figures (Figures 15, 16, 21-25, 36-40 and the Reports
      figure 5) added with `[Insert the picture here: ...]` lines; every caption renumbered (now Figures 1 to 40);
      Figure 16's old problem (Administrator reading residents) is gone because it now shows Barangay Staff.
- [x] Data dictionaries: the 10 old tables are shown as deleted and the 31 new ones inserted (tracked changes).
- [ ] Replace the pictures in Word and delete each `[Insert the picture here: ...]` line (see the figure map in
      `diagrams/README.md`).
- [ ] Source of truth for the dictionary: `docs/DATABASE_SCHEMA.sql`.

**Back matter**
- [ ] References: add the missing ones (see above), keep dates retrieved.
- [ ] Appendices: refresh the sample forms and reports with real screenshots;
      keep personal contact details out of anything public.

## C. System items the paper claims but the system lacks (decide: build or reword)

- [ ] Vaccinated / unvaccinated and unemployed reports (promised in the
      problem statement and benefits; no such report exists).
- [ ] "Personal information sheet" printed per resident (Resident Records, 2.2).
- [ ] Educational attainment field (in the paper's ERD, not in the system).
- [ ] PWD / sector flags (the captain said PWD and senior lists are kept by
      separate association presidents).
- [ ] A treasurer role (the captain said the treasurer usually issues clearances).
- [ ] Confidential handling of VAWC / minors' blotters.

## D. Evidence for a final paper

- [ ] Run the manual click-through in `docs/testing/REGRESSION_CHECKLIST.md` and keep
      the results (screenshots, dates, who tested).
- [ ] Software quality evaluation (the paper cites ISO 25010): build the
      questionnaire, pick evaluators (staff, BHW, residents), run it, tabulate.
- [ ] User acceptance testing with real barangay staff.
- [ ] Security section: summarize `docs/testing/SQLI_AUDIT.md` and the security audit,
      the OTP, lockout and role design, and the RA 10173 measures.
- [ ] Deployment evidence (domain, SSL, hosting) from `docs/guides/DEPLOYMENT_GUIDE.md`.
- [ ] Screenshots of every module, light and dark, desktop and phone.

## E. Defense prep

- [ ] One-page answers for the likely questions: split staff/resident login,
      Administrator is not a super-user, why no staff review online, how
      residents who can't use the portal are covered (BHW intake, walk-in),
      payment flow, data privacy and retention, SMS cost, offline use, how this
      differs from DILG BIMS.
- [ ] A demo script and a clean demo database (`scripts/seed/seed-demo-data.php`).
- [ ] Decide on the offline census entry (build, or describe as future work).


## Coordinator's remaining list (2026-10-08)

Filled in `Web-Based Census Record Management with E-Services Portal EDITED - Claude changes v3.docx` (v1 and v2 were deleted; tracked
changes by "Claude", 10 new comments; your `EDITED.docx` is untouched). Review it in Word, then accept or
reject, and use it as the working copy.

- [x] Acknowledgement (generic sentences; rewrite them in your words)
- [x] Abstract (about 250 words; one bracketed sentence waits for the user acceptance results)
- [x] Module Testing: Tables 33 to 67, real results of 1,490 automated runs (all passed after five defects were fixed)
- [x] Integration Testing: Table 68, six scenarios
- [ ] User Acceptance Testing: method, scale and blank result tables (Tables 69 to 72) are in Chapter 4 of
      `... Main - Contents v5.docx` (tracked insertions, 2026-10-08; they were missing from the earlier file);
      questionnaire and task checklist are in Appendix C. Needs real users: fill the yellow `[ ]` cells after the
      demonstration. Description of Prototype is also written there (Tables 73 to 76; old Tables 73/74 are now 77/78).
- [x] Table of contents, List of Tables and List of Figures are Word fields in the v4 file (page numbers filled by Word).
      Captions use the "Table Caption" / "Figure Caption" styles; Figure 6 now says Revenue Records, Figure 20 has its colon.
- [x] Relevant Source Code: Appendix B (11 processes + Resident Records module)
- [x] User acceptance letter: `User-Acceptance-Letter.docx` (fill the yellow brackets; the Punong Barangay signs
      after the demonstration)
- [x] Implementation Plan (dates and support contact left in brackets)
- [x] Implementation Results (test installation numbers; add the live-site results later)
- [ ] Not asked, still template text: Description of Prototype, Development, Conclusion.
- [ ] Review and commit the five code fixes found by the tests (officials, users, walk-in, fees, chatbot) and the
      `docs/thesis/testing/` scripts. Do NOT commit `docs/thesis/references/` (photos of another group's thesis).


## Update 2026-10-08 (late): working file is `... Main - Contents v5.docx`

- [x] Citations swept (see `REFERENCE_AUDIT.md` section 7): Tejwok, Bithay, Gas & Regla confirmed and fixed; ITU Online, Spinellis, Palana replaced; World Bank and Luna & Reyes claims deleted.
- [ ] Still open: Khatun/Fatema surname, Freiberger source, Mustafeez author, Gas & Regla 4.25 figure, check the Palana-to-PayMongo swap.
- [x] Development section pasted (tracked); appendix letters fixed to A to G (Letter D, Transcript E, Sample F, Vitae G); six resolved citation comments deleted.
- [x] Appendix B checked against the repo: every code line matches the current files; no keys or passwords. Comments are still in the code (about 170 lines, mostly B.1, B.3, B.12); the comment-free copies are in `docs/thesis/source-code/`.
- [ ] Decide: replace the commented code in Appendix B with the comment-free copies?

- [x] (v5) Appendix B is comment-free (180 comment lines and 3 trailing comments removed, tracked); the code still matches the repo. Project Context problems softened and tied to the interview (tracked). The support contact names a developer (no pronoun). Phase 4 now matches Table 77 (training Sep 26, live Sep 27, support to Oct 1, UAT Oct 8).
- Start date stays June (git history starts 26 August; be ready to explain).

- [x] (v7) Census fields and the two new reports are in the paper: Table 2 (6 new rows), new Table 66 (manual testing, 14 functions / 20 tries, not part of the 1490 automated runs; later tables are now 67 to 79), Scope, Reports hierarchy (9 reports), Resident description, Recommendations (vaccination/unemployed bullet removed), Appendix B.12 (controller excerpt). Diagram sources updated: Fig07-Entity-Resident (+6 attributes), New-Hierarchy-Reports (+2 boxes), Full-ERD (54 more columns); re-export the PNGs. Comment-free source copies refreshed.
- [x] (v7, re-saved) Wording for the Abstract, Conclusion 9 and the Implementation Results note is pasted as tracked changes with yellow placeholders ([n], [mean], [interpretation], domain, dates). Fill them only after the user test and the live-site run.
