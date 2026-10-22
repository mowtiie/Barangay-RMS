# Plan: patch the PHP remote code execution flaws (php2shell)

Status: draft, nothing done yet. Written 2026-10-22. Resume from "Open items".

## 1. The problem

PHP released fixes on 2026-10-21 for two critical, unauthenticated remote code execution flaws:

- CVE-2026-109618: memory-handling bug, worst under Apache `mod_php`.
- CVE-2026-109619: use-after-free bug, can also expose memory.

Both score 9.2 (CVSS 4.0). Fixed versions: **8.5.12, 8.4.27, 8.3.36, 8.2.35**. PHP 8.1 and older got no official
release (hosts such as cPanel publish their own backports). Sources disagree on whether it is exploited in the wild;
treat it as urgent anyway. The details leaked before the patches did.

Sources (read the official php.net advisory before acting; these summaries were not checked against it):
Rapid7, Tenable, watchTowr, Qualys, BleepingComputer, Plesk, GoDaddy, InMotion.

This is a bug in PHP itself. Nothing in the app's code can fix it, and the fix changes no code and nothing in the printed paper.

## 2. Where we are exposed

| Where | Now | Risk |
|---|---|---|
| Demo laptop (XAMPP) | PHP 8.2.12 on Apache 2.4.58 through `mod_php` (`php8apache2_4.dll`) | Vulnerable, worst-case SAPI. Reachable from the internet while ngrok is up |
| Live site (Namecheap shared hosting) | Host-managed PHP, version not yet checked | Unknown, see section 4 |

The app does not use session upload progress (no match in the code), so turning it off breaks nothing.

## 3. Demo laptop

XAMPP for Windows had no release with a patched PHP when this was written (newest bundle: PHP 8.2.12; check
https://www.apachefriends.org/download.html again). So the fix is to swap the PHP files inside XAMPP by hand.

### Step 1: reduce exposure now
- `C:\xampp\php\php.ini` line 1560: set `session.upload_progress.enabled = Off`, restart Apache. Partial mitigation for 109619 only.
- Keep the ngrok tunnel down except while demoing (and for the PayMongo webhook test).

### Step 2: back up
- Copy `C:\xampp\php` to `C:\xampp\php_8.2.12_backup`, and copy `php.ini` and `apache\conf\extra\httpd-xampp.conf`.
- Rollback is: stop Apache, restore the folder, start Apache.

### Step 3: swap in the patched PHP
- Download the official **PHP 8.2.35 x64 Thread Safe** zip from windows.php.net (the VS16 build, which matches XAMPP's compiler, so `php8apache2_4.dll`, the extensions and Apache 2.4.58 should stay compatible). Thread Safe is required for the Apache module.
- Extract it into its own new, empty folder. Verify the SHA256 against the one published on windows.php.net before using it.
- Stop Apache. Copy the new files over `C:\xampp\php`, keeping the existing `php.ini` (it holds the XAMPP settings, extensions and paths).
- Start Apache. Check `php -v` shows 8.2.35 and a page loads.
- Why 8.2.35 and not 8.3: it is the minor version the app was tested on. Moving to 8.3 or newer is section 5.

### Step 4: verify the app
- `docs/thesis/testing/run_all.py`: all 329 functions pass (restore `results.json` afterward with `git checkout`).
- Study drills: 22 of 22 (scratchpad `drill_test.py`, or rerun the drills in `docs/study/DRILLS.md`).
- Click through in Chrome: staff login, resident login, a document request, a test payment, a PDF or print page.
- Confirm Apache's error log is clean: `C:\xampp\apache\logs\error.log`.

## 4. Live site (Namecheap)

I cannot change this from here. The host owns PHP, so the work is in their control panel, and nothing on our side needs to be deployed.

1. Check the PHP version the site runs: cPanel, Software, **Select PHP Version** (CloudLinux), or MultiPHP Manager.
2. Choose **8.2.35 or newer** if Namecheap already offers it. If it still shows an older 8.2.x, check Namecheap's status page and security announcements for their patch date, and look for a cPanel/CloudLinux backport notice. Their updates may lag the PHP release by days.
3. If the site's PHP is 8.1 or older, move it to 8.2 or newer (test first: see section 5), since 8.1 has no official fix.
4. Open a Namecheap support ticket asking for the date their PHP builds include the 2026-10-21 fixes, if the panel does not say.
5. In the same PHP settings page, switch off session upload progress if the option is exposed (INI editor: `session.upload_progress.enabled = Off`).
6. After any version change, load the site and run a short smoke test: login with each role, a document request, the payment webhook, QR verification, a backup. Check the error log.
7. Keep a note of the version and date for the defense Q&A (see below).

Also: the live `.env` is not touched by this. Nothing needs redeploying, unless the host forces a new PHP extension set (for example if `fileinfo`, `pdo_mysql`, `mbstring`, `curl` and `openssl` are not enabled after a version change; re-enable them in Select PHP Version).

## 5. After the defense

- PHP 8.2 reaches end of life on **2026-12-31**. Plan the move to 8.3 or newer on both the laptop and the host.
- Re-run the full test suite on the new version, and the study drills.
- Watch for deprecation notices in the error log; the app has not been tested on 8.3 or newer yet.
- Update the PHP version mentioned in `docs/guides/ENV.md` and any setup docs if they name 8.2.

## 6. Defense Q&A note

If the panel asks about security: the app is hardened (prepared statements, CSRF, escaping), but a flaw in PHP itself is outside the app. Our answer is that we track PHP security releases and patch the runtime (XAMPP laptop, then the Namecheap host); the live host's PHP version is a setting we check, not code we change.

## 7. Open items

- [ ] Do Steps 1 and 2 on the laptop (safe, reversible).
- [ ] Decide who downloads the PHP zip (user, or Claude with the user approving the exact file) and verify its SHA256.
- [ ] Do Steps 3 and 4 on the laptop.
- [ ] Check the Namecheap PHP version and its patch status (section 4); record the answer here.
- [ ] Re-read the official php.net advisory and confirm the fixed versions and the 109619 mitigation.
- [ ] After the defense: plan the PHP 8.3 or newer move.
