# Source code for Appendix B (comments removed)

Copies of the files behind the major processes in Appendix B of the manuscript
and of the Resident Records module. **Every comment was removed**: PHP comments
(`//`, `#`, `/* */`, doc blocks), HTML comments, and comments in `<style>` and
`<script>` blocks. Nothing else changed. For each file the code tokens were
compared with the original (same code, apart from comments and blank lines) and
the file passes `php -l`.

These are copies for printing and reading. The running system uses the
commented originals in the project folders, so edit those, not these. The folder
layout matches the project: `config/`, `includes/`, `modules/`.

| Appendix B | Process | Files |
|---|---|---|
| B.1 | Database connection | `config/db.php` |
| B.2 | Login with a one-time code | `modules/admin/login.php`, `modules/admin/verify-otp.php`, `includes/otp.php` |
| B.3 | Access control by role and permission | `includes/role-guard.php`, `includes/permissions.php`, `includes/host-split.php` |
| B.4 | CSRF protection and the audit trail | `includes/csrf-token.php`, `includes/activity-logger.php` |
| B.5 | Document request, payment and issuance | `includes/document-online.php`, `includes/paymongo-helper.php`, `modules/webhooks/paymongo-webhook.php` |
| B.6 | QR code and document verification | `includes/qr.php`, `modules/verify-document.php` |
| B.7 | Court reservation | `includes/court-reservations.php` |
| B.8 | Survey duplicate check | `includes/survey.php` |
| B.9 | Registration location check | `includes/location-check.php` |
| B.10 | Data retention | `includes/data-retention.php` |
| B.11 | Backup and restore | `includes/backup-helper.php` |
| B.12 | Management module: Resident Records | `modules/admin/residents/index.php`, `form.php`, `_form.php`, `controller.php`, `status.php` |
| B.13 | Survey rounds and household ranges | `includes/survey-rounds.php`, `includes/round-assignments.php` |
| B.14 | Field Work house visit | `includes/field-work.php` |
| B.15 | Near-duplicate check | `includes/duplicate-check.php` |
| B.16 | Quarterly CBMR | `includes/cbmr.php` |
| B.17 | Sitios list | `includes/sitios.php` |

No keys, passwords or `.env` values are in these files; the database
settings are read from `.env` at run time.

The census files (B.13 to B.17) were made with `strip-comments.php` (usage in the file), which removes
every PHP comment with the tokenizer and nothing else.
