# Census Workflow

How the barangay collects, checks and reports census data in this system: who does what, in what
order, and what to do when real life does not fit the form. Written for the people who will use
it (Secretary, Chairman, Health Workers, residents) and for the System Administrator who keeps it
running.

For the click-by-click demo script see `DEFENSE_DEMO_GUIDE.md`. For the design reasons see
`docs/plans/CENSUS_FIELDS_PLAN.md`.

## 1. The census in one page

The census is three jobs that share one set of records:

| Job | When | Who does the work | What comes out |
|---|---|---|---|
| **Household roster** | Once, when DILG or the barangay asks (a *census round*), then kept up to date | Health Worker visits, Secretary checks | Every household with its members, who is the head, which family, education, work, toilet, water and garbage |
| **Quarterly CBMR** | Every quarter, always | Health Worker | The Community Based Monitoring Report for the whole barangay |
| **Reports** | Whenever someone asks | Secretary, Chairman, Health Worker | Household Composition (DILG), Educational Attainment (ALS list), and the other operational reports |

The CBMR's population and household counts come **from the roster**. The better the roster, the
less anyone types in the CBMR.

### Rules that never change

1. **One head per household.** Not one per family. A household can hold two families (family 1,
   family 2, and so on).
2. **Nothing a Health Worker or resident reports goes live by itself.** It waits in Census Review
   until the Secretary or Chairman approves it. Reports therefore only change after approval.
3. **A household counts** only when it is not archived and has at least one *active* resident.
   Deceased, moved-out and archived residents do not count anywhere.
4. **Health figures are totals only.** The CBMR never holds a name or a person's condition
   (Data Privacy Act, RA 10173).
5. **A closed round and a submitted CBMR are frozen.** Editing residents afterwards does not move
   their numbers.
6. **The System Administrator takes no part.** It has no access to resident, household or report
   data.

## 2. Who can do what

| Action | Health Worker | Secretary | Chairman | Administrator |
|---|---|---|---|---|
| Open or close a census round | No | Yes | Yes | No |
| See round progress, mark a household counted | Yes | Yes | Yes | No |
| Use **Field Work**: change facilities | Yes | Yes | Yes | No |
| Use **Field Work**: propose member changes | **Yes (only this role)** | No | No | No |
| Add a person through BHW Intake | Yes | No | No | No |
| Add or edit a household | Yes (not archive) | Yes | Yes | No |
| Approve or reject what was reported (Census Review) | **No** | Yes | Yes | No |
| Edit a resident record directly, mark deceased or moved out | No | Yes | Yes | No |
| Enter and submit the CBMR | Yes | Yes | Yes | No |
| Reopen a submitted CBMR | No | Yes | Yes | No |
| Household Composition and Educational Attainment reports | Yes | Yes | Yes | No |
| Other operational reports | No | Yes | Yes | No |
| Report household members from the portal | Resident who is the verified head (or any verified member if no head is recorded) | | | |

The Administrator can switch these permissions in **Role Permissions** (and see every change in
the Audit Trail), but cannot grant itself access to resident data.

> The Health Worker additions above (Field Work, rounds, CBMR and two reports) are not in the
> approved role table. Confirm them with the adviser and keep a written record before the
> defense.

## 3. A real-world year

**The situation.** In October the DILG office writes to the barangay asking for updated household
data by the end of November. At the same time the third quarter has just ended, so the CBMR is
due. Barangay Balibago, Lian has about 40 households in the sitios that matter this year, and
two Health Workers.

| When | What happens | Who |
|---|---|---|
| Oct 1 | The letter arrives. Secretary opens a census round called "DILG request 2026", start today, target end Nov 25. | Secretary |
| Oct 1 to 3 | Secretary fixes known gaps first (missing sitios, households with no residents, obvious duplicates). | Secretary |
| Oct 4 to Nov 15 | Health Workers visit house by house in the field. Residents who are heads of households also report changes from their phone. Secretary reviews every day. | Health Worker, residents, Secretary |
| Oct 10 | The Q3 CBMR is due (10 days after the quarter ends). Health Worker enters and submits it. | Health Worker |
| Nov 20 | Coverage check: which households are left, which sitios are behind. | Secretary, Chairman |
| Nov 25 | Round closed. Totals are frozen. Household Composition report printed for DILG, Educational Attainment list given to the ALS office. | Chairman, Secretary |
| Jan 10 | The Q4 CBMR is due. | Health Worker |

The rest of this document is the step-by-step for each role, then the edge cases.

---

## 4. Procedure by role

### 4.1 Barangay Secretary

**A. Before the round**
1. Open **Settings, Sitios** and check the list matches the barangay's sitios (add, rename or hide as needed). Every sitio field is a drop-down of this list.
2. Open **Records, Households** and **Records, Residents**. Look for households with no residents,
   households with no sitio, and obvious duplicate people. Fix what you can now.
3. Open **Census, Census Rounds**. If a round is already open, finish or close it first (only
   one round can be open at a time).
4. Fill in the **Open a round** form: a name such as "DILG request 2026", a start date and a
   target end date. Press **Open round**.
5. **Give out the households.** On the round page press **Give out households**. For each Health Worker
   enter a range of household numbers (for example Maria 1 to 50, Teresita 51 to 100). Add a sitio only
   if household numbers start again in each sitio. Overlapping ranges are refused. Check the box at the
   bottom, "Nobody covers these households", and add a range for any that are listed.
6. Tell the Health Workers the round is open.

**B. During the round, every day**
1. Open **Census, Census Review**. The newest items are Health Worker proposals and resident
   reports.
2. A blue banner lists households with visit changes waiting. Press a household link, read the
   old and new value of each change and press **Approve the changes that are ready**.
3. A possible duplicate is not in this queue: open **Possible Duplicates** (the blue banner links to it), press **Review**, and
   choose **Not a duplicate** (it moves to the queue), **Merge into the existing resident** or **Reject** with a reason.
   For anything else (a new person, a second head), open it with **Review**:
   - Choose **Genuinely new resident** or **Update to an existing resident** (only available when
     the system found a likely match).
   - Press **Verify & Merge**, or **Reject** with a reason. The reason is shown to the resident.
4. Open the round page to watch coverage. Households with "no head" or "positions recorded" below
   the member count are the ones that still need attention.

**C. Closing**
1. Check the list on the round page, filter **Not yet counted**. Decide whether to chase them or
   accept them as not counted.
2. Press **Close round**. The confirmation tells you how many households were not counted.
3. Print the round results. These totals will not change.

**D. Reports and the CBMR**
- **Reports, Household Composition** for DILG (use **By sitio** for the totals, **Each household**
  to find the ones counted as "Not Yet Classified").
- **Reports, Educational Attainment** for the ALS office.
- When the Health Worker submits the CBMR, review it. If it needs correcting, press **Reopen report** and
  give a reason of 5 to 200 characters.

### 4.2 Barangay Chairman

Everything the Secretary can do, plus the Officials records and the Audit Trail.

1. Approve or reject Census Review items when the Secretary is away.
2. Watch the round: coverage by sitio, past-target-date warning.
3. **Close the round** and sign off the DILG report (print from **Reports, Household Composition**).
4. Review the submitted CBMR. Reopen it if a figure is wrong.
5. Check the **Audit Trail** after a busy week: each field-work change, approval and facility
   update is listed with who did it.

The Chairman cannot propose member changes in Field Work (that is the Health Worker's job).

### 4.3 Barangay Health Worker

**A. Plan the day**
1. Log in. Open **Census, Census Rounds** and press **Start field work**.
2. The list opens on **Whose: Mine**, your own range of households. Change it to **Everyone's** or
   **Nobody's yet** when you need to. It shows only households still to visit, with what is missing in
   each ("No head set", "3 of 5 have a role"). Narrow it further with the **Sitio / Purok** filter.
3. Use the search box for a house number or address.

**B. Visit a household**
1. Press **Visit** on the household card.
2. Read the checklist at the top. It tells you what is left.
3. Ask the household and fill in:
   - **Toilet, water source, garbage disposal.** Leave "Not recorded" if you could not check.
   - For each member: **Role in the family**, **Which family** (Family 1 unless a second family
     lives in the house), **Highest education**, **Work**. Choose "undergraduate" if the level was
     not finished.
4. Someone missing from the list? Press **Add a member who is not listed**. The household is
   already pinned. Fill in the person and press **Save and add another member** for each, then
   **Submit Census** for the last one. You return to the visit screen.
5. Press **Save and mark counted**. The next household opens.
   - If items are still open the system asks you to confirm.
   - Use **Save** alone to keep working on the same household.

**C. What happens to your entries**
- Facilities are saved straight away.
- Changes to people are sent to the Secretary as proposals. A member who already has a proposal
  waiting cannot be changed again until it is approved (their fields are greyed out).

**D. Fixing a mistake**
- On the round page you can tick a household and press **Remove mark** to un-survey it, then
  visit again.

**E. The quarterly CBMR**
1. Open **Census, CBMR**. The bell shows a reminder when the last quarter has not
   been handed in.
2. Under **Start a report for**, choose the quarter and press **Start report**. (A quarter cannot
   be started before it begins, and a quarter can only have one report.)
3. Press **Enter totals**. Lines with a number are counted from the roster and fixed when you
   submit. Type the totals for the rest from your logbook. The counter shows how many are still
   empty, and "last quarter" shows the previous figure.
4. Enter **0** where there are none. Every one of the 35 totals is required.
5. Press **Save draft** as often as you like. Press **Submit report** when the counter is at zero.
   The report is locked.
6. Read the "Please recheck" notes if any appear. They are only reminders; they do not block you.

### 4.4 Resident

**Head of the household (verified account)**
1. Log in. Open **My Household**.
2. Fill in the person: names, date of birth, gender, **Role in the family**, and optionally work,
   education and a mobile number. Press **Send for review**.
3. The report appears under **Reports you have sent** as Pending. Staff may approve it or decline
   it with a reason that you can read there.

**Any other resident**
- If your household has a recorded head, only the head can report. Ask them, or visit the
  barangay hall.
- If no head is recorded yet, any verified member of the household can report.
- If your account is not verified or not linked to a household, the page tells you what to do.

**Adults who have their own account** should register themselves instead of being reported by the head.

### 4.5 System Administrator

The Administrator has no role in collecting or reporting census data.

1. Keeps the accounts (System Users) and the permissions (Role Permissions) correct, for example
   a new Health Worker account before a round starts.
2. Switches the **census** e-service on or off for residents.
3. Makes backups (Backup & Restore). A restore brings back any data that the retention job had
   already erased, so avoid restoring during a round.
4. Reads the Audit Trail only for troubleshooting.

---

## 5. Edge cases

### 5.1 The roster

| Situation | What the system does | What to do |
|---|---|---|
| Two families share one house | One head per household. Each person has a family number, so the families are counted separately. | Give the second family "Family 2". Record roles for everyone. Confirm with the barangay how a second family's mother should be recorded (see section 7). |
| Nobody in the house is the head yet | The Field Work checklist says "No head of the household yet". The composition report still classifies the household from the other roles. If **nobody** has any role recorded, it is counted as "Not Yet Classified". | Set one person as Head in Field Work or Resident Records, and give everyone a role. |
| Two people marked Head | Field Work refuses to save. Census Review refuses to approve the second head. | Change the current head's role first, then set the new head. In one visit, a swap approves together. |
| The head died or moved away | Deceased and moved-out people do not count as the head. | Secretary marks them with **Weed / change status** in Resident Records, then sets a new head. |
| Person is in the wrong household | The household's counts are wrong. | Secretary changes the household in the resident's record. |
| A brand-new household | A household with no residents is not part of a round. | Add the household, then add its first person (BHW Intake). It joins the round when that person is approved. |
| Person has no date of birth | Age cannot be worked out. They count in the CBMR population but not in age-based lines. Field Work still asks for their education. | Ask for the date. A census requires it for new people. |
| Child under 5 | Education is not counted as missing for them in the checklist. | Leave it blank. |
| Older education value (for example "High school") | It does not say whether the level was finished. The form marks it "older entry: please update". | Choose the exact level when you next visit. |
| Boarders or non-relatives | There is no "boarder" role. | Use **Other** and a separate family number if they form their own unit. |
| Companion of a single parent | A male live-in **Partner** counts as a male companion in the composition report. | Record the live-in partner as Partner, not as Other. (Confirm this definition with the barangay.) |
| A grandmother lives in the house | **Parent** is not counted as a female guardian. Only a female Head, Spouse or Partner is. | Record her as Parent. The household is counted as "without a mother or female guardian" if no one else qualifies. |
| House has no sitio | It appears under "No sitio". | Choose the sitio from the drop-down in Household Records so reports group it correctly. |
| A sitio is missing from the drop-down | A form accepts only sitios in the list. | The Chairman or Secretary adds it under **Settings, Sitios**. |
| A sitio is renamed or merged | Renaming updates every household, resident and official using it. A sitio people still use cannot be hidden. | Rename it, or move the households to another sitio first, then hide the old one. |

### 5.2 The round

| Situation | What the system does | What to do |
|---|---|---|
| No round is open | **Start field work** is not offered. Households and BHW Intake still work. | Secretary or Chairman opens a round. |
| A round is already open | A second cannot be opened. | Close the current one first. |
| Target date has passed | A "Past target date" label appears. Nothing is blocked. | Finish the visits or close the round. |
| A household was marked by mistake | Its card shows Done. | **Remove mark** on the round page, then visit again. |
| Roster edited after the household was marked | The mark stays. | Revisit if the change matters. |
| Round closed too early | A closed round cannot be reopened. Its totals are frozen. | Open a new round. Marks do not carry over. |
| Households were never visited | They count as not counted in the closing totals. | Accept this in the report, or visit and re-run in a new round. |
| Two Health Workers on one household | Each household belongs to whoever's range covers it. Opening someone else's household shows a warning with their name. A second proposal for the same person is skipped while the first waits. If both change the toilet, water or garbage, changes to different lines are combined and a clash on the same line saves nothing and shows both answers. | Give out the households before the round (**Give out households**), including when two Health Workers share a big sitio. |
| A household number has no digits at the end (for example "HH-DEMO") | It cannot fall inside any range, so it shows under "Nobody covers these households". | Rename it in Household Records so it ends in a number, or agree who visits it. |
| A household is renumbered | It moves to whoever's range now covers the new number. | Check the "Nobody covers" box after renumbering. |
| Household numbers start again in each sitio | A range without a sitio would cover the same number in every sitio. | Add the sitio to the range (Maria, Sitio Aplaya, 1 to 50). |
| A Health Worker is away | Their households stay theirs, so nobody else sees them in "Mine". | Edit their range, or give the households to someone else, under **Give out households**. |
| A new household is added during the round | If its number is inside a range it joins that person automatically. | Otherwise it appears under "Nobody covers these households". |
| Someone opens Field Work on a closed round | They are sent to the round's results page. | Nothing needed. |

### 5.3 Review (Census Review)

| Situation | What the system does | What to do |
|---|---|---|
| The same person is already on file | The entry is held under **Possible Duplicates** (same name and birth date, or the same ID number). | Choose **Merge into the existing resident**. |
| Same name and birth date but a different person | The system still holds it as a possible duplicate. | Choose **Not a duplicate**, then add it as a new resident in the queue. |
| A near-duplicate: a spelling variation ("Jon" and "John", "Dela Cruz" and "Delacruz"), a typo in the birth date, or an abbreviation ("Ma." for "Maria") | The submission gets the **Possible Duplicate** flag, is left out of bulk approval, and the review page lists the similar people already on file or waiting. The BHW sees a note when saving. Resident Records asks you to tick "This is a different person" before adding someone who looks like an existing record. | If it is the same person, reject with the reason "duplicate". The system never merges or blocks on its own. |
| Two submissions for one person | The second is refused while the first waits. | Approve or reject the first. |
| A change would give a household two heads | It is not approved in bulk and stays in Census Review. | Review it, fix the current head first. |
| The person moved to another household | A bulk approval skips it. | Review it individually or fix the household in Resident Records. |
| A resident sends many reports | Up to 20 can wait at once. | Review them, or ask the resident to visit the hall. |
| A report was wrong | Rejecting needs a written reason, which the resident sees. | Reject with a clear reason. For an approved mistake, correct it in Resident Records. |
| Reports look out of date | Reports only change after approval. | Clear the Census Review queue before printing. |

### 5.4 The CBMR

| Situation | What the system does | What to do |
|---|---|---|
| Quarter has not started | The report cannot be started. | Wait for its first day. |
| A report for the quarter already exists | A second is refused. | Open the existing one. |
| Missing totals | The draft saves, but submit lists what is missing. Nothing typed is lost. | Enter 0 for none, then submit. |
| Submitted after the due date | It is accepted and marked **late**. The default due date is 10 days after the quarter ends. | Submit anyway. The due days can be changed in **Settings, Barangay Information**. |
| A figure is wrong after submit | The report is locked. | Secretary or Chairman presses **Reopen report** with a reason. The counted figures are recalculated when it is submitted again. |
| Roster changes after submit | The submitted counts do not change. | Nothing needed. They describe the day it was submitted. |
| Totals that do not add up | A "Please recheck" note appears. It never blocks. | Recheck the logbook. |
| Two people edit the same draft | If you save after someone else did, your changes are merged line by line. If you both typed different numbers for the same line, nothing is saved and both numbers are shown. The form says who saved last and when. | Agree on the number, then save again. Still best to have one owner for the CBMR. |
| Households without facilities recorded | They are counted under "no information yet". | Record facilities in the next visit. |
| People with no household | They are counted in the population but not in the houses count. | Link them to a household. |
| Burning vs garbage truck | They are counted together on the paper form's line. | Record the real choice anyway. |

### 5.5 Reports and privacy

| Situation | What the system does | What to do |
|---|---|---|
| Household Composition shows "Not Yet Classified" | Those households have nobody with a role recorded. | Use **Each household** to find them. |
| Educational Attainment age range | The system does not fix an ALS age. | Choose the range the ALS office asks for. |
| Someone asks for names with health details | The CBMR holds totals only. | Refuse. The system does not store them. |
| A report needs sharing | Print or Save as PDF. Each export is logged. | Share the printed or saved copy. |
| A resident asks what is held about them | They can read their own record and their sent reports. | See the Privacy Policy for the retention schedule. |

---

## 6. Checklists

**Before opening a round**
- [ ] No other round is open.
- [ ] Every Health Worker has an account and the right permissions.
- [ ] Households and sitios in Household Records are clean.
- [ ] Census Review queue is empty or understood.

**Before closing a round**
- [ ] Every household is either Done or consciously left.
- [ ] Census Review queue is cleared (so the reports include the latest changes).
- [ ] "Not Yet Classified" households in the composition report are checked.
- [ ] The Chairman has been told how many households were not counted.

**Before submitting the CBMR**
- [ ] The roster is up to date (the counted lines come from it).
- [ ] All 35 totals have a number and the "Please recheck" notes were read.
- [ ] Submitted on or before the due date.

## 7. Open questions (confirm with the barangay and the adviser)

1. **Second family's mother.** A household's guardian status is counted for the whole household
   from the roles Head, Spouse and Partner. Decide how a second family's parents should be
   recorded, so the Household Composition report matches the barangay's own count.
2. **Companion.** The system treats a male live-in partner as a companion. Confirm this
   definition.
3. **Due date.** The CBMR due date defaults to 10 days after the quarter ends. Replace it with
   the barangay's real deadline in **Settings, Barangay Information**.
4. **Garbage options.** "Burning" and "Garbage truck" are included; confirm they match the CBMR
   form the barangay uses.
5. **Role approval.** Get written adviser approval for the Health Worker role additions.
6. **ALS age range.** Confirm which ages the ALS office wants on the Educational Attainment list.
