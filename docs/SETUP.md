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

1. Open **phpMyAdmin** — http://localhost/phpmyadmin
2. Click **New** (left sidebar) → database name **`census_db`** → collation
   `utf8mb4_general_ci` (or leave default) → **Create**.
3. With `census_db` selected, click the **Import** tab.
4. Choose file → select `docs/DATABASE_SCHEMA.sql` from the project → **Go**.
5. You should see all the tables appear on the left (residents, households,
   document_requests, user_logs, etc.).

The schema file only creates tables — it doesn't insert any accounts or
sample data.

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

If you see a "Database config error" message, it means either `.env` is
missing/mis-copied, or the DB credentials in it don't match your MySQL
setup — re-check step 5.

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| "Database config error: .env file not found" | You skipped step 5 — copy `.env.example` to `.env`. |
| "could not parse .env file" | A line uses `#` for comments instead of `;`, or has stray characters. Compare against `.env.example`. |
| Blank page / 500 error | Check Apache's error log (`xampp/apache/logs/error.log`) — usually a PHP version mismatch or missing extension. |
| Can't log in to admin side | No staff account exists yet — run `php scripts/seed-demo-data.php --yes` (it prints the logins), or insert one manually with a proper `password_hash()` value. |
| MySQL won't start in XAMPP | Port 3306 conflict (another MySQL/MariaDB instance running) — stop the other service or change the port in XAMPP's `my.ini`. |
