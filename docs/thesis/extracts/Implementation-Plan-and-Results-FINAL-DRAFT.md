# Implementation Plan and Implementation Results: final draft

Same approach as the two past capstones in `references-new/`: a few short plain paragraphs, no
tables, no schedule. The Plan says what is implemented, for whom, on what platform and how it
behaves without internet. The Results say what the evaluators found and point to the appendix.
It replaces the current text in the paper (`... Contents v9.docx`, pages 144 to 147).

Everything in [square brackets] only exists after the user acceptance test or the live
installation, so fill it in then. Nothing in brackets has been invented. The two tables of v9
(Table 78 and Table 79) are gone: remove them from the List of Tables and renumber the tables
after them.

---

## Implementation Plan

The proposed system, the Web-Based Census Record Management System with E-Services Portal, will be
implemented as a web application for Barangay Balibago, Lian, Batangas, so that residents can use
the barangay's services online and the barangay can keep its census and household records. It runs
in a current web browser (Chrome, Firefox or Edge) on a phone or a computer, so nothing has to be
installed on the users' devices. It will be hosted on a shared cPanel plan under a registered
domain with an SSL certificate.

The system has two parts that run from one installation. The Residents Portal lets residents
register, request and pay for the four barangay documents, reserve the barangay court, take the
census survey, read announcements and ask the chatbot. The Record Management System lets the
Barangay Chairman and the Barangay Secretary keep the resident, household, blotter, officials,
document and revenue records, the Barangay Health Workers collect the household data and prepare
the quarterly report, and the System Administrator manage the accounts and the backups. Each user
sees only the modules of the role.

The system requires an internet connection. Residents who cannot use the portal are served through
the walk-in issuance of documents and the intake form of the health workers. Entering data without
internet during house visits is not part of this version and is listed in the recommendations.

---

## Implementation Results

The implementation of the system yielded positive results from the barangay officials, staff,
health workers and residents who evaluated it. The officials and staff confirmed that the records
were complete and that the reports gave the figures they need, including the household composition
report and the quarterly report. The health workers reported that [summary of their answers on the
house visit and the survey], and the residents reported that [summary of their answers on
registering, requesting a document and reserving the court]. [n] participants rated most of the
characteristics of the system with a mean of [mean], except [characteristic], which received a mean
of [mean], still indicating [interpretation] (see Appendix C and Tables 70 to 73). They particularly
appreciated [feature, from their own comments]. Recommendations were also raised, including
[recommendations from the open-ended answers], and they are included in the recommendations of this
paper. Overall, the feedback validated that the system supports the record keeping of the barangay
and gives its residents the barangay's services online.

The successful development and testing of the system confirm that it serves as an effective and
usable tool for Barangay Balibago, Lian. [1490] of [1490] automated test runs passed (Table 32), and
the system was installed on [domain] and opened on [date].

---

## Notes for you (not part of the paper)

1. **The Plan no longer has the rollout steps, dates, support contact, defense data note or the
   census flow.** The references have none of these. If your adviser wants them, the longer
   version with the task table (Table 78) and the output table (Table 79) is in git, commit
   `f7de65e`. The rollout steps are also in `docs/guides/DEPLOYMENT_GUIDE.md` and the census flow
   in `docs/guides/CENSUS_WORKFLOW.md`, and they fit better in the Description of Prototype.
2. **The output counts** (documents issued, payments and so on) belong to Chapter 4, where the
   test tables already are. Add the new modules (survey rounds, house visits, quarterly report,
   the two new reports) to those tables.
3. **v9 does not mention the later census work yet.** The scope and Table 2, Chapter 4, the
   Description of Prototype, the Conclusion and the user's guide should match.
4. **Appendix C** is your evaluation tool; like Appendix H in the references, it only needs the
   real answers.
