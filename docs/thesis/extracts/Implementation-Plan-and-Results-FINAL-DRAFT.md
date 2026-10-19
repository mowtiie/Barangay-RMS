# Implementation Plan and Implementation Results: final draft

Same approach as the two past capstones in `references-new/`: a few short plain paragraphs, no
tables, no schedule. The Plan says what is implemented, for whom, on what platform and how it
behaves without internet. The Results say what the evaluators found and point to the appendix.
It replaces the current text in the paper (`... Contents v9.docx`, pages 144 to 147).

The Results follow the school guide: the outputs of the implementation phase and the grounds for improving the
system. Every figure comes from the last test run (`testing/results.json`, 18 October 2026) and the git history. The
user acceptance test is not part of this text; add it only when the real answers exist (`uat/`).

---

## Implementation Plan

The proposed system, the Web-Based Census Record Management System with E-Services Portal, will be implemented as a web application for Barangay Balibago, Lian, Batangas, so that residents can use the barangay's services online and the barangay can keep its census and household records. It runs in a current web browser (Chrome, Firefox or Edge) on a phone or a computer, so nothing has to be installed on the users' devices. It will be hosted on a shared cPanel plan under a registered domain with an SSL certificate.

The system has two parts that run from one installation. The Residents Portal lets residents register, request and pay for the four barangay documents, reserve the barangay court, take the census, read announcements and ask the chatbot. The Record Management System lets the Barangay Chairman and the Barangay Secretary keep the resident, household, blotter, officials, document and revenue records, the Barangay Health Workers collect the household data and prepare the quarterly report, and the System Administrator manage the accounts and the backups. Each user sees only the modules of the role.

The system will be implemented in parallel with the existing manual processes of the barangay. It is not meant to replace the paper records or the walk-in service at the barangay hall, which stay in use. Residents may use the Residents Portal to request documents, reserve the court and answer the census survey, and they may still do these in person at the barangay hall, where the staff issue the documents on the spot through the walk-in issuance. The Barangay Chairman and the Barangay Secretary encode and keep the records in the Record Management System, while hard copies of documents are still generated and stored when necessary, and the necessary physical records are kept for backup and verification and for the administrative requirements of the barangay. The barangay therefore changes over gradually, and no process has to stop working while the staff and the residents learn the new system.

The system requires an internet connection. Residents who cannot use the portal are served through the walk-in issuance of documents and the intake form of the health workers. Entering data without internet during house visits is not part of this version and is listed in the recommendations.

---

## Implementation Results

The implementation of the system produced the following outputs. The system was installed on barangay-rms.online and opened on September 18, 2026, and the Punong Barangay signed an approval letter for its implementation (Appendix F). Before the opening, the developers ran the system through automated tests on a separate copy filled with mock data, so that no real record of the barangay was touched. The unit, integration and system tests ran 329 functions and scenarios 2097 times, and every run passed once the defects of the first run were corrected (Table 37). The unit tests covered 296 functions in 1894 runs, the integration tests followed six start-to-finish scenarios in 18 runs, and the system tests covered 25 functions in 180 runs: access control, security, performance, the payment webhook, and backup and restore.

The tests produced the working outputs of the system. Residents and staff created, searched, edited and archived the resident, household, blotter, dispute settlement and officials records. Online and walk-in documents were issued, each with a QR code that was verified, and the payments appeared in the revenue records. Court reservations were booked, paid, rescheduled, cancelled and refunded, and the slot was free again afterwards. The reports gave the same totals as the database, and they were exported as CSV files and printed. The census intake of the Barangay Health Workers was reviewed and merged by the Barangay Secretary, and the quarterly CBMR was counted and submitted. A backup was restored and every account could still log in. With about 3,000 residents on record, the main pages opened in 0.03 to 0.06 seconds on average, and the slowest took 0.08 seconds, well under the target of two seconds.

The first run also gave the grounds for improving the system, and five defects were found and corrected. The walk-in issuance form, the Barangay Employee Records and the Staff Accounts accepted names with digits and wrong contact numbers, so they now follow the same rules as the Resident Records, and the term years of the officials are checked. The document and court fees had no upper limit, so they are now limited to 10,000 pesos. The chatbot had no answer to the question whether a resident can pay by GCash, so a payments answer was added. The same tests also showed what they cannot cover. The real PayMongo checkout, the delivery of emails and text messages, the location check on a phone with GPS and the use of other browsers must still be checked on the live site, and the Barangay Health Workers still need an internet connection for the house visits. These were taken into the recommendations of this paper.

---

## Notes for you (not part of the paper)

1. **The Plan no longer has the rollout steps, dates, support contact, defense data note or the
   census flow.** The references have none of these. If your adviser wants them, the longer
   version with the task table (Table 78) and the output table (Table 79) is in git, commit
   `f7de65e`. The rollout steps are also in `docs/guides/DEPLOYMENT_GUIDE.md` and the census flow
   in `docs/guides/CENSUS_WORKFLOW.md`, and they fit better in the Description of Prototype.
2. **The output counts** (documents issued, payments and so on) belong to Chapter 4, where the
   test tables already are. Add the new modules (census rounds, house visits, quarterly report,
   the two new reports) to those tables.
3. **v9 does not mention the later census work yet.** The scope and Table 2, Chapter 4, the
   Description of Prototype, the Conclusion and the user's guide should match.
4. **Appendix C** is your evaluation tool; like Appendix H in the references, it only needs the
   real answers.
