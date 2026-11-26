---
description: Report what the capstone paper needs since the last paper sync (report mode, never edits the manuscript)
argument-hint: [since <commit> | done <commit>]
---

Run the paper sync with the `paper-sync` agent.

Arguments: `$ARGUMENTS`

- **No arguments:** read `docs/thesis/notes/.last-paper-sync`, report on the commits from that marker to HEAD, and write
  `docs/thesis/notes/PAPER_SYNC_REPORT.md`. Do not move the marker.
- **`since <commit>`:** same, but start from the given commit instead of the marker.
- **`done <commit>`:** the user has merged the drafts into the manuscript. Check that `<commit>` exists
  (`git rev-parse --verify`), then write its full hash on one line to `docs/thesis/notes/.last-paper-sync`.
  Do nothing else. Remind the user to commit the marker (it is tracked).

Report the result in a few lines: how many findings per status, and the top three. Point to the report file for the rest.
