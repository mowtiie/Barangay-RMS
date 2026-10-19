# Conclusion

Follows the school guide: a short summary, then the conclusions in the order of the findings, then the
recommendations. No tables or figures, no indentation. Updated 2026-10-18 for the final test run
(329 functions and scenarios, 2,097 runs), the sitio Health Worker assignment (household ranges were
removed), walk-in issuance, dispute settlements and the code-based password reset.

The developers developed the Web-Based Census Record Management System with an E-Services Portal for Barangay Balibago, Lian, Batangas, whose census, household, blotter and document records were kept on paper and whose residents had to go to the barangay hall for every service. The Residents Portal lets verified residents request and pay for barangay documents, reserve the barangay court, take the census survey, read announcements and ask a chatbot. The Record Management System lets the Barangay Chairman and the Barangay Secretary keep the resident, household, blotter, document and revenue records and the reports, the Barangay Health Workers collect the household data and prepare the quarterly report, and the System Administrator manage the accounts and the backups, each limited to the role.

The developers followed the Rapid Application Development model and wrote the system in PHP with a MySQL/MariaDB database. In unit, integration and system testing, 329 functions and scenarios were run 2097 times, and every run passed once the defects found in the first run were corrected. The barangay accepted the system in the approval letter for the implementation (Appendix F).

## Conclusions

The system computerizes the record keeping of the barangay. Resident, household, blotter, dispute settlement and officials records can be added, searched, edited and archived, residents who are deceased or have moved out are kept on record but left out of the active lists, and personal data that has served its purpose is deleted on a published schedule. The module tests of these records passed in every run.

The search function lets the Barangay Secretary and the Barangay Chairman find a resident by name and narrow the list with filters, sorting and paging, and the tests found the right records every time. Every main page also answered in well under two seconds with about 3,000 residents on record.

The security module protects the records. Each login can ask for a one-time code, a resident who forgets the password can reset it with a code sent to the email address on file, each staff role can open only its own modules, the System Administrator cannot read resident records, and every change is written to an audit trail. The access control, request token, injection and script tests passed, so the private information of residents is closed to people who are not allowed to see it.

The backup and restore function lets the System Administrator back up the database in an encrypted file and restore it. The restore tests brought the data back to the state of the backup, refused wrong files and refused a restore that was not confirmed.

The court reservation module lets residents check the calendar, book and pay online without visiting the barangay hall. A paid reservation is confirmed without staff approval, double booking was refused in every test, and staff could reschedule or cancel a reservation and track the refund.

The chatbot answers the common questions of residents about documents, tracking, the court, the census, registration and payments, and it gives a polite reply to questions it does not know.

The e-services let residents request barangay documents without going to the hall, and the staff can still issue a document on the spot to a resident who comes in. A paid document is issued the moment the payment is confirmed, free documents are issued at once, each copy carries a QR code that anyone can verify, and the payment appears in the revenue records. Payment was tested with a stand-in service and not with PayMongo itself, so the real checkout must still be checked on the live site.

The reports module produces the population, gender list, voter status, vaccination, employment, senior citizen, deceased residents, household composition, educational attainment and blotter reports and the audit trail. In the tests of every report, the totals and the listed rows matched the records in the database, and each report can be filtered, exported as a CSV file and printed.

The census recording functions let the barangay do its household roster visit and its quarterly report in the system. The Barangay Chairman schedules a census round for a period, and each household belongs to the Barangay Health Worker of its sitio. In the field work, the Health Worker goes through a checklist for each household, confirms its toilet, water and garbage facts, and sends the changes for review by the Barangay Secretary, and the system warns when two records look like the same person. The sitios are kept in one list, and the quarterly CBMR is counted from the household and resident records and submitted by the Health Worker. The tests of the census rounds, the field work, the sitios and the quarterly CBMR passed in every run, and a closed round and a submitted report could not be changed.

Taken together, the developers were able to meet the objectives of the study. 2097 of 2097 automated test runs (unit, integration and system testing) passed once the defects found in the first run were corrected, and the Punong Barangay accepted the system in a signed approval letter (Appendix F).

## Recommendations

Based on the conclusions, the developers recommend the following to the barangay and to future developers of the system:

- Check the parts that the tests could not cover on the live site before real records are entered: the real PayMongo checkout, the delivery of emails and text messages, the location check on a phone with GPS, and the use of other browsers.
- Add offline data entry for the Barangay Health Workers, because the system needs an internet connection even for the census done during house visits.
- Add the printable resident information sheet that the module description promises but the system does not have yet.
- Add a treasurer role, since the Barangay Captain said the treasurer usually issues clearances.
- Decide, with the barangay, how blotters that involve minors or violence against women and children should be handled, because the Barangay Chairman and the Barangay Secretary can read all blotters in the system.
- Link the barangay's own PayMongo account and settle with the barangay how online payments will reach its bank account, since the barangay now uses checks and holds no cash.
- Teach the users with the user guide and keep the backups safe, including the backup key, which is needed to restore them.

For further study, the developers suggest studying how residents without a smartphone or an email address can use the e-services, and adding other transactions of the barangay, such as a job posting module.
