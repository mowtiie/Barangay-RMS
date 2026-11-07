# Paper Sync Agent Plan (2026-10)

**Status:** Phase 1 BUILT (2026-10-24): `.claude/agents/paper-sync.md`, `.claude/commands/paper-sync.md`,
`docs/thesis/notes/PAPER_IMPACT_MAP.md`, the marker `docs/thesis/notes/.last-paper-sync` and the git-ignored report. Phase 2 is built as `docs/thesis/dictionary/` (data dictionary drift check and paste-ready table builder; see its README) and wired into the agent (`.claude/agents/paper-sync.md`, with the two scripts allowed in `.claude/settings.json`). Phase 2A (paper index, section 7A): build step 1 (`docs/thesis/paper-index/build_index.py`) step 2 (`paper-notes.md`) and step 3 (`check_index.py`) and step 4 (agent step 5 and the allowlist) and step 5 (impact map column `Index headings`, checked by `check_index.py`) are built. Phase 2A is complete. Phases 3 to 5 are not built.
The four open items are settled in section 9 (proposed; veto if wrong). Restart Claude Code so the new agent and command load.
**What it is:** a Claude Code agent (`paper-sync`) plus a `/paper-sync` command that notices when the system
has changed and says what the manuscript needs, then drafts the changes. It never edits the manuscript.
No new tables, no change to the app.

## 1. Why

The paper (`docs/thesis/paper/`, a Word file) is updated by hand from `notes/FINAL_PAPER_UPDATE.md` after the
system changes. Nothing links a change in the code to the paper parts it affects, so drift is found late
(the 2026-10-13 and 2026-10-21 audits). The agent closes that loop.

## 2. Decisions

| # | Decision | Source |
|---|---|---|
| S1 | Mode: **report first, then draft**. No apply mode (no edits to the manuscript) for now. | User 2026-10-24 |
| S2 | Trigger: **on demand with `/paper-sync`**. It looks at commits since the last sync. | User 2026-10-24 |
| S3 | Several group members edit the manuscript in Word, so the agent writes **drafts and tracked-change fragments** that a person merges by hand. It never writes a manuscript copy. | User 2026-10-24 |
| S4 | Priorities: data dictionaries, hierarchy diagrams, screenshots and Users Guide, section text (scope, requirements, modules). | User 2026-10-24 |
| S5 | The agent uses the repo as the source of truth (`MODULE_SPEC.md`, `DATABASE_SCHEMA.sql`, the sidebar code, `PAPER_VS_SYSTEM.md`), never its memory. | Working agreement |
| S6 | Drift is reported, never quietly resolved. Where the code and the paper disagree, both are shown. | CLAUDE.md |

## 3. What it reads and writes

| It reads | It writes |
|---|---|
| `git log` and `git diff` since the last sync commit | `docs/thesis/notes/PAPER_SYNC_REPORT.md` (the report, replaced each run) |
| `docs/DATABASE_SCHEMA.sql`, `docs/MODULE_SPEC.md`, `CLAUDE.md` | `docs/thesis/notes/FINAL_PAPER_UPDATE.md` (a dated entry per change, newest last, as today) |
| `includes/admin-sidebar.php` (`admin_nav_items()`), `includes/permissions-catalog.php` | `docs/thesis/extracts/*.md` (section text drafts) and Word fragments |
| `docs/thesis/diagrams/*.drawio` | `docs/thesis/diagrams/*.drawio` (updated or new, with a `New-` prefix until a figure number exists) |
| `docs/thesis/figures/`, `docs/thesis/notes/PAPER_VS_SYSTEM.md` | `docs/thesis/figures/` (retaken screenshots) |
| The manuscript, **read only** | Nothing in `docs/thesis/paper/` |

Last sync marker: a one-line file `docs/thesis/notes/.last-paper-sync` holding a commit hash.

## 4. Change-impact map

A small data file, `docs/thesis/notes/PAPER_IMPACT_MAP.md`, that the agent reads first.

| System change | Paper part | Draft produced |
|---|---|---|
| Table or column added, renamed or removed in `DATABASE_SCHEMA.sql` | Data dictionaries, entity and ER figures, Full ERD | Dictionary table rows, updated `.drawio` for the affected entity and ERD |
| Menu item added, renamed or moved (`admin_nav_items()`), module number changed | Hierarchy figures 1 to 6, module list, Requirements Documentation | Updated hierarchy `.drawio`, new module text |
| Module added, renamed or withdrawn in `MODULE_SPEC.md` | Scope, requirements, module list, Description of Prototype, Users Guide | Section drafts with the module numbers from the spec |
| Role or permission default changed (`permissions-catalog.php`) | Roles and access description, access-control text | Updated paragraph |
| Page or screen changed | Screenshot, Description of Prototype, Users Guide step | Retaken figure, updated caption and "How to Use" list |
| Data flow changed | DFDs and their descriptions | `dfd_flat.php` input change and a rebuilt description |
| Test results changed | Testing tables and counts | Run `testing/build-test-tables.php` |
| Code changed in Appendix B files | Code copies | Run `source-code/strip-comments.php` |
| Adviser decision recorded | `PAPER_VS_SYSTEM.md` | New row |

## 5. The report

`PAPER_SYNC_REPORT.md` has one block per finding:

- what changed in the system (commit, file, one line);
- which paper parts it affects (from the map);
- what the paper says now (quote, page or figure number if known);
- the proposed change, or the draft file that holds it;
- a status: `needs paper edit`, `draft ready`, `paper already correct`, `needs adviser sign-off`, or `cannot tell` (and why).

The report ends with a list of figure and table renumbering that a person must check.

## 6. Hard rules for the agent

- Never open the manuscript for writing, and never create a copy of it.
- Obey the repo's writing rules: no em-dash, the four canonical documents, "Barangay Balibago, Lian" (never bare "Balibago"), no "Certificate to File Action".
- A new table or column is flagged "not in the approved data dictionary, confirm with adviser" in both the dictionary draft and the report.
- Do not invent numbers, dates or counts. Test counts come from `testing/results.json` only.
- If it cannot tell what a change does, it says so and asks, rather than guessing.

## 7. Build phases

| Phase | Scope | Notes |
|---|---|---|
| 1 (built) | `.claude/agents/paper-sync.md`, `/paper-sync` command, `PAPER_IMPACT_MAP.md`, the sync marker, and the report (report mode only). | Smallest useful version. Reads git and the repo only. |
| 2 (built) | **Data dictionaries**: a generator that turns `DATABASE_SCHEMA.sql` into the paper's dictionary tables (same layout as Tables 1 to 38) and a drift check against the current paper text. | The generator that built the old dictionary file is not in the repo, so this is written fresh. |
| 2A (new, not built) | **Paper index**: a generated map of the manuscript (sections, figures, tables, appendices) plus a short hand-written notes file, so the agent reads one slice instead of searching the whole text. See section 7A. | Do before 3 to 5; they all quote the paper. |
| 3 | **Hierarchy diagrams**: read `admin_nav_items()`, compare with Figures 1 to 6 (`Fig01` to `Fig05` and `New-Hierarchy-Reports`), and update the `.drawio` XML. | Text-based check of the figure files, not a visual one. A person nudges layout. |
| 4 | **Section text**: drafts for added, edited and removed sections from `MODULE_SPEC.md`, written into `extracts/` and logged in `FINAL_PAPER_UPDATE.md`. | Follows the style of the merged drafts. |
| 5 | **Screenshots and Users Guide**: retake changed screens with the browser tools, update the figure list, caption and steps. | Needs the app running locally with demo data. |

## 7A. Phase 2A: paper index

**Why:** step 5 of the agent extracts and searches the whole manuscript on every run. An index lets it look up the part a
finding touches and read only that slice, so runs are cheaper and quotes land on the right heading or figure number.

**What the manuscript offers (checked 2026-11-07 on `v3g`):** 99 paragraphs use Word heading styles (20 Heading 1, 77 Heading 2,
2 Heading 3). About 7,150 paragraphs have no style. Unstyled but patterned: figure and table lines (`Figure N`, `Table N`; about
half of the 315 hits are List of Figures/Tables entries), `Appendix A:` to `Appendix I-n` (64), and about 13 numbered module
headings (`2.1.3.1`, `2.4.3` to `2.4.12`, `2.5.4` to `2.5.6`). A "bold and short" guess catches table cells and the contents
page (3,847 hits), so it is not used. Numbered lines that are year ranges or an address are not headings.

| # | Decision | Why |
|---|---|---|
| I1 | The structural index is **generated** from the `.docx` by a script, never typed by hand. | Several people edit the Word file; a hand copy would drift. |
| I2 | Sources, in order: Word heading styles; numbered headings (a dotted number followed by a word); `Figure N` / `Table N` / `Appendix` patterns. Bullet lines are skipped. No bold-text fallback. Each numbered heading records `in_spec` (does `MODULE_SPEC.md` have that number). | Measured above. Validating against the spec was dropped: the paper's module numbers differ from the spec's (all 14 numbered headings found are `in_spec: false`), which is itself a finding for the agent. |
| I3 | A small **notes file** (hand-written, keyed by heading text, not number) holds, per section the impact map names: the claim in one line, and the repo files that are its source of truth. Not every section needs a note. | Keeps the semantic part short and stable across renumbering. |
| I4 | The index stores the `.docx` size and modified time. If they differ from the stored values, the agent regenerates first, or states that it is using an old index. | A silently stale index is worse than none. |
| I5 | Notes are used to **find** a section only. The agent quotes the real text from the slice, never a note. | A stale summary must not turn into a false "paper already correct". |
| I6 | The script also reports sections found in the paper but missing from the notes, and notes whose heading no longer exists. | Free signal that the paper structure changed. |
| I7 | `PAPER_IMPACT_MAP.md` rows point at heading text (and so section IDs) instead of prose descriptions. | One lookup path. |
| I8 | Optional, for the group: apply Heading 3 or 4 to the roughly 13 plain numbered module headings in Word. | Makes the styles alone sufficient; the script works without it. |

**Build order:**
1. `docs/thesis/paper-index/build_index.py`: reads the `.docx` XML, writes `paper-index.json` (heading, level, kind, figure/table
   number, line range in the extracted text) and `paper-text.txt` to a git-ignored folder. Run with the real interpreter
   (`C:\Users\Mowtiie\AppData\Local\Programs\Python\Python314\python.exe -I`); on this machine `python` on the PATH is only the
   Microsoft Store stub.
2. `paper-notes.md` for the sections the impact map names first (module descriptions, hierarchy figures, scope, roles).
3. Staleness check (I4) and the missing/orphan report (I6).
4. Change step 5 of `.claude/agents/paper-sync.md` to "look up the section in the index, read the slice", and add the script to the
   allowlist in `.claude/settings.json`.
5. Re-point the impact map rows (I7).

**Not decided:** where the folder lives (proposed `docs/thesis/paper-index/`); whether the notes file is committed (proposed yes,
like the impact map); whether the group will apply I8.

## 8. Limits to be honest about

- It cannot see the manuscript's layout, only its text (read through the `.docx` XML). Page numbers are estimates.
- Generated `.drawio` figures need a person to nudge arrows and labels.
- Adding a figure or table shifts later numbers. The report lists the knock-on edits; it does not make them.
- Screenshot judgement (is the screen clean, is the data realistic) stays with a person.
- The Users Guide and Description of Prototype drafts were merged into the paper and deleted from `extracts/` on 2026-10-24; the agent regenerates new text from the current screens and the git history (`git show fd7675c^:docs/thesis/extracts/Users-Guide-DRAFT.md`).

## 9. Resolved items (proposed 2026-10-24, veto if wrong)

| # | Question | Answer | Why |
|---|---|---|---|
| 9.1 | Model | `model: sonnet` for the agent. Pass `opus` only for a run that rewrites several sections. | Matches the other agents (sonnet is the workhorse, opus for hard reasoning, haiku for mechanical work). The report and drafts are reading and structured writing. |
| 9.2 | What is committed | Commit `PAPER_IMPACT_MAP.md`, `.last-paper-sync` and the `FINAL_PAPER_UPDATE.md` entries. Git-ignore `PAPER_SYNC_REPORT.md`. | The group shares one marker and one log, as with the other thesis notes. The report is replaced on every run, so it would only add noise to the history. |
| 9.3 | Generator scripts | The agent may run an allowlist: `build-test-tables.php`, `strip-comments.php`, `build-descriptions.php`, and its own drift check. It never runs the test suite (`run_all.py`) or anything that writes outside `docs/thesis/`. | They are idempotent and local; the tracked ones (`source-code/`) show up in `git diff`. The test suite builds a database and runs for a long time, so a person starts it. Add the allowlist to `.claude/settings.json`. |
| 9.4 | First sync marker | `5e4ca7e` (2026-10-21 12:54, the last commit before `v3g` was saved at 14:15). | The manuscript is git-ignored, so its file time is the only evidence. The first run will then catch the Field Work, Barangay Employee and seed changes of 22 to 24 October. |

Marker rule: **the agent never moves `.last-paper-sync`.** A person runs `/paper-sync done <commit>` after the drafts are merged into the manuscript, so the marker means "the paper is up to date through here", not "a report was made".
