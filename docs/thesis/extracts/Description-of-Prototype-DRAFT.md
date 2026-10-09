# Description of Prototype: screens of the system (draft)

Written in the style of the MoleculAR "Description of Prototype": one figure per screen, a short
sentence on what it shows, then each control named in bold with one line on what it does. The
control names are copied from the real pages, so they match what the panel will see on screen.

**Where it goes:** in `... Contents v9.docx`, under "Description of Prototype", after Table 77
("Main Parts of the Prototype"). It replaces the sentence that starts "The pages of the prototype
are shown in the appendix of sample forms and reports [add real screenshots ...]". The figure
numbers continue from Figure 41 (the last figure in v9); renumber if figures move.

**Pictures:** the real screenshots are in `docs/thesis/figures/` (one file per figure, named
`fig-NN-...jpg`; figures 59 to 63 have two views each, marked a and b). They were captured on
2026-10-10 from the seeded demo data, in a desktop browser at 1536 by 674 pixels, so they hold only
made-up names and `.invalid` emails. Insert each file in Word under its figure caption.

---

## Interfaces of the Prototype

The screens below are those of the prototype, first the Residents Portal and then the Record
Management System. Each user sees only the screens of the role.

## Residents Portal

**Figure 42: Resident Login Interface**

![Figure 42](../figures/fig-42-resident-login.jpg)

The figure above displays the login of a resident. On a phone it opens as a full page.

**Username or Email**: A text field where the resident types either the username or the email of the account.

**Password**: A field for the password. The characters are hidden, and a button shows them when needed.

**Forgot password?**: A link that starts the recovery of the password.

**Log In**: Checks the account. When login codes are turned on, a six-digit code is sent to the email of the resident and typed in a second step.

**Create an Account**: Takes a new resident to the registration page.

**Barangay staff? Sign in here**: A link to the separate staff login.

**Figure 43: Registration Interface**

![Figure 43](../figures/fig-43-registration.jpg)

The figure above displays the registration of a resident. The account stays inactive until the
Barangay Secretary verifies it.

**First Name, Middle Name and Last Name**: Fields for the name of the resident.

**Email and Contact Number**: Where the confirmation and the notices are sent.

**Username, Password and Confirm Password**: The login details. The two passwords must match.

**Government ID Type and Upload a Photo/Scan of Your ID**: The type of ID and its picture, which the Secretary checks.

**Verify My Location**: Reads the location of the phone and checks it against the boundary of Barangay Balibago, Lian. The resident confirms that the point shown on the map is near the home.

**Terms of Service and Privacy Policy**: Two windows that must be read to the end and accepted before the account can be created.

**Register**: Sends the registration for verification.

**Figure 44: Home and Services Interface**

![Figure 44](../figures/fig-44-home-services.jpg)

The figure above displays the home page, which lists the e-services as cards.

**Service cards**: Document Request, Court Reservation and the Survey. A visitor who is not logged in sees a "Login required" tag on each card.

**Temporarily unavailable**: A tag that replaces the link when the System Administrator has switched a service off.

**Announcements**: A link to the announcements of the barangay, which anyone can read.

**Register and Login**: Buttons at the top of the page.

**Figure 45: Document Request Interface**

![Figure 45](../figures/fig-45-document-request.jpg)

The figure above displays the request of a barangay document. The Request a Document tab holds the form.

**Document**: The choice of Barangay Clearance, Certificate of Indigency, Certificate of Residency or Barangay ID, with its fee and how long it stays valid.

**Purpose**: A list of purposes. When "Other" is chosen, the resident types the purpose.

**Contact person and Their phone number**: The person to contact in an emergency, which is printed on the document.

**Get Document / Continue to payment**: A free document is issued at once. A paid document opens the PayMongo checkout and is issued when the payment is confirmed.

**Figure 46: My Documents Interface**

![Figure 46](../figures/fig-46-my-documents.jpg)

The figure above displays the documents of the resident.

**Request a Document and My Documents**: Two tabs. The second shows how many documents are active.

**View details**: Opens a document with its reference code, its QR code and its validity.

**Print a copy and Download Document**: Open a numbered copy for printing or save it as a file. Each copy counts against the number of copies allowed for the document.

**Figure 47: Court Reservation Interface**

![Figure 47](../figures/fig-47-court-reservation.jpg)

The figure above displays the reservation of the barangay court.

**Calendar**: Shows the days that are free, booked or blocked. The resident selects a date.

**Start time and End time**: The hours of the reservation, within the opening hours of the court.

**Purpose**: What the court is used for.

**I agree to the reservation policy**: A box that must be ticked after reading the policy, which says that a reservation cannot be cancelled or refunded on request.

**Proceed to Payment**: Opens the PayMongo checkout. A paid reservation is confirmed without staff approval.

**My Reservations**: Lists the reservations of the resident with their status.

**Figure 48: Survey Interface**

![Figure 48](../figures/fig-48-survey.jpg)

The figure above displays the census survey, which is filled in by the resident.

**Personal details**: Name, date of birth, gender, civil status, religion, nationality, place of birth, occupation and contact number, filled in from the record of the resident.

**Sitio and House number**: The sitio is chosen from a list kept by the barangay.

**Employment status, Highest education reached, Role in the family and Which family in the house**: The census details of the barangay.

**Person with disability, Solo parent, Overseas Filipino worker and Out-of-school youth**: Boxes ticked when they apply.

**Voter status and Precinct number**: The voter details.

**Submit**: Sends the survey for review. It changes no record until the Secretary approves it. A waiting survey is updated and not duplicated when the resident saves again.

**Figure 49: My Household Interface**

![Figure 49](../figures/fig-49-my-household.jpg)

The figure above displays the page where the head of a household reports the members of the household.

**Form fields**: First name, Middle name, Last name, Date of birth, Gender, Civil status, Role in the family, Which family in the house, Occupation, Employment status, Highest education reached and Mobile number.

**Send for review**: Sends the report. A report about a new person or a change to a person already on record waits for the Secretary.

**Reports you have sent**: Lists each report as Pending, Approved or Declined, with the reason when it is declined.

**Figure 50: Announcements and Chatbot Interface**

![Figure 50](../figures/fig-50-announcements-chatbot.jpg)

The figure above displays the announcements and the chatbot.

**Announcement cards**: Each card has a title and an image. A click opens the full announcement.

**Notification bell**: Shows the announcements that the resident has not read yet.

**Chat button**: Opens the chatbot at the bottom right of every page.

**Chatbot**: A rule-based assistant that answers common questions about the documents, the court, the survey, the registration and the contact details of the barangay, and links to the right page.

## Record Management System

**Figure 51: Staff Login Interface**

![Figure 51](../figures/fig-51-staff-login.jpg)

The figure above displays the sign-in of the staff, which is separate from the login of residents.

**Username or Email and Password**: The login details of a staff account.

**Log In**: Checks the account and asks for the login code sent to the email of the staff member.

**Resident? Sign in to the portal**: A link back to the portal.

**Figure 52: Resident Records Interface**

![Figure 52](../figures/fig-52-resident-records.jpg)

The figure above displays the list of residents and the form to add or edit one.

**Search and Apply filters**: Find a resident by name and narrow the list by status and other filters.

**Column headings**: A click sorts the list.

**+ Add Resident**: Opens the form with the sections Personal Information, Contact Information, Address & Household, Civic & Health Records, and Employment, Education & Sectors.

**Edit**: Opens the record of the selected resident.

**Weed / change status**: Marks a resident as deceased or moved out. The record is kept but left out of the active lists and reports.

**Archive**: Hides a record without deleting it.

**Figure 53: Resident Verification Interface**

![Figure 53](../figures/fig-53-resident-verification.jpg)

The figure above displays the registrations that wait for the Secretary.

**Review**: Opens the details of an applicant, the government ID photo and a map that shows where the resident registered.

**Approve**: Activates the account so the resident can use the e-services.

**Reject and Rejection Reason**: Declines the registration. The reason is shown to the resident.

**Figure 54: Document Issuance Interface**

![Figure 54](../figures/fig-54-walkin-issuance.jpg)

The figure above displays the issuing of documents by staff.

**Search Resident Records**: Finds a resident on record, or the details are typed for a person who is not.

**Document, Purpose and Copies**: What is issued, why, and how many numbered copies.

**Amount collected and Paid by**: The fee collected. A fee can be waived with a reason.

**Issue & Print**: Issues the document on the spot, with its QR code, and records the payment in Revenue.

**Issued Documents**: Lists every document with its reference code, channel (walk-in or online), amount, date, validity and status, with filters. A document can be viewed, reprinted or revoked.

**Figure 55: Survey Review Interface**

![Figure 55](../figures/fig-55-survey-review.jpg)

The figure above displays the surveys and reports that wait for review.

**Submitted Via and Flag**: Show where a submission came from (online, health worker or household) and whether it may be a duplicate.

**Review**: Opens the submitted details next to the matching record. A note lists people on file or waiting whose name or birth date is similar.

**Genuinely new resident or Update to an existing resident**: The choice of the Secretary.

**Verify & Merge**: Adds or updates the resident record with the submitted details only.

**Reject**: Declines the submission with a reason, which the resident can read.

**Verify clean ones**: Approves, in one click, only the submissions that have no duplicate flag and no problem.

**Figure 56: Survey Rounds Interface**

![Figure 56](../figures/fig-56-survey-round.jpg)

The figure above displays the survey rounds, the household sweeps that the DILG asks for.

**Open a round**: A name, a start date and a target end date. Only one round is open at a time.

**Start field work and Round totals**: Open the visit list for the health workers and the totals of the round.

**Households**: Lists every household with its members, the sitio, whether a head and the roles are recorded, who covers it and when it was surveyed.

**Mark selected as surveyed and Remove mark**: Record which households are done.

**Close round**: Fixes the totals so that they cannot change when residents are edited later.

**Figure 57: Give Out Households Interface**

![Figure 57](../figures/fig-57-give-out-households.jpg)

The figure above displays how the households of a round are divided among the staff.

**Who**: The health worker, or the Secretary or Chairman.

**Sitio (optional)**: Limits the range to one sitio, for barangays whose household numbers start again in each sitio.

**From household no. and To household no.**: The range of household numbers, for example 1 to 50.

**Give out and Remove**: Add or remove a range. A range that overlaps another is refused.

**Progress and Nobody covers these households**: Show how many households each person has done and the households that no range covers yet.

**Figure 58: Field Work List Interface**

![Figure 58](../figures/fig-58-field-work-list.jpg)

The figure above displays the households that a health worker visits.

**Whose**: Mine, Everyone's or Nobody's yet.

**Show**: Still to visit, Done or All.

**Sitio / Purok and House number or address**: Narrow the list.

**Household cards**: Each card has the household number, the address, the number of members, who covers it and what is still missing, such as no head set.

**Visit**: Opens the household.

**Figure 59: Field Work Household Visit Interface**

![Figure 59](../figures/fig-59a-field-work-visit-checklist.jpg)

![Figure 59 (second view)](../figures/fig-59b-field-work-visit-members.jpg)

The figure above displays one household on one screen.

**Things left to fill in**: A checklist of what is missing, such as the head, the roles, the highest education and the facilities.

**Toilet, Water source and Garbage disposal**: The facilities of the household, saved at once.

**Member cards**: For each member, Role in the family, Which family, Highest education and Work. These changes go to the Secretary for approval.

**Add a member who is not listed**: Opens the intake form with the household already chosen.

**Save and Save and mark surveyed**: The second saves, marks the household as surveyed and opens the next one.

**Approve the changes that are ready**: Shown to the Secretary. Approves the changes of the visit in one click, except those that need a closer look.

**Figure 60: Quarterly Report (CBMR) Interface**

![Figure 60](../figures/fig-60a-cbmr-list.jpg)

![Figure 60 (second view)](../figures/fig-60b-cbmr-form.jpg)

The figure above displays the Community Based Monitoring Report, which is prepared every quarter.

**Start a report for and Start report**: Create the report of a quarter. A quarter cannot be started before it begins.

**Enter totals**: Opens the form. The lines for population, houses, families, age groups and facilities are counted from the household records. The health workers type the other totals from their logbook.

**N of 35 totals still need a number**: A counter that shows what is missing. A note under each box shows the total of the last quarter.

**Save draft**: Keeps the totals typed so far. If two people save the same draft, their changes are combined or the difference is shown.

**Submit report**: Locks the report and fixes the counted figures as of that day. It is marked late when sent after the due date.

**Reopen report**: Lets the Secretary or Chairman correct a submitted report, with a reason.

**Figure 61: Household Records Interface**

![Figure 61](../figures/fig-61a-household-records.jpg)

![Figure 61 (second view)](../figures/fig-61b-household-form.jpg)

The figure above displays the households.

**Search and filters**: By sitio, household size and status.

**Columns**: Household Number, Address, Sitio and Members.

**+ Add Household and Edit**: The form has the household number, the address, the sitio (a drop-down) and the toilet, water source and garbage disposal.

**Members**: Lists the people of the household.

**Archive**: Hides a household without deleting it.

**Figure 62: Reports Interface**

![Figure 62](../figures/fig-62a-household-composition-report.jpg)

![Figure 62 (second view)](../figures/fig-62b-educational-attainment-report.jpg)

The figure above displays two of the reports. The others are the Population, Gender List, Voter Status, Vaccination, Employment, Senior Citizen, Deceased Residents, Blotter and Audit Trail reports.

**Filters and Apply Filters**: Narrow the report, for example by sitio, age group or education.

**By sitio and Each household**: The two views of the Household Composition report, which counts the households without a mother or female guardian, with female or male children, and with a male companion, and shows the totals.

**Educational Attainment**: Lists each resident with the age, the highest education, the sitio and the contact number, for the Alternative Learning System office.

**Print / Save as PDF**: Prints the report with the barangay letterhead. Every export is recorded in the Audit Trail.

**Figure 63: Settings Interface**

![Figure 63](../figures/fig-63a-sitios.jpg)

![Figure 63 (second view)](../figures/fig-63b-fees-and-validity.jpg)

The figure above displays settings that the Chairman and the Secretary keep.

**Sitios**: The list of the sitios. **Add**, **Rename** and **Hide** change it, with the number of households and residents of each. Renaming a sitio updates every record that uses it.

**Fees & Validity**: The fee and how long each of the four documents stays valid, and the fee of the court.

**Barangay**: The contact details, the opening hours of the court, how far ahead residents can book, the days after a quarter ends to submit the CBMR, the Punong Barangay's signature and the letterhead seals.

**Save changes and Discard**: Apply or cancel the changes.

**Figure 64: Role Permissions Interface**

![Figure 64](../figures/fig-64-role-permissions.jpg)

The figure above displays what each staff role can do. Only the System Administrator opens it.

**Role columns and permission rows**: A switch for each action of each module, grouped as Records, Services, Revenue, Settings and Reports.

**Resident e-services**: Switches that turn the document request, the court reservation and the survey on or off for residents.

**Save changes, Discard changes and Reset to defaults**: Apply, cancel or restore the standard permissions. Every change is recorded in the Audit Trail.

**Figure 65: Backup and Restore Interface**

![Figure 65](../figures/fig-65-backup-restore.jpg)

The figure above displays the backup of the database, which only the System Administrator opens.

**Create Backup**: A choice of the key of the system or a passphrase typed for that backup, then **Backup Now**.

**Download**: Saves an encrypted backup file.

**Restore from Backup**: Accepts an encrypted backup file and, after a confirmation, **Restore Now** brings the data back to the state of the backup.

**Figure 66: Audit Trail Interface**

![Figure 66](../figures/fig-66-audit-trail.jpg)

The figure above displays the record of what users did, which the Chairman and the System Administrator read.

**Date/Time, Actor and Action Description**: Who did what and when. The text holds no personal details.

**Contains, Action, Actor Type, User, From Date and To Date**: Filters.

**Print / Save as PDF**: Prints the filtered trail.

**Figure 67: Staff Accounts Interface**

![Figure 67](../figures/fig-67-system-users.jpg)

The figure above displays the staff accounts, which the System Administrator keeps.

**Columns**: Name, Email, Username and Role.

**+ Add User, Edit and Archive**: Create a staff account with its role, change it, or hide it.

---

## Notes for you (not part of the paper)

1. **26 figures, 42 to 67.** The references use 17 and 41 pages, so this is in the same range. If
   it is too long, the last six (Settings, Permissions, Backup, Audit Trail, Staff Accounts and
   Household Records) can share a single figure or move to the user's guide.
2. **The screenshots are done** (31 files, 26 figures) and are in `docs/thesis/figures/`. Retake one
   if a screen changes; the accounts and click order are in `docs/guides/DEFENSE_DEMO_GUIDE.md`.
3. **Blotter, Officials, Revenue, Announcements (staff) and Court Reservations (staff) are not
   described here.** They are older modules already shown in the sample screens. Add a figure for
   each if the panel expects every module.
4. **v9 also says** "main parts of the prototype" in Table 77 without the census work. Add rows for
   the survey rounds, house visits, quarterly report and sitios there.
5. **Control names** were copied from the pages as built on 2026-10-10. If a label changes in the
   system, change it here too.
