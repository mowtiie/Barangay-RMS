# Local Setup Guide (XAMPP)

Steps to get the project running on a new machine (e.g. a groupmate's PC).

## 1. Install the required software

- **XAMPP** (Apache + MariaDB + PHP)  https://www.apachefriends.org/
  During install, keep Apache and MySQL/MariaDB checked.
- **Git**  https://git-scm.com/
- A code editor (VS Code, etc.)  optional but recommended.

You do **not** need Composer, Node, or any JS build tool  this project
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
role-permissions matrix) in one command  but it reads its target from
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

1. Open **phpMyAdmin**  http://localhost/phpmyadmin
2. Click **New** (left sidebar) → database name **`census_db`** → collation
   `utf8mb4_general_ci` (or leave default) → **Create**.
3. With `census_db` selected, click the **Import** tab.
4. Choose file → select `docs/DATABASE_SCHEMA.sql` from the project → **Go**.
5. You should see all the tables appear on the left (residents, households,
   document_requests, user_logs, etc.).

The schema file only creates tables  it doesn't insert any accounts or
sample data.

### Seed the role-permissions matrix (required)

The Record Management System's access control is data-driven (module
2.8.4). After importing the schema, seed the default matrix once:

```
php scripts/migrate-permissions.php --apply
```

This creates `role_permissions` / `feature_flags` if the import didn't,
and fills them with the default per-role access (which reproduces the
built-in role rules exactly). Idempotent  safe to re-run; `--reset`
forces every grant back to the default.

### Optional: demo/sample data

If you want the app pre-filled with fake residents/officials/requests to
click around with (instead of a blank system), run the seeder **after**
importing the schema, against a **fresh** database:

```
php scripts/seed-demo-data.php          # dry run  reports, changes nothing
php scripts/seed-demo-data.php --yes     # actually seed
```

Run this from the project root (Command Prompt/PowerShell) with PHP on
PATH, or via `C:\xampp\php\php.exe scripts\seed-demo-data.php --yes`. It
only inserts obviously-fake data (fictional sitios, `.invalid` emails,
`DEMO-`prefixed ID numbers)  never run it against a database with real
resident records.

The seeder **creates the logins you need** and prints them when it
finishes:

- **Staff** (admin side, `modules/admin/login.php`): `admin` / `Admin@123`,
  `chairman` / `Chairman@123`, `secretary` / `Secretary@123`,
  `bhw` / `BHW@123`, plus a couple of extra Secretary/BHW accounts and one
  already-archived account for demoing the "archived user loses access"
  behaviour.
- **Residents** (portal, `modules/resident/login.php`): `Resident@123` for
  all of them  `juandelacruz` / `michaelv` are Verified (can log in),
  `ricodp` is Pending (blocked with the pending message), `mariasantos`
  is Rejected (blocked, shows the rejection reason), plus more generated
  accounts in each state.

Because the staff usernames are fixed, the seeder **refuses to run** if
the `users` table already has rows  import the schema into an empty
database first. These are throwaway demo passwords; change or remove
every account before the database goes anywhere public.

> For a **real deployment** (an actual barangay database, not a demo),
> don't run the seeder at all  see [§7](#7-deploying-to-production-live-domain).
> Use `scripts/create-admin.php` to make the one real System
> Administrator, then build the rest of the staff accounts in the app.

### Starting over: fresh database + clean uploads

To wipe everything and start clean (e.g. you seeded demo data and want a
blank slate, or a test run left junk behind), run in this order:

```
php scripts/setup-database.php --apply --drop   # drop + recreate DB, re-import schema, reseed permissions
php scripts/clear-uploads.php --apply --include-backups   # delete resident photos, ID scans, profile pics, announcement images, backup dumps
php scripts/create-admin.php                     # the DB has no logins after a reset  create the first one
```

Optionally follow with `php scripts/seed-demo-data.php --yes` if you want
it pre-filled with demo data again instead of blank.

`setup-database.php` only touches the database  it never deletes files
under `/uploads/`, which is why `clear-uploads.php` is a separate step.
Both are dry-run by default (no flags = report only) and CLI-only, same
as every other `scripts/*.php` maintenance script. `clear-uploads.php`
never deletes a folder's own `.htaccess` (the deny-all/no-script-execution
protection on `id-verification/` and `backups/`)  only the uploaded files
inside; leave off `--include-backups` if you want to keep your backup
history. See the script's own header comment for exactly which folders it
touches.

RA 10173 (Data Privacy Act) note: `resident-ids/` and `id-verification/`
hold real gov-ID scans and photos once residents start registering 
`--apply` is irreversible. Fine for local dev / a not-yet-live demo (see
CLAUDE.md); confirm it's actually wanted before running it against
anything holding real resident data.

## 5. Set up the `.env` file

The app reads DB credentials and app config from a `.env` file at the
project root  this file is git-ignored, so each person keeps their own.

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
   blank for now  they're optional (payments fall back to "pay at the
   counter", backups fall back to a pure-PHP method). Fill them in only
   if you're specifically testing PayMongo or the mysqldump-based backup.

**Important:** never commit your `.env` file. It's already in
`.gitignore`, so a normal `git add`/`commit` won't pick it up  but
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
This is just a convenience redirect to `modules/admin/login.php`  hand
it to staff instead of the long path. It is intentionally not linked
from any public portal page (the admin subsystem stays off the public
site's link graph and out of search results); it isn't a secret, so the
login page itself carries the real protection (CSRF, per-username+IP
lockout, enumeration-safe errors, Argon2id, session-role revalidation).

If you see a "Database config error" message, it means either `.env` is
missing/mis-copied, or the DB credentials in it don't match your MySQL
setup  re-check step 5.

## 7. Deploying to production (live domain)

Everything above is for local XAMPP. This section was written after
actually doing it for real (2026-09, Namecheap Stellar Plus / cPanel) 
the steps below are the tested version, not a guess. Shared cPanel
hosting elsewhere (HostGator, Hostinger, etc.) follows the same shape;
menu labels will differ slightly. **Do not run `seed-demo-data.php` on a
production database**  it inserts ~150 fake residents and staff
accounts with published passwords.

### 7.0 Before you pay for anything

Two things decide how smoothly this goes, and both need an actual
account to check  no way to verify them in advance:

- **Shell access.** Look for a **Terminal** app in cPanel → *Advanced*.
  If it's not there, check cPanel → *Security* → **SSH Access** anyway 
  some budget tiers hide the browser Terminal but still allow a real SSH
  client. Namecheap's shared servers run SSH on **port 21098**, not the
  standard port 22:
  ```
  ssh -p 21098 <cpanel-username>@<server-hostname>
  ```
  (hostname and username are on cPanel's *General Information* widget).
  If genuinely neither exists, see the **no-shell fallback** below 
  everything else in this guide still works, just from your own machine
  instead of the server's.
- **Argon2id support.** Once you have *any* shell (Terminal, SSH, or your
  own machine per the fallback):
  ```
  php -r "var_dump(password_hash('x', PASSWORD_ARGON2ID));"
  ```
  A string starting `$argon2id$...` means you're fine. An error means the
  host's PHP was built without Argon2 support  swap `PASSWORD_ARGON2ID`
  for `PASSWORD_DEFAULT` in `includes/auth-helpers.php` and re-run.

> **No shell at all?** In cPanel → *Databases* → **Remote MySQL**, add
> your current public IP to the allow-list. Point a local copy of `.env`
> at the live `DB_HOST` (the server's hostname, not `localhost`) /
> `DB_USER` / `DB_PASS` / `DB_NAME`, and run the two CLI-only steps
> below (§7.5, §7.6) from your own machine's PHP instead of the server's.
> Nothing else in normal operation needs shell access once those two
> have run.

### 7.1 Get the code onto the server

In your shell:

1. **Clear the host's placeholder content first**  cPanel drops a
   default "coming soon" page (`cgi-bin/`, an assets folder, a
   `parking-page.shtml`) into `public_html`, and `git clone` needs an
   empty target. Move it aside rather than deleting it (`.well-known` in
   particular is used by AutoSSL for domain-validation  safe to move,
   just don't casually `rm` it):
   ```
   mkdir -p ~/preclone-backup
   mv public_html/cgi-bin public_html/nc_assets public_html/parking-page.shtml public_html/.well-known ~/preclone-backup/ 2>/dev/null
   ls -la public_html          # should now show only . and ..
   ```
2. **Clone the repo directly into `public_html`**  the trailing `.`
   matters, it clones into the current directory instead of creating a
   subfolder named after the repo:
   ```
   cd public_html
   git clone https://github.com/<you>/Barangay-RMS.git .
   ```
   Public repo → no prompt. Private repo → GitHub will prompt for a
   **username** and **password**; for the password, paste a **fine-grained
   personal access token** (GitHub → Settings → Developer settings →
   Personal access tokens → scope it to just this repo, Contents:
   Read-only)  GitHub doesn't accept your real account password here.
3. **Forgot the trailing `.`?** You'll end up with `public_html/Barangay-RMS/`
   holding everything instead. Fix it without losing the hidden files
   (`.git`, `.htaccess`, `.gitignore`) that a plain `mv *` would skip:
   ```
   cd ~/public_html
   shopt -s dotglob nullglob
   mv Barangay-RMS/* .
   shopt -u dotglob nullglob
   rmdir Barangay-RMS   # fails loudly if anything got left behind
   ```

As of this deployment, two gaps that used to require manual patching
here are now just part of the codebase, so a fresh clone gets them for
free:
- `.git` is blocked from direct HTTP access (`.htaccess`'s `RewriteRule
  (^|/)\.git(/|$) - [F,L]`  the older `FilesMatch "\.git"` rule only
  matched the request's *filename*, so `/.git/config` sailed straight
  through it; a repo cloned into the web root used to be fully
  downloadable over plain HTTP).
- The bare domain root serves the Residents Portal home page (root
  `index.php`) instead of 403ing  nothing used to map `/` to
  `modules/resident/index.php`, and `Options -Indexes` blocks a
  directory listing instead of showing one.

### 7.2 Create the database

Shared-hosting database users generally **can't `CREATE DATABASE`**
themselves (that needs account-level privileges cPanel doesn't hand a
normal DB user), so `scripts/setup-database.php`'s auto-create step
won't work here  do this part through the control panel instead:

1. cPanel → **MySQL® Databases** (or **MySQL Database Wizard**  some
   Namecheap accounts instead show this under the account's own
   dashboard as **"Manage my Databases"**, outside cPanel proper; same
   underlying MySQL either way). Create a database  cPanel prefixes it
   with your account name, e.g. `youraccount_census_db`.
2. Create a database **user** (also gets prefixed) with a real password.
3. **Attach that user to that database** with **ALL PRIVILEGES**  a
   separate step from creating each; a user isn't linked to a database
   just because both exist.
4. cPanel → **phpMyAdmin** → select the new database → **Import** →
   upload `docs/DATABASE_SCHEMA.sql` from your local machine → **Go**.
   You should end up with 24 tables and no errors.

### 7.3 Write the production `.env`

Never commit this file.
```
DB_HOST=localhost            ; almost always localhost even on shared hosting
DB_NAME=youraccount_census_db
DB_USER=youraccount_dbuser
DB_PASS=<the db user's password>

BASE_URL=                     ; empty  the app is at the domain root
APP_BASE_URL=http://yourdomain.com    ; switch to https:// once SSL is live (§7.8)
```
Fill in `PAYMONGO_*` only when you switch payments on (keep test-mode
keys during the defense). Sanity-check the connection before going
further:
```
cd ~/public_html
php -r "require 'config/db.php'; echo test_db_connection(\$pdo)['message'], PHP_EOL;"
```
Want `Database connection OK.`  anything else means a typo in `.env`.

### 7.4 Fix the one remaining environment-specific path

Unlike the two gaps folded into the codebase above, this one genuinely
can't be  it depends on which subfolder (if any) the code lives under,
which differs per environment. Edit it directly on the server; **don't**
commit this change (local dev still needs the `/Barangay-RMS/` version):
```
sed -i 's#/Barangay-RMS/404.php#/404.php#' ~/public_html/.htaccess
grep -n "ErrorDocument" ~/public_html/.htaccess   # confirm: ErrorDocument 404 /404.php
```
If the site 500s on every page right after cloning, the host is missing
`mod_headers` / `mod_rewrite`  wrap the `Header set` / `RewriteEngine`
blocks in `<IfModule …>`, or ask the host to enable them.

### 7.5 Seed the role-permissions matrix (required)

Same as §4, now against the live DB  without this, every
Chairman/Secretary/BHW is locked out of every module, because
`has_permission()` fails closed on an empty table:
```
php scripts/migrate-permissions.php            # dry run  reports only
php scripts/migrate-permissions.php --apply
```
CLI-only and idempotent; touches only `role_permissions` /
`feature_flags`.

### 7.6 Create the first admin

```
php scripts/create-admin.php
```
Prompts for name / email / username / password (hidden as you type),
stores an Argon2id hash, and touches nothing else  safe on a live DB.
If you have no shell at all (see the fallback in §7.0), generate a hash
locally instead and `INSERT` one `users` row by hand (role = System
Administrator):
```
php -r "require 'includes/auth-helpers.php'; echo hash_password('…'), PHP_EOL;"
```

### 7.7 Verify

- `http://yourdomain.com/` → the Residents Portal home page.
- `http://yourdomain.com/staff` → the Record Management System login;
  log in as the admin you just created.

### 7.8 SSL

Check cPanel → *Security* → **SSL/TLS Status** (not the "SSL/TLS
Certificates" page, which is for manually purchased certs  AutoSSL's
own status is a separate icon). A newly-pointed domain can take a while
for DNS to settle before AutoSSL can even run; that's normal, not a
failure. Once it shows an active certificate, switch `.env`'s
`APP_BASE_URL` to `https://`  the `.htaccess` HTTPS-redirect block
already exempts only `localhost`, so it'll correctly force HTTPS on the
live domain without any other change.

### 7.9 Create the rest of the staff, and go live

Log in as the admin and create the Barangay Chairman / Secretary /
Health Worker accounts under **Utilities → System Users**  that form
offers every role, so `create-admin.php` is the only account that ever
needs a script. **Real residents register themselves** through the
public portal and are verified by staff  you don't pre-load them.

Given this project ships with a couple of security-review items still
open (see the audit doc), keep the URL off anything public-facing 
consider an `.htpasswd` gate  until those are closed out, even though
the site itself is fully functional at this point.

### If a demo deployment becomes the real one

If you already ran `seed-demo-data.php` on a deployment and now want to
use it for real: under **Utilities → System Users**, change the password
on every seeded staff account and archive the ones you don't need
(`bhw2`, `bhw3`, `secretary2`, `former.sec`), and clear out the fake
residents / requests / blotters before going live. Cleaner to start from
a fresh reset instead  see [§4's "Starting over"](#starting-over-fresh-database--clean-uploads):
`setup-database.php --apply --drop`, then `clear-uploads.php --apply` (the
demo seeder uploads fake resident photos/ID scans too, not just DB rows),
then `create-admin.php`.

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| "Database config error: .env file not found" | You skipped step 5  copy `.env.example` to `.env`. |
| "could not parse .env file" | A line uses `#` for comments instead of `;`, or has stray characters. Compare against `.env.example`. |
| Blank page / 500 error | Check Apache's error log (`xampp/apache/logs/error.log`)  usually a PHP version mismatch or missing extension. On a live host, also `mod_headers`/`mod_rewrite` missing (see §7.4). |
| Logged in as chairman/secretary/bhw but every menu item 403s | `role_permissions` is empty  run `php scripts/migrate-permissions.php --apply` (§4 locally, §7.5 on the live DB). |
| Can't log in to admin side | No staff account exists yet  for a demo DB run `php scripts/seed-demo-data.php --yes` (it prints the logins); for a real deployment run `php scripts/create-admin.php`. |
| MySQL won't start in XAMPP | Port 3306 conflict (another MySQL/MariaDB instance running)  stop the other service or change the port in XAMPP's `my.ini`. |
| `/staff` gives a 404 | `mod_rewrite` isn't enabled, or `AllowOverride` is `None` for this folder. Use the full path `…/modules/admin/login.php`, or enable `mod_rewrite`. The `staff.php` URL works without rewrite. |
| `git clone` on the live server asks for a password and rejects it | GitHub doesn't accept account passwords for git operations  use a personal access token as the password instead (§7.1). |
| Domain root works but is at `…/Barangay-RMS/Barangay-RMS/` or similar | The clone ran without the trailing `.` and created a subfolder  see the fix in §7.1. |
| `curl -I` errors out on Windows | PowerShell aliases `curl` to `Invoke-WebRequest`, which doesn't take the same flags. Use `curl.exe -I ...` (the real curl, bundled with Windows 10/11) or rewrite it as `Invoke-WebRequest` with a `try/catch` (5.1 throws on non-2xx status codes). |
