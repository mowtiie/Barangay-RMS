
### 13. Predefined blotter reasons (adviser, 2026-10-12)
- The blotter's free-text title is replaced by a **Reason** drop-down of predefined reasons (plus Other). Staff edit the list under Settings,
  Blotter Reasons (add, rename, reorder, archive). New table `blotter_reasons` (39 tables now) and column `blotters.reason_id`; a blotter keeps
  the wording in `blotter_title`, so archiving or renaming a reason changes no filed blotter.
- Paper: add `blotter_reasons` to the data dictionary and ERD, the Reason field to the blotter table (Table for `blotters`), the Settings group in
  the hierarchy diagram (Blotter Reasons, 2.4.2), the Users Guide step, and the Blotter screenshots.
