# Diagrams (draw.io)

Editable draw.io files for the paper, drawn in the paper's own style: Chen
entity diagrams (box with attribute ovals), Gane and Sarson data flow diagrams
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

## Hierarchy diagrams (5 files)

| File | Paper figure | Shows |
|---|---|---|
| `Fig01-Hierarchy-System` | Figure 1 | 1.0 and 2.0 with their second level (the four portal modules and the six staff menu groups) |
| `Fig02-Hierarchy-Portal` | Figure 2 | Residents Portal (unchanged) |
| `Fig03-Hierarchy-Services` | Figure 3 | Services |
| `Fig04-Hierarchy-Record-Management-System` | Figure 4 | 2.0, the six groups and each group's modules |
| `New-Hierarchy-Reports` | Figure 5 | Reports (2.4), 12 reports |
| `Fig05-Hierarchy-Settings-and-Utilities` | Figure 6 | Settings (2.5) and Utilities (2.6) |

2.0 follows the staff menu (2026-10-13), and so does the Scope and Limitations draft: Requests 2.1, Census 2.2, Records 2.3, Reports 2.4,
Settings 2.5, Utilities 2.6. These numbers are new and do not match `docs/MODULE_SPEC.md` (for example CBMR is 2.5.2 there and
2.4.3 here). `New-Hierarchy-Resident-Records` and `New-Hierarchy-Revenue-Records` were removed: Resident Verification, Fees and Validity
and Document Purposes are no longer second-level children of those modules.

## Figure map (draw.io file to the figure number in the revised paper)

| New figure | File |
|---|---|
| 1 to 4 | `Fig01-Hierarchy-System`, `Fig02-Hierarchy-Portal`, `Fig03-Hierarchy-Services`, `Fig04-Hierarchy-Record-Management-System` |
| 5 | `New-Hierarchy-Reports` |
| 6 | `Fig05-Hierarchy-Settings-and-Utilities` |
| 7 | (Rapid Application Development picture, unchanged) |
| 8 to 23 | `Fig07-Entity-Resident`, `Fig08-Entity-Document-Request`, `Fig09-Entity-Staff-Account`, `Fig10-Entity-Announcement`, `Fig11-Entity-Court-Reservation`, `Fig12-Entity-Blotter`, `Fig13-Entity-Barangay-Employee`, `New-Entity-Household`, `New-Entity-Census-Submission`, `New-Entity-Census-Round`, `New-Entity-Counted-Household`, `New-Entity-Dispute-Settlement`, `New-Entity-CBMR-Report`, `New-Entity-Sitio`, `New-Entity-Blotter-Reason`, `New-Entity-Possible-Duplicate` |
| 24 to 36 | `Fig14-ERD-Resident-Document-Request`, `Fig15-ERD-Resident-Announcement`, `Fig16-ERD-Staff-Resident`, `Fig17-ERD-Staff-Announcement`, `New-ERD-Household-Resident`, `New-ERD-Resident-Court-Reservation`, `New-ERD-Census-Submission`, `New-ERD-Document-Request-Transaction`, `New-ERD-Staff-Census-Round-Household`, `New-ERD-Staff-Sitio`, `New-ERD-Staff-CBMR-Report`, `New-ERD-Blotter-Reason-Blotter`, `New-ERD-Possible-Duplicate` |
| Appendix | `Full-ERD-All-Tables` |
| 37 to 68 | `Fig35-DFD-Context` to `Fig66-DFD-Data-Retention` (context, then one flat diagram per feature in the order of the `Fig` numbers) |

The text for figures 8 to 68 is in `docs/thesis/extracts/` (`Entity-Diagram-Descriptions-FINAL`, `Entity-Relationship-Diagram-Descriptions-FINAL`,
`DFD-Descriptions-FINAL`). Every figure after 68 moves up by nineteen.

The file names keep the old figure numbers; the paper now uses the numbers in this table.

## Hierarchy diagrams updated (2026-10-13)

All hierarchy diagrams except Figures 2 and 3 were regenerated from the staff menu structure, in the same order and with the same names as
the Scope and Limitations draft. They were generated, not hand-drawn, and checked as valid XML only. Open each in draw.io, nudge anything
that looks off, and export at 200% as described above.

## Entity diagrams updated (2026-10-13)

Regenerated from `docs/DATABASE_SCHEMA.sql` in the paper's Chen style. Entities with more than 14 attributes put the ovals around a
rectangle so no line crosses another oval. Table names keep `survey_`; the labels say Census. Same checks as the hierarchy diagrams:
well-formed, no overlaps, nothing off the page; open each in draw.io and export at 200%.

| Figure | File | Change |
|---|---|---|
| 8 Resident | `Fig07-Entity-Resident` | Added Consent Version and Consent Date |
| 9 Document Request | `Fig08-Entity-Document-Request` | Added Sex, Civil Status, Emergency Contact, Revoked On, Revoke Reason, Signatory |
| 10 Staff Account (was System User) | `Fig09-Entity-Staff-Account` | Renamed; added Head BHW, Must Change Password, Notice Version, Notice Agreed On |
| 11 Announcement | `Fig10-Entity-Announcement` | No change |
| 12 Court Reservation | `Fig11-Entity-Court-Reservation` | Added Policy Accepted On, Confirmed On, Cancelled On, Refunded On, Refund Note |
| 13 Blotter | `Fig12-Entity-Blotter` | Title is now Reason |
| 14 Barangay Employee (was Officials and Staff) | `Fig13-Entity-Barangay-Employee` | Renamed |
| 15 Household | `New-Entity-Household` | Label tidy only |
| 16 Census Submission (was Survey Submission) | `New-Entity-Census-Submission` | Renamed; Possible Duplicate removed (now its own table), Resident added |
| 17 Census Round (was Survey Round) | `New-Entity-Census-Round` | Renamed |
| 18 Counted Household (was Surveyed Household) | `New-Entity-Counted-Household` | Renamed; Counted By, Date Counted |
| 19 Dispute Settlement (replaces Household Range) | `New-Entity-Dispute-Settlement` | New; the household range table was dropped 2026-10-12, so its slot is reused and nothing renumbers |
| 20 Quarterly CBMR Report | `New-Entity-CBMR-Report` | No change |
| 21 Sitio | `New-Entity-Sitio` | Added Assigned BHW |
| 22 Blotter Reason | `New-Entity-Blotter-Reason` | New |
| 23 Possible Duplicate | `New-Entity-Possible-Duplicate` | New (`survey_duplicates`) |

To check: Document Request keeps **Copies Allowed** because walk-in issuance still records copies, but online documents have no print
limit. Delete the oval if the group wants the figure to show only online behaviour.

## Entity relationship diagrams updated (2026-10-13)

Relabelled in place (layout and cardinalities kept), new ones generated from the schema's foreign keys, full ERD regenerated. The old
`previews/` pictures were removed because they no longer matched any diagram. Same checks as the other batches: well-formed, no
overlaps, every line attached to two boxes; nothing viewed in draw.io yet.

| Figure | File | Change |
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
| 35 Blotter Reason, Blotter | `New-ERD-Blotter-Reason-Blotter` | New (`blotters.reason_id`) |
| 36 Resident, Possible Duplicate, Staff Account | `New-ERD-Possible-Duplicate` | New (`match_resident_id`, `resolved_by`) |
| Appendix | `Full-ERD-All-Tables` | 38 tables, 60 foreign keys |

`blotters.reason_id` is now a real foreign key in `DATABASE_SCHEMA.sql` (it already was in databases built with
`migrate-blotter-reasons.php`).

## Data flow diagrams redrawn in the Capstone 1 style (2026-10-17)

The leveled set (Level 0 to Level 3, Fig 35 to 49aB, with the Level 1 and Level 2 sheet splits) is kept in `archive/leveled/` with its generator
(`archive/leveled/dfd-generator/`). The DFDs are now flat, as in the Capstone 1 paper (its Figures 18 to 27): a context diagram plus one small
diagram per feature. Each feature diagram has one external entity, 1 to 4 rounded processes numbered from 1 (numbering restarts in every figure),
and open-ended data stores without IDs; data goes entity, process, store, process, entity. Generated from one model:
`php dfd-generator/dfd_flat.php check` validates the notation, `build` rewrites the files.

The check fails on a flow between two non-processes, a process without an input or an output, a flow that skips a process, an unlabelled flow,
a store or entity without a flow, a second entity in a feature diagram, more than 4 processes, or more than 2 stores. Two stores are allowed where
a feature really reads or writes two tables (for example Document Requests and Payment Records). The Document Verifier is the entity of the QR
check; PayMongo, the email server and the SMS gateway are not drawn (a payment is a flow to a process, alerts are flows to the person).

Not drawn, to stay in the paper's format: the blotter check for a Barangay Clearance (inside "Issue Document"), the Administrator reading the
Audit Trail (the Chairman is the entity), and the Secretary reopening a CBMR report. Figure numbers below are the revised paper's
(file number + 2); the file names keep the old numbers.

| Figure | File | Shows |
|---|---|---|
| 37 | `Fig35-DFD-Context` | Context diagram, one process and six entities |
| 38 | `Fig36-DFD-Staff-Accounts` | Staff Accounts |
| 39 | `Fig37-DFD-Role-Permissions` | Role Permissions |
| 40 | `Fig38-DFD-Backup-and-Restore` | Backup and Restore |
| 41 | `Fig39-DFD-Resident-Registration` | Resident Registration |
| 42 | `Fig40-DFD-Registration-Review` | Registration Review |
| 43 | `Fig41-DFD-Resident-Login` | Resident Login |
| 44 | `Fig42-DFD-Resident-Records` | Resident Records |
| 45 | `Fig43-DFD-Household-Records` | Household Records |
| 46 | `Fig44-DFD-Blotter-and-Dispute-Records` | Blotter and Dispute Records |
| 47 | `Fig45-DFD-Barangay-Employee-Records` | Barangay Employee Records |
| 48 | `Fig46-DFD-Online-Document-Request` | Online Document Request |
| 49 | `Fig47-DFD-Walk-In-Document` | Walk In Document |
| 50 | `Fig48-DFD-QR-Verification` | QR Verification |
| 51 | `Fig49-DFD-Issued-Documents-and-Revenue` | Issued Documents and Revenue |
| 52 | `Fig50-DFD-Court-Reservation` | Court Reservation |
| 53 | `Fig51-DFD-Court-Staff-Actions` | Court Staff Actions |
| 54 | `Fig52-DFD-Census-Submission` | Census Submission |
| 55 | `Fig53-DFD-Census-Review` | Census Review |
| 56 | `Fig54-DFD-Census-Round` | Census Round |
| 57 | `Fig55-DFD-Household-Visit` | Household Visit |
| 58 | `Fig56-DFD-Sitio-Assignment` | Sitio Assignment |
| 59 | `Fig57-DFD-Head-BHW` | Head BHW |
| 60 | `Fig58-DFD-Announcements` | Announcements |
| 61 | `Fig59-DFD-Browse-Announcements` | Browse Announcements |
| 62 | `Fig60-DFD-Chatbot` | Chatbot |
| 63 | `Fig61-DFD-Reports` | Reports |
| 64 | `Fig62-DFD-Audit-Trail` | Audit Trail |
| 65 | `Fig63-DFD-CBMR` | CBMR |
| 66 | `Fig64-DFD-Fees-and-Signatory` | Fees and Signatory |
| 67 | `Fig65-DFD-Barangay-Information` | Barangay Information |
| 68 | `Fig66-DFD-Data-Retention` | Data Retention |

Generated, not hand-drawn: open each in draw.io, nudge any line that crosses a box, and export at 200%.
