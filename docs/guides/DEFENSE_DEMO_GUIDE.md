# Defense Demo Guide

A step-by-step script for presenting the system, one chapter per user role, about 25 minutes.
Follow it from top to bottom. Every step has the same four lines:

- **Where**: the page or menu.
- **Do**: what to click or type.
- **Say**: what to tell the panel.
- **Expect**: what the screen should show.

Do a full dry run the day before. The steps marked **(rehearse)** use a browser feature or an
outside service (location, PayMongo) that this guide could not test for you.

## The story in one paragraph

Barangay Balibago, Lian is digitizing its census. **Maribel Aguilar** is a new resident who signs
up on the portal. **Juan Ramos**, an existing resident of Sitio Aplaya, requests a Barangay
Clearance, reserves the court and reports a new family member. The **Secretary** verifies Maribel
and handles the paperwork. A DILG request means the **Health Worker** visits households in Sitio
Aplaya and fills in their roster. The **Chairman** reads the reports and the audit trail. The
**Administrator** keeps the system running without ever seeing resident records.

## Time plan

| Chapter | Role | Minutes |
|---|---|---|
| 1 | Resident | 7 |
| 2 | Barangay Secretary | 6 |
| 3 | Barangay Health Worker | 5 |
| 4 | Barangay Chairman | 4 |
| 5 | System Administrator | 2 |
| Close | | 1 |

Short on time? Skip steps 1.7 (court), 2.7 (fees), 4.4 (population) and 5.4 (backup). Nothing later depends on them.

## The cast

These are the real accounts the seeder creates (see Chapter 0). Their emails receive the login codes, so mail must be set up unless `OTP_ENABLED=0`.

| Role | Person in the story | Username |
|---|---|---|
| Resident | Juan Dela Cruz Ramos, House 12, Sitio Aplaya | `juan.delacruz` |
| Barangay Secretary | Tristan Jude Macapagal Cabasis | `tristan.cabasis` |
| Barangay Health Worker | John Carlo Perez Perez | `carlo.perez` |
| Barangay Chairman | Dave Andrew Pascual Ferrer | `dave.ferrer` |
| System Administrator | Vrixzandro Cunamay Eliponga | `vrix.eliponga` |
| New resident (registers live) | Maribel Torres Aguilar | `maribel.aguilar` (password `Demo-Pass-2026`, chosen at registration) |

Staff log in at `<site>/staff` (or the private staff host when `STAFF_HOST` is set). Residents log in from the **Login** button on the Home page.
`<site>` is `http://localhost/Barangay-RMS`, or your ngrok address when PayMongo is used.

---

## Chapter 0: Before the defense (not shown to the panel)

Do this the day before and again one hour before.

1. Start **Apache** and **MySQL** in XAMPP.
2. Build the demo with the one seeder script. The first command only reports (it changes nothing); the second erases the
   whole database named in `.env` and rebuilds it:
   ```
   php scripts/seed/defense-seed.php
   php scripts/seed/defense-seed.php --yes
   ```
   On the live demo site (`APP_BASE_URL` is the real domain, or `STAFF_HOST` is set) add `--allow-live`. It does not drop
   the database (shared hosting forbids it): it drops every table inside `DB_NAME`, imports the schema again and seeds. The database must already exist (cPanel, MySQL Databases).
   It resets the database and seeds the permissions, empties the uploaded files (`--keep-uploads` keeps them), loads the demo
   accounts and 25 sample records of each kind, names the Head BHW, checks the result and prints the logins. It checks
   `.env` for the demo values and refuses a live address.
3. The passwords are the ones you set for these accounts; the seeder stores only hashes and does not print them.
4. Check `.env`: `OTP_ENABLED=0` (no login codes) or working `MAIL_*` settings (the five accounts have real inboxes), `DATA_RETENTION_ENABLED=0` (so the demo data is
   never purged), PayMongo **test** keys, and `APP_BASE_URL` equal to your current ngrok address.
5. Start **ngrok**. Check that the PayMongo dashboard webhook points to
   `<APP_BASE_URL>/modules/webhooks/paymongo-webhook.php`. Without it a payment is taken but the
   request never turns Completed.
6. Check **Settings, Sitios**: the seeded list has seven sitios. Replace the placeholder names with the real ones if you have them.
7. Keep the sample ID image ready: `docs/guides/demo-assets/sample-gov-id.png`.
8. Open the site in Chrome. Use two windows: one normal window for the resident and one
   incognito window for staff, so you can show a resident and a staff member without logging out.
9. Set the browser zoom to 110 to 125 percent so the panel can read the screen.
10. Do **not** click: Backup **Restore**, **Close round** (Chapter 4 explains), or anything under
   Data Retention.

---

## Chapter 1: Resident (7 minutes)

### 1.1 The public portal
- **Where:** Home page, not logged in.
- **Do:** Scroll the Home page, then open **Announcements**.
- **Say:** "This is the Residents Portal. Anyone can read announcements without an account."
- **Expect:** The announcement cards, for example "Free Medical and Dental Mission".

### 1.2 The chatbot
- **Where:** The chat button at the bottom right.
- **Do:** Ask "How do I get a barangay clearance?", then "What are the office hours?".
- **Say:** "A rule-based FAQ assistant. It answers common questions and links to the right page.
  It does not use an AI service, so it never makes up an answer."
- **Expect:** A reply listing the four documents, then the barangay contact block.
- **If asked:** "The chatbot cannot check the status of a document or a court reservation, by design. It reads no resident data. Residents see their own status in My Documents."

### 1.3 Register a new resident (Maribel)
- **Where:** Home page, **Register** (or **Create an Account**).
- **Do:** Fill in First Name `Maribel`, Middle Name `Torres`, Last Name `Aguilar`, Email
  `maribel.aguilar@example.com`, Contact Number `09171234567`, Username `maribel.aguilar`,
  Password and Confirm Password `Demo-Pass-2026`. Choose any **Government ID Type** and upload
  `sample-gov-id.png`. Open and accept the Terms of Service and Privacy Policy (scroll to the end,
  then **I Agree**).
- **Say:** "A resident must give an ID and agree to the privacy terms. The system collects only
  what it needs, as the Data Privacy Act requires."
- **Expect:** The form stays open until the terms are accepted. After **Register**, a **Confirm Your Email** page
  asks for the 6-digit code emailed to the address (see 1.4).

### 1.4 Submit the registration
- **Where:** The bottom of the same form.
- **Do:** Press **Register** once every field is filled and the ID is chosen. On the **Confirm Your Email** page,
  enter the 6-digit code from the inbox (it is also in the email subject).
- **Say:** "The account is created only after the email is confirmed with a code, and the government ID is
  checked by a person. There is no location check."
- **Expect:** A message that the registration is waiting for verification. Maribel cannot log in
  yet.

### 1.5 Log in as Juan and request a document
- **Where:** Home page **Login**, then **Document Request** in the sidebar.
- **Do:** Log in as `juan.delacruz`. On **Request a Document** choose **Barangay Clearance**,
  choose a Purpose such as "Employment", fill in the emergency contact (Contact person and phone),
  and press the payment button (labelled "Continue to payment"). There is no confirmation dialog; the same tab goes straight to PayMongo.
- **Say:** "Online documents need no staff approval. They are issued the moment payment is
  confirmed, or immediately if the fee is zero."
- **Expect:** A PayMongo checkout page. Pay with the test card `4343 4343 4343 4345`, any future
  expiry date and any three digits **(rehearse)**.

### 1.6 Track and download it
- **Where:** **Document Request**, tab **My Documents**.
- **Do:** Wait a few seconds, refresh, and open the Clearance with **View details**. Download the
  PDF.
- **Say:** "Every document has a QR code and a six-character reference code anyone can check, so a
  printed copy cannot be forged."
- **Expect:** The status turns Completed and the printable document opens with its QR code. Keep
  the reference code for step 2.3.

### 1.7 Reserve the court
- **Where:** **Court Reservation** in the sidebar.
- **Do:** Choose a free date in the calendar, set a start and end time, enter a purpose, tick the
  policy agreement and press **Proceed to Payment** (it goes straight to PayMongo, no confirmation dialog). Pay with the same test card.
- **Say:** "A paid reservation is confirmed straight away. Staff can cancel or reschedule, and
  refunds are tracked. The policy is shown before payment."
- **Expect:** The reservation appears under **My Reservations** as Confirmed.

### 1.8 Take part in the household update
- **Where:** **My Household** in the sidebar.
- **Do:** Fill in a new person: First name `Baby`, Last name `Ramos`, a recent Date of birth,
  Gender, and Role in the family **Daughter**. Press **Send for review**.
- **Say:** "Juan is the head of his household, so he can report his family. Nothing goes into the
  records until the Secretary reviews it."
- **Expect:** The report appears under **Reports you have sent** as Pending, next to older
  examples that were approved or declined.

**Handoff:** keep this window open. Everything from here is staff work.

---

## Chapter 2: Barangay Secretary (6 minutes)

Use the incognito window. Log in at `<site>/staff` as `tristan.cabasis`.

### 2.1 Verify the new resident
- **Where:** **Records**, **Resident Verification**.
- **Do:** Open Maribel's row with **Review**. Look at the ID photo, then press
  **Approve**.
- **Say:** "A person checks the ID before anyone can use the e-services. The
  Administrator cannot do this; it is a record-keeping task."
- **Expect:** She disappears from the pending list. Switch to the resident window and log in as
  `maribel.aguilar` to show it now works. Log out again.

### 2.2 Issued documents
- **Where:** **Requests & Services**, **Document Requests**, tab **Issued Documents**.
- **Do:** Find Juan's Barangay Clearance (Channel: online).
- **Say:** "Every issued document is listed with its channel, amount, validity and status. Staff
  can revoke one."
- **Expect:** The row with a reference code and a Valid Until date.

### 2.3 Prove a document is genuine
- **Where:** A new tab at `<site>/modules/verify-document.php`.
- **Do:** Type the reference code from step 1.6 and search.
- **Say:** "A bank or employer can check the document without logging in. The page shows only the
  minimum: the status, who it was issued to, the document type, reference code, release date and
  validity. It never shows the purpose or any contact detail, so a stranger who scans a QR learns
  only what is on the paper in front of them."
- **Expect:** A green "Genuine document" banner with the holder's name, the document, the reference
  code and both dates, and a "Compare it with the paper" box. No purpose and no contact details.

### 2.4 Walk-in issuance
- **Where:** **Document Requests**, tab **Walk-in Issuance**.
- **Do:** Search Resident Records for `Cruz` and pick **Pedro Villanueva Cruz**. Choose
  **Certificate of Residency**, a Purpose, keep Copies at 1, enter the amount collected and press
  **Issue & Print**.
- **Say:** "People without internet are served on the spot. The cash goes into Revenue
  automatically."
- **Expect:** A printable certificate with a small QR code, and the entry in **Issued Documents** (filter Issued: Today).

### 2.5 Review what residents sent
- **Where:** **Census**, **Census Review**.
- **Do:** Open the household report for "Baby Ramos" (Submitted Via: Household) with **Review**.
  Choose **Genuinely new resident** and press **Verify & Merge**.
- **Say:** "Reports from residents and from health workers all arrive here. The system holds
  possible duplicates in a separate table, by name and birth date or by ID number, so the same person is never added
  twice."
- **Expect:** The submitted details next to the matching record (none here, it is a new person), then a success message after verifying.

### 2.6 The DILG census round
- **Where:** **Census**, **Census Rounds**.
- **Do:** Point at **DILG request 2026**. It is open with several households already marked.
- **Say:** "When DILG asks for household data, the barangay opens a round. It covers every
  household and shows what is done and what is left."
- **Expect:** The round with a **Start field work** button and its progress. Open **Sitio Health Workers** to show how the work is divided: each sitio has one Health Worker, set by the Head BHW.

### 2.7 Fees and revenue
- **Where:** **Settings**, **Fees & Validity**, then **Records**, **Revenue**.
- **Do:** Show the four document fees and the court fee, then the Revenue list.
- **Say:** "Fees are set by staff, not fixed in code. Revenue is linked to the documents that
  produced it."
- **Expect:** The fee table and the transaction list. Do not filter Revenue by a date range on
  stage (see "Honest limits").

---

## Chapter 3: Barangay Health Worker (5 minutes)

Log out and log in as `carlo.perez`.

### 3.1 The household visit list
- **Where:** **Census**, **Census Rounds**, then **Start field work**.
- **Do:** Leave **Assigned fieldwork** on **Mine** (the seeded data gives Carlo the first sitio), then choose **Sitio Aplaya** in the Sitio filter.
- **Say:** "Carlo is going door to door. The Head BHW gave them a sitio, so this
  list shows only their own houses that still need a visit, and tells them what is missing in each."
- **Expect:** Cards for the households. Find **HH-0015** (House 14).

### 3.2 One visit, one screen
- **Where:** The card for **HH-0015**, press **Visit**.
- **Do:** Read the checklist at the top.
- **Say:** "Everything about this house is on one screen: what is left to fill in, the toilet,
  water and garbage, and each member."
- **Expect:** About four open items: no head of the household, two members without a role, two
  without highest education, and facilities not filled in.

### 3.3 Fill in the facilities
- **Where:** **Toilet, water and garbage**.
- **Do:** Choose Sanitary, Safe and With cover. Do not press anything yet.
- **Say:** "These feed the quarterly CBMR."
- **Expect:** Nothing is saved until the buttons at the bottom of the screen (step 3.5).

### 3.4 Fill in the members
- **Where:** The member cards.
- **Do:** Set **Pedro Cruz** to Role **Head**, **Luz Cruz** to **Spouse**, and pick a Highest
  education for Pedro (for example Elementary graduate) and Carlo (High school graduate).
- **Say:** "A household has one head. If they tried to set two, the system would refuse. Changes to
  people do not go straight into the records; they go to the Secretary to confirm."
- **Expect:** Nothing is saved yet.

### 3.5 Save and mark the house done
- **Where:** The bar at the bottom of the screen.
- **Do:** Press **Save and mark counted**.
- **Say:** "Saved and marked as counted in one step, and the next house opens automatically."
- **Expect:** A message such as "Facilities saved; 3 member changes sent to the Secretary for review; household HH-0015 marked counted. Here is the next household."

### 3.6 The quarterly report (CBMR)
- **Where:** **Reports**, **CBMR**.
- **Do:** Press **Enter totals** on the draft for the last quarter. Point at the "N of 35 totals
  still need a number" summary and at "last quarter" under each box. Type a few numbers. Press
  **Save draft**. Do not submit.
- **Say:** "Counts such as population and houses come from the roster automatically. She types only
  the health totals from their logbook, and never a name, to protect privacy."
- **Expect:** The counter drops as you type.

### 3.7 Back to the Secretary (60 seconds)
- **Where:** Log out, log in as `tristan.cabasis`, open **Census Review**.
- **Do:** Press the **HH-0015** link in the blue banner ("Changes from household visits are waiting"), then **Approve the changes that are ready**.
- **Say:** "The Secretary sees the old and new value of every change from the visit and approves
  them in one click. Anything unusual, for example two heads, stays for a closer look."
- **Expect:** "3 changes approved". Pedro is now recorded as Head. The checklist on that screen now shows fewer open items.

---

## Chapter 4: Barangay Chairman (4 minutes)

Log out and log in as `dave.ferrer`.

### 4.1 Officials and blotter
- **Where:** **Records**, **Barangay Employee**, then **Blotter**.
- **Do:** Show both lists, open one blotter case.
- **Say:** "Only the Chairman manages the officials. Blotter cases are shared with the Secretary."
- **Expect:** The two tables.

### 4.2 The household reports
- **Where:** **Reports**, **Household Composition**.
- **Do:** Show **By sitio**, then **Each household**. Look at the row for Sitio Aplaya and press
  **Print or save as PDF**.
- **Say:** "This is the report DILG asks for: households without a mother or female guardian,
  counted per sitio. The numbers come from the roster the health worker just updated."
- **Expect:** A table with a totals row and a printable page with the barangay letterhead.

### 4.3 Education report
- **Where:** **Reports**, **Educational Attainment**.
- **Do:** Show the list and the Highest education column.
- **Say:** "This is the list the Alternative Learning System office can use to reach out-of-school
  youth and adults. We provide the list; they run the program."
- **Expect:** Residents with their education and sitio, nothing more.

### 4.4 Population report
- **Where:** **Reports**, **Population**.
- **Do:** Use a filter, for example an age range, and show the removable filter chips.
- **Say:** "Every report can be filtered, printed or exported, and each export is logged."
- **Expect:** The filtered list and the count.

### 4.5 The audit trail
- **Where:** **Reports**, **Audit Trail**.
- **Do:** Show the latest rows: Maribel's approval, the field-work changes, the issued document.
- **Say:** "Every important action is recorded with who did it and when, and the log holds no
  personal details. The Chairman reviews this, including what the Administrator does."
- **Expect:** Rows such as "Verified census submission" and "Field work: updated facilities of
  household".

### 4.6 Closing the round (do not click during the defense)
- **Where:** **Census Rounds**, the open round.
- **Say:** "At the end of the sweep the Chairman or Secretary closes the round, which freezes the
  totals so the figures sent to DILG cannot change later." Describe it; do not press it, or the
  demo data must be reseeded.

---

## Chapter 5: System Administrator (2 minutes)

Log out and log in as `vrix.eliponga`.

### 5.1 What the Administrator can reach
- **Where:** The sidebar.
- **Do:** Point out the short menu: Staff Accounts, Role Permissions, Backup & Restore, Audit Trail.
- **Say:** "Following the adviser's revision, the Administrator is an IT role. It has no access to
  resident, household, blotter, document or revenue records. This follows least privilege and the
  Data Privacy Act."
- **Expect:** No Records or Reports (except Audit Trail) in the menu.

### 5.2 Prove it
- **Where:** The address bar.
- **Do:** Open `<site>/modules/admin/residents/index.php`.
- **Say:** "Hiding a menu is not security. Every page checks permission on the server."
- **Expect:** "403 Forbidden, you do not have permission to view this page."

### 5.3 Role permissions
- **Where:** **Role Permissions**.
- **Do:** Show the matrix for Chairman, Secretary and Health Worker. Turn **census**
  off under **Resident e-services**, **Save changes**, then show the resident Home page (the
  Census card reads "Temporarily unavailable"), then turn it back on.
- **Say:** "The Administrator decides which role can do what, and can switch a resident e-service
  on or off, without touching any code."
- **Expect:** The toggle is saved and logged in the Audit Trail.

### 5.4 Backup
- **Where:** **Backup & Restore**.
- **Do:** Press **Backup Now** (built-in key). Do not press Restore.
- **Say:** "Backups are encrypted and can be scheduled. Restoring is deliberate and protected."
- **Expect:** A new row in the backup list.

---

## Close (1 minute)

"A resident can register, pay and receive documents online. Staff keep verified records with a full
audit trail. Health workers update the household roster in the field, and the Chairman gets the
DILG and ALS reports from the same data. Each role sees only what it needs."

---

## Panel questions, short answers

**Why no framework?** The approved proposal fixed plain PHP, MySQL, HTML, CSS and JavaScript, and
the system runs on ordinary shared hosting with no build step.

**How do you comply with the Data Privacy Act (RA 10173)?** Collect only what is needed. Each role
sees only its own modules. The Administrator has no access to resident data. Every important
action is logged without personal details. Personal data is erased on a published schedule and
residents accept the privacy terms before registering.

**Why can't the Administrator see records?** The adviser required least privilege and separation of
duties. An IT account has no reason to see a resident's details or a financial record. The
Chairman reviews the Administrator's actions in the Audit Trail.

**How do you stop duplicate residents?** Each census is compared with existing records by name and
birth date, and by ID number. A suspected duplicate is held in its own table, apart from the review queue, and a person decides before anything is merged.

**How do payments work?** PayMongo creates a payment link per request. When it is paid, PayMongo
calls our webhook, which verifies its signature, marks the request paid and issues the document.
Only test mode is used in the demo.

**Is there a location check?** No. It was removed after the defense. Staff compare the ID photo with the
details before approving.

**How is a printed document verified?** Its QR code and short reference code open a public page
showing only the minimum details.

**What if the internet is down?** Staff work on the local system. Walk-in issuance works without
internet. Only online payments need it.

**What security measures are in place?** Prepared statements for all SQL (a dedicated audit found no
injection points), CSRF tokens on every form, output escaping, Argon2id password hashing,
login-attempt limiting, and upload checks.

**What happens to data after a person leaves or dies?** Residents are marked deceased or moved out,
not deleted. They drop out of the active reports and the household counts, but the record remains.

---

## Honest limits (know these before you are asked)

- The **Health Worker role additions** (Field Work, rounds, CBMR, two reports) are not in the
  approved role table. The adviser's approval was reported verbally; no written record is on file.
- The written proposal still says the Administrator has full access. The IT-only revision came
  later from the adviser.
- The **household** and **census** tables, the census rounds, CBMR and signatory tables are not in
  the original data dictionary and are flagged for the adviser.
- The 2026-10 document-request and court-reservation revisions have adviser sign-offs recorded in
  their plan files. Check them before the defense.
- **Text messages are not sent.** SMS is recorded in a log only. Emails to the sample people
  cannot be delivered (their addresses are at `example.com`).
- Payments run in **test mode**. A real payment would need live keys.
- Two Chapter 4 test checks of the written test plan fail and are unexplained: a Revenue
  date-range total and the purge of rejected registrations. Avoid filtering Revenue by date on
  stage.
- The sample data is made up. Names, houses and numbers do not belong to real people. Sitio Aplaya
  comes from the barangay's own census sample; the other sitio names are placeholders.

## If something goes wrong

| Problem | What to do |
|---|---|
| PayMongo page does not open | Check ngrok and `APP_BASE_URL`. Fall back to the walk-in step (2.4) and say online payment needs the internet. |
| Payment done but status stays pending | The webhook did not arrive. Refresh after 10 seconds. If still pending, show the Issued Documents list instead. |
| A login fails | Re-read the password table. Passwords are random per seed and case-sensitive. |
| The data looks wrong | Run Chapter 0 step 2 again. It takes under a minute and gives new passwords. |
