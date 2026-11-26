# Stack Map: how this system works, in one read

Read this first (about 20 minutes). Everything else in `docs/study/` builds on it.
All file names below are real. Open each one while you read.

## 1. The stack in five lines

| Layer | What we use | Where it lives |
|---|---|---|
| Frontend | Plain HTML, CSS and JavaScript. No framework, no build step. | `assets/css/`, `assets/js/ui.js`, and the HTML inside each `.php` page |
| Backend | PHP without a framework. Small helper functions, no classes needed. | `modules/` (pages and controllers), `includes/` (shared helpers) |
| Database | MariaDB (MySQL), reached only through PDO prepared statements | `config/db.php` connects; the schema is `docs/DATABASE_SCHEMA.sql` |
| Local server | XAMPP (Apache + MariaDB + PHP) | the project sits in `C:\xampp\htdocs\Barangay-RMS` |
| Settings | A `.env` file (never committed) | `.env`, documented in `docs/guides/ENV.md` |

Why no framework? The approved proposal says plain PHP, and it keeps every step visible: you can open a file and see exactly what runs.

## 2. The folder map

```
Barangay-RMS/
  index.php, staff.php        entry points (staff.php redirects to the staff login)
  config/db.php               reads .env, opens the database connection ($pdo)
  includes/                   shared helpers, loaded by every page (see section 5)
  modules/
    resident/                 the public Residents Portal (what residents see)
    admin/                    the staff Record Management System
      residents/              Resident Records: the reference module
      households/ blotters/ officials/ revenue/ ...   one folder per module
      reports/                the reports (one PHP file per report)
      document-requests/      walk-in issuance and issued documents
      permissions/ users/ utilities/   admin-only tools
    webhooks/                 PayMongo calls this when a payment succeeds
    verify-document.php       public page that the QR code on a document opens
  assets/
    css/base.css              colors, fonts, spacing (the tokens)
    css/components.css        buttons, tables, forms, cards, modals
    css/layout.css            page layout, sidebar, navbar
    js/ui.js                  all the interactive behavior
  scripts/                    setup, migrations, demo data (run in the terminal)
  docs/                       specs, guides, plans, this study folder
  uploads/                    uploaded photos and IDs (blocked from running code)
```

Rule of thumb: **`modules/` is what one page does; `includes/` is what many pages share.**

## 3. The most important idea: one request, start to finish

Take "Secretary edits a resident". Learn this path once and every module reads the same.

```
1. Browser opens   modules/admin/residents/index.php     (the list)
2. Ticks a row,    modules/admin/residents/form.php?id=N (loads that record into the form)
   clicks "Edit"   form.php includes _form.php           (the fields themselves)
3. Presses Save    POST to controller.php?action=edit    (the only file that writes)
4. controller.php  - require_login()                      who are you?
                   - verify_csrf_token()                  is this really our form?
                   - require_permission('residents.edit') are you allowed?
                   - validate_resident_input()            are the values acceptable?
                   - UPDATE with a prepared statement     save it
                   - log_activity()                       write to the audit trail
                   - redirect(..., 'Resident updated successfully.', 'success')
5. Browser lands   back on index.php, which shows the flash message
```

The five files per module (the "CRUD pattern"):

| File | Job | Writes data? |
|---|---|---|
| `index.php` | The list: search, filters, sorting, paging, the table | No |
| `form.php` | The add and edit page. Loads the record when editing. | No |
| `_form.php` | Only the form fields (shared by add and edit) | No |
| `view.php` | Read-only record page | No |
| `controller.php` | The single writer: add, edit, archive and so on, chosen by `?action=` | **Yes** |

**Resident Records (`modules/admin/residents/`) is the reference.** Households, Officials and Blotters copy it. If you understand it, you understand the others.

### What happens when validation fails

`controller.php` calls `flash_form_errors($errors, $_POST)` and redirects back to `form.php`.
`form.php` calls `get_form_errors()`, shows the error list, and refills the fields from `$old`.
That is why a failed save keeps what you typed.

## 4. How one page is built (read `modules/admin/residents/index.php` top to bottom)

1. `require_once .../includes/init.php`: loads session, database, helpers (section 5).
2. `require_permission('residents.view')`: stops with a 403 if the role lacks it.
3. PHP at the top reads `$_GET` (search, filters, page), builds a `WHERE`, runs one prepared `SELECT`.
4. Below the `?>` is plain HTML with small PHP loops: `<?php foreach ($residents as $r): ?> ... <?= esc($r['firstname']) ?> ...`.
5. `esc()` wraps every value printed to the page (stops script injection).
6. Shared pieces are called, not copied: `render_admin_navbar()`, `render_admin_sidebar('residents')`, `render_filter_bar([...])`, `render_list_toolbar([...])`.
7. The page ends with `<script src=".../assets/js/ui.js">`.

So on a list page, the **table headers** are `sort_th(...)` lines, the **rows** are the `<td>` lines, and the **buttons** above the table are entries in the `render_list_toolbar` array.

## 5. The shared helpers in `includes/` you must know

`includes/init.php` loads them all in order. A page only includes `init.php`.

| File | What it gives you |
|---|---|
| `helpers.php` | `esc()`, `redirect($url, $msg, $type)`, `get_message()`, `flash_form_errors()`, `format_date()`, image upload |
| `constants.php` | Role names, the four document types, the shared lists `CIVIL_STATUSES` and `GENDERS`, `ITEMS_PER_PAGE` (15), `BARANGAY_NAME` |
| `role-guard.php`, `permissions.php` | `require_login()`, `require_permission('module.action')`, `has_permission()` |
| `permissions-catalog.php` | The list of every module and action, and each role's default access |
| `csrf-token.php` | `csrf_input()` (put in every form) and `verify_csrf_token()` |
| `activity-logger.php` | `log_activity()`: the audit trail |
| `input-validation.php` | Shared rules for names, phone numbers, dates, passwords |
| `list-controls.php` | `render_filter_bar()`, `render_list_toolbar()`, `sort_th()`, `resolve_sort()` |
| `report-filters.php`, `report-view.php`, `report-export.php` | The report engine: filters, on-screen table, CSV and PDF |
| `admin-sidebar.php` | The one staff menu (`admin_nav_items()`) |
| `barangay-settings.php`, `document-fees.php` | Values that staff edit in Settings (stored in the database) |
| `chatbot-rules.php` | The chatbot's keyword answers |
| `paymongo-helper.php` | PayMongo payment links and webhook checks |

## 6. Who can do what (access control)

Four staff roles plus residents (`includes/constants.php`):

| Role | Short version |
|---|---|
| System Administrator | IT only: staff accounts, role permissions, backup and restore, audit trail. **Cannot open resident or financial records.** |
| Barangay Chairman | Everything the Secretary can, plus employee records and the audit trail |
| Barangay Secretary | Residents, households, blotters, documents, revenue, reports, announcements, court |
| Barangay Health Worker | Census intake, households, CBMR, two reports |

Two layers, both required:

1. **Menu:** `includes/admin-sidebar.php` shows a link only if `has_permission(...)`.
2. **The page and the controller:** `require_permission('residents.view')` at the top of the page, and again inside each controller `case`.

Hiding a menu link alone is never enough, because someone can type the URL. That is why every page checks again.

Permissions are `module.action` strings such as `residents.edit`. Their defaults live in `includes/permissions-catalog.php`. The Administrator can switch them per role in the browser at **Role Permissions** (stored in the `role_permissions` table). A stored row beats the default.

## 7. The database in practice

- Tables you will touch most: `resident_records`, `households`, `blotters`, `document_request`, `court_reservations`, `users`, `user_logs`, `barangay_settings`, `role_permissions`.
- Every record table has `date_added`, `date_modified`, and `archive`. **Archive is a soft delete:** `archive IS NULL` means active. Nothing is removed; the list queries all say `WHERE archive IS NULL`.
- All SQL uses `?` placeholders (prepared statements). The user's value is never pasted into the SQL text. This is what stops SQL injection.
- Open phpMyAdmin at `http://localhost/phpmyadmin`, database `census_db`. The full schema is in `docs/DATABASE_SCHEMA.sql`.
- Adding a column means two things: change the live table (an `ALTER TABLE` in phpMyAdmin) **and** keep the schema file in step.

## 8. The three CSS files and the color tokens

| File | Contains |
|---|---|
| `assets/css/base.css` | `:root` color tokens (`--color-primary`, `--color-success`, `--color-danger`), fonts, spacing, dark-mode overrides |
| `assets/css/components.css` | Everything reusable: `.btn`, `.btn-primary`, `.btn-danger`, tables, `.badge`, `.alert`, forms, modals |
| `assets/css/layout.css` | Page structure: navbar, sidebar, main content, responsive breakpoints |

Two traps worth knowing before the exam:

- **`.btn-primary` is GREEN, not blue.** It uses `--color-success`. The blue (`--color-primary`) is the navbar and headers.
- **Dark mode has its own colors.** `base.css` re-points the tokens under `[data-theme="dark"]`. If you change a color in the light block, check dark mode too.

## 9. JavaScript

All behavior is in `assets/js/ui.js`: dark-mode toggle, sidebar, confirmation dialogs, form checks, filters, the chatbot, and so on. Each feature is a function named `initSomething()`; `initUI()` calls them when the page loads.

Confirmation pop-ups are not JavaScript you write per page. Add `data-confirm="Are you sure?"` to a button and `ui.js` shows the dialog.

## 10. Settings versus code

Some things staff change in the browser (no coding), and the panel may test that you know the difference:

| Changed in the browser (stored in the database) | Changed in code |
|---|---|
| Document fees, validity, copies (Settings, Fees) | Page text, button labels, colors |
| Court fee and booking hours, contact phone/email (Barangay Settings) | The columns of a table or report |
| Sitios, document purposes, blotter reasons | The chatbot's answers |
| Who can do what (Role Permissions) | The list of fields on a form |
| On/off for resident e-services | The History, Mission, FAQ, Terms and Privacy text |

## 11. How a payment completes (follow it once)

1. The resident submits a request; a row is saved as "awaiting payment".
2. `includes/paymongo-helper.php` creates a PayMongo payment link; the resident is redirected to it.
3. PayMongo calls our public endpoint in `modules/webhooks/` when the payment succeeds.
4. The webhook **verifies PayMongo's signature**, marks the request paid, and issues the document.
5. The resident's page now shows "Ready to print".

## 12. Where to look when something breaks

| Symptom | First check |
|---|---|
| White page or "500" | PHP error log: `C:\xampp\apache\logs\error.log` |
| 403 Forbidden | You lack that `module.action` permission for this role |
| "Session expired or form submitted incorrectly" | The form is missing `<?= csrf_input() ?>` |
| Saved nothing, no error | `controller.php` redirected early; look at the validation function |
| Style change not showing | Browser cache: press Ctrl+F5 |
| Changed a menu item but the page is blocked | The sidebar entry and the page's `require_permission` are separate |

## 13. Quick self-test

Answer without looking. Then check against this file.

1. Which file writes a new resident to the database?
2. Where is the text "Resident added successfully." and why is it not in `index.php`?
3. What does `esc()` protect against? What does a prepared statement protect against?
4. Which token controls the navbar color? Which controls the green Save button?
5. A Secretary types the Audit Trail URL by hand. What happens, and in which function?
6. Why does a list say `WHERE archive IS NULL`?
7. Where do you change how many rows show per page?
