# Features

The system has two parts: a public Residents Portal and a staff Record Management System. Full behavior, module by module, is in [MODULE_SPEC.md](MODULE_SPEC.md).

## Residents Portal

| Feature | What residents can do |
|---|---|
| Registration | Sign up with an email code and a government ID photo. Staff verify the ID before the account gets full access |
| Document Request | Get a Barangay Clearance, Certificate of Indigency, Certificate of Residency or Barangay ID, issued at once when free or when payment is confirmed |
| My Documents | See issued documents and print numbered copies, each with its own verification QR code |
| Court Reservation | Pick a date and time, pay online and get confirmed without waiting for staff |
| Census and My Household | Answer the census and report household members, which staff review before records change |
| Announcements | Read barangay news, with optional email or SMS alerts |
| Chatbot and FAQ | Get answers to common questions |
| Document verification | Check that a document is genuine from its QR code or reference code, no account needed |
| My Profile | Manage contact details, password, notifications and remembered devices |

## Record Management System

### Requests and services
- **Announcements:** post news with images and optionally alert residents.
- **Court Reservations:** calendar and list, rescheduling, cancellation, refunds and blocked dates.
- **Document Requests:** walk-in issuance, issued documents, revocation and re-issue.

### Census
- **Census Review:** check online and health worker submissions, with a holding list for possible duplicates.
- **Census Rounds:** schedule a household sweep, record field visits and freeze the totals on closing.
- **Sitio Health Workers:** one health worker per sitio.

### Records
- **Residents** and **Households**, the core census records.
- **Resident Verification** and **Walk-in Registration** for website accounts.
- **Blotter Records** and **Dispute Settlement Records**.
- **Barangay Employee** records.
- **Revenue**, every fee collected.

### Reports
Population, Gender List, Voter Status, Senior Citizen, Vaccination, Employment, Educational Attainment, Household Composition, Deceased Residents, Blotter, Audit Trail and the quarterly Community Based Monitoring Report (CBMR).

### Settings
Barangay information and signature, fees and validity, document purposes, sitios, drop-down lists (blotter reasons, rejection reasons, civil statuses, religions) and data retention periods.

### Utilities
Staff accounts, role permissions, and encrypted backup and restore.

## Roles

| Role | Default access |
|---|---|
| Barangay Chairman | Everything the Secretary does, plus employee records, the audit trail, fees and validity, data retention, the document signature, census round scheduling and naming the Head Health Worker |
| Barangay Secretary | Resident, household, blotter, dispute, document and revenue records, verification, census review, announcements, court reservations and most reports and lists |
| Barangay Health Worker | Census intake and field work, households (no archiving), CBMR entry and a limited resident view. The Head Health Worker also assigns health workers to sitios and can close a census round |
| System Administrator | IT only: staff accounts, role permissions, backup and restore, and the audit trail. No access to resident records |
| Resident | The Residents Portal |

The System Administrator can change the staff defaults under Role Permissions, apart from the Administrator's own fixed access. Every page and endpoint checks access on the server.
