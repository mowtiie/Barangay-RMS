# Practice Drills

24 exam-sized tasks, from "rename a label" to "add a field". Do them on a **scratch copy** so nothing breaks the demo.

**Every answer in the key below was applied to a copy of the system and tested** (the page loaded, the change showed, and where it applies the data saved correctly). If you follow the key exactly, it works.

## How to practice

1. **Make a scratch copy** (never practice on the demo files):
   - Copy the whole `Barangay-RMS` folder to `C:\xampp\htdocs\Barangay-RMS-practice` and use `http://localhost/Barangay-RMS-practice/`.
   - It needs its own `.env` pointing at a practice database (`census_practice`), loaded with the demo data. Ask the group member who set up XAMPP, or see `docs/guides/SETUP.md`.
   - If you only practice on the real folder, use `git stash` after each drill to undo it, and `git status` to prove it is clean.
2. **Read the task. Do not open the key.** Set a timer (the target time is written on each drill).
3. **Find the file by searching for the visible text** (`Ctrl+Shift+F`). See `WHERE_TO_CHANGE.md`.
4. Make the change. Refresh the browser (`Ctrl+F5`). Prove it worked.
5. **Say out loud** which other pages show the same thing.
6. Only then open the answer key and compare.

Sign in with the demo accounts from `docs/guides/DEFENSE_DEMO_GUIDE.md`. Secretary for most drills, Chairman for Settings, Administrator for Role Permissions.

## Scoring (use for self-checks and mock exams)

| Points | Meaning |
|---|---|
| 2 | Found the right file in under 2 minutes |
| 2 | The change works in the browser |
| 1 | Nothing else broke (no PHP error, other pages still load) |
| 1 | Said where else it appears, or what else is affected |

Six points per drill. Four or more is a pass.

---

## Level A: Labels and looks (target 5 minutes each)

**A1. Rename a button.** On the Resident Records list, the green button says `+ Add Resident`. Make it say `+ New Resident`.

**A2. Rename a column heading.** On the same list, change the column `DOB` to `Date of Birth`.

**A3. Change a message.** After saving a new resident, the green message says `Resident added successfully.` Change it to `New resident saved.`

**A4. Change the public headline.** The home page (not logged in) says `Barangay services, without the trip to the hall`. Change it to `Your barangay, online`.

**A5. Change a chatbot answer.** When a visitor types `hello`, the bot says `Hi! I'm the ... assistant.` Make it start with `Kumusta!`

**A6. Rename a menu item.** In the staff sidebar, `Residents` should read `Resident Records`.

**A7. Change the navbar color.** Make the top blue bar dark red.

**A8. Change the green button color.** Every `.btn-primary` (Save, Add) should be the brand blue instead of green. (Think: what about hover?)

**A9. Rows per page.** The resident list shows 15 rows per page. Make it 10, everywhere that uses the shared setting.

**A10. Date format.** Dates on lists show `Jan 05, 1990`. Show them as `05/01/1990`.

## Level B: Small functional changes (target 10 to 15 minutes each)

**B1. Make a field required.** Make **Occupation** required when adding or editing a resident. It must be enforced in the browser **and** on the server.

**B2. Add a dropdown option.** Add `Live-in` to the **Civil Status** dropdown on the resident form. Prove it saves.

**B3. Add a list column.** Add a **Sitio** column to the Resident Records list. It must be sortable.

**B4. Remove a toolbar button.** Remove the **Weed / change status** button from the Resident Records list.

**B5. Remove a report column.** In the **Population Report**, remove the **Email** column. The on-screen table and the CSV export must both lose it.

**B6. Add a report column.** In the Population Report, add a **Sitio** column after Gender. The CSV export must have it too.

**B7. Add a report filter.** In the Population Report, add a **Religion** filter. Pick one religion and check the count against the database.

**B8. Show a total.** On the Resident Records list, show `N residents` above the table, where N is the total number matching the current filters.

**B9. Remove a button inside a table.** On Walk-in Issuance, in the "Issued today" table, remove the **Reprint** button.

## Level C: Adding functionality (target 20 to 30 minutes each)

**C1. Add a field end to end.** Add a **Nickname** field (optional, up to 50 characters) to residents. It must appear on the form, save to the database, and show on the resident's View page.

**C2. Add a list filter.** On the Resident Records list, add a **Gender** filter (All, Male, Female) beside the Status filter. It must combine with search and status.

## Level D: Settings, roles and "find them all" (no coding, or only reading)

**D1. Change who can do what.** As the System Administrator, remove the Secretary's ability to **Archive** residents, using the browser only. Prove it by signing in as the Secretary. Then answer: if you did it in code instead, which file holds the defaults?

**D2. Settings, not code.** As the Chairman, change the **Barangay Clearance fee**. As the Secretary, change the **contact phone** in Barangay Settings. Then answer: why are these not in the PHP files?

**D3. Find them all.** The minimum password length is 8. The panel says "make it 10". Find **every place** that says or checks 8, change them, and test a 9-character password on the staff account form. (Hint: search for `8 characters`, `minlength="8"`, and `INPUT_PASSWORD_MIN`.)

**D4. Explain the line.** Open `modules/admin/residents/controller.php`, the `handle_add()` function. Without running anything, explain what each of these does, in order: `validate_resident_input`, `find_similar_residents`, `handle_image_upload`, the `INSERT` with `?`, `log_activity`, `redirect`.

---
---

# ANSWER KEY

Do not scroll past this line until you have tried the drill.

---
---

## Level A

### A1. Rename a button
Search `+ Add Resident`. File: `modules/admin/residents/index.php`, in `render_list_toolbar`.
```php
'add'    => ['label' => '+ New Resident', 'href' => 'form.php'],
```
Elsewhere: only this list. The form page heading `Add Resident` is a separate string in `form.php`.

### A2. Column heading
Search `'DOB'`. File: `modules/admin/residents/index.php`.
```php
<?= sort_th('dob', 'Date of Birth', $sort, 'desc') ?>
```
The Population Report has its own `DOB` heading (`$columns` in `reports/population.php`); mention it.

### A3. Flash message
Search `Resident added successfully.` File: `modules/admin/residents/controller.php`, in `handle_add()`.
```php
redirect(BASE_URL . '/modules/admin/residents/index.php', 'New resident saved.', 'success');
```
Why not in `index.php`? The controller sets the message in the session, and the list page displays whatever message was left (`get_message()`).

### A4. Public headline
Search `without the trip`. File: `modules/resident/index.php`, the `<h1>` inside `.hero-content`.
```php
<h1>Your barangay, online</h1>
```
(Logged-in residents see a different headline, the `Welcome back` branch above it.)

### A5. Chatbot answer
Search `assistant. I can help`. File: `includes/chatbot-rules.php`, the first rule.
```php
"Kumusta! I'm the " . BARANGAY_NAME . " assistant. I can help you with:<br>"
```
Elsewhere: nowhere. The bot reads this one table. Note the `triggers` list above it decides when it answers.

### A6. Menu item
Search `'Residents'`. File: `includes/admin-sidebar.php`, in `admin_nav_items()`.
```php
['key' => 'residents', 'label' => 'Resident Records', 'path' => '/modules/admin/residents/index.php', 'visible' => has_permission('residents.view')],
```
One edit changes it on every staff page, because the sidebar is a single function. Do **not** change the `key`; pages use it to highlight the active item.

### A7. Navbar color
File: `assets/css/base.css`, inside `:root`.
```css
--color-primary: #7f1d1d;
```
Elsewhere: this token also colors table headers and other "authority" areas. Dark mode keeps its own surface colors; check it. Refresh with `Ctrl+F5`.

### A8. Green button to blue
File: `assets/css/components.css`.
```css
.btn-primary {
    background-color: var(--color-primary);
    color: var(--color-white);
    border-color: var(--color-primary);
}
.btn-primary:hover {
    background-color: var(--color-primary-light);
    border-color: var(--color-primary-light);
}
```
Trap: `.btn-primary` was **green** because it used `--color-success`. If you change `--color-success` in `base.css` instead, you also change every success badge and message. Also change the `:hover` rule or the button flashes green on hover.

### A9. Rows per page
File: `includes/constants.php`.
```php
define('ITEMS_PER_PAGE', 10);
```
Elsewhere: every list that uses `ITEMS_PER_PAGE` changes at once, which is the point of a constant.

### A10. Date format
File: `includes/helpers.php`.
```php
function format_date($date_string, $format = 'd/m/Y')
```
Note: some pages pass their own format (for example `'g:i A'` for times, or `'F j, Y g:i A'` on view pages), so those do not change.

## Level B

### B1. Occupation required
Two files, both halves.

`modules/admin/residents/_form.php`: add `required` to the input.
```php
<input type="text" class="form-input" id="occupation" name="occupation" value="..." required>
```
`modules/admin/residents/controller.php`, in `validate_resident_input()` (put it beside the other checks, before the vaccination check):
```php
if ($data['occupation'] === null) {
    $errors[] = 'Please enter an occupation.';
}
```
Why both: the browser attribute gives instant feedback; the server check is the real rule, because anyone can bypass the browser. `validate_resident_input` serves both add and edit, so one change covers both. Optionally add `*` to the label.

### B2. Dropdown option
File: `includes/constants.php`. The civil status list is defined once and shared.
```php
define('CIVIL_STATUSES', ['Single', 'Married', 'Widowed', 'Separated', 'Divorced', 'Live-in']);
```
That one edit adds `Live-in` to the resident form, the officials form, the census and household forms, walk-in issuance, and the report filters, because they all read `CIVIL_STATUSES`. Saving needs nothing else: the validators check against the same list. The list of Male/Female works the same way (`GENDERS`).
Check it: open the resident form, pick Live-in, save, and see it on the View page.

### B3. Sitio column on the list
File: `modules/admin/residents/index.php`, five small edits:
```php
// 1. allow sorting by it
$sort = resolve_sort([ ..., 'gender' => 'gender', 'sitio' => 'sitio', ... ], 'last');
// 2. select it
"SELECT id, firstname, midname, lastname, dob, gender, sitio, contact_no, residency_status ..."
// 3. the heading
<?= sort_th('sitio', 'Sitio', $sort) ?>
// 4. the cell
<td><?= esc($r['sitio'] ?? '') ?></td>
// 5. the "No residents found" row width
<td colspan="<?= $show_status_col ? 9 : 8 ?>" ...
```
The sort key must be in the `resolve_sort` whitelist, or `?sort=sitio` is ignored (that whitelist is what stops SQL injection through the sort parameter).

### B4. Remove a toolbar button
File: `modules/admin/residents/index.php`. Delete this line from the `'single'` array:
```php
['label' => 'Weed / change status', 'href' => 'status.php?id={id}'],
```
The target page `status.php` still checks `require_permission('residents.weed')`, so it is still protected if someone types the URL. Removing a button is not the same as removing a feature.

### B5. Remove a report column
File: `modules/admin/reports/population.php`, three places:
```php
$columns = ['First Name', ..., 'Civil Status', 'Contact Number', ...];   // remove 'Email'
// in the $rows loop, remove:  $r['email'] ?? '',
// in the report_view call, remove 'Email' from the optional list:
['optional' => ['House No.', 'Voter Status'], 'ids' => $ids]
```
`$columns` and each row must stay the same length. The CSV and PDF read the same arrays, so they lose it too.

### B6. Add a report column
File: `modules/admin/reports/population.php`, three places (the `SELECT`, `$columns`, `$rows`), keeping the same position in the last two:
```php
"SELECT id, firstname, midname, lastname, dob, $age_expr AS age, gender, civil_status, sitio,
        email, contact_no, house_no, voter_status ..."
$columns = [..., 'Gender', 'Sitio', 'Civil Status', ...];
        $r['gender'] ?? '',
        $r['sitio'] ?? '',
        $r['civil_status'] ?? '',
```
Check the CSV: open `population.php?export=csv`.

### B7. Add a report filter
File: `modules/admin/reports/population.php`, inside `report_filters([...])`:
```php
'religion' => [
    'type'    => 'select',
    'label'   => 'Religion',
    'options' => report_distinct_options($pdo, 'resident_records', 'religion', $active_scope),
],
```
and add `'religion'` to the `'Personal'` group in the `'more'` list so the main row stays at four filters. The engine builds the `WHERE`, the dropdown, the removable chip and the export header from that one entry. Verify: choose a religion, then run `SELECT COUNT(*) FROM resident_records WHERE archive IS NULL AND residency_status='Active' AND religion='...'` in phpMyAdmin; the numbers must match.

### B8. Show a total
File: `modules/admin/residents/index.php`, just above the table (`<!-- RESIDENTS TABLE -->`):
```php
<p class="text-muted"><?= (int) $total ?> residents</p>
```
`$total` is already computed by the count query at the top, with the same search and status filters, so it follows the filters for free.

### B9. Remove the Reprint button
File: `modules/admin/document-requests/walkin.php`. In the "Issued today" table, delete the whole `<td> ... <form action="controller.php?action=reprint&id=..."> ... </form> </td>` cell, **and** the empty `<th></th>` at the end of the heading row, or the table will have a header with no cells under it. The reprint action is still protected in `controller.php`.

## Level C

### C1. Nickname end to end
Five places. Miss one and it fails.

1. **Database** (phpMyAdmin, SQL tab):
   ```sql
   ALTER TABLE resident_records ADD COLUMN nickname VARCHAR(50) NULL;
   ```
2. **`_form.php`**: a new field, for example before Middle Name:
   ```php
   <div class="form-group">
       <label for="nickname">Nickname</label>
       <input type="text" class="form-input" id="nickname" name="nickname" maxlength="50" value="<?= esc(field_value('nickname', $old, $resident)) ?>">
   </div>
   ```
3. **`controller.php`, `validate_resident_input()`**:
   ```php
   $data['nickname'] = trim($post['nickname'] ?? '') ?: null;
   ```
4. **`controller.php`, `handle_add()`**: add `nickname` to the column list, one more `?`, and `$data['nickname']` to `execute([...])` **in the same position**:
   ```php
   ... is_pwd, is_solo_parent, is_ofw, is_osy, nickname, date_added)
   VALUES (?, ?, ... , ?, NOW())
   $data['is_osy'], $data['nickname'],
   ```
   Then the same for the `UPDATE` in `handle_edit()`: `nickname = ?` and the value in the matching position.
5. **`view.php`**: add `'Nickname' => $r['nickname']` to a section.

Checks: add a resident with a nickname, open View, open phpMyAdmin and see the value. Update `docs/DATABASE_SCHEMA.sql` so the schema file matches. Count your `?` marks against your values; a mismatch throws an error on save.

### C2. Gender filter on the list
File: `modules/admin/residents/index.php`, three places.
```php
// 1. read it and filter (after the status filter block)
$gender_filter = $_GET['gender'] ?? '';
if (in_array($gender_filter, ['Male', 'Female'], true)) {
    $where .= ' AND gender = ?';
    $params[] = $gender_filter;
}

// 2. add a second entry to the 'filters' array in render_filter_bar
[
    'name'    => 'gender',
    'chip'    => 'Gender',
    'value'   => $gender_filter,
    'default' => '',
    'options' => ['' => 'All genders', 'Male' => 'Male', 'Female' => 'Female'],
],

// 3. (optional) keep it while paging: in the pagination block add
if ($gender_filter !== '') { $query['gender'] = $gender_filter; }
```
The `in_array(...)` check against a fixed list is the whitelist: a value is used only if it is one of the allowed ones, and it still goes through a `?` placeholder.

## Level D

### D1. Archive permission
Browser: sign in as the System Administrator, open **Role Permissions**, find **Resident Records, Archive**, switch off the **Barangay Secretary** toggle. Sign in as the Secretary: the **Archive button is still shown** on the list (the toolbar does not hide buttons by permission), but pressing it, or posting to the controller directly, returns 403. The check in `controller.php` is what protects the data; the button is only a convenience. Be ready to say this honestly if the panel asks why the button is still visible.
Code defaults: `includes/permissions-catalog.php` (then `php scripts/migrations/migrate-permissions.php --apply`). A stored database row always beats the code default.

### D2. Settings, not code
Fees: Chairman, **Settings, Fees** (permission `document_settings.fees`). Contact phone: **Settings, Barangay Settings**.
Why not code: these are values the barangay changes over time without a developer. They are stored in the database (the `barangay_settings` table, and the fee column of `document_type`), read through `includes/barangay-settings.php` and `includes/document-fees.php`. Hard-coding them would mean editing PHP every time a fee changes.

### D3. Find every 8
Two places (verified by search):
- `includes/input-validation.php`: `const INPUT_PASSWORD_MIN = 8;` This is the server rule. Every PHP page reads it: the staff account form (`minlength`, help text, alert), registration, first login, forgot password (`RECOVERY_PASSWORD_MIN` is set equal to it), and the error messages.
- `assets/js/ui.js`: `const PASSWORD_MIN = 8;` JavaScript cannot read a PHP constant, so the browser checklist (`At least N characters`) has its own copy, with a comment that says to keep them equal.

Lesson: a rule that exists in the browser **and** the server has two sources. Change the PHP constant and forget `ui.js`, and the checklist says 8 while the server demands 10. Search for both `INPUT_PASSWORD_MIN` and `PASSWORD_MIN`.
Note that the Backup passphrase (`backup-controller.php`) has its own separate 8 and is a different rule; ask whether the panel means it. The server constant is the real enforcement; the browser copy keeps the form honest.

### D4. Explain `handle_add()`
In order:
1. `validate_resident_input($_POST)`: cleans every field and returns `[$errors, $data]`; the server-side rules (names, date, gender, sitio, contact number).
2. `find_similar_residents(...)`: looks for a near-duplicate already on file; if found, it asks the Secretary to confirm it is a different person.
3. `handle_image_upload(...)`: checks the photo is a real JPG or PNG within the size limit, then stores it under `uploads/`.
4. `household_head_conflict(...)`: one Head per household.
5. The `INSERT` with `?` placeholders: the values travel separately from the SQL text, so a value can never become SQL (this is the SQL injection defense).
6. `log_activity(...)`: writes who did what to the audit trail, after the save succeeded.
7. `redirect(..., 'success')`: sends the browser to the list and leaves a message in the session.
If the insert throws a database error, the user sees a generic message and the real error goes to the log, so the database structure is never leaked.
