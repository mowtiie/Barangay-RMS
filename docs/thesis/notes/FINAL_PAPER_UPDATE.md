
### 16. Weeded residents cannot authenticate (adviser, 2026-10-12)
- A resident marked Deceased or Moved Out cannot sign in, reset a password or receive a code, and the resident login says "User not found or incorrect password." for
  a wrong password, an unknown account and a weeded account alike (no account enumeration). Weeding signs out remembered devices and clears unused codes; a refused
  sign-in on a weeded account is recorded in the Audit Trail for staff. Restoring to Active gives access back.
- Paper: add to the security and access-control description, and update the login failure message in the Users Guide.

### 17. Testing tables rerun (2026-10-18)
- All suites were run again on the current app: 329 functions and scenarios, 2,097 runs, 2,097 passed, none failed (the paper still says 297 and 1,910).
  Unit testing 296 / 1,894, Integration testing 6 / 18, System testing 25 / 180 (access control, security, performance, backup and restore, payment webhook).
- New tables: Blotter Reasons, Dispute Settlement Records, FAQ Page, and six more rows in Forgot Password and Resident Profile (account info, preferences,
  email change with a code, the wait between codes, cancel, needs a login).
- Renamed: Survey Module, Survey Review Module, Survey Rounds Module are now Census Module, Census Review Module, Census Rounds Module; System Users Module is
  Staff Accounts Module; Officials and Staff Records Module is Barangay Employee Records Module.
- Census Rounds: the household-range tests are gone (ranges were removed on 2026-10-12) and the Head BHW and sitio assignment tests replace them.
- Functionality names are now short (Login, Wrong password, Add, Verify, Merge ...) as the adviser asked; the sentence that explains a test is in the
  Expected Outcome column. Census Review has Verify and Merge as two functions, and three new ones: Verify clean ones, Not a duplicate, Reject duplicate.
  The names live in `testing/functionality_names.py`.
- Paper: replace Tables 37 to 86 with the 53 tables of `extracts/Test-Tables.docx` (Tables 37 to 89, built by `testing/build-test-tables.php`); every table after Table 86
  moves down by three. Also drop the `survey_round_ranges` data dictionary table (Table 35), which no longer exists.
- Forgot Password (resident): now three steps (Find account, Enter code, New password) with six code boxes, expiry and resend countdowns, a masked destination and a live password checklist. The code is checked before the password form appears. Update the Forgot Password screenshots and the Users Guide step if they show the old single form.
