# Data dictionary tools

Keeps the paper's data dictionaries (Tables 1 to 38 and later) in step with `docs/DATABASE_SCHEMA.sql`.
Part of the paper sync agent (`docs/plans/PAPER_SYNC_AGENT_PLAN.md`, Phase 2). Standard library plus `python-docx`
(`pip install python-docx`). Run from the repo root with `python -I`. Nothing here edits the manuscript.

| File | What it does |
|---|---|
| `schema_model.py` | Reads the schema into tables and columns. Types are shown the way MariaDB prints them (`int(11)`, `smallint(5) unsigned`, `year(4)`, JSON as `longtext`), which is how the paper's tables are written. |
| `paper_model.py` | Reads the dictionary tables out of the manuscript (read only): the caption, the Name, Description and Contents rows, the nested field table and the closing sentence. |
| `dict_check.py` | Compares the two and prints a drift report: tables only in the schema or only in the paper, columns added, removed or retyped, column order, and a Contents line that disagrees with its own field rows. Exit code 1 means drift. |
| `dict_build.py` | Writes `docs/thesis/extracts/Data-Dictionaries-UPDATE.docx`: paste-ready tables for the new tables and the ones whose columns changed. |

## Use

```
python -I docs/thesis/dictionary/dict_check.py                     # report to the screen
python -I docs/thesis/dictionary/dict_check.py --out report.md     # report to a file
python -I docs/thesis/dictionary/dict_build.py                     # tables that need an update
python -I docs/thesis/dictionary/dict_build.py --tables users,sitios
python -I docs/thesis/dictionary/dict_build.py --all               # every table, from the schema
```

The manuscript is the newest `.docx` in `docs/thesis/paper/`; pass `--paper FILE.docx` to use another.

## What the built file contains

- A first page that lists what changed in each table (delete it before pasting).
- One table per changed or new table, in the paper's layout. The table number is the paper's own for an existing table
  and `Table ??` for a new one (a person sets it, because adding a table shifts the later numbers).
- Descriptions already in the paper are kept word for word. A column the paper wording shares across tables
  (`date_added`, `date_modified`, `archive`) reuses that wording.
- Everything new or changed is **highlighted yellow**: new columns, changed types, and drafts taken from the schema's own
  comments. Rewrite the drafts in the paper's voice. `[describe]` means the schema has no comment to draft from.
- A table the schema marks `PROPOSED ADDITION` is listed in the report as "not in the approved data dictionary, confirm
  with adviser".

## Limits

- It cannot tell a rename from a remove plus an add; the report shows both.
- The Contents line and the nested field table are rebuilt flat in the fragment (the paper nests one table in the other).
- Column order: the paper follows the live database order, the schema file can differ after an `ALTER`. Order-only
  differences are reported as low priority and not built by default.
- The generated file is a Word file, so it is git-ignored like the rest of the paper's Word files.
