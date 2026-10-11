# Modules and submodules: the paper and the current system

Made 2026-10-12. The paper column is read from the Requirements Documentation section of `paper/Web-Based Census Record Management with
E-Services Portal Final v2.docx` (Figures 1 to 8). The system column is the code as it is now (`README.md`, `docs/MODULE_SPEC.md`, the staff
menu in `includes/admin-sidebar.php`). Numbers marked * are the system documents' own numbers and are not in the approved written spec.

Status: **same** = same module and name; **renamed** = same module, different name; **missing in paper** = built but not in the paper;
**stale text** = in the paper but its description no longer matches the system.

## 1. The paper's list (as written)

```
1.0 Residents Portal
  1.1 Services
    1.1.1 Document Request
    1.1.2 Service Request Tracker
    1.1.3 Survey
    1.1.4 Court Reservation Schedule
  1.2 Chatbot
  1.3 Announcements
  1.4 About
2.0 Record Management System
  2.1 Administrative Records
  2.2 Resident Records
    2.2.1 Resident Verification
  2.3 Document Request
  2.4 Blotter Records
  2.5 Household Records
  2.6 Revenue Records
    2.6.1 Fees and Validity
  2.7 Reports  (9: Population, Gender List, Voter Status, Vaccination, Employment, Senior Citizen,
                   Deceased Residents, Blotter, Audit Trail)
  2.8 Utilities
    2.8.1 System Users
    2.8.2 Backup and Restore
    2.8.3 Role Permissions
    2.8.4 Settings  (Barangay, Document Purposes, Data Retention)
```

## 2. The current system's list

```
1.0 Residents Portal
  1.1 Services
    1.1.1 Document Request
    1.1.2 Request Tracker (My Documents)
    1.1.3 Census (with My Household)
    1.1.4 Court Reservation
  1.2 Chatbot
  1.3 Announcements
  1.4 About
  Supporting features (not numbered): registration and verification (GPS and ID), login with one-time code,
    forgot password, My Profile, Privacy Policy and Terms, payment acknowledgement email,
    public document verification page, automatic data retention
2.0 Record Management System
  2.1 Barangay Employee Records
  2.2 Resident Records
    2.2.1* Resident Verification
    2.2.2* Census Review & BHW Intake (with Possible Duplicates)
  2.3 Document Request (Walk-in Issuance, Issued Documents)
    2.3.1* Court Reservations (staff)
    2.3.2* Announcements (staff)
    2.3.3* Payment Acknowledgements (staff view)
  2.4 Blotter Records
    2.4.1 Dispute Settlement (menu: Dispute Records)
    2.4.2* Blotter Reasons
  2.5 Household Records
    2.5.1 Census Rounds (house visits and field work)
    2.5.2* CBMR (quarterly report)
  2.6 Revenue Records
    2.6.1 Fees & Validity
    2.6.2* Document Purposes
  2.7 Reports  (11: Population, Gender List, Voter Status, Senior Citizen, Vaccination, Employment,
                   Educational Attainment, Household Composition, Deceased Residents, Blotter, Audit Trail)
  2.8 Utilities
    2.8.1 System Users
    (2.8.2 Activity Logs: withdrawn)
    2.8.3 Backup & Restore
    2.8.4 Role Permissions
    2.8.5 Barangay Settings (menu: Barangay Information)
    2.8.6 Sitios
    2.8.7* Data Retention Periods
  Staff My Profile; Downtime copy (read-only laptop copy for when the internet is down), not numbered
```

Staff menu groups in the system: Requests & Services, Census, Records, Reports, Settings, Administration.

## 3. Side by side

| Paper | System | Status |
|---|---|---|
| 1.0 Residents Portal | 1.0 Residents Portal | same |
| 1.1 Services | 1.1 Services | same |
| 1.1.1 Document Request | 1.1.1 Document Request | same |
| 1.1.2 Service Request Tracker | 1.1.2 Request Tracker (My Documents) | renamed |
| 1.1.3 Survey | 1.1.3 Census (with My Household) | renamed; My Household missing in paper |
| 1.1.4 Court Reservation Schedule | 1.1.4 Court Reservation | renamed |
| 1.2 Chatbot | 1.2 Chatbot | same; stale text if it mentions checking a status |
| 1.3 Announcements | 1.3 Announcements | same |
| 1.4 About | 1.4 About | same |
| (none) | Registration, login with code, forgot password, My Profile, Privacy and Terms, verification page | missing in paper as modules |
| 2.0 Record Management System | 2.0 Record Management System | same |
| 2.1 Administrative Records | 2.1 Barangay Employee Records | renamed |
| 2.2 Resident Records | 2.2 Resident Records | same |
| 2.2.1 Resident Verification | 2.2.1* Resident Verification | same |
| (none) | 2.2.2* Census Review & BHW Intake (Possible Duplicates) | missing in paper |
| 2.3 Document Request | 2.3 Document Request | same |
| (none) | 2.3.1* Court Reservations (staff) | missing in paper |
| (none) | 2.3.2* Announcements (staff) | missing in paper |
| (none) | 2.3.3* Payment Acknowledgements | missing in paper |
| 2.4 Blotter Records | 2.4 Blotter Records | same |
| (none) | 2.4.1 Dispute Settlement | missing in paper |
| (none) | 2.4.2* Blotter Reasons | missing in paper |
| 2.5 Household Records | 2.5 Household Records | same |
| (none) | 2.5.1 Census Rounds | missing in paper |
| (none) | 2.5.2* CBMR | missing in paper |
| 2.6 Revenue Records | 2.6 Revenue Records | same |
| 2.6.1 Fees and Validity | 2.6.1 Fees & Validity | same; stale text ("number of copies that can be printed" was removed for online documents) |
| Document Purposes (under 2.8.4 Settings) | 2.6.2* Document Purposes | moved |
| 2.7 Reports, 9 reports | 2.7 Reports, 11 reports | Educational Attainment and Household Composition missing in paper |
| 2.8 Utilities | 2.8 Utilities | same |
| 2.8.1 System Users | 2.8.1 System Users | same |
| 2.8.2 Backup and Restore | 2.8.3 Backup & Restore | number differs |
| 2.8.3 Role Permissions | 2.8.4 Role Permissions | number differs; stale text ("survey" e-service) |
| 2.8.4 Settings: Barangay | 2.8.5 Barangay Settings | renamed (Barangay Information) and renumbered |
| 2.8.4 Settings: Data Retention | 2.8.7* Data Retention Periods | renumbered |
| (none) | 2.8.6 Sitios | missing in paper |
| (none) | Downtime copy, staff My Profile | missing in paper |

## 4. Numbering to settle

The paper renumbered the utilities after the Activity Logs module was withdrawn (Backup and Restore 2.8.2, Role Permissions 2.8.3, Settings
2.8.4). The system documents kept the original numbers (Backup 2.8.3, Role Permissions 2.8.4) so they line up with the first written spec.
One set has to be chosen as the source before the diagrams and the paper text are changed.
