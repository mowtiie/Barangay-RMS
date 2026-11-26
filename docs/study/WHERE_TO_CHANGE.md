# Where Do I Change X? (the exam cheat sheet)

When the panel says "change this", the hard part is finding the right file fast.
Use this page as a lookup. Read `STACK_MAP.md` first.

## The 60-second method

1. **Look at what is on screen.** Copy the exact visible text, such as `+ Add Household`.
2. **Search the whole project for it:** in VS Code press `Ctrl+Shift+F`, paste the text, search.
3. **Read the match.** It is in one of four kinds of place:
   - HTML inside a `.php` page: change it right there.
   - A PHP array (a label in `'label' => '...'`): change the string.
   - A message in `controller.php` (`redirect(..., 'Saved.', 'success')`): change the string.
   - **Not found at all:** it comes from the database (a Setting) or is built from pieces. Look in Settings in the browser, or search a smaller part of the text.
4. **Save, then refresh the browser** (`Ctrl+F5` if it is a CSS change) and check that it worked.
5. **Check the other places** the same thing appears (the list, the form, the view page, the report). Panels like to ask "is it changed everywhere?"

If searching for the text finds nothing, search for the **URL part** instead (for example `walkin`), or look at the page's `<title>`.

## Cheat sheet

| The panel asks you to... | Open this | What you change |
|---|---|---|
| Change a button label on a list | the module's `index.php`, `render_list_toolbar([...])` | the `'label' => '...'` |
| Change a table column heading | the module's `index.php`, the `sort_th('key', 'Heading', $sort)` line | the second argument |
| Change the page heading or browser tab title | the page's `<h1>` and `<title>` | the text |
| Change a form field label | the module's `_form.php` | the text inside `<label>` |
| Change a success or error message | the module's `controller.php` | the string in `redirect(...)` or `$errors[]` |
| Change the sidebar menu name | `includes/admin-sidebar.php`, `admin_nav_items()` | `'label' => '...'` |
| Change the navbar or header color | `assets/css/base.css`, `--color-primary` | the hex value |
| Change the green Save button color | `assets/css/components.css`, `.btn-primary` (or `--color-success` in `base.css`) | the color |
| Change the red Archive button color | `--color-danger` in `base.css`, or `.btn-danger` in `components.css` | the color |
| Change fonts or sizes | `assets/css/base.css` | the font and size rules |
| Change rows per page | `includes/constants.php`, `ITEMS_PER_PAGE` | the number |
| Change the date format on screen | `includes/helpers.php`, `format_date()` default | `'M d, Y'` |
| Make a field required | `_form.php` (add `required`) and `controller.php` (add an error) | both, or the browser check is the only one |
| Add an option to a shared list (civil status, gender) | `includes/constants.php`, `CIVIL_STATUSES` or `GENDERS` | add the value once; every form and report follows |
| Add a column to a list | `index.php`: the `SELECT`, `sort_th`, and a `<td>` | three places, plus `colspan` |
| Add or remove a report column | the report file in `modules/admin/reports/`: `$columns`, `$rows` and the `SELECT` | keep `$columns` and `$rows` the same length |
| Add a report filter | the same report: add an entry to `report_filters([...])` | one array entry |
| Change a chatbot answer | `includes/chatbot-rules.php` | the `'response'` text |
| Change the home page headline | `modules/resident/index.php`, the `<h1>` in the hero | the text |
| Change who can see a module or button | Role Permissions page (browser), or `includes/permissions-catalog.php` | the toggle, or the default grant |
| Hide a button for everyone | remove its entry from the `render_list_toolbar` array | the array item |
| Change a fee, validity or copies | **Settings, Fees** in the browser (Chairman) | nothing in code |
| Change contact phone, court hours or court fee | **Settings, Barangay Settings** in the browser | nothing in code |
| Change minimum password length | `includes/input-validation.php`, `INPUT_PASSWORD_MIN`, **and** `PASSWORD_MIN` in `assets/js/ui.js` | both numbers |
| Change failed-login lockout | `includes/auth-helpers.php`, `LOGIN_LOCKOUT_THRESHOLD` | the number |

## Snippets for the common changes

### A. A button label (list page)

`modules/admin/households/index.php`
```php
// before
'add'    => ['label' => '+ Add Household', 'href' => 'form.php'],
// after
'add'    => ['label' => '+ New Household', 'href' => 'form.php'],
```

### B. A column heading

```php
// before
<?= sort_th('dob', 'DOB', $sort, 'desc') ?>
// after
<?= sort_th('dob', 'Date of Birth', $sort, 'desc') ?>
```

### C. A flash message

`modules/admin/residents/controller.php`
```php
// before
redirect(BASE_URL . '/modules/admin/residents/index.php', 'Resident added successfully.', 'success');
// after
redirect(BASE_URL . '/modules/admin/residents/index.php', 'New resident saved.', 'success');
```

### D. A color

`assets/css/base.css`, inside `:root`
```css
--color-primary: #1e3a8a;   /* navbar and headers (blue) */
--color-success: #10b981;   /* .btn-primary, the green Save button */
--color-danger:  #ef4444;   /* .btn-danger, Archive */
```
Change one value and everything that uses it changes. For ONE kind of button only, edit its rule in `components.css`:
```css
.btn-primary { background-color: var(--color-success); ... }
```
Dark mode re-points some tokens further down in `base.css` (search `data-theme="dark"`). Check both themes.

### E. Make a field required (do both halves)

`_form.php` (the browser stops an empty submit):
```php
<input type="text" id="occupation" name="occupation" ... required>
```
`controller.php`, inside `validate_resident_input()` (the server enforces it):
```php
if ($data['occupation'] === null) {
    $errors[] = 'Please enter an occupation.';
}
```
Why both? Anyone can bypass the browser check. The server check is the real rule.

### F. Add an option to a shared list

`includes/constants.php`
```php
define('CIVIL_STATUSES', ['Single', 'Married', 'Widowed', 'Separated', 'Divorced', 'Live-in']);
```
The resident form, officials form, census and household forms, walk-in issuance, the report filters and the validators all read this one list (`GENDERS` works the same way). For a dropdown that belongs to one page only, edit the array in that page's `_form.php`.

### G. Add a column to a list

In `modules/admin/residents/index.php`, three edits:
```php
// 1. the SELECT
"SELECT id, firstname, midname, lastname, dob, gender, sitio, contact_no, residency_status ..."
// 2. the heading (and add 'sitio' => 'sitio' to the resolve_sort whitelist)
<?= sort_th('sitio', 'Sitio', $sort) ?>
// 3. the cell
<td><?= esc($r['sitio'] ?? '') ?></td>
```
Then raise the `colspan` in the "No residents found" row by one.

### H. Remove a button

Delete its line from the `render_list_toolbar` array. Hiding the button does **not** remove the permission check in the target page; that remains, which is correct.

### I. Add a report column

`modules/admin/reports/population.php`
```php
// SELECT: add the column name
// $columns: add the heading, in the position you want
$columns = ['First Name', ..., 'Sitio'];
// $rows: add the value in the SAME position
$r['sitio'] ?? '',
```
The on-screen table, the CSV and the PDF all read `$columns` and `$rows`, so one edit changes all three.

### J. Add a report filter

`modules/admin/reports/population.php`, inside `report_filters([...])`
```php
'religion' => [
    'type'    => 'select',
    'label'   => 'Religion',
    'options' => report_distinct_options($pdo, 'resident_records', 'religion', $active_scope),
],
```
The filter engine builds the `WHERE`, the dropdown, the chip, and the export header from that one entry. The key (`religion`) must be the real column name, or pass `'column' => 'religion'`.

The report shows at most four filters in the main row. To keep the page tidy, also add the key to the `'more'` list at the end of `report_filters([...], ['more' => [...]])`, for example under `'Personal'`.

## Add a new field end to end ("the five places")

Example: add **Nickname** to residents. If the panel says "add a field", walk this list.

| # | Place | Change |
|---|---|---|
| 1 | Database | `ALTER TABLE resident_records ADD COLUMN nickname VARCHAR(50) NULL;` (phpMyAdmin, SQL tab) |
| 2 | `_form.php` | add a `<div class="form-group">` with a `<label>` and `<input name="nickname">` |
| 3 | `controller.php` validation | `$data['nickname'] = trim($post['nickname'] ?? '') ?: null;` in `validate_resident_input()` |
| 4 | `controller.php` save | add `nickname` to the `INSERT` column list, the `?` placeholders, and the `execute([...])` array; and the same three in the `UPDATE` for edit |
| 5 | Display | add `'Nickname' => $r['nickname']` to a section in `view.php` (and a column in a list or report if asked) |

Count the `?` marks and the array values: they must match, or PHP throws an error on save. Also update `docs/DATABASE_SCHEMA.sql` so the schema file matches.

## Changing who can do something

**In the browser (no code):** sign in as the System Administrator, open Role Permissions, flip the toggle for the role and action.

**In code:** `includes/permissions-catalog.php` holds each role's default grants. Then run `php scripts/migrations/migrate-permissions.php --apply` so the database has the new row.

To protect a **new page**, the first lines must be:
```php
require_once __DIR__ . '/../../../includes/init.php';
require_permission('module.action');
```
And a new controller `case` needs its own `require_permission(...)` too.

## What you must NOT do under exam pressure

- Do not paste a variable into SQL text. Use a `?` placeholder and `execute([...])`.
- Do not print a value without `esc()`.
- Do not remove `csrf_input()` from a form or the `verify_csrf_token` check from a controller.
- Do not delete a record. Use `archive`.
- Do not forget `Ctrl+F5` after a CSS change, or you will think it failed.

## After every change, say this out loud

"I changed X in file Y. It appears in A, B and C. I refreshed and checked it. I also checked it in dark mode / as another role." Saying it shows the panel you understand the system, not only the one edit.
