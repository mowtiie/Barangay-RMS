# Diagrams (draw.io)

Editable draw.io files for the paper, drawn in the paper's own style: Chen
entity diagrams (box with attribute ovals), Yourdon-style data flow diagrams
(rounded numbered processes, open-ended data stores, labelled arrows),
Times New Roman text. File names carry the paper's figure number where the
figure already exists; "New-" means no figure exists yet.

Plan and status for every figure: `../notes/DICTIONARIES_AND_DIAGRAMS.txt` (Parts 2
to 4). Findings about the old figures: `../notes/PAPER_VS_SYSTEM.md` section 8.

## How to use

1. Open https://app.diagrams.net (or the draw.io desktop app) > File > Open
   from > Device, and pick a `.drawio` file here.
2. Move or resize anything. **Arrows are connectors**: dragging a box keeps
   them attached.
3. Export for Word: File > Export as > PNG, tick "Transparent Background" off,
   and set the Zoom to 200% (or Border Width 10) so the text stays sharp.
4. Replace the matching picture in the paper (keep the figure number).

## First batch (12 files)

| File | Paper figure | Status |
|---|---|---|
| `Fig07-Entity-Resident` | Figure 7 | redraw |
| `Fig08-Entity-Document-Request` | Figure 8 | redraw |
| `Fig09-Entity-System-User` | Figure 9 | redraw |
| `Fig10-Entity-Announcement` | Figure 10 | redraw |
| `Fig11-Entity-Court-Reservation` | Figure 11 | redraw |
| `Fig12-Entity-Blotter` | Figure 12 | redraw, **after you decide** (see below) |
| `Fig13-Entity-Officials-and-Staff` | Figure 13 | redraw |
| `New-Entity-Household` | none | new |
| `New-Entity-Survey-Submission` | none | new |
| `Fig18-Context` | Figure 18 | redraw |
| `Fig23-DFD-Online-Document-Request` | Figure 23 | redraw (the old one shows a staff approval that no longer exists) |
| `Fig26-DFD-QR-Verification` | Figure 26 | redraw (the old picture does not show QR verification) |

## Things to check

- **Generated, not hand-drawn.** I could not open draw.io here, so I checked
  the layouts with my own preview pictures. Expect to nudge arrows and labels,
  especially in the context diagram (many arrows) and where an arrow loops
  around the outside (Figure 23, the printed copy back to the resident).
- **Blotter (Figure 12):** drawn to match the data dictionary (names, title,
  description, status, date filed). The old figure also had Time Filed,
  Incident Location, Type of Complaint, and Address / Contact Number for both
  parties, which the system does not have. Add them back only if the group
  decides to build those fields.
- **Resident (Figure 7):** the old figure had Education Attained and Recorded
  Date. Both are left out (the system has neither). Add Education Attained
  only if the census plan adds it.
- **Attributes shown** are the business ones, not every column (the resident
  table has 52). The full column lists are in the data dictionary.
- **Flow content** (processes, stores, labels) is my reading of how the system
  works. Have someone who knows the system check it.
## Second batch (20 files)

| File | Paper figure | Status |
|---|---|---|
| `Fig14-ERD-Resident-Document-Request` | Figure 14 | redraw |
| `Fig15-ERD-Resident-Announcement` | Figure 15 | redraw |
| `Fig16-ERD-Staff-Resident` | Figure 16 | redraw |
| `Fig17-ERD-Staff-Announcement` | Figure 17 | redraw |
| `New-ERD-Document-Request-Transaction` | none | new |
| `New-ERD-Household-Resident` | none | new |
| `New-ERD-Resident-Court-Reservation` | none | new |
| `New-ERD-Survey-Submission` | none | new |
| `Fig19-DFD-Administrator` | Figure 19 | redraw |
| `Fig20-DFD-Resident-Records` | Figure 20 | redraw |
| `Fig21-DFD-Announcements` | Figure 21 | redraw |
| `Fig22-DFD-Blotter` | Figure 22 | redraw |
| `Fig24-DFD-Walk-In-Document` | Figure 24 | redraw |
| `Fig25-DFD-Reports` | Figure 25 | redraw |
| `Fig27-DFD-Officials-and-Staff` | Figure 27 | redraw |
| `New-DFD-Registration-and-Login` | none | new |
| `New-DFD-Court-Reservation` | none | new |
| `New-DFD-Survey-Submission` | none | new |
| `New-DFD-Survey-Review` | none | new |
| `New-DFD-Chatbot` | none | new |

Same caveat as the first batch: the arrow routing in draw.io may differ from my
previews, so nudge arrows and labels where they touch.

## Full ERD (appendix)

`Full-ERD-All-Tables.drawio`: all 31 tables and all 48 foreign keys, read from
the live database (`census_db`), so it matches the system. Each box lists its
primary key and foreign keys; tables with 8 columns or fewer list everything,
and larger ones end with "... N more columns" (all columns are in the data
dictionary). The crow's-foot ends show many (the foreign key side) to one; a
zero-or-many end marks an optional foreign key. Boxes are in rough columns, so
spend a few minutes in diagrams.net moving them to untangle the lines
(`users` and `resident_records` have the most).

## Hierarchy diagrams (6 files)

| File | Paper figure | Status |
|---|---|---|
| `Fig01-Hierarchy-System` | Figure 1 | redraw (adds 2.2.1, 2.6.1, the four Utilities modules) |
| `Fig02-Hierarchy-Portal` | Figure 2 | redraw (same content) |
| `Fig03-Hierarchy-Services` | Figure 3 | redraw (same content) |
| `Fig04-Hierarchy-Record-Management-System` | Figure 4 | redraw (adds 2.2.1, 2.6.1, Utilities modules) |
| `Fig05-Hierarchy-Utilities` | Figure 6 | redraw (adds Role Permissions and Settings) |
| `New-Hierarchy-Reports` | Figure 5 | new (the nine reports) |

Utilities numbering follows the paper (2.8.1 System Users, 2.8.2 Backup and
Restore, 2.8.3 Role Permissions, 2.8.4 Settings), so it differs from the system's
own docs (2.8.3 / 2.8.4 / 2.8.5).

## Figure map (draw.io file to the figure number in the revised paper)

| New figure | File |
|---|---|
| 1 to 4 | `Fig01-Hierarchy-System`, `Fig02-Hierarchy-Portal`, `Fig03-Hierarchy-Services`, `Fig04-Hierarchy-Record-Management-System` |
| 5 | `New-Hierarchy-Reports` |
| 6 | `Fig05-Hierarchy-Utilities` |
| 7 | (Rapid Application Development picture, unchanged) |
| 8 to 14 | `Fig07-Entity-Resident`, `Fig08-Entity-Document-Request`, `Fig09-Entity-System-User`, `Fig10-Entity-Announcement`, `Fig11-Entity-Court-Reservation`, `Fig12-Entity-Blotter`, `Fig13-Entity-Officials-and-Staff` |
| 15, 16 | `New-Entity-Household`, `New-Entity-Survey-Submission` |
| 17 to 20 | `Fig14-ERD-Resident-Document-Request`, `Fig15-ERD-Resident-Announcement`, `Fig16-ERD-Staff-Resident`, `Fig17-ERD-Staff-Announcement` |
| 21 to 24 | `New-ERD-Household-Resident`, `New-ERD-Resident-Court-Reservation`, `New-ERD-Survey-Submission`, `New-ERD-Document-Request-Transaction` |
| 25 | `Full-ERD-All-Tables` |
| 26 | `Fig18-Context` |
| 27 to 35 | `Fig19-DFD-Administrator`, `Fig20-DFD-Resident-Records`, `Fig21-DFD-Announcements`, `Fig22-DFD-Blotter`, `Fig23-DFD-Online-Document-Request`, `Fig24-DFD-Walk-In-Document`, `Fig25-DFD-Reports`, `Fig26-DFD-QR-Verification`, `Fig27-DFD-Officials-and-Staff` |
| 36 to 40 | `New-DFD-Registration-and-Login`, `New-DFD-Court-Reservation`, `New-DFD-Survey-Submission`, `New-DFD-Survey-Review`, `New-DFD-Chatbot` |

The file names keep the old figure numbers; the paper now uses the numbers in this table.
