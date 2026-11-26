# Tesseract and GD setup (ID screening)

The ID photo check (defense item A3, `docs/plans/ID_VALIDATION_PLAN.md`) has two parts:

- **Image checks** need only the PHP **GD** extension. They run everywhere GD is on.
- **Text checks** need the **Tesseract** program. If it is missing, they are skipped and
  registration still works; staff just see "text check skipped".

## 1. GD (local XAMPP)

1. Open `C:\xampp\php\php.ini`, find `;extension=gd` and remove the semicolon.
2. Restart Apache in the XAMPP Control Panel.
3. Check: `php -m` lists `gd`.

## 2. Tesseract (Windows laptop)

1. Download the Windows installer from the UB Mannheim build (linked from the Tesseract project page:
   https://github.com/tesseract-ocr/tesseract, "Installation") and run it. English data (`eng`) is enough.
2. Note the install folder, normally `C:\Program Files\Tesseract-OCR`.
3. In `.env` set `TESSERACT_PATH=C:\Program Files\Tesseract-OCR\tesseract.exe`.
4. Check in a terminal: `"C:\Program Files\Tesseract-OCR\tesseract.exe" --version`.

## 3. Live host

The host (cPanel shared hosting) was checked on 2026-11-08: `shell_exec`, `exec` and `proc_open` are allowed, GD and exif are on,
Tesseract is **not installed**. Leave `TESSERACT_PATH` blank there. The live site runs the image checks and the
census match; the text checks are shown from the laptop.

Delete any temporary test page (for example `tess-check.php`) from the live site once the check is done.

## 4. Database

`php scripts/migrations/migrate-id-screening.php --apply` creates the `id_screenings` table.

## 5. Check that screening works

`php docs/thesis/testing/id-screening-test.php` draws sample cards and prints how the screening judges them (add `--write` to save
`docs/thesis/testing/id-screening-results.md`). It reads `TESSERACT_PATH` from `.env`; without it only the image checks run.
