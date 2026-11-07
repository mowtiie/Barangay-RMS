# Paper index

Part of the paper sync agent (`docs/plans/PAPER_SYNC_AGENT_PLAN.md`, Phase 2A). Standard library only. Nothing here edits the manuscript.

```
python -I docs/thesis/paper-index/build_index.py              # newest .docx in docs/thesis/paper/
python -I docs/thesis/paper-index/build_index.py --paper FILE.docx --out DIR
```

On this machine `python` on the PATH is the Microsoft Store stub; use the real interpreter
(`C:\Users\Mowtiie\AppData\Local\Programs\Python\Python314\python.exe`).

## Output (both git-ignored)

- `paper-text.txt`: one line per top-level paragraph or table row, `line<TAB>P|T<TAB>text`. Tables are flattened with ` | `.
- `paper-index.json`: the manuscript's file name, size and modified time, then `entries`, each with `id`, `kind`
  (`heading`, `figure`, `table`, `appendix`, plus `figure-list-entry` / `table-list-entry` for a repeated number), `level`,
  `number`, `title`, `source` (`style`, `number`, `pattern`), `line`, and for headings `end_line` (the slice to read).
  Numbered headings also carry `in_spec`.

## How entries are found

1. Word heading styles (Heading 1 to 3).
2. A dotted number then a word (`2.4.3 CBMR Report`). Year ranges and addresses do not match.
3. `Figure N`, `Table N` and `Appendix X` lines in the body text. A number that appears twice is a list entry and a caption.

Bullet lines are skipped even when styled as headings. Anything inside a table (the contents page, Appendix A to I listings)
is in `paper-text.txt` but not in the index.

## Notes and the check

`paper-notes.md` is hand-written: one block per section the impact map names, keyed by the heading text, with a one-line
`Claim` and the repo files in `Source`. A claim is a reminder for finding the section, never a quote. Headings that never
follow the code are listed under `## Not needed` at the end.

```
python -I docs/thesis/paper-index/check_index.py             # is the index current; notes vs headings
python -I docs/thesis/paper-index/check_index.py --rebuild   # rebuild the index first if the paper changed
```

Exit code 1 means the index is stale or missing, or a note has no heading in the paper (the report suggests the closest
heading, which usually means the section was renamed). Headings with no note and notes still marked "not summarized yet"
are listed but do not fail the check.
