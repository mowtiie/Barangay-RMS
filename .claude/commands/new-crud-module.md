---
description: Scaffold a new admin CRUD module using the same pattern as Resident Records
---

Build a new admin CRUD module for **$ARGUMENTS**, following the exact
same pattern already established by the Resident Records module
(same file layout under `/modules/admin/`, same PDO prepared-statement
style, same role-guard usage, same activity-logging calls, same
CSRF handling, same table/form markup conventions from `frontend-ui`).

Before writing anything:
1. Read `docs/DATABASE_SCHEMA.sql` to confirm the table for
   **$ARGUMENTS** already exists (if it doesn't, stop and say so
   instead of inventing one).
2. Read the existing Resident Records module files to copy the
   pattern exactly.
3. Read `docs/MODULE_SPEC.md` for **$ARGUMENTS** to confirm this
   module's specific fields/behavior (e.g. search function, archive
   vs. hard delete, any module-specific rule).

Then implement: list view with search, add/edit form, archive
(soft-delete) action, and the role check for which of the five roles
in `CLAUDE.md` may access it. Wire in activity logging for every
add/edit/archive action. Flag anything that doesn't cleanly fit the
Resident Records pattern instead of forcing it.
