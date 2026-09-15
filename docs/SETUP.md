# Local Setup Guide (XAMPP)

Steps to get the project running on a new machine (e.g. a groupmate's PC).

## 1. Install the required software

- **XAMPP** (Apache + MariaDB + PHP) — https://www.apachefriends.org/
  During install, keep Apache and MySQL/MariaDB checked.
- **Git** — https://git-scm.com/
- A code editor (VS Code, etc.) — optional but recommended.

You do **not** need Composer, Node, or any JS build tool — this project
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

**Faster alternative:** `scripts/setup-database.php` does this whole
section (create the database, import the schema, seed the
role-permissions matrix) in one command — but it reads its target from
`.env`, so do step 5 first (just the `.env` part; a database doesn't
need to exist yet for that), then come back here and run:

```
php scripts/setup-database.php --apply
```

Run it with no flags first for a dry run. It refuses to touch a
database that already has tables in it unless you also pass `--drop`
(which destroys everything in that database first). See the script's
own header comment for details. If you use this, skip the phpMyAdmin
steps below and go straight to step 6.

Otherwise, the manual phpMyAdmin steps:

1. Open **phpMyAdmin** — http://localhost/phpmyadmin
2. Click **New** (left sidebar) → database name **`census_db`** → collation
   `utf8mb4_general_ci` (or leave default) → **Create**.
3. With `census_db` selected, click the **Import** tab.
4. Choose file → select `docs/DATABASE_SCHEMA.sql` from the project → **Go**.
5. You should see all the tables appear on the left (residents, households,
   document_requests, user_logs, etc.).

The schema file only creates tables — it doesn't insert any accounts or
sample data.

### Seed the role-permissions matrix (required)

The Record Management System's access control is data-driven (module
2.8.4). After importing the schema, seed the default matrix once:

```
php scripts/migrate-permissions.php --apply
```

This creates `role_permissions` / `feature_flags` if the import didn't,
and fills them with the default per-role access (which reproduces the
built-in role rules exactly). Idempotent — safe to re-run; `--reset`
forces every grant back to the default.

### Optional: demo/sample data

If you want the app pre-filled with fake residents/officials/requests to
click around with (instead of a blank system), run the seeder **after**
importing the schema, against a **fresh** database:

```
php scripts/seed-demo-data.php          # dry run — reports, changes nothing
php scripts/seed-demo-data.php --yes     # actually seed
```

Run this from the project root (Command Prompt/PowerShell) with PHP on
PATH, or via `C:\xampp\php\php.exe scripts\seed-demo-data.php --yes`. It
only inserts obviously-fake data (fictional sitios, `.invalid` emails,
`DEMO-`prefixed ID numbers) — never run it against a database with real
resident records.

The seeder **creates the logins you need** and prints them when it
finishes:

- **Staff** (admin side, `modules/admin/login.php`): `admin` / `Admin@123`,
  `chairman` / `Chairman@123`, `secretary` / `Secretary@123`,
  `bhw` / `BHW@123`, plus a couple of extra Secretary/BHW accounts and one
  already-archived account for demoing the "archived user loses access"
  behaviour.
- **Residents** (portal, `modules/resident/login.php`): `Resident@123` for
  all of them — `juandelacruz` / `michaelv` are Verified (can log in),
  `ricodp` is Pending (blocked with the pending message), `mariasantos`
  is Rejected (blocked, shows the rejection reason), plus more generated
  accounts in each state.

Because the staff usernames are fixed, the seeder **refuses to run** if
the `users` table already has rows — import the schema into an empty
database first. These are throwaway demo passwords; change or remove
every account before the database goes anywhere public.

> For a **real deployment** (an actual barangay database, not a demo),
> don't run the seeder at all — see [§7](#7-deploying-to-production-live-domain).
> Use `scripts/create-admin.php` to make the one real System
> Administrator, then build the rest of the staff accounts in the app.

## 5. Set up the `.env` file

The app reads DB credentials and app config from a `.env` file at the
project root — this file is git-ignored, so each person keeps their own.

1. Copy `.env.example` to `.env` (same folder):
   ```
   copy .env.example .env
   ```
2. Open `.env` and check these values match your local setup:
   ```
   DB_HOST=localhost
   DB_NAME=census_db
   DB_USER=root
   DB_PASS=
   ```
   A stock XAMPP install uses `root` with **no password**, so the
   defaults usually work as-is. Only change `DB_PASS` if MySQL was
   configured with a root password.
3. Check `BASE_URL` and `APP_BASE_URL` match how you're accessing the
   site locally. If the project folder is named `Barangay-RMS` under
   `htdocs`, the defaults are correct:
   ```
   BASE_URL=/Barangay-RMS
   APP_BASE_URL=http://localhost/Barangay-RMS
   ```
4. Leave `PAYMONGO_*` and `MYSQLDUMP_PATH`/`MYSQL_CLI_PATH`/`BACKUP_FORCE_METHOD`
   blank for now — they're optional (payments fall back to "pay at the
   counter", backups fall back to a pure-PHP method). Fill them in only
   if you're specifically testing PayMongo or the mysqldump-based backup.

**Important:** never commit your `.env` file. It's already in
`.gitignore`, so a normal `git add`/`commit` won't pick it up — but
double-check `git status` before committing if you ever see it listed.

## 6. Load the site

Visit:
```
http://localhost/Barangay-RMS
```

**Staff** reach the Record Management System login at:
```
http://localhost/Barangay-RMS/staff
```
This is just a convenience redirect to `modules/admin/login.php` — hand
it to staff instead of the long path. It is intentionally not linked
from any public portal page (the admin subsystem stays off the public
site's link graph and out of search results); it isn't a secret, so the
login page itself carries the real protection (CSRF, per-username+IP
lockout, enumeration-safe errors, Argon2id, session-role revalidation).

If you see a "Database config error" message, it means either `.env` is
missing/mis-copied, or the DB credentials in it don't match your MySQL
setup — re-check step 5.

## 7. Deploying to production (live domain)

Everything above is for local XAMPP. On real shared PHP/MySQL hosting
with a registered domain and SSL, the shape is the same but a few things
change. **Do not run `seed-demo-data.php` on a production database** — it
inserts ~150 fake residents and staff accounts with published passwords.

1. **Upload the code** to the host (Git deploy, or upload the folder).
   Typically it sits at the domain's web root rather than in a
   `Barangay-RMS/` subfolder.

2. **Create the database** in the host's control panel (cPanel / phpMyAdmin)
   and import `docs/DATABASE_SCHEMA.sql` into it. This creates the tables
   and the four staff *roles* — but **no user accounts**, and the
   `role_permissions` / `feature_flags` tables come up **empty**.

3. **Write the production `.env`** (never commit it):
   ```
   DB_HOST=localhost            ; or whatever the host specifies
   DB_NAME=<the DB you created>
   DB_USER=<DB user>
   DB_PASS=<DB password>

   BASE_URL=                     ; empty — the app is at the domain root
   APP_BASE_URL=https://yourdomain.com
   ```
   Fill in `PAYMONGO_*` only when you switch payments on (keep test-mode
   keys during the defense).

4. **Seed the role-permissions matrix** (same as §4, now against the live
   DB — **required**, or every Chairman/Secretary/BHW is locked out of
   every module because `has_permission()` fails closed on an empty
   table):
   ```
   php scripts/migrate-permissions.php --apply
   ```
   CLI-only and idempotent; touches only `role_permissions` /
   `feature_flags`. No shell? It's the one step that has no web
   fallback — run it from any machine that can reach the live DB by
   pointing that box's `.env` at the live credentials, or ask the host
   to run one command.

5. **Fix the two hardcoded local paths** (they assume `/Barangay-RMS/`):
   - `.htaccess` → `ErrorDocument 404 /404.php`
   - `.htaccess` → the HTTPS-redirect block already exempts `localhost`
     only, so it will correctly force HTTPS on the live domain — leave it.
   - If the site 500s on every page right after upload, the host is
     missing `mod_headers` / `mod_rewrite` — wrap the `Header set` and
     `RewriteEngine` blocks in `<IfModule …>` or have them enabled.

6. **Create the first admin** over SSH (or the host's web terminal):
   ```
   php scripts/create-admin.php
   ```
   It prompts for name / email / username / password, stores an Argon2id
   hash, and touches nothing else — safe on a live DB. (If it errors on
   `PASSWORD_ARGON2ID`, the host's PHP was built without Argon2 support —
   change `PASSWORD_ARGON2ID` to `PASSWORD_DEFAULT` in
   `includes/auth-helpers.php` and re-run.) If you have no
   shell at all, generate a hash locally with
   `php -r "require 'includes/auth-helpers.php'; echo hash_password('…'), PHP_EOL;"`
   and `INSERT` one `users` row by hand (role = System Administrator).

7. **Log in** at `https://yourdomain.com/staff` as that admin, then create
   the Barangay Chairman / Secretary / Health Worker accounts under
   **Utilities → System Users**. That form offers every role, so this is
   the only account that ever needs a script.

8. **Real residents** register themselves through the public portal and
   are verified by staff — you don't pre-load them.

### If a demo deployment becomes the real one

If you already ran `seed-demo-data.php` on a deployment and now want to
use it for real: under **Utilities → System Users**, change the password
on every seeded staff account and archive the ones you don't need
(`bhw2`, `bhw3`, `secretary2`, `former.sec`), and clear out the fake
residents / requests / blotters before going live. Cleaner to start from
a fresh schema import + `create-admin.php`.

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| "Database config error: .env file not found" | You skipped step 5 — copy `.env.example` to `.env`. |
| "could not parse .env file" | A line uses `#` for comments instead of `;`, or has stray characters. Compare against `.env.example`. |
| Blank page / 500 error | Check Apache's error log (`xampp/apache/logs/error.log`) — usually a PHP version mismatch or missing extension. On a live host, also `mod_headers`/`mod_rewrite` missing (see §7 step 5). |
| Logged in as chairman/secretary/bhw but every menu item 403s | `role_permissions` is empty — run `php scripts/migrate-permissions.php --apply` (§4 locally, §7 step 4 on the live DB). |
| Can't log in to admin side | No staff account exists yet — for a demo DB run `php scripts/seed-demo-data.php --yes` (it prints the logins); for a real deployment run `php scripts/create-admin.php`. |
| MySQL won't start in XAMPP | Port 3306 conflict (another MySQL/MariaDB instance running) — stop the other service or change the port in XAMPP's `my.ini`. |
| `/staff` gives a 404 | `mod_rewrite` isn't enabled, or `AllowOverride` is `None` for this folder. Use the full path `…/modules/admin/login.php`, or enable `mod_rewrite`. The `staff.php` URL works without rewrite. |
