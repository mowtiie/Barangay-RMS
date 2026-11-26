# Defense Q&A: questions the panel may ask about the code

Short, honest answers. Every member should be able to give each answer in their own words, in about 30 seconds. Where the code is the proof, the file is named so you can open it.

How to answer: **say what it does, say why we chose it, open the file if asked.** If you do not know, say "I would check `<file>`" rather than guessing.

## 1. Stack and design

**Why PHP with no framework?**
The approved proposal fixed the stack: plain HTML, CSS, JavaScript, PHP and MySQL on XAMPP. Without a framework every step is visible: a page file, a shared helper in `includes/`, one controller that writes. It also runs on ordinary shared hosting.

**How is the code organized?**
`modules/` holds what each page does; `includes/` holds shared helpers; `assets/` holds CSS and JavaScript; `config/db.php` connects to the database. Every record module has the same five files: `index.php` (list), `form.php` and `_form.php` (add/edit), `view.php`, and `controller.php` (the only file that writes).

**Walk me through editing a resident.**
The form (`form.php?id=...`) posts to `controller.php?action=edit`. The controller checks login, the CSRF token, and the `residents.edit` permission; validates every field on the server (`validate_resident_input()`); saves with a prepared `UPDATE`; writes an audit trail entry with `log_activity()`; and redirects to the list with a message.

**Why can't the Secretary add a resident in Resident Records?**
A resident enters the records in one of three ways, each with its own check: Census Review (an online census or a Barangay Health Worker's intake that the Secretary verifies and merges, with a duplicate check), the BHW's Field Work, or Walk-in Registration at the hall (ID checked in person). Resident Records keeps and corrects those records: edit, weed (deceased or moved out) and archive. One entry path per situation avoids a second, unchecked way to create duplicates.

**Why is there a separate controller for writes?**
So all changes go through one gate with the same order of checks. Pages only display; they cannot change data.

**What are the two subsystems?**
The public Residents Portal (register, request documents, reserve the court, census, announcements, chatbot) and the staff Record Management System (records, reports, issuance, settings).

## 2. Security

**How do you stop SQL injection?**
Every query uses PDO prepared statements: the SQL has `?` placeholders and the values are sent separately, so a value can never become SQL. Where a column name must vary (sorting), the page checks the request against a fixed whitelist (`resolve_sort()`), and report filter columns are written in the code, never taken from the request. There was a dedicated audit of 247 query sites with no findings (`docs/testing/SQLI_AUDIT.md`).

**How do you stop XSS (script injection)?**
Every value printed to a page goes through `esc()`, which is `htmlspecialchars`. Input is also validated (for example names allow only letters, spaces and a few punctuation marks).

**How do you stop CSRF?**
Every form includes a hidden token from `csrf_input()`; every controller calls `verify_csrf_token()` before touching anything. A request without a valid, session-matched token gets a 403. Session cookies are `httponly` and `SameSite=Lax`.

**How are passwords stored?**
With `password_hash()` using Argon2id and checked with `password_verify()`. Never plain text, never MD5 or SHA1. The thesis data dictionary lists a short password column; the database actually uses a wider column so the hash fits.

**What stops password guessing?**
A lockout after 5 failed attempts for the same username and address within 15 minutes (`login_is_locked_out()` in `includes/auth-helpers.php`), and an optional one-time code step at login.

**How are uploads protected?**
The server re-checks size and the real file type (not just the extension), then stores files in `uploads/`, where a `.htaccess` blocks script execution. A photo cannot run as code even if someone disguises it.

**How do roles and permissions work?**
Each action is a key such as `residents.edit`. `require_permission()` checks it at the top of every page and again inside each controller action; hiding a menu link is never the only protection. The Administrator edits who gets what in the Role Permissions matrix, and the System Administrator is deliberately an IT role with no access to resident or financial records (least privilege, as the adviser required).

**Why can the System Administrator not see resident records?**
An IT administrator has no need to read personal data. This follows the Data Privacy Act (RA 10173) principle of collecting and exposing only what a role needs. The Chairman reviews the Audit Trail, including the administrator's own actions.

**How do you comply with the Data Privacy Act?**
Collect only what is needed; restrict personal data to the roles that need it; log sensitive actions; users agree to the Terms and Privacy Policy at registration; and a daily job erases personal details on a published schedule (`includes/data-retention.php`) while keeping the auditable fact (who, what, when). Records are never hard-deleted otherwise; they are archived.

**What is the audit trail?**
`log_activity()` writes a row to `user_logs` after every add, edit, archive, login, release and similar action. The Audit Trail report shows it, filterable and printable, for the Chairman and the Administrator. It stores the action and the record number, not the person's details.

## 3. Database

**Why archive instead of delete?**
Documents, blotters and payments point at residents. Deleting would break them and could not be undone. `archive IS NULL` means active; archived rows can be restored (the list shows an Undo).

**What about foreign keys and consistency?**
The tables are InnoDB with real foreign keys. Court reservations use a database-level guard so two people cannot book the same slot, even at the same instant.

**Which tables are not in the approved data dictionary?**
`households` and `survey_submissions`, plus small lookup tables, were added to satisfy the approved revisions (separate Household module, BHW-verified census). Several later tables and columns (for example sitios, dispute settlements, blotter reasons, document signatories) are also additions. Say so plainly: they are flagged in `CLAUDE.md` and `docs/DATABASE_SCHEMA.sql` for the adviser to confirm.

## 4. Payments and documents

**How does online payment work?**
The resident submits a request; the system creates a PayMongo payment link in **test mode** and redirects the resident. When payment succeeds, PayMongo calls our webhook (`modules/webhooks/`). The webhook verifies PayMongo's signature, marks the request paid, and issues the document. No card details ever reach our system.

**What if the webhook is faked or sent twice?**
A request with a missing, wrong or old signature is rejected and the request stays "awaiting payment". Repeated deliveries are a no-op because the update is guarded on the current status.

**How do you know a printed document is genuine?**
Each document carries a QR code and reference code that open a public verification page (`modules/verify-document.php`) showing the document's real status (valid, expired or revoked). A document is numbered by copy, has a validity period set when it was issued, and can be revoked.

**Which documents does the system issue?**
Exactly four: Barangay Clearance, Certificate of Indigency, Certificate of Residency, Barangay ID. (Certificate to File Action was removed in the approved revisions.)

**How does the court reservation work?**
There is no staff approval step (adviser revision). Paid means confirmed; staff can cancel or reschedule; refunds are tracked manually. The fee and booking window are Settings, not code.

## 5. Features

**Is the chatbot AI?**
No. It is a rule-based keyword matcher (`includes/chatbot-rules.php`): the first rule whose keyword appears in the message answers. It never looks up personal data, so it cannot leak any.

**How does the census work?**
Residents can answer online. Barangay Health Workers collect data for their sitio during a census round. The Secretary reviews and merges verified data into resident records, with a duplicate check, so BHW and resident entries are never trusted blindly.

**What happens when the internet is down?**
The system needs the internet. An offline lookup copy was considered and dropped after the defense panel's feedback. Backup and Restore protects the data.

**How is data backed up?**
Backup and Restore (System Administrator): exports the database to an encrypted file and can restore from one; restoring first makes a safety backup of the current data.

## 6. Questions about the project itself

**Why did you split Household and Revenue from Resident Records?**
The adviser's revisions required separate modules: a household groups residents, revenue ties transactions to document fees. Separate modules keep each record simple and each role's access tight.

**What would you improve next?**
Honest short list, from our own audit:
- Hide list buttons (Add, Edit, Archive) for roles without the permission. Today the button is still shown, but pressing it returns 403, so the data is safe; it is a usability gap.
- Decide whether reports should count residents whose registration is still Pending verification (today they count if Active and not archived).
- Real SMS delivery (only the log and the Semaphore hook exist) and live PayMongo keys after the defense.
- Editable About, Mission, Vision and History text (now fixed in code on purpose: Terms and Privacy must always match what the system really does).

**What is not yet approved by the adviser?**
Be ready to name these, because the written proposal and the build differ in places. They are marked "confirm with adviser" in `CLAUDE.md`:
- The System Administrator is IT-only (the proposal says full access).
- The Health Worker's extra permissions (household add/edit, census rounds, CBMR, two reports).
- The Activity Logs module was withdrawn as a duplicate of the Audit Trail report.
- Added tables and columns noted above, and the module numbers 2.2.1 to 2.3.3, 2.5.2, 2.6.2 and 2.8.7.

## 7. If the panel asks you to change code

- Slow down. Say what you will change and where **before** you type.
- Search for the visible text first (`WHERE_TO_CHANGE.md`).
- After the change, refresh, test, and say what else it affects.
- If something breaks, `git diff` shows exactly what you changed, and `git checkout -- <file>` puts a file back.
- It is fine to say: "That is also in `<file>`, I will update it too." Finding the other places is exactly what the panel is checking.
