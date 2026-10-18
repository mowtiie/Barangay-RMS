# Deployment Guide

How to put the app on a real domain, from buying hosting to a tested,
live site. Written for someone who has never hosted a website, and
tested for real on Namecheap Stellar Plus (cPanel). Other cPanel hosts
(Hostinger, HostGator, ...) follow the same steps with slightly
different menu names.

- Running it on your own PC instead: [`docs/guides/SETUP.md`](SETUP.md).
- Every `.env` setting: [`docs/guides/ENV.md`](ENV.md).
- Testing PayMongo locally with ngrok: [`docs/testing/TESTING_GUIDE.md`](../testing/TESTING_GUIDE.md).

## Contents

- [The whole flow at a glance](#the-whole-flow-at-a-glance)
- [Step 1. Pick a hosting plan](#step-1-pick-a-hosting-plan)
- [Step 2. Buy the domain and hosting, connect DNS](#step-2-buy-the-domain-and-hosting-connect-dns)
- [Step 3. Check shell access and PHP](#step-3-check-shell-access-and-php)
- [Step 4. Put the code on the server](#step-4-put-the-code-on-the-server)
- [Step 5. Create the database](#step-5-create-the-database)
- [Step 6. Write the production `.env`](#step-6-write-the-production-env)
- [Step 7. Seed permissions and create the first admin](#step-7-seed-permissions-and-create-the-first-admin)
- [Step 8. Turn on HTTPS](#step-8-turn-on-https)
- [Step 9. Set up email](#step-9-set-up-email)
- [Step 10. Set up the cron jobs](#step-10-set-up-the-cron-jobs)
- [Step 11. Payments (optional)](#step-11-payments-optional)
- [Step 12. Staff accounts](#step-12-staff-accounts)
- [Step 13. Test everything on the live site](#step-13-test-everything-on-the-live-site)
- [Appendix A. Troubleshooting](#appendix-a-troubleshooting)
- [Appendix B. No shell access at all](#appendix-b-no-shell-access-at-all)
- [Appendix C. Updating an existing live site](#appendix-c-updating-an-existing-live-site)
- [Appendix D. Timeline before the defense](#appendix-d-timeline-before-the-defense)

---

## The whole flow at a glance

| # | Step | Where | Time |
|---|---|---|---|
| 1 | Pick a hosting plan | your browser | 30 min |
| 2 | Buy domain + hosting, connect DNS | Namecheap | 15 min, then wait up to 48 h |
| 3 | Check shell access and PHP | cPanel → Terminal | 5 min |
| 4 | Put the code on the server | Terminal | 10 min |
| 5 | Create the database | cPanel | 10 min |
| 6 | Write the production `.env` | File Manager / Terminal | 15 min |
| 7 | Seed permissions, create the first admin | Terminal | 5 min |
| 8 | Turn on HTTPS | cPanel | 5 min, AutoSSL may take hours |
| 9 | Set up email | cPanel + `.env` | 20 min |
| 10 | Set up the cron jobs | cPanel → Cron Jobs | 15 min |
| 11 | Payments (optional) | PayMongo dashboard + `.env` | 10 min |
| 12 | Staff accounts | the app | 10 min |
| 13 | Test everything | the app, on a phone | 1 h |

Start **at least 2 to 3 weeks before the defense**: DNS and SSL can take
a day or two, and that's the most common way people get caught out.

---

## Step 1. Pick a hosting plan

The cheapest **cPanel shared hosting** plan is enough. You do not need a
VPS, a dedicated server, or a "business/pro" tier. Check the plan has:

| Must have | Why |
|---|---|
| **PHP 8.2** (8.0 minimum) | Match XAMPP (`php -v`). |
| **MySQL 5.7+ / MariaDB 10.3+** | The database. |
| PHP extensions **PDO_MySQL, fileinfo, curl, mbstring** | Queries, upload checks, PayMongo/SMS calls, text. Check `phpinfo()` or ask support. |
| **Argon2 password hashing** | Passwords are hashed with Argon2id. A few cPanel builds lack it; Step 3 checks. |
| **Apache with `.htaccess`** (`AllowOverride All`, `mod_rewrite`, `mod_headers`) | `.htaccess` forces HTTPS, blocks `.env` and `.git`, and sets security headers. **Avoid nginx-only hosting**: it ignores `.htaccess` and would serve your `.env`. |
| **Free SSL** (AutoSSL / Let's Encrypt) | HTTPS is required (location check, logins). |
| **Cron jobs** | Backups, data retention and email run on a schedule (Step 10). |
| **Terminal or SSH** | Steps 3, 4 and 7 run commands. Without it, see Appendix B. |
| Uploads: `upload_max_filesize` ≥ 8 MB, `post_max_size` ≥ 10 MB | The app accepts 5 MB uploads. Editable in cPanel → MultiPHP INI Editor. |
| 1 to 5 GB storage | Plenty at barangay scale. |

Nice to have: `shell_exec()` enabled. Backups then use `mysqldump`;
without it they use a built-in PHP method automatically. Either works.

**Hosts that fit:** Namecheap Stellar / Stellar Plus, Hostinger, A2
Hosting, SiteGround, DreamHost, HostGator. **Simplest: buy hosting from
Namecheap too**, since the domain is there: DNS connects itself.

---

## Step 2. Buy the domain and hosting, connect DNS

**Pick the name.** "Balibago" alone is ambiguous (there are several), so
anchor it with **Lian**, keep it easy to say out loud, no hyphens or
numbers, and prefer `.com`. Ideas to search on Namecheap:
`ebarangaybalibagolian.com`, `balibagolian.com`, `ebalibagoportal.com`,
or `barangaybalibago.online` / `.site` if the `.com` is taken.

1. **Buy the domain** on Namecheap.
2. **Buy the hosting plan.**
3. **Hosting not on Namecheap?** The host emails you two nameservers
   (e.g. `ns1.hostname.com`). In Namecheap: **Domain List → Manage →
   Nameservers → Custom DNS**, paste both, Save. (Namecheap hosting:
   skip this, it's linked already.)
4. **Wait for DNS**: from minutes up to 24 to 48 hours. You can do Steps
   3 to 7 meanwhile through cPanel.

---

## Step 3. Check shell access and PHP

1. **Open a shell.** cPanel → *Advanced* → **Terminal**. Not there? Try
   a real SSH client (cPanel → *Security* → **SSH Access**). Namecheap
   uses **port 21098**:
   ```
   ssh -p 21098 <cpanel-username>@<server-hostname>
   ```
   Both values are in cPanel's *General Information* panel. No shell at
   all: see [Appendix B](#appendix-b-no-shell-access-at-all).
2. **Check PHP and Argon2:**
   ```
   php -v
   php -r "var_dump(password_hash('x', PASSWORD_ARGON2ID));"
   ```
   You want PHP 8.x and a string starting with `$argon2id$`. An error
   instead means no Argon2: change `PASSWORD_ARGON2ID` to
   `PASSWORD_DEFAULT` in `hash_password()` (`includes/auth-helpers.php`).
3. **Note your home folder** for later (Step 10): `echo $HOME`, e.g.
   `/home/abcdxyz`.

---

## Step 4. Put the code on the server

In the Terminal:

1. **Empty `public_html`.** cPanel puts a placeholder page there and
   `git clone` needs an empty folder. Move it aside (don't delete
   `.well-known`, AutoSSL uses it):
   ```
   mkdir -p ~/preclone-backup
   mv public_html/cgi-bin public_html/nc_assets public_html/parking-page.shtml public_html/.well-known ~/preclone-backup/ 2>/dev/null
   ls -la public_html          # should show only . and ..
   ```
2. **Clone the repo into it.** The final `.` matters: it clones into the
   current folder instead of a subfolder.
   ```
   cd ~/public_html
   git clone https://github.com/<you>/Barangay-RMS.git .
   ```
   Private repo: GitHub asks for a username and password. For the
   password, paste a **fine-grained personal access token** (GitHub →
   Settings → Developer settings → Personal access tokens, this repo
   only, Contents: Read-only). Your real password won't work.
3. **Check the 404 page path** is the domain-root version:
   ```
   grep -n "ErrorDocument" ~/public_html/.htaccess   # want: ErrorDocument 404 /404.php
   ```
   The repo already has `/404.php`. (Locally under XAMPP it's
   `/Barangay-RMS/404.php`; never commit that change.)

Forgot the final `.`? See [Appendix A](#appendix-a-troubleshooting).

---

## Step 5. Create the database

Shared hosting won't let a script create databases, so use cPanel:

1. cPanel → **MySQL® Databases** (Namecheap may show it as **Manage my
   Databases** in the account dashboard). Create a database: cPanel adds
   your account prefix, e.g. `abcdxyz_census_db`.
2. Create a database **user** with a strong password.
3. **Add the user to the database** with **ALL PRIVILEGES**. This is a
   separate step; creating both doesn't link them.
4. cPanel → **phpMyAdmin** → select the database → **Import** → upload
   `docs/DATABASE_SCHEMA.sql` from your PC → **Go**. You should see
   **28 tables** and no errors.

---

## Step 6. Write the production `.env`

1. Create `~/public_html/.env` with the production values from
   [`docs/guides/ENV.md` §5.4](ENV.md#54-live-server-production): the database from
   Step 5, `BASE_URL` blank, `APP_BASE_URL=http://balibago-rms.online` for
   now, and a new `BACKUP_ENCRYPTION_KEY`
   ([keep an offline copy](ENV.md#63-backup_encryption_key-is-special)).
   Leave the mail and PayMongo blocks for Steps 9 and 11.
2. Lock it down: File Manager → `.env` → Permissions → **600**.
3. Test the connection:
   ```
   cd ~/public_html
   php -r "require 'config/db.php'; echo test_db_connection(\$pdo)['message'], PHP_EOL;"
   ```
   Don't continue until it prints `Database connection OK.` Anything
   else: [`docs/guides/ENV.md` §9](ENV.md#9-troubleshooting).

---

## Step 7. Seed permissions and create the first admin

1. **Role permissions:** a permission with no stored row takes its default
   from `includes/permissions-catalog.php`, so a fresh import works with no
   seeding. `setup-database.php` also writes the default rows for you. Running
   `php scripts/migrations/migrate-permissions.php --apply` is optional: it
   only stores those defaults as rows, which the Role Permissions screen then
   edits.
2. **Create the System Administrator:**
   ```
   php scripts/setup/create-admin.php
   ```
   It asks for name, email, username and password. Use a **real email
   you can open**: every login asks for a code sent there.
3. **Quick check** (once DNS has resolved):
   - `http://balibago-rms.online/` shows the Residents Portal home page.
   - `https://balibago-rms.online/staff` shows the staff login until you set
     up the private staff host (Step 3a). Log in as the
     admin (the one-time code needs email, Step 9: until then the code
     is saved to `uploads/mail-preview/` on the server).

---

## Step 8. Turn on HTTPS

1. cPanel → *Security* → **SSL/TLS Status** (not "SSL/TLS
   Certificates"). Wait until the domain shows an active certificate. A
   freshly pointed domain can take hours; that's normal.
2. In `.env`, change `APP_BASE_URL` to `https://balibago-rms.online`.
3. Open `http://balibago-rms.online`: it should jump to `https://`.
   `.htaccess` does this already for everything except `localhost`.
4. Open `https://balibago-rms.online/.env`: it must show **403 Forbidden**.

### Step 8a. Private staff address

No resident page links to the staff login. The staff system lives on
its own host name that only staff are given.

1. cPanel → *Domains* → **Create A New Domain** (or *Subdomains*), e.g.
   `staff.balibago-rms.online`. Set its **document root to the same folder as
   the main site** (`public_html`), not a new empty one. Let it share
   the main site's code; there is still one database.
2. Wait for its SSL certificate (SSL/TLS Status, as above).
3. In `.env` add `STAFF_HOST=staff.balibago-rms.online` (host name only).
   Leave `APP_BASE_URL` as the main site: QR links, emails and the
   PayMongo webhook must stay on the public host.
4. Check:
   - `https://staff.balibago-rms.online/` goes to the staff login.
   - `https://staff.balibago-rms.online/modules/resident/index.php` shows
     "Not found."
   - `https://balibago-rms.online/staff` and
     `https://balibago-rms.online/modules/admin/login.php` show "Not found."
   - Resident login, the QR verify page and the webhook still work on
     `https://balibago-rms.online`.
5. Optional second lock: cPanel → *Directory Privacy* can put a
   username and password in front of the folder. Note it covers the
   whole shared folder, so it needs a rule limited to the staff host
   before it is useful; skip it unless the panel asks.

The host name is unlisted, not secret (SSL certificates are public), so
the real protection is still the login: lockout, Argon2id and the
emailed one-time code.

---

### Prepare the downtime copy

So the hall can still look things up when the internet is down, set up a laptop as described in `docs/guides/DOWNTIME_COPY.md`
and have the System Administrator download a backup every week. `READ_ONLY_MODE` must stay blank on the live site.

---

## Step 9. Set up email

Payment acknowledgements and every one-time login code go by email, so
**this is required** before anyone else can log in.

1. **Create the mailbox:** cPanel → Email Accounts → Create, e.g.
   `noreply@balibago-rms.online`. The barangay (Chairman/Secretary) should
   hold its password and recovery details.
2. **Fix deliverability:** cPanel → **Email Deliverability**. SPF and
   DKIM must show valid (click "Repair" if not), or Gmail sends the
   emails to spam.
3. **Fill in the `MAIL_*` block** in `.env`, see
   [`docs/guides/ENV.md` §4.5](ENV.md#45-email-smtp). cPanel → Email Accounts →
   Connect Devices shows the server name and port (usually
   `mail.balibago-rms.online`, 465, SSL).
4. **Send a test:**
   ```
   php scripts/cron/send-queued-emails.php --test you@example.com
   ```
   Check the inbox **and** the spam folder.
5. In the app, **Settings → Barangay Information** (contact email) must be a real,
   monitored address: residents' replies go there.

---

## Step 10. Set up the cron jobs

A cron job runs a command on a schedule. The app needs three:

| Job | What it does | Schedule | Needs |
|---|---|---|---|
| `send-queued-emails.php` | Sends payment acknowledgement emails | every 5 minutes | Step 9 |
| `run-scheduled-backup.php` | Encrypted automatic database backup | daily, 2:00 AM | `BACKUP_AUTO_INTERVAL_HOURS` + `BACKUP_ENCRYPTION_KEY` in `.env`, and an active System Administrator account |
| `run-data-retention.php` | Erases personal data on the Privacy Policy schedule | daily, 2:30 AM | nothing, on by default |

### 10.1 Find the right PHP

The website and cron can use **different PHP versions**: plain `php` in
a cron command is often an older default. In the Terminal:
```
php -v
```
If that isn't the version shown in cPanel → **Select PHP Version** (or
**MultiPHP Manager**) for your site, find the matching one:
```
ls /opt/alt/php*/usr/bin/php /usr/local/bin/ea-php* 2>/dev/null
```
and use its full path instead of `php` below, e.g.
`/opt/alt/php82/usr/bin/php` (CloudLinux hosts, including Namecheap) or
`/usr/local/bin/ea-php82` (EasyApache hosts). Check it with
`/opt/alt/php82/usr/bin/php -v`.

### 10.2 Turn on scheduled backups

In `.env`: `BACKUP_AUTO_INTERVAL_HOURS=24` (and `BACKUP_ENCRYPTION_KEY`,
set in Step 6). See [`docs/guides/ENV.md` §4.7](ENV.md#47-backup--restore).

### 10.3 Run each one by hand first

Replace `/home/abcdxyz` with your home folder (Step 3):
```
php /home/abcdxyz/public_html/scripts/cron/send-queued-emails.php
php /home/abcdxyz/public_html/scripts/cron/run-scheduled-backup.php
php /home/abcdxyz/public_html/scripts/cron/run-data-retention.php --dry-run
```
Each should finish without an error. The retention `--dry-run` only
counts what it would erase.

### 10.4 Add them in cPanel

cPanel → *Advanced* → **Cron Jobs**.

1. **Cron Email:** clear it, or set an address you check. cPanel emails
   that address every time a job prints anything; the commands below
   silence normal output so it stays quiet.
2. **Add New Cron Job** three times. In the "Common Settings" menu pick
   the schedule, or type the five fields yourself:

   | Minute | Hour | Day | Month | Weekday | Command |
   |---|---|---|---|---|---|
   | `*/5` | `*` | `*` | `*` | `*` | `php /home/abcdxyz/public_html/scripts/cron/send-queued-emails.php >/dev/null 2>&1` |
   | `0` | `2` | `*` | `*` | `*` | `php /home/abcdxyz/public_html/scripts/cron/run-scheduled-backup.php >/dev/null 2>&1` |
   | `30` | `2` | `*` | `*` | `*` | `php /home/abcdxyz/public_html/scripts/cron/run-data-retention.php >/dev/null 2>&1` |

   Use your PHP path from 10.1 in place of `php` if it differed.
   Cron uses the **server's clock**, which may not be Philippine time;
   any quiet hour is fine.

The scripts only run from the command line; `/scripts` is blocked from
the web, so there's no URL version of these jobs.

### 10.5 Check they ran

| Job | Where to look |
|---|---|
| Email | After a test payment, the email arrives within 5 minutes (phpMyAdmin: the `email_log` row's status changes from `Pending`). |
| Backup | Next day: **Backup & Restore** lists an automatic backup, and the "Scheduled backups" status shows when it last ran. |
| Data retention | Next day: **Audit Trail**, filter by user `system`. |

**No cron on your plan?** All three also run as a fallback when staff
use the admin side (emails also when a resident opens the portal). It
works, just less reliably. Running cron and the fallback together is
safe: they never double up.

**After restoring an old backup,** run retention once by hand with
`--force`: the restore brings back data that had already been erased.

---

## Step 11. Payments (optional)

Skip this if residents will pay at the counter.

1. PayMongo Dashboard, **test mode on** (keep test mode for the defense)
   → Developers → API Keys: put the keys in `.env`, see
   [`docs/guides/ENV.md` §4.3](ENV.md#43-paymongo-online-payment).
2. Developers → Webhooks → **Add endpoint**:
   ```
   https://balibago-rms.online/modules/webhooks/paymongo-webhook.php
   ```
   Event: **`link.payment.paid`** (the only one Links sends). Copy its
   signing secret into `PAYMONGO_WEBHOOK_SECRET`.
3. PayMongo's minimum is ₱100, so a test checkout only completes on a
   document whose fee is at least ₱100 (admin sidebar → **Settings → Fees & Validity**).

---

## Step 12. Staff accounts

1. Log in as the System Administrator → **Staff Accounts** and
   create the Barangay Chairman, Secretary and Health Worker accounts,
   each with a **real email** (their login codes go there).
2. **Residents register themselves** through the portal and staff verify
   them. Don't pre-load residents.

For a demo-only site you can run `php scripts/seed/seed-demo-data.php --mode=live --yes`
instead of step 1: it creates the three staff accounts (with real emails)
plus a sample resident, household and announcements. Before real use,
see "A test site becomes the real one" in
[Appendix C](#appendix-c-updating-an-existing-live-site).

---

## Step 13. Test everything on the live site

"Works on localhost" isn't "works live": file permissions, PHP version
and disabled functions are the usual surprises. Use **a phone with GPS
on** (registration refuses locations less precise than 500 m, which a
laptop on Wi-Fi often is).

- [ ] Register a resident (location check, ID upload, email code)
- [ ] Staff verify the resident
- [ ] Staff and resident logins both ask for a code, and it arrives
- [ ] Document request → payment (test card) → acknowledgement email
- [ ] Release the document; scan its QR code from another phone
- [ ] Court reservation → approve
- [ ] Announcement posts and shows on the portal
- [ ] Backup Now, then download it
- [ ] Next day: the automatic backup and retention run appear (10.5)

Full click-through: [`docs/testing/REGRESSION_CHECKLIST.md`](../testing/REGRESSION_CHECKLIST.md).

---

## Appendix A. Troubleshooting

| Symptom | Fix |
|---|---|
| Every page gives **500** right after cloning | The host lacks `mod_headers` / `mod_rewrite`. Ask support to enable them, or wrap the `Header set` and `RewriteEngine` blocks in `.htaccess` in `<IfModule mod_headers.c>` / `<IfModule mod_rewrite.c>`. |
| Any other 500 | cPanel → **Errors** (or `error_log` in `public_html`) shows the PHP error. Usually PHP version or a missing extension (Step 1). |
| Any `.env` problem | [`docs/guides/ENV.md` §9](ENV.md#9-troubleshooting). |
| `git clone` rejects your password | Use a personal access token as the password (Step 4). |
| Site lives at `/Barangay-RMS/` inside `public_html` | The clone ran without the final `.`. Fix (keeps hidden files): `cd ~/public_html && shopt -s dotglob nullglob && mv Barangay-RMS/* . && shopt -u dotglob nullglob && rmdir Barangay-RMS` |
| Chairman/Secretary/BHW get "access denied" everywhere | Permissions weren't seeded: Step 7.1. |
| `/staff` gives 404 | Either `mod_rewrite` is off (use `/modules/admin/login.php`), or `STAFF_HOST` is set and you are on the public host: use the staff host. |
| Logins never get a code | Email isn't working: Step 9, test command. |
| Cron job does nothing | Run its command by hand (10.3) to see the error; check the PHP path (10.1) and the home folder. |
| Automatic backup never appears | `BACKUP_AUTO_INTERVAL_HOURS` or `BACKUP_ENCRYPTION_KEY` blank, or no active System Administrator account. |
| Registration can't get the location | The site isn't on HTTPS (Step 8), or the device has no GPS fix. |
| `curl -I` fails in Windows PowerShell | PowerShell's `curl` is a different command. Use `curl.exe -I ...`. |

---

## Appendix B. No shell access at all

1. cPanel → *Databases* → **Remote MySQL**: add your current public IP.
2. Point a **local copy** of `.env` at the live database (see
   [`docs/guides/ENV.md` §5.4](ENV.md#54-live-server-production), "No shell on the
   host?").
3. From your own PC, run Step 7's two commands. For the admin account
   without `create-admin.php`, make a password hash locally and insert
   one `users` row by hand in phpMyAdmin (role: System Administrator):
   ```
   php -r "require 'includes/auth-helpers.php'; echo hash_password('your-password'), PHP_EOL;"
   ```
4. Switch your local `.env` back to the local values.
5. Upload the code with File Manager or FTP instead of `git clone`, and
   use cron (Step 10) as normal: cron doesn't need shell access.

---

## Appendix C. Updating an existing live site

1. **Back up first:** Backup & Restore → Backup Now, then
   download it.
2. Pull the new code:
   ```
   cd ~/public_html
   git pull
   ```
3. **Run any new migrations.** A fresh install from
   `DATABASE_SCHEMA.sql` already has every column; an older live database
   needs the `scripts/migrations/migrate-*.php` added since it was set up. Each one
   is a dry run without `--apply` and safe to re-run:
   ```
   php scripts/migrations/migrate-otp.php              # dry run: shows what it would change
   php scripts/migrations/migrate-otp.php --apply
   ```
   The 2026-10 census fields (employment, education, sector flags) need
   `php scripts/migrations/migrate-census-fields.php --apply`.
   After the 2026-10-12 least-privilege review also run
   `php scripts/migrations/migrate-tighten-roles.php --apply` once (takes the Secretary's data-retention grant away on an existing database).
   New modules need no permission seeding: a permission with no stored row
   uses its default from the catalog. (`migrate-permissions.php --apply` still
   stores them as rows if you want.) The code expects the new columns, so
   pull and migrate together.
4. New `.env` settings? Compare with `.env.example` and
   [`docs/guides/ENV.md` §4](ENV.md#4-every-setting).

**A test site becomes the real one:** in Staff Accounts make sure every
staff email is real, and archive the seeded sample resident, household
and announcements. Cleaner is a full reset on the server:
`php scripts/setup/setup-database.php --apply --drop`, then
`php scripts/tools/clear-uploads.php --apply`, then `php scripts/setup/create-admin.php`.
(Shared hosts usually can't drop/create databases from a script; use
`php scripts/setup/setup-database.php --apply --drop-tables` instead, which empties every table in the existing database and re-imports the schema.)

---

## Appendix D. Timeline before the defense

1. **Now:** buy the domain and hosting so DNS starts propagating.
2. **During development:** keep building on XAMPP; test PayMongo locally
   through ngrok ([`docs/testing/TESTING_GUIDE.md`](../testing/TESTING_GUIDE.md)).
3. **2 to 3 weeks before:** Steps 3 to 13, end to end.
4. **Before the defense:** no real resident data yet. On the demo
   laptop, log in once with "Remember this device" ticked, then show one
   fresh code login live. If email fails on the day, `OTP_ENABLED=0` is
   the emergency switch ([`docs/guides/ENV.md` §4.6](ENV.md#46-one-time-login-codes-otp)).
5. Keep XAMPP as the development copy; the live site is for demoing.
