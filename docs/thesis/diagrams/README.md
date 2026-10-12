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
| `Fig09-Entity-Staff-Account` | Figure 9 | redraw |
| `Fig10-Entity-Announcement` | Figure 10 | redraw |
| `Fig11-Entity-Court-Reservation` | Figure 11 | redraw |
| `Fig12-Entity-Blotter` | Figure 12 | redraw, **after you decide** (see below) |
| `Fig13-Entity-Barangay-Employee` | Figure 13 | redraw |
| `New-Entity-Household` | none | new |
| `New-Entity-Census-Submission` | none | new |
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

`Full-ERD-All-Tables.drawio`: all 38 tables and all 60 foreign keys, read from
`docs/DATABASE_SCHEMA.sql` (regenerated 2026-10-13), so it matches the system. Each box lists its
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
| 8 to 14 | `Fig07-Entity-Resident`, `Fig08-Entity-Document-Request`, `Fig09-Entity-Staff-Account`, `Fig10-Entity-Announcement`, `Fig11-Entity-Court-Reservation`, `Fig12-Entity-Blotter`, `Fig13-Entity-Barangay-Employee` |
| 15, 16 | `New-Entity-Household`, `New-Entity-Census-Submission` |
| 17 to 20 | `Fig14-ERD-Resident-Document-Request`, `Fig15-ERD-Resident-Announcement`, `Fig16-ERD-Staff-Resident`, `Fig17-ERD-Staff-Announcement` |
| 21 to 24 | `New-ERD-Household-Resident`, `New-ERD-Resident-Court-Reservation`, `New-ERD-Survey-Submission`, `New-ERD-Document-Request-Transaction` |
| 25 | `Full-ERD-All-Tables` |
| 26 | `Fig18-Context` |
| 27 to 35 | `Fig19-DFD-Administrator`, `Fig20-DFD-Resident-Records`, `Fig21-DFD-Announcements`, `Fig22-DFD-Blotter`, `Fig23-DFD-Online-Document-Request`, `Fig24-DFD-Walk-In-Document`, `Fig25-DFD-Reports`, `Fig26-DFD-QR-Verification`, `Fig27-DFD-Officials-and-Staff` |
| 36 to 40 | `New-DFD-Registration-and-Login`, `New-DFD-Court-Reservation`, `New-DFD-Survey-Submission`, `New-DFD-Survey-Review`, `New-DFD-Chatbot` |

The file names keep the old figure numbers; the paper now uses the numbers in this table.

## Hierarchy diagrams updated (2026-10-13)

`Fig01`, `Fig03`, `Fig04`, `Fig05` (Utilities, the paper's Figure 8) and `New-Hierarchy-Reports` (the paper's Figure 7) now show the
system as it is built. Figure 2 (Portal) needed no change. The paper's Figures 5 and 6 are kept: `New-Hierarchy-Resident-Records` and
`New-Hierarchy-Revenue-Records` (Figure 4 also shows every second level). The paper's utility numbers are kept (Backup and Restore 2.8.2, Role Permissions
2.8.3, Settings 2.8.4); the new submodules are numbered after them.

| Diagram number | System document number | Note |
|---|---|---|
| 2.3.1 Payment Acknowledgements | 2.3.3 | Staff Court Reservations and Announcements are not drawn here; the paper describes them under the resident modules |
| 2.5.1 Census Recording | 2.5.1 Census Rounds and 2.5.2 CBMR | One box covers both |
| 2.5.2 Sitio Health Workers | 2.5.3 | |
| 2.8.4.1 Barangay Information | 2.8.5 | |
| 2.8.4.2 Data Retention | 2.8.7 | |
| 2.8.4.3 Sitios | 2.8.6 | |
| 2.8.5 Downtime Copy | not numbered | |
| 2.6.2 Document Purposes | 2.6.2 | Moved out of Settings |
| 2.7.10, 2.7.11 | | Household Composition and Educational Attainment reports |

These were generated, not hand-drawn, and were checked for overlaps and broken connectors only. Open each in draw.io, nudge anything
that looks off, and export at 200% as described above.

## Entity diagrams updated (2026-10-13)

Regenerated from `docs/DATABASE_SCHEMA.sql` in the paper's Chen style. Entities with more than 14 attributes put the ovals around a
rectangle so no line crosses another oval. Table names keep `survey_`; the labels say Census. Same checks as the hierarchy diagrams:
well-formed, no overlaps, nothing off the page; open each in draw.io and export at 200%.

| Paper figure | File | Change |
|---|---|---|
| 10 Resident | `Fig07-Entity-Resident` | Added Consent Version and Consent Date |
| 11 Document Request | `Fig08-Entity-Document-Request` | Added Sex, Civil Status, Emergency Contact, Revoked On, Revoke Reason, Signatory |
| 12 Staff Account (was System User) | `Fig09-Entity-Staff-Account` | Renamed; added Head BHW, Must Change Password, Notice Version, Notice Agreed On |
| 13 Announcement | `Fig10-Entity-Announcement` | No change |
| 14 Court Reservation | `Fig11-Entity-Court-Reservation` | Added Policy Accepted On, Confirmed On, Cancelled On, Refunded On, Refund Note |
| 15 Blotter | `Fig12-Entity-Blotter` | Title is now Reason |
| 16 Barangay Employee (was Officials and Staff) | `Fig13-Entity-Barangay-Employee` | Renamed |
| 17 Household | `New-Entity-Household` | Label tidy only |
| 18 Census Submission (was Survey Submission) | `New-Entity-Census-Submission` | Renamed; Possible Duplicate removed (now its own table), Resident added |
| 19 Census Round (was Survey Round) | `New-Entity-Census-Round` | Renamed |
| 20 Counted Household (was Surveyed Household) | `New-Entity-Counted-Household` | Renamed; Counted By, Date Counted |
| 21 Dispute Settlement (replaces Household Range) | `New-Entity-Dispute-Settlement` | New; the household range table was dropped 2026-10-12, so its slot is reused and nothing renumbers |
| 22 Quarterly CBMR Report | `New-Entity-CBMR-Report` | No change |
| 23 Sitio | `New-Entity-Sitio` | Added Assigned BHW |
| 23a Blotter Reason | `New-Entity-Blotter-Reason` | New |
| 23b Possible Duplicate | `New-Entity-Possible-Duplicate` | New (`survey_duplicates`) |

To check: Document Request keeps **Copies Allowed** because walk-in issuance still records copies, but online documents have no print
limit. Delete the oval if the group wants the figure to show only online behaviour.

## Entity relationship diagrams updated (2026-10-13)

Relabelled in place (layout and cardinalities kept), new ones generated from the schema's foreign keys, full ERD regenerated. The old
`previews/` pictures were removed because they no longer matched any diagram. Same checks as the other batches: well-formed, no
overlaps, every line attached to two boxes; nothing viewed in draw.io yet.

| Paper figure | File | Change |
|---|---|---|
| 24 Resident, Document Request, Document Type | `Fig14-ERD-Resident-Document-Request` | No change |
| 25 Resident, Announcement | `Fig15-ERD-Resident-Announcement` | No change (conceptual; no table links them) |
| 26 Staff Account, Resident | `Fig16-ERD-Staff-Resident` | Staff Account; "Manages" is now "Verifies" (`verified_by`); staff end optional |
| 27 Staff Account, Announcement | `Fig17-ERD-Staff-Announcement` | Staff Account |
| 28 Household, Resident | `New-ERD-Household-Resident` | No change |
| 29 Resident, Court Reservation | `New-ERD-Resident-Court-Reservation` | No change |
| 30 Resident, Census Submission, Staff Account | `New-ERD-Census-Submission` | Renamed from Survey |
| 31 Document Request, Transaction, Payment Type | `New-ERD-Document-Request-Transaction` | No change |
| 32 Staff Account, Census Round, Household | `New-ERD-Staff-Census-Round-Household` | Renamed; "Marks As Counted" |
| 33 Staff Account, Sitio | `New-ERD-Staff-Sitio` | Replaces the household range ERD (that table was dropped) |
| 34 Staff Account, Quarterly CBMR Report | `New-ERD-Staff-CBMR-Report` | Staff Account |
| 34a Blotter Reason, Blotter | `New-ERD-Blotter-Reason-Blotter` | New (`blotters.reason_id`) |
| 34b Resident, Possible Duplicate, Staff Account | `New-ERD-Possible-Duplicate` | New (`match_resident_id`, `resolved_by`) |
| Appendix | `Full-ERD-All-Tables` | 38 tables, 60 foreign keys |

`blotters.reason_id` is now a real foreign key in `DATABASE_SCHEMA.sql` (it already was in databases built with
`migrate-blotter-reasons.php`).

## Data flow diagrams rebuilt in Gane and Sarson (2026-10-13)

The 15 earlier DFD files (`Fig18` to `Fig27` and `New-DFD-*`) were removed. They were stand-alone diagrams with no parent, drew PayMongo,
the email server and the SMS gateway as entities, and had data stores without IDs. The new set is leveled and generated from one model
(`dfd-generator/`: `php dfd-generator/dfd.php check` validates the notation, `build` rewrites the files).

Notation: external entities are shadowed rectangles, processes are rounded rectangles with the number above the line, data stores are
open-ended rectangles with a D number, every flow is a labelled arrow. The check fails on a flow between two non-processes, a process
without an input or an output, a store or entity without a flow, an unlabelled flow, a child process not numbered under its parent, and a
Level 3 diagram whose inputs and outputs differ from the process it explodes. PayMongo, the email server and the SMS gateway are not
drawn (the adviser said they are not entities): a payment is a flow to a process that confirms it, and codes, acknowledgements and
alerts are flows from a process to the person who receives them.

| Paper figure | File | Shows |
|---|---|---|
| 35 | `Fig35-DFD-Context` | Level 0, one process and six entities |
| 36 | `Fig36-DFD-Level1-System` | Level 1, ten processes, entities repeated beside the processes they serve, shared stores only |
| 37 | `Fig37-DFD-Staff-Accounts-and-Access` | Level 2 of process 1 |
| 38 | `Fig38-DFD-Registration-and-Verification` | Level 2 of process 2 |
| 39 | `Fig39-DFD-Resident-and-Household-Records` | Level 2 of process 3 |
| 40 | `Fig40-DFD-Blotter-and-Employee-Records` | Level 2 of process 4 |
| 41 | `Fig41-DFD-Document-Requests` | Level 2 of process 5 |
| 42 | `Fig42-DFD-Online-Document-Request` | Level 3 of 5.1 |
| 43 | `Fig43-DFD-Walk-In-Document` | Level 3 of 5.2 |
| 44 | `Fig44-DFD-Court-Reservation` | Level 2 of process 6 |
| 45 | `Fig45-DFD-Census` | Level 2 of process 7 |
| 46 | `Fig46-DFD-Census-Submission` | Level 3 of 7.1 |
| 47 | `Fig47-DFD-Census-Round-and-Field-Work` | Level 3 of 7.3 |
| 48 | `Fig48-DFD-Announcements-and-Chatbot` | Level 2 of process 8 |
| 49 | `Fig49-DFD-Reports-and-Audit-Trail` | Level 2 of process 9 |
| 49a | `Fig49a-DFD-Settings-and-Data-Retention` | Level 2 of process 10 |

Data stores D1 to D14 and the database tables in each are listed in `../extracts/DFD-Descriptions-DRAFT.docx`. Generated, not hand-drawn:
open each in draw.io, nudge any line that crosses a box, and export at 200%.
