# Managing the `.env` file

Everything about the app's `.env` file lives here: creating it, every
setting it holds, the right values for each environment (local, tunnel
testing, demo laptop, live server), keeping it safe, and fixing it when
it breaks. Other docs link here instead of repeating these details.

- [1. What it is](#1-what-it-is)
- [2. Create your local `.env`](#2-create-your-local-env)
- [3. File format rules](#3-file-format-rules)
- [4. Every setting](#4-every-setting)
- [5. Values per environment](#5-values-per-environment)
- [6. Security](#6-security)
- [7. Changing a value safely](#7-changing-a-value-safely)
- [8. Adding a new setting (developers)](#8-adding-a-new-setting-developers)
- [9. Troubleshooting](#9-troubleshooting)

---

## 1. What it is

`.env` is a plain text file at the project root (next to `index.php`)
holding everything that differs between machines or is secret: database
credentials, URLs, API keys, the mail password, the backup encryption
key, and a few on/off switches.

| | |
|---|---|
| **Template** | `.env.example`, committed. Same keys, blank or safe values, plus a comment on each one. Never put a real value in it. |
| **Real file** | `.env`, git-ignored (`.gitignore`), one per machine. |
| **Loaded by** | `config/db.php`, with PHP's `parse_ini_file()`, into a global `$env` array. Every page and every CLI script under `scripts/` loads it first. |
| **Read with** | `$env['KEY'] ?? ''` (or `backup_env()` in `includes/backup-helper.php`). It is **not** put into `getenv()` / `$_ENV`. |
| **Takes effect** | On the next page load or script run. No restart needed, except see §9 if a change seems ignored. |

> **Not a `.env` setting:** `ENVIRONMENT` (`includes/init.php`, turns on
> on-screen PHP errors when it equals `development`) is read with
> `getenv()`, i.e. a real server environment variable (Apache `SetEnv`).
> Putting it in `.env` does nothing.

---

## 2. Create your local `.env`

1. Copy the template (from the project folder):
   ```
   copy .env.example .env
   ```
2. Check the database block matches your XAMPP MySQL. A stock XAMPP
   install uses `root` with **no password**, so the defaults usually work
   as-is; only change `DB_PASS` if you gave MySQL a root password:
   ```
   DB_HOST=localhost
   DB_NAME=census_db
   DB_USER=root
   DB_PASS=
   ```
3. Check the URLs match how you open the site. If the project folder is
   `htdocs/Barangay-RMS`, the defaults are right:
   ```
   BASE_URL=/Barangay-RMS
   APP_BASE_URL=http://localhost/Barangay-RMS
   ```
4. **On a demo database, set `DATA_RETENTION_ENABLED=0`.** Seeded demo
   records are old enough that the first staff login would erase a lot
   of them (see [§4.8](#48-data-retention)).
5. Leave everything else blank for now. Each blank feature falls back
   safely: payments become "pay at the counter", SMS and email are only
   logged, backups use the pure-PHP method. Fill a block in only when you
   test that feature (§4).
6. Open `http://localhost/Barangay-RMS`. A "Database config error" means
   the file is missing, misnamed, or has a syntax error: see §9.

---

## 3. File format rules

`parse_ini_file()` is an INI parser, not a shell `.env` parser. These
rules were tested against PHP 8.2's actual behaviour:

| Rule | Example | Why |
|---|---|---|
| Comments start with `;` | `; Database` | A `#` comment containing `( ) : "` makes the whole file fail to parse. |
| `KEY=value`, one per line | `DB_NAME=census_db` | Spaces around the value are trimmed. |
| **Wrap secrets in single quotes** | `DB_PASS='p@ss!w;rd=1'` | Unquoted, `;` silently cuts the value off (`abc;def` → `abc`) and `!` or `=` make the file fail to parse. Inside single quotes everything is literal. |
| A secret containing `'` goes in double quotes | `MAIL_PASS="it's$ecret"` | Single quotes can't contain `'`. Inside double quotes `\"` is a literal `"`. |
| **Never `${` in a value**, even quoted | | `${NAME}` is replaced by an environment variable inside double quotes too. Only single quotes keep it literal. |
| **Switches: use `0`, never `off`/`no`/`false`** | `OTP_ENABLED=0` | Unquoted `off`, `no`, `false` and `none` are read as an **empty** value, and empty means **on** for `OTP_ENABLED`, `SMS_ENABLED` and `DATA_RETENTION_ENABLED`. `on`/`yes`/`true` become `1`. |
| Windows paths are fine unquoted | `MYSQLDUMP_PATH=C:\xampp\mysql\bin\mysqldump.exe` | Backslashes are not escapes. |
| Commented-out line = not set | `;MYSQL_CLI_PATH=...` | Same as leaving the key out. |

Quick syntax check after editing:
```
php -r "var_export(parse_ini_file('.env') !== false);"
```
`true` means it parses (it doesn't check the values are right).

---

## 4. Every setting

"Blank" means `KEY=` or the key missing. **Req.** = the app won't work
without it.

### 4.1 Database

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `DB_HOST` | ✅ | (error) | `localhost` locally and on almost every shared host. The remote server's hostname only when running scripts against the live DB from your own PC (see [§5.4](#54-live-server-production)). |
| `DB_NAME` | ✅ | (error) | `census_db` locally. On cPanel it's prefixed: `youraccount_census_db`. |
| `DB_USER` | ✅ | (error) | `root` locally. On cPanel a dedicated user, `youraccount_dbuser`, never root. |
| `DB_PASS` | | no password | Blank only for local XAMPP root. Single-quote it (§3). |
| `APP_TIMEZONE` | | `Asia/Manila` | PHP and every MySQL connection both use it, so their clocks always agree. Leave blank. |

### 4.2 URLs

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `BASE_URL` | ✅ | site at the domain root | Path the app is served under, no trailing slash. `/Barangay-RMS` under XAMPP; **blank** on the live domain. Every link and redirect is built from it. |
| `STAFF_HOST` | prod | blank (no split) | Host name of the private staff site, e.g. `staff.balibago-rms.online`, no scheme or slash. Set: that host serves only `modules/admin/` (its home page goes to the staff login) and the public host returns 404 for `modules/admin/`, `/staff` and `staff.php`. Webhooks and the QR verify page stay on the public host. Blank = one host for everything. |
| `APP_BASE_URL` | prod | guessed from the current request | Full public address: scheme + host + `BASE_URL`, no trailing slash. Used for the QR verification link on released documents and the PayMongo webhook address, which must be right no matter which host staff are on. Always set it outside solo local dev. |

### 4.3 PayMongo (online payment)

Keys come from the PayMongo Dashboard, **test mode on**: Developers → API
Keys, and Developers → Webhooks for the signing secret. Use test-mode
keys (`sk_test_…`) during development and the defense; real keys never
go in a committed file.

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `PAYMONGO_SECRET_KEY` | | online payment off | `sk_test_…` |
| `PAYMONGO_PUBLIC_KEY` | | | `pk_test_…`, reserved for future client-side use. |
| `PAYMONGO_WEBHOOK_SECRET` | | webhooks rejected | `whsk_…`, from the webhook you register. |

Leave **all three** blank to switch online payment off: requests fall
back to "pay at the counter". The webhook URL to register in the
dashboard is `APP_BASE_URL` + `/modules/webhooks/paymongo-webhook.php`.
Locally that needs a tunnel: see [§5.2](#52-local--tunnel-paymongo-testing).

### 4.4 SMS (Semaphore)

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `SEMAPHORE_API_KEY` | | log only | semaphore.co → Account → API Key. Blank: each SMS is still written to `sms_log` but nothing is sent. |
| `SEMAPHORE_SENDER_NAME` | | shared default sender | A custom name needs Semaphore's manual approval; leave blank until approved. |
| `SMS_ENABLED` | | **on** | Set to `0` to switch SMS off entirely: no message is sent **or** written to `sms_log` (announcement broadcast, document request and court reservation notices), and the login code screen hides "Send by SMS instead" (codes go by email only). Residents' SMS preferences are kept. Use it for a demo or when Semaphore credit runs out; a blank `SEMAPHORE_API_KEY` is the softer "log only" mode. Write `0`, not `off` (§3). |

An announcement's SMS option texts each distinct mobile number once (family members who share a number get one text), in
batches of 100 numbers per Semaphore call, so a large list finishes in a few seconds. Landline numbers are skipped. A number
Semaphore refuses is left out and the rest still go; the Announcements page says how many could not be sent and the reason
is in the server error log. Only numbers Semaphore accepted are written to `sms_log`.

### 4.5 Email (SMTP)

Payment acknowledgements and one-time login codes. cPanel → Email
Accounts → Connect Devices shows the exact server and ports.

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `MAIL_HOST` | prod | **log-only mode** | e.g. `mail.balibago-rms.online` (Gmail: `smtp.gmail.com`). Blank: nothing is sent; each email is saved as an `.html` file in `uploads/mail-preview/`. |
| `MAIL_PORT` | | 465 (587 if `tls`) | `465` (SSL) or `587` (STARTTLS). |
| `MAIL_ENCRYPTION` | | `ssl`, or `tls` on port 587 | `ssl` or `tls`. |
| `MAIL_USER` | | | Full mailbox address. |
| `MAIL_PASS` | | | Mailbox password, single-quoted. Gmail: a 16-character **app password**, never the account password. |
| `MAIL_FROM` | | `MAIL_USER` | Sender address. |
| `MAIL_FROM_NAME` | | `Barangay Balibago Lian` | Sender name. |

Replies go to the contact email in **Barangay Settings**, not here.
Test the settings with:
```
php scripts/cron/send-queued-emails.php --test you@example.com
```

### 4.6 One-time login codes (OTP)

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `OTP_ENABLED` | | **on** | Set to `0` **only** as an emergency switch (e.g. email stops working during the defense): logins skip the code and registration skips the email check. Put it back to blank afterwards. Write `0`, not `off` (§3). |

OTP codes are sent by email, so a live server needs the §4.5 block filled
in, or nobody can log in.

### 4.7 Backup & Restore

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `BACKUP_ENCRYPTION_KEY` | prod | Restore disabled, scheduled backups skipped | Every backup is AES-256-GCM encrypted. This is the "app's built-in key". Generate once: `php -r "echo bin2hex(random_bytes(32));"`. **Read §6.3 before ever changing it.** |
| `BACKUP_AUTO_INTERVAL_HOURS` | | scheduled backups off | e.g. `24` = daily. Only the starting default: a schedule saved on the Backup & Restore page wins. Cron setup: `docs/guides/DEPLOYMENT_GUIDE.md` Step 10. |
| `BACKUP_AUTO_RETAIN` | | 14 | How many scheduled backups to keep. Also only a default; the page's saved value wins. Manual and pre-restore backups are never auto-deleted. |
| `BACKUP_FORCE_METHOD` | | auto-detect | `mysqldump` or `PHP-native`. Testing only; blank it again afterwards. |
| `MYSQLDUMP_PATH` | | `mysqldump` | Locally: `C:\xampp\mysql\bin\mysqldump.exe` (XAMPP doesn't put it on PATH). |
| `MYSQL_CLI_PATH` | | `mysql` | Locally: `C:\xampp\mysql\bin\mysql.exe`. |

### 4.8 Data retention

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `DATA_RETENTION_ENABLED` | | **on** | The daily job that permanently erases personal data on the published schedule. Keep it on in production: the Privacy Policy promises it. Set `0` **only on a demo/evaluation database**. Preview a run: `php scripts/cron/run-data-retention.php --dry-run`. |

The retention periods themselves are set in the app (Settings → Data
Retention), not here.

### 4.9 Search (Google Search Console)

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `GOOGLE_SITE_VERIFICATION` | | no tag | Search Console → Settings → Ownership verification → **HTML tag**: copy only the `content="..."` value (letters, digits, `-`, `_`). The public portal pages then carry the verification tag. Anything else in the value is ignored. See `docs/plans/SEO_PLAN.md`. |

### 4.10 ID screening

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `ID_SCREENING` | | **on** | The uploaded ID photo is checked on the server at registration. `0` turns it off. |
| `TESSERACT_PATH` | | text checks skipped | Full path to the Tesseract program, for reading the text on the ID. The image checks run without it. Install notes: `docs/guides/TESSERACT_SETUP.md`. Leave blank on a host without Tesseract. |
| `ID_SCREENING_BLOCK` | | **on** | A photo that is clearly not an ID (blank, tiny, no text) is refused. `0` only flags it for staff. |
| `ID_HASH_SALT` | | built-in default | Private text mixed into the hash of the ID number used to spot the same ID on two accounts. Set it to any long random text; changing it later only stops old numbers from matching. |

### 4.11 Live updates (server push)

| Key | Req. | Blank means | Notes |
|---|---|---|---|
| `SSE_MAX_CONNECTIONS` | | **8** | The most staff pages that may hold a live update stream open at once. Each open stream is one running PHP process, and shared hosting limits those (error 508 when exceeded), so keep it below the host's limit. A page with no free slot uses the timed refresh. `0` turns server push off. Tested on the live host up to 10. Plan: `docs/plans/AUTOREFRESH_SSE_PLAN.md`. |

---

## 5. Values per environment

Only the keys that differ are shown; everything else as in §4.

### 5.1 Local XAMPP (everyday development)

```
DB_HOST=localhost
DB_NAME=census_db
DB_USER=root
DB_PASS=
BASE_URL=/Barangay-RMS
APP_BASE_URL=http://localhost/Barangay-RMS
DATA_RETENTION_ENABLED=0      ; demo data
```
Payments, SMS and email blank (fallbacks). Optionally the two XAMPP paths
from §4.7 to exercise real `mysqldump` backups.

### 5.2 Local + tunnel (PayMongo testing)

PayMongo has to reach your webhook over public HTTPS, so run a tunnel
(ngrok setup and the full test pass:
`docs/testing/TESTING_GUIDE.md`). Then:
```
APP_BASE_URL=https://a1b2c3d4.ngrok-free.app/Barangay-RMS
PAYMONGO_SECRET_KEY=sk_test_...
PAYMONGO_PUBLIC_KEY=pk_test_...
PAYMONGO_WEBHOOK_SECRET=whsk_...   ; from the webhook registered at that URL
```
Free ngrok URLs change on every restart: update `APP_BASE_URL` **and**
the webhook URL in the PayMongo dashboard each time. When you're done,
set `APP_BASE_URL` back to `http://localhost/Barangay-RMS`.

### 5.3 Demo / defense laptop

Like §5.1, plus whatever you'll show live:
- `DATA_RETENTION_ENABLED=0`, so the seeded data survives.
- `MAIL_*` filled in, so OTP codes arrive. Keep `OTP_ENABLED` blank and
  remember the `0` emergency switch (§4.6).
- PayMongo test keys + tunnel if you demo payment (§5.2).

### 5.4 Live server (production)

Write it directly on the server (cPanel File Manager or Terminal) in the
site's root, e.g. `~/public_html/.env`. Never commit it and never upload
it through Git.
```
DB_HOST=localhost                    ; almost always localhost even on shared hosting
DB_NAME=youraccount_census_db
DB_USER=youraccount_dbuser
DB_PASS='<db user password>'         ; single-quoted, see §3

BASE_URL=                            ; empty: the app is at the domain root
APP_BASE_URL=http://balibago-rms.online   ; switch to https:// once SSL is live

MAIL_HOST=mail.balibago-rms.online
MAIL_PORT=465
MAIL_USER=noreply@balibago-rms.online
MAIL_PASS='mailbox password'

BACKUP_ENCRYPTION_KEY=<64 hex characters, see §4.7>
BACKUP_AUTO_INTERVAL_HOURS=24

; DATA_RETENTION_ENABLED and OTP_ENABLED stay blank (on)
; PAYMONGO_* only when payments are switched on (test keys for the defense)
```
Check the connection before going further:
```
cd ~/public_html
php -r "require 'config/db.php'; echo test_db_connection(\$pdo)['message'], PHP_EOL;"
```
You want `Database connection OK.`; anything else is a typo in `.env`.

Once AutoSSL shows an active certificate (cPanel → Security → SSL/TLS
Status), change `APP_BASE_URL` to `https://`. The `.htaccess` HTTPS
redirect already handles the rest.

**No shell on the host?** In cPanel → Databases → Remote MySQL, allow
your current public IP. Then point a *local copy* of `.env` at the live
database (`DB_HOST` = the server's hostname, plus the live `DB_USER` /
`DB_PASS` / `DB_NAME`) to run the CLI-only setup scripts from your own
PC. Switch that copy back to your local values right after.

---

## 6. Security

### 6.1 Keep it out of Git

- `.env` is in `.gitignore`. Before every commit, check `git status`
  doesn't list it.
- If a real secret ever gets committed, deleting it in a later commit is
  not enough: it stays in history. **Rotate the secret** (§6.4) right
  away, then clean the history.
- `.env.example` *is* committed and readable by anyone with the repo:
  blank or placeholder values only.

### 6.2 Keep it off the web

- The root `.htaccess` denies any request for a file ending in `.env`.
  Check on a live server: opening `https://balibago-rms.online/.env` must
  give **403**, never the file. (`.env.example` isn't blocked, which is
  why it must never hold real values.)
- On nginx-only hosting `.htaccess` is ignored and `.env` would be
  downloadable. Don't deploy there (`docs/guides/DEPLOYMENT_GUIDE.md`).
- cPanel → File Manager → `.env` → Permissions: `600` (owner read/write
  only) or `640`. Never `644` or wider on a shared server.

### 6.3 `BACKUP_ENCRYPTION_KEY` is special

Every backup is encrypted with this key (there is no custom-passphrase
option, 2026-11: a passphrase the Administrator chose would let the
IT-only role read every resident record offline). Backups can **only** be
restored with the exact key that made them. Change or lose the key and
those backups are unrestorable, and Backup and Restore are both disabled
while it's blank. Downloads and restores accept only files encrypted with
it, so the Administrator cannot read a download or restore a hand-made file.

- Generate it **once** per live site and keep an **offline copy**
  (printed and kept with the barangay, or in a password manager the
  Chairman controls), separate from the server.
- Don't "rotate" it like the others. If it must change, take a fresh
  backup right after, and keep the old key for as long as you keep the
  old backups.
- It protects a stolen backup *file*, not a fully compromised server
  that can read `.env` too. Whoever holds the hosting login holds this
  key, so keep that login away from the System Administrator's role if
  separation of duties matters.

### 6.4 Rotating a secret

| Secret | How |
|---|---|
| `DB_PASS` | cPanel → MySQL Databases → change the user's password → update `.env` straight away (the site is down in between). |
| `MAIL_PASS` | cPanel → Email Accounts → Password → update `.env` → send a test (§4.5). |
| `PAYMONGO_*` | Dashboard → API Keys → roll the key; for the webhook, delete and re-add it to get a new signing secret. Update `.env`. |
| `SEMAPHORE_API_KEY` | Semaphore dashboard → regenerate → update `.env`. |
| `BACKUP_ENCRYPTION_KEY` | See §6.3. Not routinely. |

---

## 7. Changing a value safely

1. Keep a copy of the current file first. Locally: `copy .env .env.bak`.
   On a live server, **download** it (cPanel → File Manager → Download)
   rather than copying it in place: `.htaccess` only blocks names ending
   in `.env`, so a `.env.bak` left in `public_html` could be downloaded
   by anyone.
2. Edit one block at a time.
3. Run the syntax check from §3.
4. Load a page, or run the matching test (`test_db_connection`, the
   email `--test`), before moving on.

---

## 8. Adding a new setting (developers)

1. Add it to `.env.example` with a `;` comment saying what it does, where
   to get the value, and what blank means. No `#` comments (§3).
2. Read it as `$env['NEW_KEY'] ?? ''` and `trim()` it. Make **blank or
   missing a safe default**, so an older `.env` without the key keeps
   working. Never `die()` on a missing optional key.
3. On/off switches: blank = the normal behaviour, and only `0` turns it
   off (compare against `'0'`; don't rely on `off`, see §3).
4. Add a row to this doc's §4 table, and to §5 if it differs per
   environment.
5. Never echo a secret value back onto a page or into `user_logs`.

---

## 9. Troubleshooting

| Symptom | Likely cause |
|---|---|
| "Database config error: .env file not found" | No `.env` at the project root, or it's named `.env.txt` (Windows hides extensions; turn on File name extensions in Explorer). Copy `.env.example` to `.env`. |
| "could not parse .env file" | A `#` comment, or an unquoted value with `!`, `=`, `(`, `)` or `"`. Quote the value (§3) and run the syntax check. |
| A password "suddenly" stopped working after editing | An unquoted `;` in it cut the rest off. Single-quote it. |
| Database connection error | `DB_*` values don't match MySQL. On cPanel, check the account prefix on both the database and user names, and that the user is added to the database with All Privileges. |
| Links/redirects 404 or point at `/Barangay-RMS/...` on the live site | `BASE_URL` still has the local value; it must be blank at the domain root. |
| QR code on a released document opens localhost | `APP_BASE_URL` is blank or still local on the live server. |
| PayMongo webhook returns 400 | Wrong `PAYMONGO_WEBHOOK_SECRET` (each registered webhook has its own), or the webhook is registered at an old tunnel URL. |
| OTP codes never arrive | `MAIL_HOST` is blank (log-only: look in `uploads/mail-preview/`), or wrong SMTP settings: run the `--test` command in §4.5. |
| `OTP_ENABLED=off` didn't turn codes off | `off` reads as blank, which means on. Use `0` (§3). |
| Restore button is disabled | `BACKUP_ENCRYPTION_KEY` is blank. |
| A change seems ignored | Make sure you edited the `.env` in the folder the site actually runs from. If PHP's opcache is configured not to recheck files, restart Apache. |
