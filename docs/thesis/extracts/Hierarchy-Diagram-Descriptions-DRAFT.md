# Hierarchical diagram descriptions (draft)

One description per hierarchy figure (Figures 1 to 6), in the style of the other diagram descriptions:
"The figure above displays ...", then each box in turn. Module numbers are those in
`docs/thesis/diagrams/` (the staff menu order: Requests 2.1, Census 2.2, Records 2.3, Reports 2.4,
Settings 2.5, Utilities 2.6). They do not match `docs/MODULE_SPEC.md` (for example CBMR is 2.5.2 there and
2.4.3 here). Figures 1 to 4 and 6 are `Fig01` to `Fig05`; Figure 5 is `New-Hierarchy-Reports`.

Items that are not in the approved proposal are marked *(new, confirm with the adviser)*.

---

**Figure 1: Hierarchical Diagram of the Web Based Census Record Management System with E-Services Portal**

The figure above displays the two subsystems of the system. The **Residents Portal (1.0)** is the public
side, used by residents, and has four modules: Services (1.1), Chatbot (1.2), Announcements (1.3) and
About (1.4). The **Record Management System (2.0)** is the staff side and has six groups, in the order of
the staff menu: Requests (2.1), Census (2.2), Records (2.3), Reports (2.4), Settings (2.5) and Utilities
(2.6). A staff member sees only the groups and modules that the role allows.

**Figure 2: Hierarchical Diagram of the Residents Portal**

The figure above displays the modules of the Residents Portal (1.0). **Services (1.1)** holds the four
e-services. **Chatbot (1.2)** answers common questions about the barangay and its services by keyword.
**Announcements (1.3)** shows the barangay's posted announcements to residents. **About (1.4)** shows the
barangay's contact details and its Privacy Policy and Terms.

**Figure 3: Hierarchical Diagram of Services**

The figure above displays the e-services under Services (1.1). **Document Request (1.1.1)** lets a
verified resident request one of the four documents (Barangay Clearance, Certificate of Indigency,
Certificate of Residency and Barangay ID), paying online through PayMongo when the document has a fee.
**Request Tracker (1.1.2)** lets the resident see the status of the requests already filed and download
the issued document. **Census (1.1.3)** is the online census form that the resident fills in for the
household. **Court Reservation (1.1.4)** lets the resident pick a date and time slot for the barangay
court and pay the reservation fee.

**Figure 4: Hierarchical Diagram of the Record Management System**

The figure above displays the six groups of the Record Management System (2.0) and the modules in each.
Reports (2.4) is shown in Figure 5, and Settings (2.5) and Utilities (2.6) are shown in Figure 6.

*Requests (2.1)* holds the resident e-services as seen by staff.
- **Announcements (2.1.1)**: staff post, edit and archive the announcements residents see in the portal.
- **Court Reservations (2.1.2)**: staff view the reservations, cancel or reschedule one, block dates, and track
  refunds that are paid back manually.
- **Document Requests (2.1.3)**: staff issue a document to a walk-in on the spot, see the issued documents
  (online and walk-in), and revoke one when needed.
  - **Payment Acknowledgements (2.1.3.1)**: staff view the electronic payment acknowledgements sent to
    residents who paid online.

*Census (2.2)* holds the census work.
- **Census Review (2.2.1)**: staff review each census submission, check it for duplicates, and verify and
  merge it into the resident and household records.
- **Census Rounds (2.2.2)**: a round is the period in which households are counted. The Chairman schedules
  it, Barangay Health Workers mark each household counted, and the Chairman or the Head BHW closes it.
- **Sitio Health Workers (2.2.3)**: each sitio has one Barangay Health Worker. The Head BHW assigns them
  and the Chairman names the Head BHW. *(new, confirm with the adviser)*

*Records (2.3)* holds the barangay's record files.
- **Blotter Records (2.3.1)**: complaints between residents, with the parties, the reason, the details and
  the status.
- **Dispute Records (2.3.2)**: disputes settled without becoming a full blotter, kept in the same format as
  blotters. *(new, confirm with the adviser)*
- **Households (2.3.3)**: the household list with its members and sitio. Barangay Health Workers can view,
  add and edit households of their sitio.
- **Barangay Employee Records (2.3.4)**: the barangay's officials and staff. Chairman only.
- **Resident Verification (2.3.5)**: the queue of new resident registrations. Staff check the government ID
  and the location, then approve or reject.
- **Residents (2.3.6)**: the resident master list (add, edit, archive, and mark a resident deceased or moved
  out).
- **Revenue (2.3.7)**: the transactions tied to document fees and court reservation payments.

**Figure 5: Hierarchical Diagram of Reports**

The figure above displays the twelve reports under Reports (2.4). Each report has filters, can be sorted,
and can be exported to CSV or printed or saved as PDF with a header showing who generated it and when.
Every export is written to the audit log.

- **Audit Trail Report (2.4.1)**: the log of actions taken in the system (logins, changes, document
  releases), filterable by user and date. Chairman and System Administrator only.
- **Blotter Report (2.4.2)**: the blotters with complainant, complainee, description, status and date filed.
- **CBMR Report (2.4.3)**: the Community Based Monitoring Report, one per calendar quarter for the whole
  barangay. Counts come from the records and the health totals are typed in by the Barangay Health Worker
  (totals only, no person is named). A report is a draft until it is submitted. *(new, confirm with the adviser)*
- **Deceased Residents Report (2.4.4)**: residents marked deceased, with date, place and cause of death.
- **Educational Attainment Report (2.4.5)**: residents with their highest educational attainment, the list
  the barangay gives to the Alternative Learning System. *(new, confirm with the adviser)*
- **Employment Report (2.4.6)**: residents by employment status, with a count for each status.
- **Gender List Report (2.4.7)**: residents filtered by gender.
- **Household Composition Report (2.4.8)**: counts of households by family make-up (for example without a
  mother or female guardian), by sitio or household by household. *(new, confirm with the adviser)*
- **Population Report (2.4.9)**: the full resident list with demographics.
- **Senior Citizen Report (2.4.10)**: residents who are seniors, with demographics.
- **Vaccination Report (2.4.11)**: residents by vaccination status (vaccinated, partially vaccinated, not
  vaccinated, not recorded), with a count for each.
- **Voter Status Report (2.4.12)**: residents filtered as voters or non-voters.

**Figure 6: Hierarchical Diagram of Settings and Utilities**

The figure above displays the modules of Settings (2.5) and Utilities (2.6).

*Settings (2.5)* holds values that were fixed in the code and that staff can now change.
- **Barangay Information (2.5.1)**: the contact details shown to the public, the court booking window, the
  letterhead seals, and the Punong Barangay's name and signature.
- **Blotter Reasons (2.5.2)**: the predefined reasons used when recording a blotter. *(new, confirm with the adviser)*
- **Data Retention (2.5.3)**: how long personal data is kept before it is erased. Chairman only.
- **Document Purposes (2.5.4)**: the predefined purposes a resident can choose when requesting a document.
- **Fees and Validity (2.5.5)**: the fee of each of the four documents and of the court reservation, and how
  long each document stays valid. Chairman only.
- **Sitios (2.5.6)**: the list of the barangay's sitios, which every sitio field in the system chooses from.
  *(new, confirm with the adviser)*

*Utilities (2.6)* is for the System Administrator, who is an IT role and does not see resident records.
- **Backup and Restore (2.6.1)**: saves a copy of the database and restores from a saved copy. Each backup is
  logged.
- **Role Permissions (2.6.2)**: a matrix in which the System Administrator sets what each staff role may do in
  each module, and turns the resident e-services on or off.
- **Staff Accounts (2.6.3)**: the System Administrator adds, edits and archives staff accounts, using
  temporary passwords that the staff member replaces at first login.
- **Downtime Copy (2.6.4)**: a read-only copy of the system on a laptop, for the barangay hall when the
  internet is down. Nothing recorded there reaches the live system. *(new, confirm with the adviser)*
