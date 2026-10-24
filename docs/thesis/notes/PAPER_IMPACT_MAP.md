# Paper impact map

Read by the `paper-sync` agent (`.claude/agents/paper-sync.md`, plan in `docs/plans/PAPER_SYNC_AGENT_PLAN.md`).
Each row says: when this system file changes, look at this part of the paper. Keep it short and edit it when the
paper's structure changes. Paths are relative to the repo root; `thesis/` means `docs/thesis/`.

## System change to paper part

| System files | What to look for in the diff | Paper part | Existing tool or file |
|---|---|---|---|
| `docs/DATABASE_SCHEMA.sql` | table added, removed, renamed; column added, removed, retyped; new foreign key | Data dictionaries (Tables 1 to 38), the entity figures (`thesis/diagrams/Fig07` to `Fig13`, `New-Entity-*`), the ERDs (`Fig14` to `Fig17`, `New-ERD-*`), `Full-ERD-All-Tables.drawio` | `thesis/dictionary/dict_check.py` (drift report), `thesis/dictionary/dict_build.py` (paste-ready tables), `thesis/notes/DICTIONARIES_AND_DIAGRAMS.txt` (figure plan) |
| `includes/admin-sidebar.php` (`admin_nav_items()`) | menu item or group added, renamed, moved, removed | Hierarchy figures (`Fig01` to `Fig05`, `New-Hierarchy-Reports`), module list, Requirements Documentation | `thesis/diagrams/README.md` |
| `includes/permissions-catalog.php`, `includes/role-guard.php`, `includes/permissions.php` | module or action added; default for a role changed | Roles and access description, access-control and security text, Roles table | `CLAUDE.md` roles table, `thesis/notes/PAPER_VS_SYSTEM.md` section 2 |
| `docs/MODULE_SPEC.md`, the module map in `CLAUDE.md`, `README.md` module tables | module added, renamed, renumbered, withdrawn | Scope and Limitations, Requirements Documentation, module list, Description of Prototype, Users Guide | `thesis/notes/MODULE_LIST_PAPER_VS_SYSTEM.md` |
| `modules/**` (a page added, removed or its fields or buttons changed) | new page, changed form fields, changed buttons or labels | Screenshots in `thesis/figures/`, Description of Prototype figure and control list, Users Guide steps | `thesis/figures/` (`fig-NN-*.jpg`) |
| `modules/resident/**` | resident-facing change | Residents Portal text, Users Guide, resident screenshots | same |
| `includes/constants.php` | document list, ID types, statuses, civil status | Document list (four documents), registration text, dropdown descriptions | `CLAUDE.md` "Canonical document list" |
| `includes/data-retention.php` (`retention_rules()`) | rule or period changed | Data Privacy and Security text, retention description | Privacy Policy text in the system |
| `includes/chatbot-rules.php`, `includes/faq.php` | answers or topics changed | Chatbot and FAQ description | |
| `includes/paymongo-helper.php`, `modules/webhooks/**` | payment flow changed | Payment description, DFD for online document request, payment test tables | `thesis/diagrams/` Fig46 and related |
| `includes/otp.php`, `modules/resident/otp.php`, login pages | sign-in or code flow changed | Security description, login and forgot-password text, Users Guide | |
| `includes/court-reservations.php`, `modules/**/court-*` | booking or policy changed | Court reservation description, DFDs Fig50 and Fig51, tests | `docs/plans/COURT_REVISION_PLAN.md` |
| `includes/survey*.php`, `includes/field-work.php`, `includes/cbmr.php`, `includes/round-assignments.php`, `includes/sitios.php` | census, rounds, field work, CBMR or sitio logic changed | Census description, DFDs Fig52 to Fig57 and Fig63, `thesis/forms/` sources | `docs/guides/CENSUS_WORKFLOW.md` |
| `includes/document-*.php`, `includes/qr.php`, `modules/verify-document.php`, `modules/admin/document-*/**` | document request, issuance, printout, fees, purposes, validity or QR changed | Document request description (online and walk-in), the four documents, fees text, DFDs Fig46 to Fig49, `thesis/figures/` printout figures | `docs/plans/DOCREQ_REVISION_PLAN.md` |
| `includes/report-*.php`, `modules/admin/reports/**` | report added, removed, filters or export changed | Reports description (Population, Gender List, Voter Status, Vaccination, Employment, Senior Citizen, Deceased, Blotter, Household Composition, Educational Attainment, CBMR), DFD Fig61, hierarchy figure for Reports | |
| `includes/auth-helpers.php`, `includes/account-recovery.php`, `includes/session.php`, `includes/csrf-token.php`, `includes/html-sanitizer.php`, `includes/init.php`, `config/db.php` | sign-in, session, recovery, CSRF or sanitising behaviour changed | Security description, login and forgot-password text and tables, security testing text | `thesis/notes/PAPER_VS_SYSTEM.md` section 2 |
| `includes/official-terms.php`, `modules/admin/officials/**` | Barangay Employee terms or rules changed | Barangay Employee Records text, entity figure Fig13, dictionary rows | |
| `includes/barangay-settings.php`, `includes/sitios.php`, `modules/admin/barangay-settings/**`, `modules/admin/sitios/**` | a setting or sitio rule changed | Barangay Settings, Sitios and Settings description, DFD Fig65 | |
| `includes/census-fields.php`, `modules/admin/households/**`, `modules/admin/survey-*/**` | census fields or household roster changed | Census and Household description, `thesis/forms/` sources, dictionary rows | `docs/guides/CENSUS_WORKFLOW.md` |
| `includes/mail-helper.php`, `includes/payment-acknowledgement.php`, `includes/sms-helper.php`, `includes/staff-notifications.php` | an e-mail, SMS or staff notice changed | Notification text, payment acknowledgement description | |
| `includes/resident-sidebar.php`, `modules/resident/portal/**` | resident menu or home page changed | Residents Portal hierarchy figures (`Fig02`, `Fig03`), Description of Prototype home screen | |
| `includes/backup-helper.php`, `modules/admin/utilities/**` | backup or restore changed | Backup and Restore text, DFD Fig38 | |
| `includes/activity-logger.php`, `modules/admin/reports/audit-trail.php` | what is logged, or the Audit Trail changed | Audit Trail text, DFD Fig62 | |
| `thesis/testing/results.json`, `thesis/testing/functionality_names.py`, `thesis/testing/suite_*.py` | counts or test names changed | Testing tables (Tables 37 to 89) and the totals quoted in the text | `thesis/testing/build-test-tables.php` |
| `thesis/source-code/**` source files in the repo (`config/`, `includes/`, `modules/` copies) | a copied file changed in the app | Appendix B code copies | `thesis/source-code/strip-comments.php` |
| `docs/DATABASE_SCHEMA.sql` or `CLAUDE.md` marked "confirm with adviser" | new item without sign-off | The "paper vs system" log, an adviser sign-off list | `thesis/notes/PAPER_VS_SYSTEM.md` |

## Not a paper change (skip, but list under Unmapped if unsure)

Comment-only edits, `includes/helpers.php`, `includes/list-controls.php`, `includes/system-actor.php` (unless the diff
changes visible behaviour), `scripts/seed/**`, `scripts/migrations/**` (read them only to understand a schema change),
`assets/css/**` and `assets/js/**` unless a screen's look or labels changed, `docs/guides/**`, `docs/study/**`,
`.claude/**`, anything under `docs/thesis/`.

## Where the paper's parts are

- Manuscript: the newest file in `thesis/paper/` (older versions in `thesis/paper/archive/`). Read it as text only.
- Parts of the manuscript already extracted as drafts: `thesis/extracts/` (what is still there is not yet merged).
- The running list of changes: `thesis/notes/FINAL_PAPER_UPDATE.md`; the open disagreements: `thesis/notes/PAPER_VS_SYSTEM.md`.
