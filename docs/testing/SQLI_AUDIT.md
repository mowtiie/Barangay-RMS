# SQL Injection Audit: Barangay RMS

**Scope:** SQL injection only (deeper and narrower than the Phase 11 general pass)
**Commit:** `eea449e` · **Date:** 2026-09-14 · **Method:** static review of every SQL call site + manual test plan

---

## Verdict

**247 SQL call sites across 88 PHP files. Zero SQL injection vulnerabilities.**
The `CLAUDE.md` rule, *"All SQL through PDO prepared statements. No string-concatenated
queries anywhere, no exceptions"*, holds empirically.

- No `mysqli_*`, no `mysql_*`, no `sprintf()`-built SQL.
- Nowhere is a request value (`$_GET` / `$_POST` / `$_FILES` / JSON body / webhook payload)
  interpolated into a query string.
- Every dynamically-assembled query builds its **structure** from compile-time literals or a
  hard whitelist, and passes every **value** as a bound placeholder.
- `config/db.php:112` sets `PDO::ATTR_EMULATE_PREPARES => false`, genuine server-side
  prepares, so SQL text and values reach MariaDB as separate protocol messages. This is the
  strongest posture, and it means the `charset=utf8mb4` DSN carries no security weight here
  (no multibyte escape bypass is reachable even in principle).

Nothing reaches Critical, High, or Medium. The five observations below are defence-in-depth
and privilege-model notes only, no filler findings were manufactured.

### The four classically-missed spots

| Hard spot | Mechanism | Where | Result |
|---|---|---|---|
| **ORDER BY** (clickable sort) | `array_key_exists()` against a per-page literal whitelist; `asc`/`desc` exact-match; identifier regex on both the resolved expression and the tiebreak, throwing on failure | `includes/list-controls.php:286–319` | Airtight |
| **LIMIT / OFFSET** | `max(1, (int)$_GET['page'])` then bound as `PDO::PARAM_INT`. All 13 paginated queries, zero interpolated | every admin list page | Airtight |
| **`IN (…)` arrays** | `array_map('intval')` + `>0` filter, then `array_fill(0, count($ids), '?')` placeholders. The imploded-`IN` mistake is not present | `includes/list-controls.php:398–427` | Airtight |
| **Restore path** | Admin-only, POST + CSRF + confirm checkbox, size cap, extension check, content sniff; uploaded filename discarded and regenerated server-side (no traversal) | `includes/backup-helper.php:403–436` | Not injectable, see D1 |

---

## 1. Static review: file by file

All 88 files **PASS**. A ◆ marks a file carrying an observation.

### Core infrastructure: 12 files · 12 queries

| File | Queries |
|---|---|
| `config/db.php` | 1 |
| `includes/activity-logger.php` | 1 |
| `includes/auth-helpers.php` | 6 |
| `includes/permissions.php` | 2 |
| `includes/role-guard.php` | 2 |
| `includes/helpers.php` | 0 |
| `includes/constants.php`, `session.php`, `csrf-token.php`, `init.php` | 0 |
| `includes/chatbot-rules.php`, `permissions-catalog.php` | 0 |
| `includes/qr.php`, `document-print.php`, `paymongo-helper.php` | 0 |
| `includes/admin-sidebar.php`, `lib/qrcode.php` | 0 |

Notes: staff login `get_user_from_db()` (`auth-helpers.php:100–106`) and resident login
`get_resident_from_db()` (`137–142`) are both single-`?` prepared. The Phase 11 throttle 
`login_is_locked_out()` (`279–283`), `record_failed_login()` (`296–298`), both
`DELETE FROM login_attempts` (`300`, `313`), binds username + IP + a PHP-computed cutoff,
with no `INTERVAL` interpolation.

### Shared query builders: the high-risk helpers: 8 files · 24 queries

| File | Queries | Mechanism |
|---|---|---|
| `includes/list-controls.php` | 2 | `resolve_sort()` + `bulk_archive_records()`, see the hard-spot table above |
| `includes/report-filters.php` | 1 | All six filter types bind; only `{$col}` from the spec is interpolated |
| `includes/report-export.php` | 1 | Does **not** rebuild report queries, receives already-fetched `$rows` |
| `includes/survey.php` | 1 | `find_matching_resident()` imploads literal `?`-only fragments with `' OR '` |
| `includes/court-reservations.php` | 5 | Overlap check appends literal `' AND id <> ?'` / `' LIMIT 1'`; all values bound |
| `includes/document-requests.php` | 4 | Three static `query()` + bound `ref_code` uniqueness check |
| `includes/document-fees.php`, `barangay-settings.php`, `sms-helper.php` | 4 | Static `query()` + bound `sms_log` insert |
| `includes/backup-helper.php` ◆ D1 D2 | 6 | Identifiers come from `SHOW TABLES`, backtick-escaped; row values via `$pdo->quote()` |

`report-filters.php` detail, each type traced end to end:

- **select**, binds `?` *and* whitelists via `in_array($val, $opts, true)` (`77–82`)
- **range**, `report_filter_int()` forces `(int)` into 0..150 (`313–320`), then binds
- **daterange**, `report_filter_date()` requires an exact `Y-m-d` round-trip (`323–331`), then binds
- **search**, binds a `%…%` pattern with `%`, `_`, `\` escaped by `report_filter_like_escape()` (`334–337`), truncated to 100 chars
- **choice**, `isset($map[$val])`, so only a spec-authored key selects a spec-authored predicate (`147–151`)
- **flag**, emits only `$rule['sql']` from the spec on a literal `=== '1'` (`155–161`)

`report_distinct_options()` (`261–268`) interpolates `$table` / `$column` / `$where`, but all
8 call sites pass string literals (`'resident_records'`, `'sitio'`, `'precinct_no'`, a literal scope).

### Admin list pages: search · filter · sort · pagination: 11 files · 24 queries

Every one follows the identical correct pattern: `$where` starts as a literal, each conditional
appends **literal text containing `?` only**, user values are pushed onto `$params`, then
`bindValue(..., PARAM_STR)` in order followed by `LIMIT`/`OFFSET` as `PARAM_INT`.
`{$sort['sql']}` always comes from `resolve_sort()`.

| File | Queries | Notes |
|---|---|---|
| `modules/admin/residents/index.php` | 2 | `q` → two `LIKE ?`; `status` whitelisted (24–28) *and* bound (61–62) |
| `modules/admin/blotters/index.php` | 2 | `q` → five `LIKE ?`; `'Open'` branch appends a literal `status IN (…)` (55) |
| `modules/admin/officials/index.php` | 2 | `status` drives two hardcoded literal branches (44–46) |
| `modules/admin/households/index.php` | 3 | Most complex builder and still clean, see below |
| `modules/admin/document-requests/index.php` | 2 | `status` → numeric id via `docreq_status_id()`, bound; `channel` → literal `IS NULL` branches |
| `modules/admin/court-reservations/index.php` | 2 | `?ym` is `(int)`-cast into `sprintf`, reaches SQL only via a bound `BETWEEN` |
| `modules/admin/users/index.php` | 2 | `q` → four `LIKE ?`; qualified tiebreak `u.id` |
| `modules/admin/survey-review/index.php` | 2 | `status` and `flag` whitelisted (36–46) and bound (59–64) |
| `modules/admin/resident-verification/index.php` | 2 | Static WHERE; named `:limit`/`:offset` as `PARAM_INT` |
| `modules/admin/announcements/index.php` | 2 | Static WHERE; named `:limit`/`:offset` as `PARAM_INT` |
| `modules/admin/revenue/index.php` ◆ L3 | 3 | `q` → three `LIKE ?` over `CONCAT_WS`; hardcoded `ORDER BY` (no user sort) |

Households detail: `sitio` is double-gated, `isset($sitio_options[$sitio_filter])` *and* bound
(`63–66`). `size` is whitelisted to 4 keys (`37–39`) and used only as an array key into the
literal `$having_map` (`90–98`), so `$having` can only ever be one of four hardcoded strings.
Search binds 4 `LIKE` params including one inside the correlated `EXISTS` subquery (`74–86`).

### Reports (2.7): 7 files · 8 queries

| File | Queries | Notes |
|---|---|---|
| `modules/admin/reports/population.php` | 1 | `$age_expr` is a literal (37); `$active_scope` literal |
| `modules/admin/reports/gender.php` | 1 | Same pattern |
| `modules/admin/reports/senior-citizen.php` | 1 | `choice` age-bracket map (40–43) built from the literal `$age_expr` |
| `modules/admin/reports/voter-status.php` | 1 | Two `report_distinct_options()` with literal args; literal flag predicate (47) |
| `modules/admin/reports/deceased.php` | 1 | `$age_at_death_expr` literal (24); `period` map literal (37–40) |
| `modules/admin/reports/blotter.php` | 1 | `'archive IS NULL' . $filters['sql']`, params bound |
| `modules/admin/reports/audit-trail.php` ◆ L2 L3 | 2 | `require_role([ROLE_ADMIN, ROLE_CHAIRMAN])` (22); `username`/`from`/`to` each append a literal `?` fragment and bind (36–47) |

### Admin controllers: writes: 14 files · 95 queries

| File | Queries | Notes |
|---|---|---|
| `modules/admin/residents/controller.php` | 8 | 20-column `INSERT … VALUES (?×20, NOW())` with a fixed column list, never `$_POST` keys |
| `modules/admin/document-requests/controller.php` | 14 | Static column lists; `transactions` insert (362) and status update (369) bound |
| `modules/admin/court-reservations/controller.php` | 11 | `FOR UPDATE` approve-race lock (155–161) binds the date; `handle_bulk_unblock()` (361–395) intvals `ids[]` |
| `modules/admin/users/controller.php` | 9 | Uniqueness checks append the literal `' AND id != ?'` (117, 131) then prepare + bind; Argon2id hashing |
| `modules/admin/survey-review/controller.php` | 6 | Dynamic `SET`/`INSERT` built from `array_keys(survey_field_labels())`, a hardcoded 16-entry array (`includes/survey.php:51–71`) with no input path |
| `modules/admin/officials/controller.php` | 5 | Reference pattern |
| `modules/admin/blotters/controller.php` | 5 | Reference pattern |
| `modules/admin/households/controller.php` | 5 | Reference pattern |
| `modules/admin/announcements/controller.php` | 5 | Reference pattern |
| `modules/admin/resident-verification/controller.php` | 3 | Conditional `UPDATE … WHERE id = ? AND verification_status = 'Pending'` |
| `modules/admin/permissions/controller.php` | 7 | `role_permissions` upsert (92–105) + `feature_flags` update (110–121) |
| `modules/admin/document-settings/`, `barangay-settings/controller.php` | 4 | Static lookup + bound write |
| `modules/admin/utilities/backup-controller.php` ◆ D1 | 1 | `backup_logs` insert bound (76–79) |
| `modules/admin/utilities/backup-restore.php`, `backup-download.php` | 2 | Static count + `:limit`/`:offset` as `PARAM_INT` |

Survey-review note: the merge target is re-derived by `find_matching_resident()`, never taken
from a posted id (`115–122`). The JSON-decoded `submitted_data` supplies only *values*, all bound.

### Admin detail · form · print pages: 19 files · 27 queries

All **PASS**, each is either a static lookup `query()` or a `WHERE id = ?` with an `(int)`-cast id:
`residents/form.php` (2), `residents/status.php` (1), `officials/form.php` (1),
`blotters/form.php` (1), `households/form.php` (1), `households/view-members.php` (2),
`announcements/form.php` (1), `document-requests/form.php` (3), `document-requests/view.php` (3),
`document-requests/print.php` (1), `court-reservations/view.php` (1),
`court-reservations/blocked-dates.php` (1), `survey-review/review.php` (1),
`survey-review/bhw-intake.php` (0), `resident-verification/review.php` (1),
`resident-verification/serve-id.php` (1), `users/form.php` (2), `permissions/index.php` (3),
`document-settings/index.php` (1).

### Resident portal + public endpoints: 21 files · 35 queries

| File | Queries | Notes |
|---|---|---|
| `modules/admin/login.php`, `modules/resident/login.php` | 0 | Delegate to the prepared helpers + `verify_password()` + throttle |
| `modules/resident/register.php` | 2 | Username uniqueness `WHERE username = ?` (137–138); static-column INSERT (146–153) |
| `modules/resident/document-request/controller.php` | 5 | `doc_type` / `payment_type` existence-checked via bound `SELECT 1` (98, 108) before a static INSERT (143) |
| `modules/resident/document-request/index.php`, `tracker.php`, `view.php`, `download.php` | 6 | All scoped by a bound `(int)$_SESSION['user_id']`, IDOR-safe as well |
| `modules/resident/court-reservation/controller.php`, `index.php`, `my-reservations.php` | 4 | Verification check bound (70); static-column INSERT (180) |
| `modules/resident/survey/controller.php`, `index.php` | 2 | `survey_submissions` INSERT with a static column list (48) |
| `modules/resident/announcements.php`, `-view.php`, `-seen.php`, `partials/header.php` | 9 | `:limit`/`:offset` as `PARAM_INT`; bell query static with a literal `LIMIT 5` |
| `modules/resident/chatbot/`, `services`, `about`, `index`, legal pages, partials | 0 | No SQL (chatbot is rule-based keyword matching) |
| `modules/verify-document.php` **(public)** | 1 | `execute([$code, DOCREQ_STATUS_COMPLETED])`, scanned code fully parameterised (35–45) |
| `modules/webhooks/paymongo-webhook.php` **(public)** | 6 | See below |

**PayMongo webhook**, the attacker-influenceable one, and it holds. `$link_id` is taken from
the JSON body only when `$resource['type'] === 'link'` and is bound at `116–119`. The
`ref_hint` fallback is *not* used raw: `preg_match('/\b([A-Z2-9]{6})\b/', $ref_hint, $m)`
extracts a 6-char Crockford-style token and `$m[1]`, not `$ref_hint`, is bound at `124–125`.
Status updates (157, 198), the duplicate-transaction check (206) and the transaction INSERT
(211–215) are all bound. Signature verification runs before any of it.

### CLI scripts: 6 files · 32 queries

| File | Queries | Notes |
|---|---|---|
| `scripts/seed/seed-demo-data.php` | 16 | CLI-guarded (76) + `scripts/.htaccess`; all inserts prepared; refuses a non-empty `users` table |
| `scripts/setup/create-admin.php` | 5 | CLI-guarded (42); all bound; `hash_password()` at 212 |
| `scripts/migrations/migrate-permissions.php` | 5 | CLI-guarded (34); `table_exists()` binds the name (48–52); the two `exec()`ed heredocs (57, 71) are compile-time DDL constants |
| `scripts/migrations/migrate-name-split.php` ◆ L1 | 6 | Interpolated identifiers, unreachable from the web, see L1 |
| `staff.php`, `404.php` | 0 |  |

---

## 2. Observations

No injection in any of these. Ranked; nothing above Low.

### D1: Restore executes arbitrary SQL, by design · *narrowed 2026-11*

> 2026-11 security review: restore now accepts only a file encrypted with the server's
> `BACKUP_ENCRYPTION_KEY` (AES-GCM, so the server must have written it), and the
> custom-passphrase option is gone. The Administrator can no longer hand-write a restore file
> or decrypt a download. Restoring an older genuine snapshot (which also rolls back
> `user_logs`) is still possible and still needs the adviser's sign-off. Line numbers below
> predate the change.

`modules/admin/utilities/backup-controller.php:43–145` → `includes/backup-helper.php:403–436`

`backup_restore_php_native()` splits the uploaded `.sql` and runs every statement through
`$pdo->exec()`. The injection controls are solid: `require_role([ROLE_ADMIN])` (43), POST-only
(45–48), CSRF (50–53), an explicit `confirm_restore === '1'` checkbox (103–105), a size cap, an
`.sql` extension check (117), a content sniff via `backup_looks_like_sql()` (120), and 
crucially, **the path is not attacker-controllable**: the uploaded name is discarded and
replaced by `backup_new_filename('restore-upload')` inside `backup_storage_dir()` (127–128), so
there is no traversal. A mandatory pre-restore safety backup runs first and aborts the restore
if it fails (137–141). Both actions write `backup_logs` *and* `log_activity()`.

The residual point is a **privilege-model** one, not an injection one. This endpoint hands the
System Administrator an unrestricted SQL execution primitive against the live database. Under
the 2026-09 adviser revision the Administrator is explicitly 403'd from every resident-PII
module, yet a crafted restore file is read-and-overwrite-everything. This is probably the
right trade (someone has to be able to restore), but it should be a conscious, documented
decision backstopped by the Chairman's independent Audit Trail review. Worth raising at
defense, a panelist may well ask how it squares with least privilege.

### D2: Table identifiers interpolated from `SHOW TABLES` · *no action*

`includes/backup-helper.php:315, 322, 326, 333`

Escaped with `backup_quote_ident()` (backtick-doubling). The names come from `SHOW TABLES`,
never the request. Only exploitable by someone who already holds DDL rights. Noted only because
it is the sole identifier interpolation in web-reachable code.

### L1: Migration script interpolates table and column names · *cosmetic*

`scripts/migrations/migrate-name-split.php:101, 110, 116, 125`

`{$table}` / `{$old_column}` / `{$prefix}` go into `SELECT` / `ALTER` / `DROP COLUMN`. These
come exclusively from the three literal call sites at `131–133`
(`'transactions'`/`'resident_name'`, `'blotters'`/`'blotter_owner'`, `'blotters'`/`'blotter_to'`),
there is no `$argv`-driven table argument, and the file is CLI-guarded at 41. Not exploitable.
For belt-and-braces parity with `bulk_archive_records()` and `resolve_sort()`, add the same
`preg_match('/^[a-z_][a-z0-9_]*$/i', ...)` check at the top of `migrate_name_column()`.

### L2: Audit Trail report has no `LIMIT` · *availability*

`modules/admin/reports/audit-trail.php:49–57`

Fetches every matching `user_logs` row into PHP. Not injection, a memory and response-time
concern as the log grows (the seeder alone writes ~325 rows). Consider pagination or a default
date window.

### L3: Two hand-rolled date filters skip format validation · *consistency*

`modules/admin/revenue/index.php:53–61` · `modules/admin/reports/audit-trail.php:40–47`

`from`/`to` are bound but never format-checked, so a junk value like `not-a-date` is passed
safely to MySQL, coerced, and silently returns zero rows. No injection, just a confusing empty
result. `includes/report-filters.php` already solves this with `report_filter_date()`'s exact
`Y-m-d` round-trip; these two predate the engine and could adopt it.

---

## 3. Manual test checklist

38 tests. Tick them off as you go.

### Before you start

1. **The login throttle will bite.** `includes/auth-helpers.php:249–250` sets
   `LOGIN_LOCKOUT_THRESHOLD = 5` per username+IP in a 15-minute window. Tests 1.1–3.2 are login
   tests, five tries, then wait 15 minutes or `TRUNCATE login_attempts`. Do not mistake the
   lockout message for a successful injection.
2. **Turn PHP `display_errors` ON for this session.** `config/db.php:96` sets
   `ERRMODE_EXCEPTION`, so a genuinely broken query throws. With errors hidden you would see a
   blank page and might miss it. You *want* to see the error if one occurs.
3. **Seed a fresh database**, `php scripts/seed/seed-demo-data.php --yes` against an empty DB.
4. **Run the Payload 4 tests last.** If `users` ever disappears you have to re-seed.

Seeded logins: `admin / Admin@123` · `chairman / Chairman@123` · `secretary / Secretary@123` ·
`bhw / BHW@123` · resident accounts use `Resident@123`.

### Reading the results

Across all 38 tests the **safe** outcome has one shape: the payload is treated as literal text.
A search for `' OR '1'='1` returns **zero rows**, the filter chip renders the payload verbatim
and HTML-escaped, and no MySQL error, stack trace, 500, or unfiltered row count appears.

Any of these means **vulnerable, stop and escalate**: a login without a valid password; more
rows than the unfiltered list; a visible `SQLSTATE[42000]` or `You have an error in your SQL
syntax`; a column-count mismatch; or `users` / password-hash data appearing anywhere in the output.

---

### Payload 1: `' OR '1'='1`

The baseline tautology. If a quote ever breaks out of a string literal, this is where it shows.

| # | Target | Role | Vulnerable | Safe |
|---|---|---|---|---|
| 1.1 | `modules/admin/login.php`, `username` (password anything) | Logged out | You land on an admin page, login bypass | "Invalid username or password." `get_user_from_db()` at `auth-helpers.php:100` is `WHERE u.username = ?`, the payload is one literal 11-char username matching nothing |
| 1.2 | `modules/resident/login.php`, `username` | Logged out | A portal session is created | Same generic failure. `get_resident_from_db()` at `auth-helpers.php:137` |
| 1.3 | `modules/admin/residents/index.php?q=`, search box | Secretary / Chairman (Admin must 403) | All ~150 residents listed, the `OR` short-circuited the `LIKE` | "No residents found", chip reads the payload escaped. `residents/index.php:55` |
| 1.4 | `modules/admin/reports/audit-trail.php?username=` | Admin / Chairman | Full log dump ignoring the filter | Zero rows. `audit-trail.php:37` binds it |

### Payload 2: `' OR '1'='1' --`

Same tautology with the rest of the query commented out. Targets places where a trailing guard
clause, `archive IS NULL`, a status filter, is what stands between you and hidden rows.

| # | Target | Role | Vulnerable | Safe |
|---|---|---|---|---|
| 2.1 | `modules/admin/login.php`, `username` | Logged out | Logged in as the first row of `users` (likely `admin`) | Invalid credentials |
| 2.2 | `modules/admin/users/index.php?q=` | **Admin only** (`require_role` line 13) | Every staff account listed, including archived ones like `former.sec` | Zero rows; `u.archive IS NULL` at `users/index.php:20` still applies |
| 2.3 | `modules/admin/document-requests/index.php?q=` | Secretary / Chairman | All requests including archived | Zero rows; `dr.archive IS NULL` holds |
| 2.4 | `modules/admin/blotters/index.php?q=` | Secretary / Chairman | Archived/closed blotters leak into the default Open view | Zero rows, `status IN ('Scheduled','Active')` still applied (`blotters/index.php:55`) |

### Payload 3: `admin'--`

The classic comment-out bypass: name a real account, comment away the password check.

| # | Target | Role | Vulnerable | Safe |
|---|---|---|---|---|
| 3.1 | `modules/admin/login.php`, `username`, password `wrong` | Logged out | Logged in as `admin` with no password | Invalid credentials. Even a correct-looking username is a literal, so `password_verify()` at `auth-helpers.php:76` never runs against a matched row |
| 3.2 | `modules/resident/register.php`, `username` | Logged out | Registration silently succeeds with a mangled account, or a DB error appears | Accepted as a literal username then rejected by the app's own format rules, or rejected cleanly, never a SQL error. `register.php:137` |
| 3.3 | `modules/admin/reports/audit-trail.php?username=admin'--`, **edit the URL**, don't use the `<select>` | Admin / Chairman | Log rows for every user returned | Zero rows |

### Payload 4: `'; DROP TABLE users; --`

Stacked-statement destruction. **Run these last.** `EMULATE_PREPARES => false` means MySQL's
protocol will not multi-statement here even if the text reached the parser, verify in
phpMyAdmin anyway.

| # | Target | Role | Vulnerable | Safe |
|---|---|---|---|---|
| 4.1 | `modules/admin/blotters/form.php` → `controller.php?action=add`, `blotter_title` / `blotter_desc` | Secretary / Chairman | The blotter saves but `users` is gone | Saves with the payload as its literal title, rendered back escaped |
| 4.2 | `modules/admin/announcements/form.php` → `controller.php?action=add`, `announcement_title` | Secretary / Chairman | Table dropped | Stored literally; appears escaped on the resident announcements page |
| 4.3 | `modules/resident/survey/index.php` → `controller.php`, `firstname` | Resident / public | Table dropped, or an error during the BHW merge | Stored in `survey_submissions.submitted_data` as JSON text; survives the merge at `survey-review/controller.php:142` |
| 4.4 | `modules/admin/households/index.php?sitio=`, **edit the URL**, normally a dropdown | Secretary / Chairman | Table dropped | The filter is dropped entirely and the full list shows, because `households/index.php:63` requires `isset($sitio_options[$sitio_filter])` before the clause is added. **Filter ignored with no error is the correct result here**, not a bug |
| 4.5 | `modules/resident/court-reservation/index.php` → `controller.php`, `purpose` | Resident | Table dropped | Stored literally; visible escaped in `admin/court-reservations/view.php` |

### Payload 5: `1' UNION SELECT username, password FROM users --`

Exfiltration. Watch for Argon2 hashes (`$argon2id$...`) anywhere on screen or in an export.

| # | Target | Role | Vulnerable | Safe |
|---|---|---|---|---|
| 5.1 | `modules/admin/revenue/index.php?q=` | Secretary / Chairman | Extra rows whose name column holds `admin` and whose amount column holds a hash | Zero rows; the `<tfoot>` total reads ₱0.00. Would also be a column-count mismatch, `revenue/index.php:79` selects 9 columns |
| 5.2 | `modules/admin/reports/population.php`, the `search`-type filter param | Secretary / Chairman (Admin must 403) | Hashes in the results table | Zero rows; the "Filters applied" metadata line shows the payload as a literal quoted string. `report-filters.php:126–141` |
| 5.3 | Same as 5.2, then click **Export CSV** | Secretary / Chairman | Hashes land in the downloaded file | Empty CSV with only the metadata header + column row, confirms `report-export.php` reuses fetched rows and does not rebuild a query |
| 5.4 | `modules/verify-document.php?code=`, **public QR verify, no login** | None | Document "verified" with attacker-supplied fields, or hashes rendered | "Document not found or not yet released." `verify-document.php:35–45` binds both `$code` and the status constant |
| 5.5 | `modules/admin/survey-review/index.php?status=`, edit the URL | BHW / Secretary (Chairman and Admin must 403) | Extra rows | The whitelist at `survey-review/index.php:37` silently resets it to `Pending`; you see the normal queue |

### Payload 6: `1 OR 1=1`

Numeric / ID parameters. Expect a clean landing on **record #1** in most cases, each is
`(int)`-cast before binding and `(int)"1 OR 1=1"` is `1`. That is the correct safe outcome, not
injection.

| # | Target | Role | Vulnerable | Safe |
|---|---|---|---|---|
| 6.1 | `modules/admin/residents/form.php?id=1 OR 1=1` | Secretary / Chairman | Multiple records merged, a DB error, or a record you shouldn't see | Resident #1's edit form loads normally, or "not found" |
| 6.2 | `modules/admin/document-requests/view.php?id=1 OR 1=1` | Secretary / Chairman | SQL error or the wrong row | Request #1, or "not found" |
| 6.3 | `modules/resident/document-request/view.php?id=1 OR 1=1` | Resident | **Another resident's** request is shown, SQLi *and* IDOR | "Not found." The query binds `[$id, (int)$_SESSION['user_id']]` (`view.php:34`), so someone else's request is never returned regardless |
| 6.4 | `modules/admin/resident-verification/serve-id.php?id=1 OR 1=1` | Secretary / Chairman | A gov-ID scan for an arbitrary resident is streamed, an RA 10173 exposure | Resident #1's ID image or a 404. `serve-id.php:32` |
| 6.5 | `modules/admin/court-reservations/view.php?id=1 OR 1=1` | Secretary / Chairman | SQL error | Reservation #1, or "not found" |
| 6.6 | `modules/admin/residents/index.php?page=1 OR 1=1`, pagination → OFFSET | Secretary / Chairman | `SQLSTATE[42000]` mentioning `LIMIT`, or the whole table on one page | Page 1. `max(1, (int)$_GET['page'])` at `residents/index.php:35`, bound as `PARAM_INT` at 101 |
| 6.7 | `modules/admin/residents/controller.php?action=bulk_archive`, POST `ids[]=1 OR 1=1` (curl or devtools; needs a valid CSRF token from the list page) | Secretary / Chairman | More than one resident archived, or an error | Exactly resident #1 archived (int-cast at `list-controls.php:399`) with its own audit line. **Restore it afterward** |
| 6.8 | `modules/admin/court-reservations/controller.php?action=bulk_unblock`, POST `ids[]=1 OR 1=1` | Secretary / Chairman | Multiple blocked dates deleted | Only blocked-date #1 removed (`court-reservations/controller.php:365–368`) |

### Payload 7: `%' OR '1'='1`

The highest-value target, this is the one that beats a naive `LIKE '%$q%'` build. Every hit
must return **zero rows** and must not behave like a wildcard.

| # | Target | Role | Vulnerable | Safe |
|---|---|---|---|---|
| 7.1 | `modules/admin/residents/index.php?q=` | Secretary / Chairman | Every resident returned | Zero rows. `residents/index.php:55–58` |
| 7.2 | `modules/admin/households/index.php?q=` | Secretary / Chairman | Every household, **plus** the correlated `EXISTS` subquery matching everyone | Zero rows. `households/index.php:74–86`, 4 bound `LIKE` params, one inside the subquery |
| 7.3 | `modules/admin/blotters/index.php?q=` | Secretary / Chairman | Every blotter incl. archived | Zero rows. Five bound `LIKE` params (`blotters/index.php:39–51`) |
| 7.4 | `modules/admin/officials/index.php?q=` | **Chairman only** (Secretary and Admin must 403) | Every official | Zero rows |
| 7.5 | `modules/admin/revenue/index.php?q=` | Secretary / Chairman | Every transaction, `<tfoot>` showing full revenue | Zero rows, total ₱0.00. `revenue/index.php:42–51` |
| 7.6 | `modules/admin/document-requests/index.php?q=` | Secretary / Chairman | All requests, all statuses | Zero rows. Four bound `LIKE` params (`document-requests/index.php:48`) |
| 7.7 | `modules/admin/users/index.php?q=` | **Admin only** | Every staff account | Zero rows |
| 7.8 | `modules/admin/reports/blotter.php`, `search`-type filter | Secretary / Chairman | All blotters | Zero rows. **Extra check:** `report-filters.php:334–337` escapes `%` and `_` before binding, so the leading `%` is not a wildcard either. Confirm by searching a plain `%` alone, a correct build returns only rows literally containing a percent sign |
| 7.9 | `modules/admin/reports/population.php`, `search` filter, then **Export CSV** | Secretary / Chairman | Full population in the CSV despite the filter | Empty CSV; metadata line quotes the payload literally |

---

## 4. Cross-cutting checks

**The sharpest single test, a bare `%` in a search box.** Search for a lone `%` in Residents
(7.1) and in the Blotter report (7.8). In `modules/admin/residents/index.php:56` the `%` is
**not** escaped, it builds `'%' . $search . '%'` directly, so a bare `%` **will correctly
return all residents**. That is standard `LIKE` semantics on a bound parameter, not injection.
But `includes/report-filters.php:334–337` *does* escape it, so the same input in a report
returns only rows literally containing a percent sign. Both are safe; the inconsistency is
worth a one-line note for behavioural consistency, not security.

**Sort whitelist.** Hit `modules/admin/residents/index.php?sort=(SELECT+1)&dir=asc--` and
`?sort=id&dir=DESC,(SELECT+1)`. Expect the list sorted by the default key ascending with the
junk silently ignored. A DB error would mean the `array_key_exists` gate at
`includes/list-controls.php:291` was bypassed.

**Audit Trail completeness.** After every state-changing attempt (4.x, 6.7, 6.8), confirm a row
landed in the Audit Trail report. A write that succeeds without an audit line is a separate
RA 10173 finding, independent of injection.

**Role gates, the 2026-09 revision.** Log in as `admin` and confirm a **403** on residents,
households, blotters, document-requests, revenue, officials, resident-verification,
survey-review, announcements, and all five operational reports, while Staff Accounts, Backup &
Restore, and the Audit Trail still open. Log in as `bhw` and confirm only survey-review and
bhw-intake open.

---

## Addendum, 2026-10-12 (not a re-audit)

This audit is dated 2026-09-14 and has not been repeated. Code added since then includes Census Rounds and Field Work,
the CBMR, Sitios, Dispute Settlement, Data Retention, the name-split table changes and the staff host split. What was
checked in this addendum:

- **Dispute Settlement** (`modules/admin/dispute-settlements/`): every query is a PDO prepared statement; the one dynamic
  piece is the table and column names passed to `bulk_archive_records()`, which that helper validates against a plain
  identifier pattern. Add, edit and archive are POST-only with a CSRF token and a permission check. Tested locally: the
  Secretary and Chairman can use it; the BHW and the System Administrator get 403; a POST without a token gets 403.
- **Host split** (`includes/host-split.php`): no SQL. It reads the host name and path only, and answers 404 on the wrong host.
- **A search of `->query()` and `->exec()`:** 59 calls. The ones that build SQL by concatenation use fixed constants or
  integer-cast ids (for example `announcement-notify.php` and `survey-review/index.php`), or table and column names taken from
  the code's own filter specs (`report-filters.php`). They were listed but not reviewed line by line.

A fresh full pass (SQL injection and the general Phase 11 checks) is recommended before the defense, covering the modules
added after 2026-09-14.
