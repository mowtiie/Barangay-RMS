# Buying a Domain + Hosting (and tunnelling PayMongo locally)
For someone who has never done web hosting before.

**Scope of this file:** the stuff that happens *before* the server 
picking and buying a **domain** and a **host** (two separate purchases,
not the same thing), and exposing your local XAMPP over HTTPS so PayMongo
webhooks can reach it while you're still developing.

**The actual deployment procedure**  upload the code, create the live
database, write the production `.env`, create the first admin account,
seed the permissions matrix, turn on HTTPS  lives in
**[`SETUP.md` §7 "Deploying to production"](SETUP.md#7-deploying-to-production-live-domain)**.
Do those steps there. This file deliberately does **not** repeat them, so
there's only one deploy checklist to keep correct.

---

## 1. Minimum hosting specs for this project
A barangay-scale capstone app, not a high-traffic commercial site  the
**cheapest legitimate entry-level shared plan** covers it, as long as it
has the items below. Use this as a checklist when comparing plans.

| Requirement | Why |
|---|---|
| **PHP 8.0+** (8.2 ideally) | 8.0 is the real floor (`str_contains` etc.); match whatever XAMPP runs locally (`php -v`  currently 8.2). Vanilla PHP, no framework. |
| **MySQL 5.7+ / MariaDB 10.3+** | Matches `docs/DATABASE_SCHEMA.sql`. |
| PHP extensions: **`PDO_MySQL`**, **`fileinfo`**, **`curl`**, **`mbstring`** | PDO runs every query; `fileinfo` sniffs uploaded ID/image MIME types server-side; `curl` calls the PayMongo API; `mbstring` for name/text handling. Check the host's `phpinfo()` or ask support. |
| **Argon2 password support**  PHP compiled `--with-password-argon2` | `includes/auth-helpers.php` hashes with `PASSWORD_ARGON2ID`. Standard on XAMPP and mainstream Linux PHP packages, but a few cPanel/CloudLinux builds omit it  then account creation and resident registration break. Presales question, or check `phpinfo()` for "Password Hashing → argon2id". If a host lacks it, one line in `hash_password()` switches to `PASSWORD_DEFAULT` (bcrypt). |
| ~~GD / Imagick~~ **not needed** | QR codes (document verification) render as **inline SVG** on purpose  this project's build runs with GD disabled. Nothing built needs an image extension. |
| **`.htaccess` honored**  `AllowOverride All`, plus **`mod_rewrite`** and **`mod_headers`** | The root `.htaccess` forces HTTPS, blocks `.env`/`.git`, sets security headers, and does the `/staff` shortcut; `/uploads/.htaccess` blocks script execution. On Apache shared hosting this is normally fine; on **nginx-only** hosting `.htaccess` is ignored  avoid those. A host missing `mod_headers`/`mod_rewrite` can 500 on every page (see §5). |
| Storage **1–5 GB** | DB + resident ID/profile/announcement uploads at capstone scale. Most plans give far more. |
| Bandwidth | Unmetered or even a few GB/month is plenty  serves a barangay and a panel, not the public at scale. |
| `upload_max_filesize` ≥ 8 MB, `post_max_size` ≥ 10 MB | The app caps uploads at 5 MB (`MAX_UPLOAD_SIZE`); leave headroom. Usually editable in cPanel's "MultiPHP INI Editor". |
| **Free SSL** (Let's Encrypt / AutoSSL) | HTTPS is required for the public demo. Standard on modern hosts. |
| `shell_exec()` *(nice-to-have, not required)* | Backup & Restore uses `mysqldump` when `shell_exec` is available and **falls back to a pure-PHP export/import automatically** when it isn't (many shared hosts disable it). The feature works either way  this only changes which method runs. |
| Cron jobs *(recommended, not required)* | Drives the primary trigger for automatic backups (module 2.8.3)  see §5a. Namecheap Stellar/Stellar Plus and most cPanel-based shared plans include this. Without it, automatic backups still run as a fallback piggybacked on staff logins  see `includes/backup-helper.php`. |

**What you do NOT need:** a VPS, dedicated server, or "business/pro"
tier. Those solve traffic problems this project doesn't have. If a host
pushes you past basic shared hosting for a barangay records system,
that's more than this needs.

---

## 2. Hosting providers that fit
Treat any single "#1 best host" article with skepticism  most are
affiliate-driven rankings. That said, these show up consistently across
independent sources and all satisfy §1 (PHP 8+, MySQL, cPanel, free SSL):
**Namecheap's own hosting** (Stellar / Stellar Plus), **Hostinger**,
**A2 Hosting**, **SiteGround**, **DreamHost**, **HostGator**. Any will
run this fine at capstone scale.

**Simplest starting point:** buy hosting from **Namecheap itself**, since
you're buying the domain there  DNS connects automatically, no
nameserver step, one whole category of beginner mistakes removed.

**Optional presales question:** *"Does your shared plan allow PHP's
`shell_exec()`  specifically for `mysqldump`?"* Not a dealbreaker (the
app has a pure-PHP backup fallback), but the answer tells you which
backup method you'll get, and it's rarely documented on marketing pages
and sometimes varies by plan tier within one provider.

---

## 3. Choosing your domain name
- **"Balibago" alone is a bad anchor.** It's a common barangay name
  (Angeles City, Santa Rosa in Laguna, besides yours in Lian). A bare
  `balibago.com` is almost certainly taken and would be ambiguous
  anyway. Anchor with **Lian** or **Batangas**.
- **Say it out loud.** Residents and your panel have to type it  avoid
  hyphens, numbers, anything you'd have to spell out.
- **Signal what it is.** An "e-", "portal", or "services" in the name
  makes the purpose obvious (`ebarangay…`, `…eservices`).
- **`.com` is the safe default.** `.ph` / `.com.ph` can feel more
  officially local, but availability, price, and registration rules for
  `.ph` have shifted over the years  check current terms on Namecheap
  directly, and don't let a `.ph` search hold up your timeline if `.com`
  is available and simpler.

**Shortlist to try on Namecheap, roughly in order of preference:**
1. `ebarangaybalibagolian.com`  fully unambiguous, a bit long
2. `balibagolian.com`  short, still disambiguated by "lian"
3. `ebalibagoportal.com`  leads with "e-" and "portal"
4. `barangaybalibago.online` (or `.site`)  cheaper alt TLDs if `.com` is taken
5. `balibagoservices.com`  drops "barangay", still clear in context

**Availability changes by the minute**  search these directly rather
than trusting the list. If your top pick is gone, an "e-" prefix or a
`.online`/`.site` swap usually frees one up without making it worse.

---

## 4. Buying the domain and connecting DNS
1. **Buy the domain** on Namecheap.
2. **Buy hosting** (Namecheap or elsewhere).
3. **If hosting is NOT Namecheap:** the host emails you two
   "nameservers" (e.g. `ns1.hostname.com`, `ns2.hostname.com`). In
   Namecheap: **Domain List → Manage → Nameservers → Custom DNS** →
   paste both → Save. (If hosting *is* Namecheap, skip this  it's
   already linked.)
4. **DNS propagation takes minutes to ~24–48 hours.** Do this **at least
   2–3 weeks before your defense**, not the week of  this is the #1 way
   people get caught out.
5. Once the domain resolves to your host, **follow
   [`SETUP.md` §7](SETUP.md#7-deploying-to-production-live-domain)** for
   the code upload, database, `.env`, first admin account, and HTTPS.
   The `.htaccess` in the repo already forces HTTPS and blocks `.env` 
   §7 just has you flip two hardcoded local paths.

---

## 5. If the site 500s immediately after upload
Almost always a missing Apache module the root `.htaccess` depends on:

- **`mod_headers`**  the `Header set X-Frame-Options …` lines.
- **`mod_rewrite`**  the HTTPS redirect and the `/staff` shortcut.

Either ask the host to enable them, or wrap those blocks in
`<IfModule mod_headers.c>` / `<IfModule mod_rewrite.c>` so Apache skips
them instead of erroring. The rest of the site works without either
(you'd just lose the security headers and the `/staff` convenience URL 
`staff.php` still works as a full path).

---

## 5a. Setting up scheduled automatic backups (cron)
Module 2.8.3 (Backup & Restore) can back up the database on a schedule
with no one having to remember to click "Backup Now"  see the
"Scheduled backups" status on that page. There are two ways it can run;
set up cron if the host offers it, since it doesn't depend on a staff
member happening to log in:

1. **First, turn the feature on**: set `.env`'s `BACKUP_AUTO_INTERVAL_HOURS`
   (e.g. `24` for daily) and optionally `BACKUP_AUTO_RETAIN` (how many
   scheduled backups to keep; defaults to 14). Leave it blank/unset to
   keep automatic backups off entirely.
2. **cPanel Cron Jobs** (Namecheap Stellar/Stellar Plus and most shared
   plans): *cPanel → Cron Jobs → Add New Cron Job*. Pick a schedule at
   least as frequent as your interval above (e.g. "Once per day" for a
   24-hour interval  running more often than the interval is harmless,
   it just no-ops until a backup is actually due), and set the command
   to:
   ```
   php /home/USERNAME/public_html/scripts/run-scheduled-backup.php
   ```
   (adjust the path to wherever the app is actually deployed on that
   account). No URL/webhook version of this exists on purpose  cron
   jobs like this run server-side via the PHP CLI, not over HTTP, and
   `/scripts` is blocked from web access by its own `.htaccess` anyway.
3. **No cron available?** Leave step 1 done and skip step 2  the app
   falls back to checking whether a backup is due on staff page loads
   (`maybe_run_automatic_backup()` in `includes/backup-helper.php`,
   called from every logged-in staff request). Less reliable (depends on
   staff actually visiting the admin side often enough), but it's
   automatic with zero hosting-side setup, and running both at once is
   safe  they share the same due-check and never produce duplicate
   backups.

## 5b. Scheduled data retention (cron)
The daily cleanup that permanently deletes/erases personal data on the
schedule published in the Privacy Policy (`includes/data-retention.php`).
Unlike backups it is **on by default**, because the published policy
promises it. Set it up exactly like 5a:

1. **Preview first** (changes nothing):
   `php scripts/run-data-retention.php --dry-run`
2. **cPanel Cron Jobs**, once per day:
   ```
   php /home/USERNAME/public_html/scripts/run-data-retention.php
   ```
3. **No cron?** It also runs (at most once per 24h) piggybacked on staff
   page loads, like the backup fallback.
4. **After restoring an old backup**, run it once with `--force` — the
   restore brings already-erased data back.
5. **Demo/evaluation databases only:** set `.env`
   `DATA_RETENTION_ENABLED=0`, or the first staff login will erase/delete
   the seeded records old enough to fall under the schedule.

Every run is visible in the Audit Trail under the user `system`. The
periods themselves are set in the app (Settings → Data Retention), not
in `.env`. After deploying this change, run
`php scripts/migrate-permissions.php --apply` once so the new`data_retention.edit` permission exists for Chairman/Secretary (existing
grants are kept).

## 5c. Email: Electronic Payment Acknowledgements (2026-10)
After a PayMongo payment, the resident is emailed an Electronic Payment
Acknowledgement (`includes/payment-acknowledgement.php`). It goes
through any SMTP mailbox via PHPMailer (vendored in
`includes/lib/phpmailer/`, no Composer). Use a mailbox on the barangay's
own domain, so no separate email company handles residents' data.

1. **Create the mailbox:** cPanel → Email Accounts → Create, e.g.
   `noreply@yourdomain.com`. Make it a sending-only account, and have
   the barangay (Secretary/Chairman) hold its password and recovery
   details. Replies go to the contact email in Barangay Settings
   (Reply-To), so check that address is real and monitored.
2. **Deliverability:** cPanel → Email Deliverability. Make sure SPF and
   DKIM show as valid for the domain (use "Repair" if not). Without
   them, Gmail tends to file the emails as spam.
3. **`.env`:** fill in the `MAIL_*` block (see `.env.example`).
   cPanel → Email Accounts → Connect Devices shows the exact server name
   and ports (usually `mail.yourdomain.com`, port 465 / SSL):
   ```
   MAIL_HOST=mail.yourdomain.com
   MAIL_PORT=465
   MAIL_USER=noreply@yourdomain.com
   MAIL_PASS=the mailbox password
   ```
   The same values work from local XAMPP, so you can test against the
   real mailbox during development. Leave `MAIL_HOST` blank for
   log-only mode: emails are saved to `uploads/mail-preview/` instead.
4. **Test:** `php scripts/send-queued-emails.php --test you@example.com`,
   then check the inbox and the spam folder.
5. **cPanel Cron Jobs**, every 5 minutes (`*/5 * * * *`):
   ```
   php /home/USERNAME/public_html/scripts/send-queued-emails.php
   ```
   No cron? Queued emails also go out on staff page loads and when the
   paying resident opens the portal, just less promptly.
6. **Database:** if the database predates this feature, run
   `php scripts/migrate-email-log.php --apply` once (creates `email_log`).

Nothing changes on the PayMongo side: the acknowledgement is queued by
the existing `link.payment.paid` webhook, so it only works while that
webhook is registered and reachable (section 6 locally, the real domain
once deployed). Check your host's hourly sending limit with Namecheap;
one barangay's acknowledgements should be far below it.

## 5d. One-time login codes (OTP) (2026-10)
Codes at resident registration and at resident + staff login
(`includes/otp.php`, `docs/OTP_PLAN.md`). They're sent with the email
setup from 5c, so do 5c first; SMS (Semaphore) is only the fallback.

1. **Database:** `php scripts/migrate-otp.php --apply` (adds `otp_codes`,
   `trusted_devices`, and `email_verified_at` on `users` and
   `resident_records`). Deploy code and migration together.
2. **Staff emails must be real:** every staff login now needs a code
   sent to that account's email, so check each account's email in
   System Users before going live.
3. **Locked out of the System Administrator account** (lost access to
   its email): from cPanel → Terminal,
   `php scripts/reset-staff-email.php --username=admin --email=new@yourdomain.com`.
   It emails the old address and logs to the Audit Trail.
4. **Emergency off-switch:** `.env` `OTP_ENABLED=0` makes logins skip the
   code and registration skip the email check. Set it back to blank afterwards.
5. **Defense tip:** log in once beforehand on the demo laptop with
   "Remember this device" ticked, then show one fresh code login live.

## 5e. Registration location check (2026-10)
Registration checks the resident's location against the real Barangay
Balibago boundary (`includes/location-check.php`,
`assets/data/balibago-boundary.geojson` from OpenStreetMap) and shows it
on a map (Leaflet, vendored in `assets/vendor/leaflet/`).

1. **Database:** `php scripts/migrate-location-check.php --apply` (adds
   `gps_accuracy_m` and `gps_in_boundary` to `resident_records`).
2. **HTTPS is required:** browsers only give a location to a page served
   over HTTPS (or `localhost`), so registration can't work on plain HTTP.
3. **Map tiles** load from OpenStreetMap's tile servers in the viewer's
   browser. Their usage policy allows light use like this; if the portal
   ever gets heavy traffic, switch to a tile provider with an account.
4. **Accuracy limit:** a fix less precise than 500 m is refused
   (`GPS_MAX_ACCURACY_M`), so registering from a laptop on Wi-Fi often
   won't work. Use a phone with GPS on.
---


## 6. Testing PayMongo Webhooks Locally (ngrok)
PayMongo needs a **public HTTPS URL** to send webhook notifications to
(`payment.paid`, `payment.failed`)  it cannot reach `localhost`, so
your XAMPP setup needs a temporary tunnel while you develop payments on
your own machine.

1. **Download ngrok** from [ngrok.com/download](https://ngrok.com/download)
   for Windows, unzip anywhere (e.g. `C:\ngrok\`).
2. **Sign up for a free ngrok account** and copy your authtoken from the
   dashboard.
3. Run once:
   ```
   ngrok config add-authtoken YOUR_TOKEN_HERE
   ```
4. **Start the tunnel** on whatever port Apache uses (80 by default):
   ```
   ngrok http 80
   ```
5. ngrok prints a temporary public URL like
   `https://a1b2c3d4.ngrok-free.app` that forwards to your local XAMPP.
6. Set that URL as `APP_BASE_URL` in your local `.env` (so the app builds
   correct absolute URLs), then **register the webhook endpoint** in the
   PayMongo Dashboard (**Developers → Webhooks → Add endpoint**):
   ```
   https://a1b2c3d4.ngrok-free.app/Barangay-RMS/modules/webhooks/paymongo-webhook.php
   ```
   (`Barangay-RMS` = your project folder name under `htdocs`; drop it if
   you serve the project from the web root.)
7. Run a test payment (PayMongo's success / decline test cards)  the
   webhook hits your ngrok URL, which forwards to the local file.

**Things that trip people up:**
- **Free ngrok URLs change every restart.** Reopen the terminal later →
  new address → update `APP_BASE_URL` *and* the PayMongo dashboard
  endpoint before testing again.
- **Keep the ngrok terminal open** the whole session  closing it kills
  the tunnel.
- ngrok's local inspector at `http://127.0.0.1:4040` shows every request
  PayMongo sent (headers, payload, response code)  the fastest way to
  debug a webhook that isn't firing.
- **Local dev only.** Once deployed you register the webhook against your
  real domain and ngrok is no longer needed.

---

## 7. Timeline
1. **Now:** buy domain + hosting, start DNS propagating.
2. **During development:** finish Phases 10–12 on XAMPP, using ngrok (§6)
   to fully test the PayMongo webhook before deploying.
3. **~2–3 weeks before defense:** do
   [`SETUP.md` §7](SETUP.md#7-deploying-to-production-live-domain)
   once, end to end.
4. Create the first accounts on the live copy: the System Administrator
   with `scripts/create-admin.php`, then the Chairman, Secretary and Health
   Worker with `scripts/seed-demo-data.php` (its accounts are real and
   reachable, since every login needs a code). No real resident PII
   pre-defense.
5. **Test every major flow on the live domain**  registration, document
   request, payment (test mode), court reservation. "Worked on
   localhost" ≠ "works live": file permissions, PHP version, and
   disabled functions are the usual surprises.
6. Keep XAMPP as your real dev environment throughout  the live site is
   for demoing, not for continuing to build on.

## Schema migration: place of birth split (2026-10)
If the database predates the City/Province split, back it up (Backup &
Restore), then run once:

```
php scripts/migrate-split-place-of-birth.php           # dry run: shows how each value will split
php scripts/migrate-split-place-of-birth.php --apply
```

It adds `pob_city` / `pob_province`, backfills them from the old `pob`
text ("Lian, Batangas" -> Lian / Batangas; a trailing "Philippines" is
dropped), drops `pob`, and converts old survey answers. Safe to re-run.
The app code requires the new columns, so deploy code and migration together.

## Schema migration: document validity (2026-10)
If the database predates document validity periods, back it up, then run once:

```
php scripts/migrate-document-validity.php           # dry run
php scripts/migrate-document-validity.php --apply
```

Adds `document_type.validity_months` (seeded: Barangay Clearance /
Certificate of Indigency / Certificate of Residency = 6 months, Barangay
ID = 36) and `document_request.validity_months_at_release`, backfilled
for every already-Completed request at TODAY's `document_type` setting
(the exact setting at each one's own release date was never recorded
before this feature existed). Safe to re-run. The app code requires
both columns, so deploy code and migration together — same as the
place-of-birth migration above.
