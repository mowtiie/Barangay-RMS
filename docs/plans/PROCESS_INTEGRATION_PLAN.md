# Connecting the split processes (defense panel critique)

**Status:** PROPOSED, nothing built. Written 2026-11-08.
**The critique:** the panel said the system has a working flow, but the processes are very split or shared (one job is spread
across several modules and roles). We do not yet have their exact words or an example. Step 0 below settles that before any work.

## 1. What "split" probably means here

| Process | Where it is spread today |
|---|---|
| A resident enters the system | Self-registration, the Resident Verification queue, BHW census intake, staff "add resident", household records. Four ways in, three queues. Same worry as G7, R2, R3. |
| A document or court booking with money | The request or reservation is in its own module; the fee is set on Fees & Validity; payment status lives in PayMongo and the webhook; the peso appears in Revenue; court refunds are in the court module. |
| One resident's full picture | Requests, reservations, blotters, household, ID check and census submissions are on separate pages with no single place that shows them together. |
| Settings | Fees, Document Purposes, Barangay Settings, Sitios, Blotter Reasons, Data Retention and Role Permissions are separate pages. |

## 2. Approach

Do **not** merge or renumber modules before the defense. Module numbers, the role matrix and the approved spec depend on the
current layout, and every role's permissions would need redoing. Connect the processes instead. No schema change is expected.

## 3. Steps

| Step | Work | Size |
|---|---|---|
| 0 | Get the panel's exact wording or example. Trace that process end to end and list every page and role it touches. | small |
| 1 | **Resident hub.** On a resident's record, tabs or cards for household, document requests, court reservations, blotters, payments and ID check, each read-only and gated by the viewer's own permission for that module. | medium |
| 2 | **Links between related records.** Document request to its payment and resident; court reservation to its refund and revenue line; verification to the census record and household; blotter to its fee line. | small |
| 3 | **Sidebar grouped by task.** Review `admin_nav_items()` groups so a job reads as one place (for example Requests & Services, Residents, Money, Settings). Permission gating stays as it is. | small |
| 4 | **One resident intake path.** BHW walk-in registration feeds the same verification queue; the Secretary's add-resident goes away. This is G7 plus R2 and R3 and needs the D4 and D5 decisions. | medium |
| 5 | Optional: a Settings landing page that lists every settings page in one place (links only). | small |

## 4. Rules to keep

- The hub shows a section only if the viewer has that module's permission (RA 10173: the BHW still sees no contact details, ID
  number or health records; the Administrator still sees no resident record).
- Reuse existing list queries and `record-view.php` patterns, not new copies of them.
- Update `docs/MODULE_SPEC.md`, `README.md`, the regression checklist and the paper impact notes with each step.

## 5. Open questions for the adviser

- Is a resident hub acceptable as an addition? It is not in the approved proposal.
- G7, R2 and R3 (one intake path) need the D4 and D5 decisions in `DEFENSE_FEEDBACK_PLAN.md` section 9.
