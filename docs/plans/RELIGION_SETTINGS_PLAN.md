# Religion as a drop-down with an editable list (census review, 2026-11)

**Status:** BUILT 2026-11 (phases 1 to 5; phase 3 needed no separate code because the census field reads `RELIGIONS`). Adviser sign-off still needed. It comes from the resident Census page review. The new table, permission and settings
page are not in the approved data dictionary: confirm with the adviser.

## 1. What is asked

On the resident census the Religion box is a text field with a suggestion list (`RELIGION_SUGGESTIONS` in
`includes/census-fields.php`). It should be a drop-down, and the choices should be editable by staff in Settings, the same way
the civil statuses are (Settings > Civil Statuses). A resident whose religion is not on the list picks **Other (please specify)**
and types it; that text box is required once Other is chosen (approved 2026-11-08).

## 2. What exists

- `resident_records.religion VARCHAR(50)` and the same column on `officials_staffs`: free text, no lookup table.
- The text is read or written in the census (`modules/resident/survey/index.php`, `render_religion_input()`), the survey merge
  (`includes/survey.php`), staff resident and employee forms (`_form.php`, `controller.php`), the BHW intake, the resident profile,
  and `input_text_error()` in `includes/input-validation.php`.
- Religion is required; a newborn or someone with none is recorded as `None` (`RELIGION_NONE`).
- The model to copy: `includes/civil-statuses.php` (`civil_status_labels()`, a default list when the table is missing,
  `civil_status_rename_everywhere()`) and `modules/admin/civil-statuses/` (list, form, controller; permission
  `civil_statuses.edit`, default Chairman and Secretary; a small settings list, not a record module).

## 3. Design

| Part | Decision |
|---|---|
| Table | `religions` (`id`, `label` VARCHAR(50) unique among active rows, `sort_order`, `date_added`, `date_modified`, `archive`), like `civil_statuses`. Seeded with the ten values in `RELIGION_SUGGESTIONS`. |
| Helper | `includes/religions.php`: `religion_labels($pdo)` (falls back to the defaults if the table is missing), `religion_rename_everywhere()` (resident records, employees, waiting census answers), the way civil statuses do it. `RELIGION_SUGGESTIONS` becomes the default list. |
| Settings page | `modules/admin/religions/` (index, form, controller). Permission `religions.edit`, default Chairman and Secretary. Sidebar item under Settings, alphabetical. Archive uses the existing undo pattern. |
| Census field | `render_religion_input()` becomes a `<select>` of the active labels plus **Other (please specify)** and a text box shown only for Other, required then. The saved value is the chosen label, or the typed text for Other. |
| Staff forms | The staff resident and employee forms use the same drop-down (a record keeps any older value that is no longer on the list, so editing it does not blank it). |
| Typed "Other" text | Stays in `resident_records.religion` as text. Staff can later add a common one to the list; nothing is added automatically. |
| Reports | Any filter that lists religions reads `religion_labels()` plus the values actually used. |
| Required rule | Unchanged: required, `None` for no religion. |

## 4. Files likely to change

`includes/census-fields.php`, `includes/survey.php`, `modules/resident/survey/index.php`, `modules/admin/residents/_form.php` and
`controller.php`, `modules/admin/officials/_form.php` and `controller.php`, `modules/admin/survey-review/bhw-intake.php`,
`includes/admin-sidebar.php`, `includes/permissions-catalog.php`, new `includes/religions.php`, new `modules/admin/religions/`,
new `scripts/migrations/migrate-religions.php` (create, seed, `--apply` like the others), `docs/DATABASE_SCHEMA.sql` (flagged as a
proposed addition), `docs/MODULE_SPEC.md`, `README.md`, `CLAUDE.md` (module map line), `docs/testing/REGRESSION_CHECKLIST.md`.

## 5. Phases

1. Table, helper and migration (seeded), schema file flagged.
2. Settings page and permission, with its sidebar item and the permission default.
3. Census drop-down with Other, and the survey merge.
4. Staff forms, intake and filters on the same list.
5. Docs: MODULE_SPEC, README, CLAUDE.md, checklist. Add "religions" to the adviser sign-off list and run `/paper-sync`.

One commit per phase. Phase 3 can ship alone (the field reads the default list if the table is missing).

## 6. Risks and questions

- **A closed list loses answers.** Other (please specify) keeps the data; staff review the typed values when they approve a census.
- **Renaming a label** rewrites every record, so the settings form must show how many records use it before saving (the civil
  status form does this).
- **The older free-text values** stay as they are. A report that groups by religion will list them as they were typed.
- Adviser sign-off needed: the `religions` table, the `religions.edit` permission and the Settings page.
