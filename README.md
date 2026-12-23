# Barangay Balibago, Lian: Census Records and E-Services Portal

A web-based Census Record Management System with an E-Services Portal for Barangay Balibago, Lian, Batangas. It replaces paper census records with a searchable system and lets residents complete common barangay transactions online.

BSIT capstone project, STI College Balayan (2026).

![Public home page](docs/screenshots/home.png)

## What it does

**Residents Portal** (public)

- Register with a government ID, which staff verify before the account gets full access
- Request a Barangay Clearance, Certificate of Indigency, Certificate of Residency or Barangay ID, issued on the spot when free or as soon as payment goes through
- Reserve the barangay court and pay online
- Take the census and report household members
- Read announcements, ask the rule-based FAQ assistant, and check any issued document by its QR code

**Record Management System** (staff)

- Resident, household, blotter, dispute and barangay employee records
- Census review with duplicate detection, one-time census rounds, field work and the quarterly Community Based Monitoring Report
- Walk-in registration and walk-in document issuance
- Fees, revenue and payment acknowledgements
- Population, voter, vaccination, employment, education, household, senior citizen, deceased resident, blotter and audit trail reports, with CSV and print export
- Staff accounts, a role permission matrix, encrypted backup and restore, and configurable data retention

## Screenshots

| Court reservation | Resident records |
|---|---|
| ![Court reservation calendar](docs/screenshots/court.png) | ![Resident records list](docs/screenshots/residents.png) |

| Document request | Census reports |
|---|---|
| ![Document request](docs/screenshots/documents.png) | ![Household composition report](docs/screenshots/report.png) |

All names and records shown are made-up sample data.

## Roles

| Role | Scope |
|---|---|
| Barangay Chairman | Everything the Secretary does, plus employee records, audit trail, fees, data retention and census rounds |
| Barangay Secretary | Records, verification, census review, documents, reservations, announcements and reports |
| Barangay Health Worker | Census data collection and household field work |
| System Administrator | IT only: staff accounts, permissions, backup and restore, audit trail. No access to resident records |
| Resident | The public portal |

Every page and endpoint checks permissions on the server.

## Tech stack

- PHP 8 (no framework, no Composer), MySQL or MariaDB through PDO
- Plain HTML, CSS and JavaScript, no build step
- PayMongo (payments), Semaphore (SMS), SMTP via PHPMailer (email), all optional and off until configured

## Quick start

Requires XAMPP, or Apache with PHP 8 and MariaDB.

```bash
git clone https://github.com/mowtiie/Barangay-RMS.git
cd Barangay-RMS
cp .env.example .env                                      # set the database name and password
php scripts/setup/setup-database.php --apply              # create the database and permissions
php scripts/setup/create-admin.php                        # the first System Administrator
php scripts/seed/seed-demo-data.php --mode=mock --yes     # optional: sample accounts and records
```

The seeder prints the demo passwords once. Set `OTP_ENABLED=0` in `.env` to sign in locally without a mail server. Then open the project in your browser; staff sign in at `/staff`. Full instructions are in [docs/guides/SETUP.md](docs/guides/SETUP.md).

## Tests

`tests/` holds end-to-end suites that run against a throwaway copy of the app and database: 333 functions and scenarios, 2,101 runs. See [tests/README.md](tests/README.md). They expect a Windows XAMPP install.

## Security and privacy

The system handles personal data under the Data Privacy Act of 2012 (RA 10173): role-based access, prepared statements, CSRF protection, output escaping, one-time login codes, an audit trail, and scheduled deletion of personal data. It is an academic project and has not had an independent security review. Review it, and keep PHP patched, before using it with real data.

## Documentation

See [docs/](docs/README.md): functional spec, database schema, setup, deployment and testing guides.

## Credits and license

Built by the proponents as their capstone project.

All rights reserved, see [LICENSE](LICENSE). It bundles PHPMailer (LGPL 2.1), php-qrcode (MIT) and Quill (BSD 3-Clause). The home page photo is a placeholder from [Wikimedia Commons](https://commons.wikimedia.org/wiki/File:Cebu_City_Hall_Cebu_Philippines.jpg), CC BY-SA 4.0, and is not a photo of the barangay.
