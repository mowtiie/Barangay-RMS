# Before-Defense Checklist

Tick each box as you finish it. This list says **what to check and when**; the detailed steps live in the
guides it links to, so nothing is repeated here. Dates are relative to the defense day (D).

Related: [Deployment Guide](DEPLOYMENT_GUIDE.md) · [Defense Demo Guide](DEFENSE_DEMO_GUIDE.md) ·
[Regression Checklist](../testing/REGRESSION_CHECKLIST.md) · [ENV settings](ENV.md)

---

## 1. Two to three weeks before (D-21 to D-14)

### Adviser and panel sign-offs
These are in the code and docs but were never in the approved proposal. Get a yes or a decision on each, and
write down who said it and when.

- [x] **System Administrator is an IT role only**, not a super-user (the written proposal still says full access).
- [x] **BHW role additions**: Household Records view/add/edit, Census Rounds marking, CBMR, two reports, and the
      read-only resident record. The notes say the adviser approved them verbally but no document is on file.
- [x] **Head BHW and one BHW per sitio** (Chairman's instruction, 2026-10-12). New columns `sitios.bhw_user_id`
      and `users.is_head_bhw`.
- [x] **Census Rounds**: the term "Schedule", and who may schedule and close a round (Chairman only schedules; the
      Chairman or Head BHW closes).
- [x] **New tables not in the approved data dictionary**: `households`, `survey_submissions`, `sitios`,
      `survey_rounds`, `survey_round_households`, `cbmr_reports`, `dispute_settlements`, `blotter_reasons`,
      `document_signatories`, `survey_duplicates`, `email_log`, `login_attempts` and the others listed in
      `CLAUDE.md`. Ask whether the panel expects the ERD to match 1:1.
- [x] **Submodule numbers** 2.2.1 to 2.3.3, 2.5.2, 2.5.3, 2.6.2, 2.8.7 are not in the approved spec.
- [x] **Activity Logs withdrawn** (2.8.2), because the Audit Trail report reads the same table.
- [x] **Court and Document Request revisions**: the sign-off lists in `docs/plans/COURT_REVISION_PLAN.md` §13 and
      `docs/plans/DOCREQ_REVISION_PLAN.md` §15.
- [x] **Staff account safeguards** (`docs/plans/STAFF_ACCOUNTS_PLAN.md`): temporary passwords that must be changed at first
      login, a staff responsibilities notice at first login, the Chairman emailed on every staff-account change, and the last
      administrator can never be removed. New columns `users.must_change_password`, `notice_version`, `notice_acknowledged_at`.
      Also ask about the System Users to Staff Accounts rename (done 2026-10-13) and about Chairman approval for privileged accounts (proposed, not built).
- [x] **Consent record** for registration (`resident_records.consent_version`, `consent_at`): built; it needs the adviser's OK
      on the two columns.
- [x] **Schema additions from the defense feedback (2026-11)**, none in the approved data dictionary: `civil_statuses` (G2),
      `rejection_reasons`, `id_screenings` (ID screening), `households.usual_residents` (C5), `blotters.fee_amount` and
      `fee_paid_at` (G10), the vaccine date and brand columns (G5), the Postal Code columns, and the Credit/Debit Card payment
      type (G8). The stored registration GPS columns were dropped (A4, D3): the written paper still describes the location
      check and Downtime Copy (2.6.4), so the paper needs the same edit.
- [x] **Built, needs the adviser's OK**: the `religions` table and `religions.edit` permission
      (`docs/plans/RELIGION_SETTINGS_PLAN.md`) and the public-site redesign (`docs/plans/PUBLIC_SITE_PLAN.md`).
- [ ] **Needs a yes first**: ID validation. Walk-in registration (G7) is built for the Secretary (adviser to confirm; live database needs `migrate-resident-walkin`)
      (`docs/plans/ID_VALIDATION_PLAN.md` §11).
- [ ] **Panel "maybe" items still undecided**: R2, R3 (Resident Records add, view, edit, weed, archive), Q4 (waive fee),
      T5, T6 (court pricing by time, minimum or maximum time).
- [x] **Backup Restore runs SQL by design** (audit item D1 in `docs/testing/SQLI_AUDIT.md`). Decide how to explain
      it, and do not click Restore during the demo.

### Live site
- [ ] Follow [Deployment Guide](DEPLOYMENT_GUIDE.md) Steps 3 to 13 end to end on `balibago-rms.online`.
- [ ] HTTPS works and `http://` redirects to `https://`.
- [ ] `https://balibago-rms.online/.env` shows **403 Forbidden**.
- [ ] Private staff address set up if you will use it (`STAFF_HOST`, Step 8a). The public host must 404 the staff
      pages.
- [ ] Cron jobs added and each run once by hand (Step 10): scheduled backup, retention job, queued emails.
- [ ] Next-day check: the automatic backup and retention run appear (Step 10.5).

---

## 2. One to two weeks before (D-14 to D-7)

### Database and code on the live server
- [ ] Back up first (Backup & Restore, Backup Now, download it).
- [ ] **Starting from an empty database instead?** `git pull`, then `php scripts/setup/setup-database.php --apply --drop` (recreates
      the database, imports the schema and seeds the permissions; expect 38 tables), `php scripts/tools/clear-uploads.php --apply`,
      and `php scripts/setup/create-admin.php`. Then skip the migration list below, because the schema already has everything.
- [ ] `git pull` on the server, then run the migrations the live database does not have yet. Each is a dry run
      without `--apply` and safe to re-run ([Appendix C](DEPLOYMENT_GUIDE.md#appendix-c-updating-an-existing-live-site)).
      The recent ones to check (only on an older database; a fresh import already has all of them):
      - [ ] `migrate-drop-location.php --apply` (erases the stored registration coordinates for good; do it after a backup)
      - [ ] `migrate-payment-methods.php --apply` (adds the Credit/Debit Card payment type)
      - [ ] `migrate-id-screening.php --apply` (adds the id_screenings table)
      - [ ] `migrate-usual-residents.php --apply` (adds households.usual_residents)
      - [ ] `migrate-blotter-fee.php --apply` (adds blotters.fee_amount and fee_paid_at)
      - [ ] `migrate-civil-statuses.php --apply` (creates the Civil Statuses list and turns Divorced into Annulled)
      - [ ] `migrate-vaccine-details.php --apply` (adds the vaccine date and brand columns)
      - [ ] `migrate-postal-code.php --apply` (adds the Postal Code columns; existing residents get 4216)
      - [ ] `migrate-resident-walkin.php --apply` (adds `resident_records.must_change_password` for walk-in registration)
      - [ ] `migrate-position-other.php --apply` (family role "Other" becomes "Other relative")
      - [ ] `migrate-rejection-reasons.php --apply` (creates the Rejection Reasons list used when rejecting a registration)
      - [ ] `migrate-blotter-reasons.php --apply` (adds the missing foreign key from blotters to blotter reasons if the database was built from the schema file)
      - [ ] `migrate-sitio-bhw.php --apply`
      - [ ] `migrate-staff-notice.php --apply` (every staff member then sees the responsibilities notice once)
      - [ ] `migrate-consent.php --apply` (adds the two consent columns to resident records)
      - [ ] `migrate-rounds-chairman-only.php --apply` (one time)
      - [ ] `drop-round-ranges.php --apply` (removes the unused old table)
      - [ ] `migrate-tighten-roles.php --apply` (one time)
      - [ ] `migrate-permissions.php --apply` (optional: new permissions take their defaults without it)
      - [ ] `migrate-religions.php --apply` (creates the Religions list with the ten starting religions)
      - [ ] `migrate-indexes.php --apply` (indexes and checks; the only data change trims spaces around resident names
            and ID numbers; if it reports shared QR tokens or invalid JSON, it skips that item and prints the query to
            find the rows)
      - [ ] Not sure which ones the live database has? Dry-run them all, then apply only those that print "would":
            `for f in scripts/migrations/*.php; do echo "== $f"; php "$f"; done`
            (older migrations, such as `migrate-otp.php`, `migrate-name-split.php` and `migrate-court-payment.php`, are not
            listed above because a database set up after October already has them; `migrate-court-revision.php` prints
            "would" in two lines that are only status messages).
      - [ ] Order for a database from before November: `migrate-payment-methods`, `migrate-id-screening`,
            `migrate-usual-residents`, `migrate-blotter-fee`, `migrate-civil-statuses`, `migrate-vaccine-details`,
            `migrate-postal-code`, `migrate-position-other`, `migrate-rejection-reasons`, then `migrate-drop-location`
            last (after the backup, because it erases data).
      - [x] If `sse-check.php` was ever copied to the live web root (`scripts/diagnostics/sse-check.php` is the repo copy),
            delete the live copy through cPanel File Manager.
- [ ] The live database matches `docs/DATABASE_SCHEMA.sql` (no missing column errors when you click through).

### Settings on the live site
- [ ] `.env` mail block filled in, with the real `MAIL_PASS`:
      `MAIL_HOST=premium901.web-hosting.com`, port 587, `tls`, `noreply@balibago-rms.online`.
- [ ] A test email arrives: `php scripts/cron/send-queued-emails.php --test <your own email>`.
- [ ] SPF and DKIM show valid in cPanel, Email Deliverability.
- [ ] The `support@balibago-rms.online` mailbox exists (or another monitored address), and it is entered as the
      contact email in Settings, Barangay Information. Send it one test message and read it in webmail.
- [ ] Settings, Barangay Information has the **Privacy Contact Person** and **Privacy Contact Number** filled in, so the Privacy
      Policy names a real person.
- [ ] Barangay Settings has the real contact block, court hours, letterhead seals, and the Punong Barangay's name
      and signature.
- [ ] Settings, Sitios has the barangay's real sitio names (the seeded names are placeholders).
- [ ] Settings, Fees and Validity has the real fees. Document Purposes lists the real purposes.
- [ ] **PayMongo is in test mode** (`sk_test_`, `pk_test_`) and the dashboard webhook points to
      `https://balibago-rms.online/modules/webhooks/paymongo-webhook.php`. One test card payment completes a
      request end to end.
- [ ] `BACKUP_ENCRYPTION_KEY` is set and written down somewhere safe. Without it Restore is disabled.
- [ ] `OTP_ENABLED` is on for the live site (see section 4 for the demo laptop).

### People and accounts
- [ ] Every staff account has a real email (login codes go there). New accounts get a temporary password that the person must
      change at first login; try one new account end to end, including the responsibilities notice.
- [ ] Temporary passwords are handed over privately, never in a group chat, and the Chairman has received the "Staff account
      change" emails.
- [ ] The **Chairman names the Head BHW** on Census, Sitio Health Workers. The Head BHW then assigns a Health
      Worker to every sitio. A sitio with no Health Worker shows "Nobody yet" in field work.
- [ ] Seeded sample residents, households and announcements are archived, or the database was reset
      ([Appendix C](DEPLOYMENT_GUIDE.md#appendix-c-updating-an-existing-live-site), "A test site becomes the real one").

### Quality
- [ ] Run the full [Regression Checklist](../testing/REGRESSION_CHECKLIST.md) on the live site. Note every failure.
- [ ] Run a **fresh security audit**. The earlier audits predate census rounds, CBMR, Dispute Settlement and the
      host split, and the Medium and Low findings were never triaged.
- [ ] Do one **complete registration on
      the live site** (email code, ID upload, consent), then check the review page shows the consent version and date.
      A bug that blocked every registration when email codes were on was fixed on 2026-10-12, so this test matters.
- [ ] Try the staff "Forgot your password?" page once with a real email.
- [ ] Test the resident, Secretary, BHW, Chairman and Administrator logins, and that each role is refused the pages
      it should not reach (403).

---

## 3. One week before (D-7 to D-2)

### Documents
- [ ] `README.md`, `docs/MODULE_SPEC.md`, `CLAUDE.md` and `docs/DATABASE_SCHEMA.sql` agree with the code (module
      list, numbering, roles, new columns).
- [ ] The written paper matches the system: the four canonical documents, the module list, the role table with the
      adviser's revisions. The notes in `docs/thesis/` list the differences from the approved proposal.
- [ ] Screenshots, diagrams and the ERD in the paper show the current system, including the sitio BHW and Head BHW.
- [ ] The User's Guide draft (Appendix E, `docs/thesis/extracts/Users-Guide-DRAFT.md`) is updated: remove the Give Out Households
      instruction, add Sitio Health Workers, the Head BHW, the first-login screen and the Chairman-only scheduling, and retake
      screenshots with the current labels.
- [ ] The paper has a separate installation and deployment appendix (from the Deployment Guide), not inside the User's Guide.
- [ ] The one-page **Staff Account Policy** (plan section 10) is written and signed by the Chairman, and the paper lists
      Chairman approval of privileged accounts as future work.
- [ ] The privacy policy and terms on the site match the real retention periods (they render from the same setting).
- [ ] Print the questions you expect (data privacy, security, why PHP without a framework, what is not finished) and
      a one-line answer for each. See `docs/guides/DEFENSE_DEMO_GUIDE.md` for the story.

### Rehearsal
- [ ] Do a full timed run of the [Defense Demo Guide](DEFENSE_DEMO_GUIDE.md), about 25 minutes, with another person
      watching the clock.
- [ ] Rehearse the steps marked **(rehearse)**: location verification and the PayMongo payment.
- [ ] Rehearse what you will say when something fails (section 7).
- [ ] Everyone who will speak has logged into every role once and knows which role they present.

### Freeze
- [ ] Stop adding features. Only fix bugs found in rehearsal.
- [ ] The working tree is clean, everything is pushed, and the defense version is tagged:
      `git tag defense-2026` then `git push --tags`.

---

## 4. The day before (D-1)

### Demo laptop
- [ ] Charger, spare charger, mouse, HDMI or USB-C adapter, and a pointer or clicker if you use one.
- [ ] XAMPP starts: Apache and MySQL both green.
- [ ] Reset the demo data with the one script ([Demo Guide](DEFENSE_DEMO_GUIDE.md), Chapter 0); the five accounts keep the passwords you chose.
      Run it without `--yes` first to see the `.env` check; it refuses a live address unless you add `--allow-live` (it empties every table in the existing database and rebuilds it):
      ```
      php scripts/seed/defense-seed.php --yes
      ```
- [ ] Local `.env`: `OTP_ENABLED=0` or working `MAIL_*` (the five accounts have real inboxes), `DATA_RETENTION_ENABLED=0`, PayMongo **test** keys, `APP_BASE_URL` equal to the
      current ngrok address.
- [ ] The script names Carlo (the Health Worker) Head BHW and gives them the first sitio (Sitio Aplaya). Check Sitio Health
      Workers shows it, and upload the Punong Barangay's signature and the seals in Settings if you will print documents.
- [ ] Settings, Sitios has the names you want to show.
- [ ] The demo accounts have already agreed to the staff notice. To show the first-login screen, add a new staff account in System
      Users during the demo.
- [ ] ngrok runs and the PayMongo webhook matches the current address.
- [ ] Chrome is signed in only with what you want shown: one normal window for the resident, one private window for
      staff. Browser zoom 110 to 125 percent. Notifications off.
- [ ] Sample ID image ready: `docs/guides/demo-assets/sample-gov-id.png`.

### Fallbacks
- [ ] A phone hotspot is ready, and the live site loads over it.
- [ ] A recorded video or screenshots of the main flows, in case nothing works.
- [ ] A printed copy of the Demo Guide, the cast and passwords table, and this checklist.
- [ ] A recent backup file of the live database and the `BACKUP_ENCRYPTION_KEY`, stored off the laptop.

---

## 5. The morning of the defense

- [ ] Arrive early. Connect to power, projector and Wi-Fi. Check the display resolution and sound.
- [ ] Run the demo reset once more if you used the system after yesterday's reset.
- [ ] Open the site and log into each role in the right window. Leave them ready.
- [ ] Send one test email from the live site and confirm it arrives (only if you will demo email).
- [ ] Silence phones, close chat apps and mail, hide bookmarks and tabs you do not want shown.
- [ ] Confirm ngrok and the PayMongo webhook one more time if you will demo a payment.
- [ ] Do **not** click Backup **Restore**, **Close round** or anything under Data Retention
      ([Demo Guide](DEFENSE_DEMO_GUIDE.md), Chapter 0).

---

## 6. During the defense

- [ ] Follow the time plan; the Demo Guide lists which steps to skip if you are short.
- [ ] Keep a second person on the keyboard backup and a third taking notes of every panel comment.
- [ ] Answer from the system's own rules: least privilege, RA 10173, prepared statements, CSRF, audit trail.
      If you do not know, say you will check and note it.
- [ ] Do not promise features. Write down any request and decide later.

---

## 7. If something fails

| What fails | Do this |
|---|---|
| Internet or live site is down | Switch to the local XAMPP copy. |
| Email never arrives | Set `OTP_ENABLED=0` in `.env` (login codes are the emergency switch), and say the mail provider is the cause. |
| A staff member forgot their password | The System Administrator sets a new temporary password in Staff Accounts and they must change it at login, or they use "Forgot your password?" if their email works. |
| PayMongo payment stays pending | Check the ngrok address and webhook URL. Without the webhook a payment is taken but the request never completes. Use a free document instead. |
| A page errors | Go back, say it is the first time you have seen it, and continue with the next step. Note it for the fix list. |
| Wrong data shows | Do not delete anything live. Switch to the freshly reset local copy. |
| Everything is down | Show the recorded video and screenshots and walk through the code and database instead. |

---

## 8. After the defense

- [ ] Write down every question and requested change, then ask the adviser which are required.
- [ ] Record the adviser's decisions on the sign-off list in section 1, and update `CLAUDE.md` and the paper to match.
- [ ] Turn the live site into the real one: archive demo data, put in real fees and staff, switch PayMongo to live
      keys only when the barangay is ready.
- [ ] Turn `DATA_RETENTION_ENABLED` and `OTP_ENABLED` back on if you changed them.
- [ ] Run the migrations and fixes the panel asked for, then a fresh backup.
