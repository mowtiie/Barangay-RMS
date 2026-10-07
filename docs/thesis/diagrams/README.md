# Diagrams (draw.io)

Editable draw.io files for the paper, drawn in the paper's own style: Chen
entity diagrams (box with attribute ovals), Yourdon-style data flow diagrams
(rounded numbered processes, open-ended data stores, labelled arrows),
Times New Roman text. File names carry the paper's figure number where the
figure already exists; "New-" means no figure exists yet.

Plan and status for every figure: `../DICTIONARIES_AND_DIAGRAMS.txt` (Parts 2
to 4). Findings about the old figures: `../PAPER_VS_SYSTEM.md` section 8.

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
- The remaining figures (small ERDs, the other DFDs) are not drawn yet.
