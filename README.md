# Barangay Balibago RMS

Web-based Census Record Management System with an E-Services Portal for
Barangay Balibago, Lian, Batangas. BSIT capstone project (STI College
Balayan).

Two subsystems:
- **Residents Portal** — public-facing e-services (document requests,
  court reservations, survey, announcements, chatbot).
- **Record Management System** — staff-facing census and records
  management (residents, officials, households, blotters, documents,
  revenue, reports, utilities).

## Tech stack

- PHP (procedural, no framework)
- MySQL/MariaDB via PDO (prepared statements only)
- Vanilla HTML/CSS/JavaScript (no build step)
- XAMPP for local development

## Setup

1. Clone this repo into your XAMPP `htdocs` folder.
2. Import `docs/DATABASE_SCHEMA.sql` into MySQL/MariaDB (via phpMyAdmin
   or the CLI).
3. Create a `.env` file in the project root:

   ```
   DB_HOST=localhost
   DB_NAME=your_database_name
   DB_USER=your_db_user
   DB_PASS=your_db_password
   BASE_URL=/Barangay-RMS
   ```

   Set `BASE_URL` to an empty string once deployed to a domain root.
4. Start Apache and MySQL in XAMPP.
5. Visit `http://localhost/Barangay-RMS/modules/admin/login.php` for
   staff login, or `http://localhost/Barangay-RMS/modules/resident/register.php`
   for the resident portal.

## Documentation

- `docs/MODULE_SPEC.md` — full functional spec for every module.
- `docs/DATABASE_SCHEMA.sql` — database schema.
- `docs/ROADMAP.md` — build order.
- `CLAUDE.md` — project conventions and working agreements.

Read the docs above before adding or changing a module.
