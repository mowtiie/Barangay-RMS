# Downtime copy: lookups when the internet is down

The live system runs on the web host, so when the barangay hall has electricity but no internet, staff cannot sign in. The
downtime copy is a laptop at the hall that runs the same system on XAMPP from a downloaded backup. It is **lookups only**: nothing
done on it is saved to the live system.

## What works and what does not

| Works on the copy | Does not work on the copy |
|---|---|
| Staff sign-in (no emailed code), the menu for each role | Saving anything: adding, editing, archiving, issuing a walk-in document |
| Residents, Households, Blotter, Dispute, Barangay Employee lists and their View pages | Online payments, email, SMS |
| All reports, with print | The resident portal (residents cannot sign in) |
| The document verification page for documents in the backup | Photos (a backup holds the database, not the uploaded pictures) |

The data is only as new as the backup. A yellow banner on every staff page says "Downtime copy: lookups only" and shows the date of
the backup.

## One-time setup on the laptop

1. Install XAMPP and start **Apache** and **MySQL**.
2. Put the system's folder in `C:\xampp\htdocs\Barangay-RMS` (copy it from the live site's code, or `git clone` it).
3. In phpMyAdmin create an empty database with the same name as the live one (for example `census_db`).
4. Copy `.env.example` to `.env` and set:
   - `DB_HOST=localhost`, `DB_NAME`, `DB_USER`, `DB_PASS` for the laptop's own MySQL.
   - `BASE_URL=/Barangay-RMS` and `APP_BASE_URL=http://localhost/Barangay-RMS`.
   - `READ_ONLY_MODE=1`. This is the switch that makes the copy lookups only.
   - `BACKUP_ENCRYPTION_KEY=` the same key as the live system, so the backup can be opened. Leave the PayMongo, mail and SMS settings blank.
5. Protect the laptop: a Windows password, disk encryption (BitLocker), and keep the `.env` and backup files to the people who may see
   resident records. The backup key and a copy of the data now live on this computer.

## Keeping the copy ready

- The **System Administrator** signs in to the live system, opens **Administration, Backup & Restore**, and downloads the newest backup
  (**Download**). Do this **every week** and after big changes.
- Copy the downloaded `.sql.enc` file to the laptop. The file is encrypted, so a USB stick is fine.
- Optional: restore it ahead of time (the next section) so the laptop is ready before an outage.

## When the internet is down

1. Start XAMPP (Apache and MySQL) on the laptop.
2. Load the newest backup: open a command prompt in the project folder and run

   ```
   php scripts/tools/downtime-restore.php C:\path\to\backup-20261012-080000-1a2b3c4d.sql.enc
   ```

   Type `RESTORE` when asked. If the backup was locked with a typed passphrase, it asks for it. The script refuses to run unless
   `READ_ONLY_MODE=1` is set and the database is on this computer, so it cannot overwrite the live database. It prints how many
   residents, households and documents were loaded.
3. Open `http://localhost/Barangay-RMS/modules/admin/login.php` and sign in with your normal staff account. No emailed code is asked.
4. Look things up. Anything that must be recorded, write it on paper (the barangay's own forms, such as the Data of Household roster).

## After the internet is back

1. Enter the paper records on the **live** system.
2. Remove the copy of resident data from the laptop: drop the database in phpMyAdmin and delete the backup file. Restore a fresh one
   next time.

## If something goes wrong

| Problem | Fix |
|---|---|
| "Refusing to run: set READ_ONLY_MODE=1" | Add `READ_ONLY_MODE=1` to the laptop's `.env`. |
| "Refusing to run: DB_HOST is ... not this computer" | The copy must use the laptop's own MySQL (`DB_HOST=localhost`). |
| "Incorrect passphrase, or the backup file is corrupted" | A wrong passphrase or key. Check `BACKUP_ENCRYPTION_KEY` matches the live system, or retype the passphrase. |
| A save button gives "This is the downtime copy" | Expected: the copy cannot save. Record it on paper. |
| Photos are missing | A backup does not contain uploaded pictures. |
