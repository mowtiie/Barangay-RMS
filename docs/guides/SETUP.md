# Local Setup Guide (XAMPP)

Steps to get the project running on a new machine (e.g. a groupmate's PC).

## 1. Install the required software

- **XAMPP** (Apache + MariaDB + PHP), https://www.apachefriends.org/
  During install, keep Apache and MySQL/MariaDB checked.
- **Git**, https://git-scm.com/
- A code editor (VS Code, etc.), optional but recommended.

You do **not** need Composer, Node, or any JS build tool, this project
has no framework and no build step (see `CLAUDE.md`).

## 2. Get the code

Clone the repo directly into XAMPP's `htdocs` folder so Apache can serve it:

```
cd C:\xampp\htdocs
git clone <repo-url> Barangay-RMS
```

If they already have a copy of the folder without git, just make sure the
final path is `C:\xampp\htdocs\Barangay-RMS`.

## 3. Start XAMPP

Open the **XAMPP Control Panel** and click **Start** on both:
- Apache
- MySQL

## 4. Create the database and import the schema

**Faster alternative:** `scripts/setup/setup-database.php` does this whole
section (create the database, import the schema, seed the
role-permissions matrix) in one command, but it reads its target from
`.env`, so do step 5 first (just the `.env` part; a database doesn't
need to exist yet for that), then come back here and run:

```
php scripts/setup/setup-database.php --apply
```

Run it with no flags first for a dry run. It refuses to touch a
database that already has tables in it unless you also pass `--drop`
(which destroys everything in that database first). See the script's
own header comment for details. If you use this, skip the phpMyAdmin
steps below and go straight to step 6.

Otherwise, the manual phpMyAdmin steps:

1. Open **phpMyAdmin**, http://localhost/phpmyadmin
2. Click **New** (left sidebar) → database name **`census_db`** → collation
   `utf8mb4_general_ci` (or leave default) → **Create**.
3. With `census_db` selected, click the **Import** tab.
4. Choose file → select `docs/DATABASE_SCHEMA.sql` from the project → **Go**.
5. You should see all the tables appear on the left (residents, households,
   document_requests, user_logs, etc.).

The schema file only creates tables, it doesn't insert any accounts or
sample data.

### Seed the role-permissions matrix (required)

The Record Management System's access control is data-driven (module
2.8.4). A permission with no stored row takes its default from
`includes/permissions-catalog.php`, so a freshly imported schema already
works. `setup-database.php` also stores the default rows. To store them
yourself (the Role Permissions screen then edits them):

```
php scripts/migrations/migrate-permissions.php --apply
```

This creates `role_permissions` / `feature_flags` if the import didn't,
and fills them with the default per-role access (which reproduces the
built-in role rules exactly). Idempotent, safe to re-run; `--reset`
forces every grant back to the default.

### Optional: seed the first accounts

To get a login for every role without creating them by hand, create the
System Administrator first, then run the seeder, **after** importing the
schema:

```
php scripts/setup/create-admin.php            # the System Administrator (asks for the details)
php scripts/seed/seed-demo-data.php          # asks: live or mock accounts? then a dry run, changes nothing
php scripts/seed/seed-demo-data.php --yes     # asks the same, then actually seeds
```

The script asks which set to add. To skip the question (e.g. in a script)
pass `--mode=live` or `--mode=mock`, for example
`php scripts/seed/seed-demo-data.php --mode=mock --yes`.

Run this from the project root (Command Prompt/PowerShell) with PHP on
PATH, or via `C:\xampp\php\php.exe scripts\seed-demo-data.php --yes`.

It creates, in one transaction:

**Live accounts** (`--mode=live`) create, in one transaction:

- **Three staff accounts**: Barangay Chairman, Barangay Secretary and
  Barangay Health Worker (`modules/admin/login.php`). The System
  Administrator is never seeded; it comes from `create-admin.php`, so its
  password is chosen on the server and never written in the repo.
- **One Verified resident** with a household (`modules/resident/login.php`).
- **Four announcements**, posted by the Chairman.

The accounts (names, usernames, emails, contact numbers and password
hashes) are written in the script; the plain passwords are not stored
anywhere in the repo. The emails must be **real and reachable**, every
login asks for a code sent there (`docs/plans/OTP_PLAN.md`).

**Mock accounts** (`--mode=mock`) are made-up logins for demos and testing,
one per role: System Administrator, Barangay Chairman, Barangay Secretary,
Barangay Health Worker and one Verified resident (usernames `mock.admin`,
`mock.chairman`, `mock.secretary`, `mock.bhw`, `mock.resident`), plus the same
four announcements. The names are obviously fake, the emails end in
`@example.invalid` (a reserved name that can never receive mail) and the
phone numbers are `0900-000-000x`. The passwords are **random and printed
once** when the seeder finishes; only hashes are stored. Because those emails
can't receive the login code, set `OTP_ENABLED=0` in `.env` to sign in, or
leave `MAIL_HOST` blank and read the code from the newest file in
`uploads/mail-preview/`. Don't seed mock accounts on a deployed database.

**Mock mode also fills the whole system with sample records** (50 of each by default), so every list,
report, queue and calendar has something to show while you test the UI: households, residents (including
six pending and three rejected registrations for Resident Verification, deceased and moved-out residents, and
some archived ones), officials & staff, blotters, announcements, document requests (online and walk-in, with
revenue, QR copies, awaiting-payment and revoked ones), court reservations (paid, pending payment, expired,
cancelled, refunded, plus blocked dates), census submissions (pending, verified, rejected, and some held
as possible duplicates) and audit-trail entries. The mock resident account also owns a few documents,
reservations and censuses, and has unread announcements, so the portal side has data too.

Since 2026-10-09 the mock records also include the household roster work (`scripts/seed/mock-roster-data.php`):
residents grouped into real families (a Head, Spouse, children, the odd Partner, Parent or second family) with a
position in the family, a few households without a mother or female guardian (so every column of the Household
Composition report has numbers) and one with no positions recorded, household toilet / water / garbage facilities (a
few left blank), the current education levels, a closed and an open census round, three quarterly CBMR reports (a
draft for the last finished quarter so the reminder shows, one on time, one late), and four household reports from
`mock.resident`, who is the Head of their own household. The database needs the roster, CBMR and survey-round tables
first (a fresh `setup-database.php` import has them; otherwise run the three `migrate-*.php` scripts).

```
php scripts/seed/seed-demo-data.php --mode=mock --yes                # accounts + 50 of each
php scripts/seed/seed-demo-data.php --mode=mock --bulk=100 --yes     # 100 of each (at most 500)
php scripts/seed/seed-demo-data.php --mode=mock --no-bulk --yes      # just the five accounts
```

The sample data is fake (made-up names, `@example.invalid` emails, 0900-000-xxxx numbers) and the same count
always gives the same data. The bulk records are only seeded together with a first mock run: to start over,
reset the database (`php scripts/setup/setup-database.php --apply --drop`) and seed again.

Because the usernames are fixed, the seeder **refuses to run** if any of
its usernames or emails already exist, so run it once on a database that was
just set up. An existing System Administrator doesn't block it; the seeded
accounts are recorded as added by that Administrator.

> For a **real deployment** (an actual barangay database, not a demo),
> don't run the seeder at all, see [`docs/guides/DEPLOYMENT_GUIDE.md` Step 12](DEPLOYMENT_GUIDE.md#step-12-staff-accounts).
> Use `scripts/setup/create-admin.php` to make the one real System
> Administrator, then build the rest of the staff accounts in the app.

### Starting over: fresh database + clean uploads

To wipe everything and start clean (e.g. you seeded demo data and want a
blank slate, or a test run left junk behind), run in this order:

```
php scripts/setup/setup-database.php --apply --drop   # drop + recreate DB, re-import schema, reseed permissions
php scripts/tools/clear-uploads.php --apply --include-backups   # delete resident photos, ID scans, profile pics, announcement images, backup dumps
php scripts/setup/create-admin.php                     # the DB has no logins after a reset  create the first one
```

Optionally follow `create-admin.php` with `php scripts/seed/seed-demo-data.php --mode=live --yes`
to create the seeded Chairman, Secretary, Health Worker and sample resident.

`setup-database.php` only touches the database, it never deletes files
under `/uploads/`, which is why `clear-uploads.php` is a separate step.
Both are dry-run by default (no flags = report only) and CLI-only, same
as every other maintenance script under `scripts/`. `clear-uploads.php`
never deletes a folder's own `.htaccess` (the deny-all/no-script-execution
protection on `id-verification/` and `backups/`), only the uploaded files
inside; leave off `--include-backups` if you want to keep your backup
history. See the script's own header comment for exactly which folders it
touches.

RA 10173 (Data Privacy Act) note: `resident-ids/` and `id-verification/`
hold real gov-ID scans and photos once residents start registering 
`--apply` is irreversible. Fine for local dev / a not-yet-live demo (see
CLAUDE.md); confirm it's actually wanted before running it against
anything holding real resident data.

## 5. Set up the `.env` file

The app reads its database credentials, URLs and API keys from a
git-ignored `.env` file at the project root. Follow
**[`docs/guides/ENV.md` §2, Create your local `.env`](ENV.md#2-create-your-local-env)**:
copy `.env.example` to `.env`; the defaults already fit a stock XAMPP
install in `htdocs/Barangay-RMS`. That doc covers every setting, the
values for each environment, and keeping the file safe.

## 6. Load the site

Visit:
```
http://localhost/Barangay-RMS
```

**Staff** reach the Record Management System login at:
```
http://localhost/Barangay-RMS/staff
```
This is just a convenience redirect to `modules/admin/login.php`, hand
it to staff instead of the long path. No resident page links to it (2026-10, per adviser), and
the login page is `noindex`. On the live site `.env` `STAFF_HOST` restricts the staff
system to a private host name (deployment guide, Step 8a). It isn't a secret, so the
login page itself carries the real protection (CSRF, per-username+IP
lockout, enumeration-safe errors, Argon2id, session-role revalidation).

If you see a "Database config error" message, `.env` is missing, has a
syntax error, or its DB credentials don't match your MySQL: see
[`docs/guides/ENV.md` §9](ENV.md#9-troubleshooting).

## 7. Deploying to production (live domain)

Moved to **[`docs/guides/DEPLOYMENT_GUIDE.md`](DEPLOYMENT_GUIDE.md)**: one
step-by-step flow from buying hosting to a tested live site, including
the database, the production `.env`, HTTPS, email and the cron jobs.

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| Any `.env` error ("file not found", "could not parse", wrong URLs, a setting that seems ignored) | See [`docs/guides/ENV.md` §9](ENV.md#9-troubleshooting). |
| Blank page / 500 error | Check Apache's error log (`xampp/apache/logs/error.log`), usually a PHP version mismatch or missing extension. On a live host: [`docs/guides/DEPLOYMENT_GUIDE.md` Appendix A](DEPLOYMENT_GUIDE.md#appendix-a-troubleshooting). |
| Logged in as chairman/secretary/bhw but every menu item 403s | `role_permissions` is empty, run `php scripts/migrations/migrate-permissions.php --apply` (§4 locally; on a live site, `docs/guides/DEPLOYMENT_GUIDE.md` Step 7). |
| Can't log in to admin side | No staff account exists yet, run `php scripts/setup/create-admin.php` for the System Administrator, then optionally `php scripts/seed/seed-demo-data.php --yes` for the other staff (it prints the usernames). |
| MySQL won't start in XAMPP | Port 3306 conflict (another MySQL/MariaDB instance running), stop the other service or change the port in XAMPP's `my.ini`. |
| `/staff` gives a 404 | `mod_rewrite` isn't enabled, or `AllowOverride` is `None` for this folder. Use the full path `…/modules/admin/login.php`, or enable `mod_rewrite`. The `staff.php` URL works without rewrite. |
| `curl -I` errors out on Windows | PowerShell aliases `curl` to `Invoke-WebRequest`, which doesn't take the same flags. Use `curl.exe -I ...` (the real curl, bundled with Windows 10/11) or rewrite it as `Invoke-WebRequest` with a `try/catch` (5.1 throws on non-2xx status codes). |
