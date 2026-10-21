# Description of Prototype: screens of the system (draft)

Written in the style of the MoleculAR "Description of Prototype": one figure per screen, a short
sentence on what it shows, then each control named in bold with one line on what it does. The
control names are copied from the real pages, so they match what the panel will see on screen.

**Where it goes:** in `... Contents v9.docx`, under "Description of Prototype", after Table 77
("Main Parts of the Prototype"). It replaces the sentence that starts "The pages of the prototype
are shown in the appendix of sample forms and reports [add real screenshots ...]". The figure
numbers continue from Figure 68, the last data flow diagram (see `docs/thesis/diagrams/README.md`);
renumber if figures move.

**Pictures:** the real screenshots are in `docs/thesis/figures/` (one file per figure). The file
names keep the old numbers, so the file of Figure 73 is `fig-45-document-request.jpg`; the figure to
file list is in the notes at the end. They were retaken on 2026-10-18 from the demo data, in a
desktop browser at 1536 by 674 pixels, so they hold only made-up names and `.invalid` emails.
Figures 87 to 91 have two views each. Insert each file in Word under its figure caption.

---

## Interfaces of the Prototype

The screens below are those of the prototype, first the Residents Portal and then the Record
Management System. Each user sees only the screens of the role.

## Residents Portal

**Figure 69: Resident Login Interface**

![Figure 69](../figures/fig-42-resident-login.jpg)

The figure above displays the login of a resident. On a phone it opens as a full page.

**Username or Email**: A text field where the resident types either the username or the email of the account.

**Password**: A field for the password. The characters are hidden, and a button shows them when needed.

**Forgot password?**: A link that starts the recovery of the password in three steps shown at the top of the page: find the account, enter the six-digit code, and choose a new password.

**Log In**: Checks the account. When login codes are turned on, a six-digit code is sent to the email of the resident and typed in a second step. A wrong password, an unknown account and an account of a resident who is marked deceased or moved out all get the same message, so the page does not tell which one it is.

**Create an Account**: Takes a new resident to the registration page.

**Figure 70: Registration Interface**

![Figure 70](../figures/fig-43-registration.jpg)

The figure above displays the registration of a resident, as it looks after the terms are accepted. The
account stays inactive until the Barangay Chairman or Secretary verifies it.

**Terms of Service and Privacy Policy**: Two windows that open first. Each must be read to the end and accepted (**I Agree and Continue**, then **I Agree**) before the form unlocks. **Review again** opens them once more.

**Email and Send code**: The email of the resident. When email confirmation is turned on, a six-digit code is sent to it and typed in to confirm the address.

**First Name, Middle Name and Last Name**: Fields for the name of the resident.

**Contact Number**: The number where the notices are sent.

**Username, Password and Confirm Password**: The login details. The two passwords must match.

**Government ID Type and Upload a Photo/Scan of Your ID**: The type of ID and its picture, which the staff check. Choosing Other asks for the name of the ID.

**Verify My Location**: Reads the location of the phone and checks it against the boundary of Barangay Balibago, Lian. A map shows the point, and **Try again** reads it once more. A resident who is outside the barangay, for example one who works in another city, can still register: the staff see where the registration was made and review it together with the ID.

**Register**: Stays grey until everything above is done. Sends the registration for verification.

**Figure 71: Home and Services Interface**

![Figure 71](../figures/fig-44-home-services.jpg)

The figure above displays the home page, which lists the e-services as cards.

**Service cards**: Document Request, Census, Court Reservation and Verify a Document. A visitor who is not logged in sees a "Login required" tag on the cards that need an account.

**Temporarily unavailable**: A tag that replaces the link when the System Administrator has switched a service off.

**Verify a document**: Anyone can check a released document with its QR code or reference code. The page shows only whether the document is genuine, its type, reference code, release date and validity, and never the name of the person.

**Announcements, About and FAQ**: Links to the news of the barangay, to its history, mission, vision and current officials, and to the answers to common questions, which can be searched.

**Register and Login**: Buttons at the top of the page. After login, the name of the resident takes their place.

**Figure 72: My Profile Interface**

![Figure 72](../figures/fig-ug-resident-profile.jpg)

The figure above displays the account of the resident. It is the first page after login.

**Account Info**: What the barangay has on record: identity and account, contact information, personal information, identification and health, residency and civic information, and the status of the account. The resident cannot change it here. A correction is made at the barangay hall or with the census.

**Notification Preferences and Save Preferences**: Boxes for texts about the document requests, texts when a reservation is changed or cancelled, emails about the announcements that the barangay sends out, and texts for urgent announcements only.

**Sign-in Details**: **Change password** needs the current password and the new one twice. A new email address needs the current password and a six-digit code sent to the new address, and it changes only after the code is entered.

**Figure 73: Document Request Interface**

![Figure 73](../figures/fig-45-document-request.jpg)

The figure above displays the request of a barangay document. The Request a Document tab holds the form.

**Request a Document and My Documents**: Two tabs. A resident who already has documents lands on the second one.

**Document**: The choice of Barangay Clearance, Certificate of Indigency, Certificate of Residency or Barangay ID. The fee is written beside each name, and the **Fee** and **Valid for** boxes appear after the choice.

**Purpose**: A list of purposes. When "Other" is chosen, the resident types the purpose.

**Emergency contact**: Shown for a Barangay ID only. The **Contact person** and **Their phone number** are printed on the back of the card.

**Issued to**: The name and the birth date come from the verified record. A correction is made at the barangay hall.

**Get Document / Continue to payment**: A free document is issued at once. A paid document opens the PayMongo checkout and is issued when the payment is confirmed.

**Figure 74: My Documents Interface**

![Figure 74](../figures/fig-46-my-documents.jpg)

The figure above displays the documents of the resident.

**Request a Document and My Documents**: Two tabs. The second shows how many documents are active.

**Active and Expired & revoked**: Two lists, each with its count.

**View details**: Opens a document with its reference code, its QR code, its validity and how many copies were printed.

**Print a copy and Download Document**: Open a numbered copy for printing or save it as a file. There is no limit on the number of copies.

**Payment button**: A request that still waits for payment shows a button to finish paying.

**Figure 75: Court Reservation Interface**

![Figure 75](../figures/fig-47-court-reservation.jpg)

The figure above displays the reservation of the barangay court.

**Flat fee**: The price of one booking, paid online through PayMongo.

**Calendar**: Open days are green, days that wait for a payment are blue, reserved or closed days are red and past days are grey. The resident selects a date.

**Start time and End time**: The hours of the reservation, within the opening hours of the court.

**Purpose**: What the court is used for.

**Read the full policy and I agree to the reservation policy**: A box that must be ticked after reading the policy, which says that a reservation cannot be cancelled or refunded on request.

**Proceed to Payment**: Opens the PayMongo checkout. A paid reservation is confirmed without staff approval.

**My Reservations**: Lists the reservations of the resident with their status.

**Figure 76: Census Interface**

![Figure 76](../figures/fig-48-survey.jpg)

The figure above displays the census, which is filled in by the resident.

**Your census**: A box at the top that shows the status of the last census sent (Waiting for review, Approved or Not accepted) and the date.

**Sections**: Personal information, Background, Contact and address, Work, education and sectors, and Voter information and ID photo. A field with a blue edge is already on file and is filled in from the record of the resident.

**Sitio and House number**: The sitio is chosen from a list kept by the barangay.

**Employment status, Highest education reached, Role in the family and Which family in the house**: The census details of the barangay.

**Person with disability, Solo parent, Overseas Filipino worker and Out-of-school youth**: Boxes ticked when they apply.

**Voter status and Precinct number**: The voter details.

**Submit Census and Update My Census**: Sends the census for review. It changes no record until the Secretary approves it. While an earlier census still waits, the button is Update My Census and the new one replaces the old one.

**Figure 77: My Household Interface**

![Figure 77](../figures/fig-49-my-household.jpg)

The figure above displays the page where the head of a household reports the members of the household.

**Household notice**: Names the household of the resident and tells that only people who live there are reported. A person with their own account answers the census.

**The person, In the household and Work, education and contact (optional)**: The three parts of the form: First name, Middle name, Last name, Date of birth, Gender and Civil status; Role in the family and Which family in the house; then Occupation, Employment status, Highest education reached and Mobile number.

**Send for review**: Sends the report. A report about a new person or a change to a person already on record waits for the Secretary.

**Reports you have sent**: Lists each report as Waiting for review, Approved or Not accepted, with the reason from the barangay when it is not accepted.

**Figure 78: Announcements and Chatbot Interface**

![Figure 78](../figures/fig-50-announcements-chatbot.jpg)

The figure above displays the announcements and the chatbot.

**Announcement cards**: Each card has a title and an image. A click opens the full announcement.

**Notification bell**: Shows the announcements that the resident has not read yet.

**Chat button**: Opens the chatbot at the bottom right of every page.

**Barangay Assistant**: A rule-based assistant. It greets the resident, offers suggested questions such as Request a document and Reserve the court, answers common questions about the documents, the court, the census, the registration and the contact details of the barangay, and links to the right page.

## Record Management System

**Figure 79: Staff Login Interface**

![Figure 79](../figures/fig-51-staff-login.jpg)

The figure above displays the sign-in of the staff, which is separate from the login of residents. Staff open it at a private address that no resident page links to.

**Username or Email and Password**: The login details of a staff account.

**Log In**: Checks the account and asks for the login code sent to the email of the staff member.

**Before you continue**: Opens the first time a staff member signs in with a temporary password. The staff member chooses their own password and agrees to the responsibilities of the staff before the first module opens.

**Figure 80: Resident Records Interface**

![Figure 80](../figures/fig-52-resident-records.jpg)

The figure above displays the list of residents. The side menu is grouped as Requests & Services, Census, Records, Reports, Settings and Utilities, and shows only what the role may open.

**Search and Status**: Find a resident by name and narrow the list by status. The list changes as soon as you type or choose.

**Column headings**: A click sorts the list.

**+ Add Resident**: Opens the form with the sections Personal Information, Contact Information, Address & Household, Civic & Health Records, and Employment, Education & Sectors.

**View and Edit**: Open the record of the selected resident to read or to change it.

**Weed / change status**: Marks a resident as deceased or moved out. The record is kept but left out of the active lists and reports, and the resident can no longer sign in to the portal.

**Archive**: Hides a record without deleting it.

**Figure 81: Resident Verification Interface**

![Figure 81](../figures/fig-53-resident-verification.jpg)

The figure above displays the registrations that wait for the Chairman or the Secretary.

**Columns**: Name, ID Type, Date Registered and Location, which tells whether the registration was inside Barangay Balibago, Lian and how close.

**Review**: Opens the details of an applicant, the government ID photo and a map that shows where the resident registered.

**Approve**: Activates the account so the resident can use the e-services.

**Reject and Rejection Reason**: Declines the registration. The reason is shown to the resident.

**Figure 82: Document Issuance Interface**

![Figure 82](../figures/fig-54-walkin-issuance.jpg)

The figure above displays the issuing of documents by staff, on the Walk-in Issuance tab.

**Search Resident Records**: Finds a resident on record, or the details are typed for a person who is not.

**Document, Purpose and Copies**: What is issued, why, and how many numbered copies.

**Emergency contact person and Their phone number**: Shown for a Barangay ID only. They are printed on the back of the card.

**Amount collected and Paid by**: The fee collected. A fee can be waived with a reason.

**Issue & Print**: Issues the document on the spot, with its QR code, and records the payment in Revenue.

**Issued Documents**: The second tab. Lists every document with its reference code, name, document, channel (walk-in or online), issued date, valid until and status, with filters. A document can be viewed, reprinted or revoked.

**Figure 83: Census Review Interface**

![Figure 83](../figures/fig-55-survey-review.jpg)

The figure above displays the censuses and reports that wait for review.

**Status**: A filter that opens on the pending submissions.

**Submitted Via and Date Submitted**: Show where a submission came from (Online, BHW-Assisted or Household report) and when. An entry that looks like a resident already on file is not in this list: it is held on the **Possible Duplicates** page.

**Review**: Opens the submitted details next to the matching record. A note lists people on file or waiting whose name or birth date is similar.

**Genuinely new resident or Update to an existing resident**: The choice of the Secretary.

**Verify & Merge**: Adds or updates the resident record with the submitted details only.

**Reject**: Declines the submission with a reason, which the resident can read.

**Verify clean ones**: Approves, in one click, only the submissions that have no match on file and no problem. A possible duplicate waits on its own **Possible Duplicates** page.

**+ BHW Intake**: Shown to the Health Worker. Opens a form to enter a person met during a visit, with **Submit Census** or **Save and add another member** for the next person of the same household. Everything entered still waits here for review.

**Figure 84: Census Rounds Interface**

![Figure 84](../figures/fig-56-survey-round.jpg)

The figure above displays a census round, the household sweep that the DILG asks for.

**Schedule round**: On the list of rounds, the Chairman types a name, a start date and a target end date. Only one round is open at a time.

**Households counted**: A progress bar and a count, for example 18 of 45 households.

**Start field work and Round totals**: Open the visit list for the health workers and the totals of the round.

**Coverage and household composition by sitio**: A table with the households and the households counted in each sitio, and the household composition counts.

**Households**: Lists every household of an open round with its members, the sitio, whether a head and the roles are recorded, who covers it and when it was counted, with the filters **Show** and **Sitio**.

**Mark as counted, Remove mark and Visit**: Record which households are done, undo it, or open a household.

**Close round**: The Chairman or the Head Health Worker fixes the totals so that they cannot change when residents are edited later.

**Figure 85: Sitio Health Workers Interface**

![Figure 85](../figures/fig-ug-sitio-health-workers.jpg)

The figure above displays which Health Worker covers each sitio, as the Head Health Worker sees it.

**Head BHW and Save**: Only the Chairman chooses the Head Health Worker, one at a time.

**Health Worker**: A list for each sitio, where the Head Health Worker picks the worker who covers it, or Nobody. The others only read it.

**Save changes**: Keeps the assignments.

**Notices**: Say how many sitios have no Health Worker yet and that nobody can assign while there is no Head Health Worker.

**Mine**: The households of the sitios of a worker come up under Mine in the field work of that worker, and the worker can open those residents.

**Figure 86: Field Work List Interface**

![Figure 86](../figures/fig-58-field-work-list.jpg)

The figure above displays the households that a health worker visits.

**You cover**: The sitios of the worker. A worker with none is told that the Head Health Worker assigns one.

**Whose**: Mine, Everyone's or Nobody's yet.

**Show**: Still to visit, Done or All.

**Sitio and House number or address**: Narrow the list.

**Household cards**: Each card has the household number, the address, the number of members, who covers it and what is still missing, such as no head set.

**Visit**: Opens the household.

**Figure 87: Field Work Household Visit Interface**

![Figure 87](../figures/fig-59a-field-work-visit-checklist.jpg)

![Figure 87 (second view)](../figures/fig-59b-field-work-visit-members.jpg)

The figure above displays one household on one screen.

**Things left to fill in**: A checklist of what is missing, such as the head, the roles, the highest education and the facilities. A note tells when the household is in the sitio of another worker.

**Toilet, Water source and Garbage disposal**: The facilities of the household, saved at once.

**Member cards**: For each member, Role in the family, Which family, Highest education and Work. These changes go to the Secretary for approval.

**Add a member who is not listed**: Opens the intake form with the household already chosen.

**Save and Save and mark counted**: The second saves and marks the household as counted.

**Approve the changes that are ready**: Shown to the Secretary. Approves the changes of the visit in one click, except those that need a closer look.

**Figure 88: Quarterly Report (CBMR) Interface**

![Figure 88](../figures/fig-60a-cbmr-list.jpg)

![Figure 88 (second view)](../figures/fig-60b-cbmr-form.jpg)

The figure above displays the Community Based Monitoring Report, which is prepared every quarter and found under Reports.

**Start a report for and Start report**: Create the report of a quarter. A quarter cannot be started before it begins.

**Enter totals**: Opens the form. The lines for population, houses, families, age groups and facilities are counted from the household records. The health workers type the other totals from their logbook.

**N of 35 totals still need a number**: A counter that shows what is missing. A note under each box shows the total of the last quarter.

**Save draft**: Keeps the totals typed so far. If two people save the same draft, their changes are combined or the difference is shown.

**Submit report**: Locks the report and fixes the counted figures as of that day. It is marked late when sent after the due date.

**Reopen report**: Lets the Secretary or Chairman correct a submitted report, with a reason.

**Figure 89: Household Records Interface**

![Figure 89](../figures/fig-61a-household-records.jpg)

![Figure 89 (second view)](../figures/fig-61b-household-form.jpg)

The figure above displays the households.

**Search and filters**: By sitio, household size and status.

**Columns**: Household Number, Address, Sitio and Members.

**+ Add Household, View and Edit**: The form has the household number, the address, the sitio (a drop-down) and the toilet, water source and garbage disposal. A Health Worker can view, add and edit households.

**Members**: Lists the people of the household.

**Archive**: Hides a household without deleting it. The Health Worker cannot archive.

**Figure 90: Reports Interface**

![Figure 90](../figures/fig-62a-household-composition-report.jpg)

![Figure 90 (second view)](../figures/fig-62b-educational-attainment-report.jpg)

The figure above displays two of the reports. The others are the Population, Gender List, Voter Status, Vaccination, Employment, Senior Citizen, Deceased Residents, Blotter and Audit Trail reports. The Health Worker opens only the two shown.

**Filters and Apply Filters**: Narrow the report, for example by sitio, age group or education. The filters that are on are shown above the table and can be cleared.

**By sitio and Each household**: The two views of the Household Composition report, which counts the households without a mother or female guardian, with female or male children, and with a male companion, and shows the totals.

**Educational Attainment**: Lists each resident with the age, the highest education, the sitio and the contact number, for the Alternative Learning System office.

**Print / Save as PDF and Export CSV**: Print the report with the barangay letterhead or save its data. Every export is recorded in the Audit Trail.

**Figure 91: Settings Interface**

![Figure 91](../figures/fig-63a-sitios.jpg)

![Figure 91 (second view)](../figures/fig-63b-fees-and-validity.jpg)

The figure above displays two of the settings that the Chairman and the Secretary keep.

**Sitios**: The list of the sitios. **Add**, **Rename** and **Hide** change it, with the number of households and residents of each. Renaming a sitio updates every record that uses it, and a sitio that people still live in cannot be hidden.

**Fees & Validity**: The Chairman sets the fee and how long each of the four documents stays valid, with the **Online request** column, and the fee of the court.

**Save changes and Discard**: Apply or cancel the changes on the pages that have them.

**Barangay Information**: The contact details, the opening hours of the court and its booking rules, the days after a quarter ends to submit the CBMR, the Punong Barangay's name and signature and the letterhead seals.

**Document Purposes and Blotter Reasons**: The lists of reasons that residents and staff pick from for a document and for a blotter. Renaming or archiving one never changes a record already filed.

**Data Retention**: The Chairman sets how many days each kind of personal data is kept before the daily cleanup erases it, within the allowed range. Making a period shorter first shows its effect.

**Figure 92: Role Permissions Interface**

![Figure 92](../figures/fig-64-role-permissions.jpg)

The figure above displays what each staff role can do. Only the System Administrator opens it.

**Role columns and permission rows**: A switch for each action of each module for the Chairman, the Secretary and the Health Worker, grouped as Records, Services, Revenue, Settings and Reports. The access of the System Administrator is fixed and not shown.

**Filter modules**: Finds a module in the long list.

**Resident e-services**: Switches that turn the document request, the court reservation and the census on or off for residents.

**Save changes, Discard changes and Reset to defaults**: Apply, cancel or restore the standard permissions. Every change is recorded in the Audit Trail.

**Figure 93: Backup and Restore Interface**

![Figure 93](../figures/fig-65-backup-restore.jpg)

The figure above displays the backup of the database, which only the System Administrator opens.

**Create Backup**: A choice of the key of the system or a passphrase typed for that backup, then **Backup Now**.

**Download**: Saves an encrypted backup file.

**Restore from Backup**: Accepts an encrypted backup file and, after a confirmation, **Restore Now** brings the data back to the state of the backup.

**Figure 94: Audit Trail Interface**

![Figure 94](../figures/fig-66-audit-trail.jpg)

The figure above displays the record of what users did, which the Chairman and the System Administrator read.

**Date/Time, Actor and Action Description**: Who did what and when. The text holds no personal details.

**Contains, Action, Actor Type, User, From Date and To Date**: Filters, shown as words above the list when they are on.

**Print / Save as PDF and Export CSV**: Print or save the filtered trail.

**Figure 95: Staff Accounts Interface**

![Figure 95](../figures/fig-67-system-users.jpg)

The figure above displays the staff accounts, which the System Administrator keeps. The side menu of this role holds only the Audit Trail and the Utilities.

**Columns**: Name, Email, Username and Role.

**+ Add User, Edit and Archive**: Create a staff account with its role and a temporary password, change it, or hide it. A user cannot change their own role.

---

## Notes for you (not part of the paper)

1. **27 figures, 69 to 95.** They follow the data flow diagrams (37 to 68). If the paper has other
   figures between them, shift every number by the same amount. The references use 17 and 41 pages,
   so this is in the same range. If it is too long, the last six (Settings, Permissions, Backup,
   Audit Trail, Staff Accounts and Household Records) can share a single figure or move to the
   user's guide.
2. **Figure to picture file.** 69 `fig-42`, 70 `fig-43`, 71 `fig-44`, 72 `fig-ug-resident-profile`,
   73 `fig-45`, 74 `fig-46`, 75 `fig-47`, 76 `fig-48`, 77 `fig-49`, 78 `fig-50`, 79 `fig-51`, 80 `fig-52`,
   81 `fig-53`, 82 `fig-54`, 83 `fig-55`, 84 `fig-56`, 85 `fig-ug-sitio-health-workers`, 86 `fig-58`,
   87 `fig-59a` and `fig-59b`, 88 `fig-60a` and `fig-60b`, 89 `fig-61a` and `fig-61b`, 90 `fig-62a` and
   `fig-62b`, 91 `fig-63a` and `fig-63b`, 92 `fig-64`, 93 `fig-65`, 94 `fig-66`, 95 `fig-67`.
3. **Pictures were retaken on 2026-10-18** with the grouped side menu. Retake one if a screen changes.
   Some were tidied for clarity (the sample rows, the Head BHW and the cleaned lists); the Users Guide
   notes list how.
4. **Not described as figures:** Blotter, Dispute Settlement, Barangay Employee, Revenue, Announcements
   (staff) and Court Reservations (staff). They are older modules shown in the sample screens and in the
   Users Guide pictures. The Settings figure describes Barangay Information, Document Purposes, Blotter
   Reasons and Data Retention in words only. Add a figure for each if the panel expects every module.
5. **v9 also says** "main parts of the prototype" in Table 77 without the census work. Add rows for
   the census rounds, house visits, quarterly report and sitios there.
6. **The Health Worker's pages** (households, census rounds, the quarterly report, two reports and the
   read-only resident record) are not in the approved role table. Confirm them with the adviser.
7. **Control names** were copied from the pages as built on 2026-10-18. If a label changes in the
   system, change it here too.
