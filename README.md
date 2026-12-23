# Barangay Balibago, Lian: Census Records and E-Services Portal

A web system that keeps a barangay's census records and lets residents request documents and reserve the court online. It was built for Barangay Balibago, Lian, Batangas, as a BSIT capstone project at STI College Balayan (2026).

| Residents Portal | Record Management System |
|---|---|
| ![Public home page](docs/screenshots/home.png) | ![Resident records list](docs/screenshots/residents.png) |

Sample data. [More screenshots](docs/SCREENSHOTS.md)

**[Try the live demo](https://mowtiie.github.io/Barangay-RMS/):** browse the system as a visitor, a resident or any staff role. It is read-only.

## Features

- Barangay documents issued online, each copy verifiable by QR code
- Court reservations with online payment
- Census submissions, review, rounds and household field work
- Resident, household and blotter records, with printable reports
- Role permissions, audit trail, encrypted backups and data retention

[Full feature list and roles](docs/FEATURES.md)

## Built with

PHP 8, MySQL or MariaDB, and plain HTML, CSS and JavaScript. No framework or build step. PayMongo, SMS and email are optional.

## Quick start

With XAMPP, or Apache, PHP 8 and MariaDB. Clone into the web root (`htdocs` in XAMPP):

```bash
git clone https://github.com/mowtiie/Barangay-RMS.git
cd Barangay-RMS
cp .env.example .env                                      # set the database name and password
php scripts/setup/setup-database.php --apply              # create the database
php scripts/seed/seed-demo-data.php --mode=mock --yes     # sample accounts and records
```

The last command prints the demo passwords once. Set `OTP_ENABLED=0` in `.env` to sign in without a mail server. Staff sign in at `/staff`.

## Documentation

[Features](docs/FEATURES.md) · [Setup](docs/guides/SETUP.md) · [Deployment](docs/guides/DEPLOYMENT_GUIDE.md) · [Settings](docs/guides/ENV.md) · [Tests](tests/README.md) · [All docs](docs/README.md)

## Privacy

The system handles personal data under the Data Privacy Act of 2012 (RA 10173). It is an academic project without an independent security review, so review it before using real data.

## License

All rights reserved. See [LICENSE](LICENSE) for this and the bundled third-party parts. The home page photo is a placeholder from [Wikimedia Commons](https://commons.wikimedia.org/wiki/File:Cebu_City_Hall_Cebu_Philippines.jpg) (CC BY-SA 4.0), not a photo of the barangay.
