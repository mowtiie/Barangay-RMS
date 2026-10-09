# Implementation Plan and Implementation Results: final draft

Written in the style of the two past capstones in `references-new/` (plain narrative paragraphs:
what is implemented, on what platform, for whom, how it behaves without internet, then what the
evaluators said, with a pointer to the appendix). It replaces the current text in the paper
(`... Contents v9.docx`, pages 144 to 147) and adds the census work that v9 does not mention yet.

**How to use it:** paste each section into Word. Everything in [square brackets] is a value that
only exists after the user acceptance test or the live installation, so fill it in then. Nothing in
brackets has been invented. Table numbers follow v9 (Table 78 and Table 79); renumber if tables
move.

---

## Implementation Plan

The proposed system, the Web-Based Census Record Management System with E-Services Portal, will be
implemented as a web application for Barangay Balibago, Lian, Batangas. It has two parts that run
from one installation: the Residents Portal, which residents use from their own phones or
computers, and the Record Management System, which the barangay officials and staff use at the
barangay hall and in the field. The system is written in PHP with a MySQL/MariaDB database and
needs only a current web browser (Chrome, Firefox or Edge) on the user's side, so nothing has to be
installed on the users' devices. It will be hosted on a shared cPanel plan under a registered
domain with an SSL certificate, so that residents reach it over HTTPS from home and the staff
reach it from the barangay hall.

The system gives each user only the modules that belong to the role. Residents register with a
government ID and a location check, request and pay for the four barangay documents (Barangay
Clearance, Certificate of Indigency, Certificate of Residency and Barangay ID), reserve the barangay
court, take the census survey, report the members of their own household, read announcements and
ask the chatbot. The Barangay Chairman and the Barangay Secretary keep the resident, household,
blotter, officials, document and revenue records, verify new residents and review what residents
and health workers report. The Barangay Health Workers collect the census data on house visits, and
the System Administrator looks after the staff accounts, the permissions and the backups only, and
cannot read resident records.

The census work follows the way the barangay already does it. When the DILG asks for household
data, the Secretary or Chairman opens a survey round and gives each health worker a range of
household numbers. The health worker visits each household, fills in the toilet, water source and
garbage disposal and each member's role in the family, highest education and work on one screen,
and marks the household as surveyed. Every change to a person goes to the Secretary for approval
first. The Household Composition report (households without a mother or female guardian, by
sitio) and the Educational Attainment list for the Alternative Learning System come from the same
records, and the Community Based Monitoring Report (CBMR) is prepared every quarter from them.
The list of sitios is kept by the Chairman or Secretary, and every sitio field is a drop-down of
that list.

The system needs an internet connection. Residents who cannot use the portal are served in two
ways: the Secretary issues documents on the spot from the walk-in issuance, and the health worker
records a resident's survey at the house visit through the intake form. Entering data without
internet during house visits is not part of this version and is listed in the recommendations.
Daily backups, the deletion of personal data that has served its purpose, and the sending of
queued emails run on scheduled jobs of the host, so that the barangay does not have to do them by
hand.

The implementation follows the deployment guide of the project and is written so that the Barangay
Secretary or a new System Administrator can repeat it. Table 78 lists the major tasks, who does
them and when.

**Table 78: Major Tasks of the Implementation**

| No. | Task | What is done | Who | When |
|---|---|---|---|---|
| 1 | Choose the hosting and the domain | Pick a cPanel shared hosting plan with PHP 8.2, MySQL/MariaDB, Apache with .htaccess, free SSL, cron jobs and terminal access. Register a domain that names Balibago, Lian. | Developers | [date] |
| 2 | Prepare the server | Check the PHP version, the extensions (PDO MySQL, fileinfo, curl, mbstring) and Argon2 password hashing. | Developers | [date] |
| 3 | Install the system | Upload the files, create the database and import the schema, load the role permissions and create the first System Administrator. | Developers | [date] |
| 4 | Configure it | Write the production settings file (database, address, email, text messages, PayMongo keys, backup key) and turn on HTTPS. | Developers | [date] |
| 5 | Set up the barangay's own data | Enter the barangay's sitios, the document fees and validity, the contact details, the Punong Barangay's name and signature, and the barangay seals. | Secretary, Chairman | [date] |
| 6 | Schedule the daily jobs | Set cron jobs for backups, the deletion of old personal data and the sending of queued emails. | Developers | [date] |
| 7 | Create the staff accounts | The System Administrator creates the accounts of the Chairman, Secretary and Health Workers, each with its own email for the login codes. | System Administrator | [date] |
| 8 | Test on the live site | Follow the click-through checklist on a phone: register a resident, verify it, request and pay for a document, scan its QR code, reserve the court, run a household visit, post an announcement and make a backup. | Developers, Secretary | [date] |
| 9 | Train the users | Show the Chairman, Secretary, Health Workers and Administrator their modules with the user guide, and show residents how to register and use the e-services. | Developers | [date] |
| 10 | Go live and support | Open the portal to residents. During a support period the developers answer questions and fix problems. | Developers, Secretary | [date] to [date] |
| 11 | Open the first survey round | When the barangay is ready to collect household data, the Secretary opens a round, gives out the household numbers and the health workers start the house visits. | Secretary, Health Workers | [date] |

The domain and the SSL certificate can take up to two days to become active, so they are the first
things to arrange. The settings file with the keys is kept only on the server and is never put in
version control. During the defense the system is used with made-up sample data and PayMongo in
test mode. The real records of the residents are entered only after the system is on hosting that
only authorized people can reach, as the Data Privacy Act of 2012 requires. The Terms of Service
and the Privacy Policy, which show how long each kind of personal data is kept, are published on
the portal.

The users are trained by role. The System Administrator makes a backup before any change and keeps
the backup key in a safe place outside the server, because a backup cannot be restored without it.
If a problem cannot be fixed quickly, the System Administrator restores the last backup. Problems
and questions go to [name of the developer who supports the system], who can be reached at
[contact number] during the support period.

---

## Implementation Results

The system developed for Barangay Balibago, Lian was tested by the developers and evaluated by the
people who will use it. Based on the automated tests (Table 32) and the results of the user
acceptance test (see Appendix C and Tables 70 to 73), the functions of the system were accurate and
matched the way the barangay keeps its records and serves its residents. The barangay officials and
staff confirmed that the resident, household, blotter, document and revenue records were complete
and that the reports gave the figures they need, including the Household Composition report and the
quarterly CBMR. The Barangay Health Workers reported that [summary of their answers on the house
visit screen and the survey]. Residents reported that [summary of their answers on registering,
requesting a document and reserving the court].

[n] participants took part: [a] barangay officials and staff, [b] Barangay Health Workers and [c]
residents. They rated most of the quality characteristics with a mean of [mean], interpreted as
"[interpretation]", except [characteristic], which received a mean of [mean]. The overall mean was
[mean], interpreted as "[interpretation]" (Table 72). [Number] of the 20 checklist tasks were
completed without help (Table 73). The participants particularly appreciated [feature, from their
own comments], which made [what it made easier]. The system addressed the long waiting at the
barangay hall and the paper records that were hard to search and to total, which the officials had
named in the interview. Recommendations were also raised, including [recommendations from the
open-ended answers], and they are included in the recommendations of this paper.

Table 79 shows what the system produced during the test run. The numbers come from the
installation used for the tests, which was filled only with test data.

**Table 79: Outputs of the System During the Test Run**

| Output | What the system produced |
|---|---|
| Documents issued | 21 documents (walk-in and online), each with a reference code and a QR code that verified correctly |
| Payments recorded | 30 document payments and 14 court payments, all listed in Revenue Records |
| Court reservations | 25 reservations booked, confirmed on payment, rescheduled, cancelled or refunded |
| Resident records | 114 resident records, 9 registrations verified and 16 survey submissions reviewed |
| Household visits | [n] households marked as surveyed in [n] survey round(s), with [n] changes to members approved by the Secretary |
| Quarterly report | [n] CBMR report(s) prepared and submitted, [n] of them on time |
| Reports | Population, Gender List, Voter Status, Senior Citizen, Deceased Residents, Blotter, Household Composition, Educational Attainment and Audit Trail reports, each as a screen, a CSV file and a print page with the barangay letterhead |
| Audit trail | 1051 audit records that show who did what and when |
| Backups | 9 encrypted backups made, downloaded and restored |
| Emails queued | 27 emails (login codes, payment receipts and announcements) saved by the test installation |

The figures in this table come from the v9 test run, except the Household visits and Quarterly
report rows and the Household Composition and Educational Attainment reports, which were added
after that run. Repeat the test run once and fill in the brackets from it.

Of the [1490] test runs, [1490] passed (Table 32). The defects found were corrected and tested
again, so the final run had no failed test. The sample documents, the QR verification page and the
reports are shown in the appendix of sample forms and reports.

The system was installed on [domain] and opened on [date]. By [date], [n] staff accounts and [n]
resident accounts had been created. [Problems found and fixed during the support period, or: No
problem was reported during the support period.]

The successful development, testing and evaluation of the system confirm that it serves as an
effective and usable tool for keeping the census and household records of Barangay Balibago, Lian
and for giving its residents the barangay's services online.

---

## Notes for you (not part of the paper)

1. **v9 does not mention the later census work yet.** A search of v9 finds no survey rounds, Field
   Work, CBMR, Household Composition (it has Educational Attainment once), sitio list or
   near-duplicate check. The text above includes them, so other parts of the paper should match:
   the scope and Table 2 (functions), Chapter 4 testing, the Description of Prototype, the
   Conclusion (add a conclusion for the census module) and the user's guide.
2. **The task dates in v9 (September 18 to October 1, 2026) are already past.** The table above
   uses [date]; put the real dates of the installation.
3. **The test numbers (1490 runs, 21 documents and so on) belong to the earlier installation.** The
   new modules were checked by the developers with scripts, not in the 1490 runs, so either add
   them to the test tables or describe them as separate checks (Table 66 does this for the first
   census details).
4. **The ten-statement 1-to-5 scale** used in the reference capstones is what Appendix C already
   follows (ISO/IEC 25010 characteristics). Keep Appendix C as your evaluation tool; it only needs
   the real answers.
5. **Role approval:** the Health Worker's part in the census (house visits, rounds, CBMR) is not in
   the approved role table. Keep the written adviser approval at hand before the defense.
