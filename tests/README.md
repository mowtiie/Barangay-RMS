# Automated tests

End-to-end tests of the running system: 333 functions and scenarios, 2,101 runs. They were written with an AI assistant (Claude) and drive a throwaway copy of the app over HTTP.

## What they do

`run_all.py` makes a **separate copy** of the application in `testapp/`
(never the real database or the real `.env`), creates a fresh `census_test`
database, seeds the demo accounts and renames them to the `mock.*` test logins with random passwords, starts PHP's built-in server on port
8099 and a stand-in PayMongo on port 8098, and then runs every suite in order:

| Suite | Covers |
|---|---|
| `suite_crud.py` | Resident, Household, Blotter, Officials, System Users: add, search, view, edit, archive |
| `suite_auth.py` | staff login (password and one-time code), logout, access control, CSRF, SQL and script injection |
| `suite_docs.py` | walk-in issuance, print, reprint, revoke, QR verification, revenue |
| `suite_reports.py` | the six reports and the audit trail: view, filters, CSV, print, totals against the database |
| `suite_resident.py` | resident login, online document request, payment webhook, My Documents, print copies |
| `suite_court.py` | court booking, payment, reschedule, cancel, refund, blocked dates, expiry |
| `suite_survey.py` | health-worker intake, online survey, duplicate check, review |
| `suite_register.py` | resident registration (form and ID upload, then the email code), staff verification |
| `suite_resident_extra.py` | validation, weeding, sorting, paging, bulk archive, role checks |
| `suite_system.py` | announcements, permissions, e-service switches, fees, settings, purposes, chatbot, password reset, data retention, backup and restore |
| `suite_census.py` | sitios, census rounds, field work, quarterly CBMR, vaccination, employment, educational attainment and household composition reports |
| `suite_more.py` | Dispute Settlement, Blotter Reasons, the FAQ page, and the resident profile (preferences, email change with a code, the wait between codes) |
| `suite_integration.py` | six start-to-finish scenarios |
| `suite_perf.py` | page speed with about 3,000 residents |

## How to run

1. Start Apache and MySQL in XAMPP (the scripts use `C:/xampp/...`).
2. From this folder, `py -X utf8 run_all.py` (about five minutes). It needs Python 3 only; no packages. To run some suites: `py -X utf8 run_all.py auth court`.
3. `py -X utf8 show.py` prints the results, which are saved in `results.json`.

The copy's `.env` sets `ID_SCREENING_BLOCK=0`: the tests upload a 1-pixel image as the ID, which the screening would refuse. Screening still runs and records its verdict; its accuracy is tested separately (`id-screening-test.php`).

Only the copy under `testapp/` is changed. The copy's payment address points
at the stand-in service; the real `includes/paymongo-helper.php` is not touched.

## What they do not cover

Real PayMongo checkout, real email and text delivery, a phone's GPS, other
browsers, and user acceptance by real users. These are manual checks.
