# scripts/: command-line tools

Every runnable script here is **command-line only** (each exits if opened through a web
server, and `scripts/.htaccess` blocks web access to the whole folder, including
the subfolders). Run them from the **project root**, for example
`php scripts/migrations/migrate-permissions.php --apply`. They read the database
settings from `.env`.

Most are a **dry run by default**: with no flag they only report what they would do.
Pass `--apply` (or `--yes` for the seeder) to make changes.

| Folder | What is in it | When you run it |
|---|---|---|
| `setup/` | `setup-database.php` creates the database (or, with `--drop-tables` on shared hosting, empties the existing one), imports `docs/DATABASE_SCHEMA.sql` and seeds the role permissions. `create-admin.php` creates the first System Administrator. | Once, on a new install. |
| `seed/` | **`defense-seed.php` is the one command for a full demo** (resets the database, seeds everything, checks it, prints the logins; refuses a live address unless you pass `--allow-live`, which empties the tables of the existing database instead of dropping it). `seed-demo-data.php` adds the staff and resident accounts (live or mock); `mock-bulk-data.php` and `mock-roster-data.php` are libraries of sample records that it loads in mock mode (they only define functions). | Optional, on a fresh database, for a demo or testing. |
| `migrations/` | One `migrate-*.php` per schema or data change since the approved data dictionary. Most are **idempotent** (they skip what is already done), so re-running is safe. **Two are one-time and must not be re-run**: `migrate-bhw-households.php` and `migrate-announcements-optout-default.php` (re-running would overwrite choices an administrator or resident has made since). Each script's header says which kind it is. | On an existing database after pulling a change that mentions one. A fresh `setup-database.php` import already contains all of them. |
| `cron/` | Jobs for the host's scheduler: `run-data-retention.php` (daily), `run-scheduled-backup.php` (daily), `send-queued-emails.php` (every few minutes). | Set up once as cron jobs; see `docs/guides/DEPLOYMENT_GUIDE.md`. |
| `tools/` | One-off maintenance: `clear-uploads.php` (empties upload folders, dry run by default) and `reset-staff-email.php` (recovery for a staff member who cannot receive login codes, above all the System Administrator; needs server access). | Only when needed. |

## Migrations, newest first

| Script | Adds |
|---|---|
| `migrate-survey-rounds.php` | `survey_rounds`, `survey_round_households` (the one-time household sweep) |
| `migrate-cbmr.php` | `cbmr_reports` (the quarterly report) |
| `drop-round-ranges.php` | (drops `survey_round_ranges`: household ranges were removed, a household belongs to its sitio's Health Worker) |
| `migrate-consent.php` | `resident_records.consent_version`, `consent_at` (which Terms and Privacy Policy version a resident agreed to, and when) |
| `migrate-paymongo-label.php` | Renames the payment type 'PayMongo (Test Mode)' to 'PayMongo' (idempotent; the code accepts both names) |
| `migrate-staff-notice.php` | `users.must_change_password`, `notice_version`, `notice_acknowledged_at` (temporary passwords and the staff responsibilities notice) |
| `migrate-sitio-bhw.php` | `sitios.bhw_user_id` and `users.is_head_bhw` (one Health Worker per sitio, a Head BHW) |
| `migrate-rounds-chairman-only.php` | takes `survey_rounds.manage` off the Secretary |
| `migrate-sitios.php` | `sitios` (the managed list of sitios), filled from the names already in use |
| `migrate-roster-fields.php` | position in the family, family number, household facilities, wider education column |
| `migrate-census-fields.php` | employment status, education and the sector flags |
| `migrate-bhw-households.php` | household access for the Health Worker |
| `migrate-permissions.php` | the role-permissions table and its default rows. Optional: a permission with no row already takes its catalog default, so a new module needs no seeding (it only adds missing rows) |
| `migrate-signatories.php`, `migrate-document-*.php`, `migrate-docreq-revision.php` | document signatory, details, validity, verification and the 2026-10 document-request revision |
| `migrate-court-payment.php`, `migrate-court-revision.php` | court reservation payment and the 2026-10 revision |
| `migrate-otp.php`, `migrate-resident-email-unique.php` | one-time codes, unique resident e-mail |
| `migrate-email-log.php`, `migrate-announcement-channels.php`, `migrate-announcements-optout-default.php`, `migrate-notification-preferences.php`, `migrate-request-notifications.php` | e-mail outbox and notification preferences |
| `migrate-name-split.php`, `migrate-split-place-of-birth.php`, `migrate-survey-submitter.php` | name and place-of-birth fields, survey submitter |

If a script belongs in a different folder, move it with `git mv` and fix the
`require_once __DIR__ . '/../../...'` lines at its top (the project root is two
levels up from `scripts/<folder>/`).

## Static demo

`python scripts/demo/build-static-demo.py <empty folder>` builds the read-only demo from the last commit (MySQL must be running). To update https://mowtiie.github.io/Barangay-RMS/, commit that folder as the `gh-pages` branch.
