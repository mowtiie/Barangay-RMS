# Document Request Revision Plan (2026-10, per adviser)

**Status:** approved in discussion 2026-10-05. **ALL PHASES (1–6) DONE 2026-10-05.** Open items are the adviser sign-offs in §15.
**Modules affected:** 2.3 Document Request (staff), 1.1.1 / 1.1.2 Document
Request + Request Tracker (resident), 2.6 Revenue Records, 2.7 Audit Trail.

> This replaces the staff review step (`Submitted → Evaluation → Completed`)
> described in `docs/MODULE_SPEC.md` 2.3 and the written proposal. Record it
> as a **2026-10 adviser revision** in CLAUDE.md, MODULE_SPEC.md and README.md
> when Phase 1 lands. Every schema change below is **not in the approved data
> dictionary, so confirm it with the adviser** (consolidated list in §11).

---

## 1. What the adviser asked for

1. **Walk-in:** no Submitted/Evaluation/Release steps. The document is issued
   and printed on the spot; staff and the person settle copies and payment at
   the counter.
2. **Purpose:** a predefined list per document plus **Other**, which opens a
   free-text field.
3. **Split** walk-in out of the Document Requests page.
4. **Online:** no Submitted/Evaluation/Release steps. A verified resident's
   document is generated instantly, so the Secretary isn't tied up reviewing.
5. **Online copies are limited** (2–3). When they run out, or when the purpose
   is different, the resident files a new request.
6. **Online and walk-in are both audited.**

## 2. Decisions log

| # | Question | Decision |
|---|---|---|
| D1 | Online payment | **PayMongo only.** Generated when the webhook confirms payment; a ₱0 document is generated on submit. E-Wallet / Bank Transfer no longer offered online. |
| D2 | Online applicant details | **Locked** to the resident's own verified `resident_records` row (read-only on the form). |
| D3 | Barangay Clearance blotter check | ~~None. Instant like the others.~~ **Superseded 2026-10-05 (Punong Barangay interview): a respondent in an unsettled blotter case cannot get a Clearance.** Same-name match on an Active/Scheduled (not Settled) case: online the Clearance is unavailable ("request it at the barangay hall"); at Walk-in Issuance staff can only proceed by confirming the applicant is a *different person*, which names the case numbers in the Audit Trail. Settled cases do not block. `docreq_pending_blotters()` in `includes/document-details.php`. |
| D4 | Signature / seal | **Valid as printed.** No visit to the hall needed. |
| D5a | What one copy is | One explicit **"Print a copy"** click, confirmed. Each copy is numbered ("Copy 2 of 3") and has its **own QR code**. Staff can **grant an extra copy** (logged, with reason). |
| D5b | How many | **One barangay-wide setting, default 3** (Barangay Settings). |
| D5c | Fee vs copies (online) | **One fee per request covers all copies.** (Per-copy PayMongo charges aren't possible; ₱100 minimum.) |
| D5d | When a new request is required | Blocked only while the resident has the **same document + same purpose**, still **valid**, with **copies left**. "Other" purposes match only on identical text (trimmed, case-insensitive). |
| D5e | Copies after expiry | **No.** Printing stops at valid-until (and at the retention erase date, see §10.3). |
| D6 | Walk-in payment | **Recorded in Revenue.** Amount defaults to fee × copies, editable; waiving needs a reason. |
| D7 | Purposes | Draft list in §8 accepted as the seed; **staff-editable** (new table). |
| D8 | Staff page layout | **One sidebar item, Document Requests (under E-Services), two tabs:** Walk-in Issuance (default) · Issued Documents. |
| D9 | Audit for resident actions | **Schema change:** `user_logs` gets a nullable `resident_id`. Scope: document requests only for now (registration / court / survey later). |
| D10 | Revoke | **Included.** |
| D11 | Correcting a mistake after issue | **No editing once issued.** Use **Revoke & Re-issue**. |
| D12 | Walk-in payment method | Add **"Cash"** to `payment_type`. |
| D13 | Who can issue walk-ins | **Chairman + Secretary** by default (toggleable in 2.8.4). Not BHW. |
| D14 | Walk-in autofill | **Yes.** Search Resident Records; picking a person fills and locks their details. Manual entry is the fallback. |
| D15 | Walk-in docs in the resident portal | **Yes, read-only** in "My Documents" (no Print button). |
| D16 | Requests mid-review when this ships | **No hand-off flow.** No real requests exist yet; re-seed demo data after migrating, and the migration cancels any leftover `Submitted` / `Evaluation` rows (§12). |

## 3. The new flows

### 3.1 Online (resident)

```
Choose document → choose purpose (or Other + text)
   → details shown read-only from the verified record
   → duplicate check (D5d) ── blocked → "Print from your existing Request #XXXX"
   → fee > 0 ? PayMongo checkout ── webhook confirms ─┐
             : (₱0) ──────────────────────────────────┤
                                                      ▼
                                   ISSUED: QR, validity frozen, copies_allowed frozen,
                                   Revenue row, audit row, SMS "your document is ready"
   → "Print a copy" (confirm) → Copy n of N, own QR → … until N used / expired / revoked
```

- An abandoned checkout leaves the request at **Awaiting Payment**. The
  resident can finish paying from My Documents. (No auto-expiry needed: no
  slot is held, unlike court reservations.)
- **No offline fallback.** If PayMongo isn't configured, or a fee is between
  ₱0.01 and ₱99.99 (below PayMongo's minimum), online requests for that
  document show "Temporarily unavailable. Request it at the barangay hall"
  instead of a form that would fail at the end. (Same pattern as court
  reservations.)

### 3.2 Walk-in (staff, at the counter)

```
Search resident ── pick → details filled + locked ──┐
       └─ "Not in records" → type details manually ──┤
                                                     ▼
Document → Purpose → Copies (default 1) → Amount (fee × copies, editable; waive = reason)
   → Payment method (default Cash)
   → [Issue & Print]: one DB transaction
        ISSUED + N copy rows (Copy 1..N of N, each with its own QR)
        + Revenue row + audit row
   → print view opens with all N copies in one print job
```

- Walk-ins are **issued immediately**. There is no Submitted/Evaluation status
  at all.
- A **reprint** later adds a new copy row (labelled "Reprint, Copy n"), logged.

## 4. Statuses

| Stored `document_request_status` | Shown as | Meaning |
|---|---|---|
| `Awaiting Payment` *(new row)* | Awaiting Payment | Online, fee > 0, PayMongo not yet confirmed. Not a document yet. |
| `Completed` *(existing row)* | **Issued** | Document exists, copies can be printed. Kept as `Completed` in the DB so the `DOCREQ_STATUS_COMPLETED` call sites, the verify page and retention keep working; only the **label** changes. |
| `Revoked` *(new row)* | Revoked | Cancelled after issue (§9). |
| *(computed, not stored)* | Expired | Issued and past valid-until. |
| `Submitted`, `Evaluation` | (legacy) | Lookup rows kept (FK safety), but unused: nothing enters them, and the migration cancels any leftovers (§12). |

## 5. UI

### 5.1 Staff: Document Requests (E-Services) with two tabs

The tabs are **two real pages sharing one tab bar** (`includes/` partial), not
a JS-only toggle, so each has its own URL, back button, post-save redirect,
and its own `require_permission()`. A tab you lack permission for is hidden.

```
Document Requests
┌──────────────────┬───────────────────┐
│ Walk-in Issuance │ Issued Documents  │     ← sidebar link opens Walk-in Issuance
└──────────────────┴───────────────────┘
```

| Tab | File | Permission |
|---|---|---|
| Walk-in Issuance *(default)* | `modules/admin/document-requests/walkin.php` (+ `controller.php?action=issue_walkin`) | `document_walkin.issue` |
| Issued Documents | `modules/admin/document-requests/index.php` (list) + `view.php` (detail) | `document_requests.view` |

The sidebar entry links to whichever tab the user can open first (Walk-in
Issuance, else Issued Documents), same idea as `admin_landing_url()`. The
sidebar item is visible if **either** permission is held.

**Retired:** `form.php` + `_form.php` (walk-in add/edit), the advance/reject
actions, and the "+ Add Walk-in Request" button.

### 5.2 Walk-in Issuance tab

```
┌─ Walk-in Issuance ─────────────────────────────────────┐
│ 1  WHO                                                 │
│    Resident [ dela cr|                         ]       │
│             ┌────────────────────────────────────┐     │
│             │ Juan Dela Cruz     · 36 · Sitio 3  │     │
│             │ Juan Dela Cruz Jr. · 12 · Sitio 3  │     │
│             └────────────────────────────────────┘     │
│    Not in records? [ Enter details manually ]          │
│    → filled + locked:  name · DOB · place of birth ·   │
│      contact · email        [ Not this person / clear ]│
│ 2  DOCUMENT & PURPOSE                                  │
│    Document [ Barangay Clearance ▾ ]                   │
│    Purpose  [ Employment / Job application ▾ ]         │
│             (Other → [ type purpose… ])                │
│ 3  COPIES & PAYMENT                                    │
│    Copies [ 1 ]  Amount ₱[ 50.00 ]  Method [ Cash ▾ ]  │
│    ☐ Waive fee  reason [            ]                  │
│                 [ Issue & Print ]                      │
├────────────────────────────────────────────────────────┤
│ Issued today   ABC123 Juan Dela Cruz  Clearance [Reprint]
└────────────────────────────────────────────────────────┘
```

**Autofill (D14):**
- Endpoint: `modules/admin/document-requests/resident-search.php`, GET, JSON,
  `require_permission('document_walkin.issue')`, one prepared `LIKE` query on
  first/last name, **min 2 chars, limit 10**, debounced ~250 ms in vanilla JS
  (`initResidentSearch()` in `assets/js/ui.js`), with keyboard up/down/Enter.
- Who appears: `archive IS NULL AND residency_status = 'Active'`, excluding
  self-registrations not yet staff-verified
  (`verification_status IS NULL OR = 'Verified'`).
- **List shows only name, age, sitio** (enough to tell same names apart;
  RA 10173 minimisation). The full details are fetched only for the person
  picked.
- Picking fills **firstname, midname, lastname, dob, pob_city, pob_province,
  contact_no, email** and sets a hidden `resident_id`. The fields are locked;
  "Not this person / clear" unlocks and clears them. A wrong record gets fixed
  in Resident Records, not on the document.
- **Server-side**, when `resident_id` is posted the controller **re-reads the
  details from `resident_records`** and ignores the posted copies of them.
- Manual entry: `resident_id` NULL, fields validated the same as today.
- The "Issued today" strip shows the current day's walk-ins (newest first, ~10),
  each with Reprint.

**Amount:** prefilled `docreq_fee(doc) × copies` by JS, recomputed
server-side. If it's changed or waived, the waive/override reason is required
and stored (`fee_note`). Revenue gets the amount actually collected (₱0 when
waived). This replaces the old "walk-in is always free" rule in
`docreq_effective_fee()` (the earlier walk-in-is-free plan, which was removed from docs/ on 2026-10-09 and is in git history).

### 5.3 Issued Documents tab

```
[ Search name or reference…                      ] [Filters ▾]
 Channel: All/Online/Walk-in · Document · Purpose · Status: Issued · Date range
┌──────┬───────────┬───────────┬────────────┬───────┬──────┬────────┬───────┐
│ Ref  │ Name      │ Document  │ Purpose    │Channel│Copies│ Amount │ Valid │
└──────┴───────────┴───────────┴────────────┴───────┴──────┴────────┴───────┘
```

- `render_filter_bar()` + `sort_th()` + selection toolbar, same as the other
  list pages. **Default filter: Issued** (list-default convention); status
  options Awaiting Payment / Issued / Expired / Revoked / All.
- Copies column: `used / allowed` for online, total printed for walk-in.
- **No Add button and no Edit.**
- **Detail (`view.php`):** document + applicant + payment, **copy history**
  (copy #, kind, printed by staff/resident, when), audit-relevant dates, and
  actions:
  - **Reprint** (walk-in) → new copy row + print view
  - **Grant extra copy** (online; reason required) → `copies_granted + 1`
  - **Revoke** (reason required) → §9
  - **Revoke & Re-issue** (walk-in) → revokes, then opens Walk-in Issuance
    prefilled with the same person/document/purpose

### 5.4 Resident: Request a Document + My Documents

```
① Choose document   [Clearance ₱50] [Indigency ₱0] [Residency ₱50] [Barangay ID ₱75]
② Purpose           [ Scholarship ▾ ]   (Other → text)
   ⚠ duplicate-rule message appears here, inline, before paying
③ Your details      read-only from your verified record · "Wrong? Visit the barangay hall."
   Fee ₱50 · includes 3 printable copies · valid 6 months
   [ Pay ₱50 with PayMongo ]   /   [ Get Document ] when ₱0
── My Documents ──
   Clearance · Employment · 2 of 3 copies left · print by Apr 5   [ Print a copy ]
   Indigency · Medical · Awaiting payment                        [ Complete payment ]
   Residency · School enrollment · Walk-in · issued Oct 5        (read-only, D15)
```

- The payment-method dropdown and the editable name/DOB/POB fields are
  **removed**; the controller **ignores** any posted applicant fields and
  copies them from `resident_records` (D2).
- **Print a copy** → confirm modal *"This uses 1 of your 3 copies. Continue?"*
  → POST (CSRF) increments the count **inside a `SELECT … FOR UPDATE`** (so a
  double-click can't spend two copies or exceed the limit) → opens the
  numbered printout.
- "Print by" = the earlier of valid-until and the retention erase date (§10.3).
- **Walk-in rows (D15)** are linked by `resident_id`, read-only, no Print
  button. They also count toward the duplicate rule.
- "My Requests" is renamed **My Documents**; the 3-stage progress bar goes.

## 6. Copies: rules

| | Online | Walk-in |
|---|---|---|
| Allowed | `copies_allowed` = the Barangay Setting **at issue time**, frozen (same reasoning as `validity_months_at_release`), + `copies_granted` | Whatever staff print |
| Spent by | Resident clicking "Print a copy" | Issue (N copies) and each Reprint |
| Each copy | One `document_copies` row: copy number, own QR token, who printed, when | Same |
| Stops when | used = allowed + granted, **or** past valid-until, **or** past retention erase date, **or** revoked | Revoked |

Printout footer line: **"Copy 2 of 3"** (online), **"Copy 1 of 2"** (walk-in
issue), **"Reprint, Copy 3"** (walk-in reprint).

**What this does and doesn't enforce (say this honestly at defense):** the
system can't stop a saved PDF or a photocopy being reprinted. It limits how
many numbered copies the system produces, and the QR check page shows
"Copy 2 of 3, printed Oct 5 2026 3:14 PM", so a duplicated copy is easy to
spot.

## 7. Duplicate rule (online, D5d)

A new online request is **refused** when the same resident already has an
`Issued`, not-revoked request (online **or** walk-in) with:
- the same `doc_type`, **and**
- the same purpose: same `purpose_id`, or both "Other" with identical
  `TRIM(LOWER(custom text))`, **and**
- still valid (not past valid-until), **and**
- copies left (online: used < allowed + granted; walk-in: always counts as
  "has copies", since the person holds paper).

Otherwise it's allowed. An `Awaiting Payment` request for the same doc +
purpose also blocks (finish or abandon that one first); the message offers a
"Complete payment" link. Checked server-side in the controller; the form shows
it inline via the same helper.

Walk-in issuance **does not** apply the rule (staff are present and decide),
but shows a soft warning if the person already holds a valid same-purpose
document.

## 8. Purposes (D7)

**New table `document_purpose`** (staff-editable, §11). "Other" is **not a
row**; it's a UI option meaning `purpose_id` NULL + custom text.

The request stores both:
- `purpose_id` (FK, NULL for Other): used for filtering and the duplicate rule
- `docreq_purpose` (existing text column): **snapshot of the label at issue**,
  or the custom text. The printout and verify page read this, so renaming or
  deactivating a purpose later never changes a document already issued.

**Seed list:**

| Document | Purposes |
|---|---|
| Barangay Clearance | Employment / Job application · Business permit · Police clearance · NBI clearance · Loan application · Travel / Passport · Firearm license |
| Certificate of Indigency | Medical / Hospital assistance · Burial assistance · Scholarship / Educational assistance · Financial assistance (DSWD / AICS) · PAO legal assistance · PhilHealth |
| Certificate of Residency | School enrollment · Scholarship · Bank account opening · Postal ID / Government ID · Voter registration · Proof of address |
| Barangay ID | Identification · Proof of residency |

(Every document also gets **Other** in the UI.)

**Admin page:** Settings → **Document Purposes**
(`modules/admin/document-purposes/`, standard CRUD pattern: `index.php` /
`form.php` / `controller.php` / `_form.php`), grouped by document,
add/edit/reorder/archive. Permission `document_settings.edit` (same people as
Fees & Validity: Chairman + Secretary). Archiving hides a purpose from new
requests; existing requests keep their snapshot.

## 9. Revoke (D10, D11)

- **Who:** `document_requests.revoke` (Chairman + Secretary default).
- **When:** an `Issued` request. Typical reasons: a walk-in typo, fake
  verification found later, issued by mistake.
- **Effect** (one transaction): status → `Revoked`, `revoked_at` / `revoked_by`
  / `revoke_reason` set, audit row. Then:
  - **QR check page shows "REVOKED, not valid"** for every copy of it,
    including ones already printed.
  - No more copies can be printed; the resident sees **Revoked + reason**.
  - SMS to the resident (existing `notify_resident_of_docreq()`, respects
    opt-out); the in-app bell flag is set.
- **Not a refund.** A paid online request is refunded by hand in the PayMongo
  dashboard; the Revenue row stays (never delete anything with a payment).
- **Revoke & Re-issue** (walk-in): revoke, then redirect to Walk-in Issuance
  prefilled. The new issue is a separate request and a separate Revenue row
  (staff can waive the second fee with a reason).

## 10. Audit (D9)

### 10.1 Schema

```sql
ALTER TABLE user_logs
  MODIFY user_id INT NULL,
  ADD COLUMN resident_id INT NULL AFTER user_id,
  ADD CONSTRAINT fk_logs_resident FOREIGN KEY (resident_id)
      REFERENCES resident_records(id) ON DELETE SET NULL,
  ADD CONSTRAINT chk_logs_one_actor CHECK (user_id IS NULL OR resident_id IS NULL);
```

- **"At most one actor"**, not "exactly one": `ON DELETE SET NULL` must be
  able to clear `resident_id` when the retention job deletes a rejected
  registration, and `user_logs` itself is never deleted. The description
  still carries "Resident #123", so the trail stays readable.
- The logger always sets exactly one actor; the CHECK only stops both being
  set.

### 10.2 Code

- `log_activity(int $user_id, string $desc)`: unchanged (staff + the
  archived `system` account).
- **New `log_resident_activity(int $resident_id, string $desc)`** in the same
  `includes/activity-logger.php`. One shared logger, no per-module copies.
- Audit log message rule unchanged: action + record #id, no names/PII.
- **Audit Trail report** (`modules/admin/reports/audit-trail.php`): the actor
  column shows the staff username, **"Resident #123"**, or "System". A new
  **Actor type** filter (Staff / Resident / System) is added to the report
  filter spec. CSV/PDF export picks these up.

### 10.3 What gets logged

| Actor | Event | Example description |
|---|---|---|
| Resident | Submitted online request | `Submitted document request ABC123 (#41)` |
| Resident | Printed a copy | `Printed copy 2 of 3 of document request ABC123 (#41)` |
| System (webhook) | Payment confirmed + issued | `Payment confirmed; issued document request ABC123 (#41)` |
| Resident | ₱0 document issued on submit | `Issued document request ABC123 (#41)` |
| Staff | Walk-in issued | `Issued walk-in document request XYZ789 (#42), 2 copies, ₱100.00` (+ `fee waived` when applicable) |
| Staff | Reprint | `Reprinted document request XYZ789 (#42), copy 3` |
| Staff | Granted extra copy | `Granted extra copy on document request ABC123 (#41), reason: …` |
| Staff | Revoked | `Revoked document request ABC123 (#41), reason: …` |
| Staff | Purpose list changes | `Added/edited/archived document purpose #7` |

The duplicate-rule refusal is **not** logged (noise, no state change).

## 11. Schema changes (all need adviser sign-off)

One migration script: `scripts/migrations/migrate-docreq-revision.php` (`--apply`,
dry-run by default, idempotent, same style as the other `migrate-*.php`).
`docs/DATABASE_SCHEMA.sql` is updated to match, each item commented
`2026-10 (adviser, not in the original data dictionary, confirm)`.

| # | Change | Why |
|---|---|---|
| S1 | `document_request.channel ENUM('online','walkin') NOT NULL DEFAULT 'online'`, backfilled `walkin` where `resident_id IS NULL` | Walk-ins now link to `resident_id` (autofill), so "no resident = walk-in" no longer works. Everything that tests `resident_id IS NULL` for channel switches to `channel`. |
| S2 | `document_request.purpose_id INT NULL` FK → `document_purpose` | Purposes + duplicate rule |
| S3 | `document_request.issued_at DATETIME NULL`, backfilled from `date_modified` for existing `Completed` rows | Validity is currently counted from `date_modified` (`docreq_valid_until()`), which revoke / grant-copy would shift. |
| S4 | `document_request.copies_allowed INT NULL`, `copies_granted INT NOT NULL DEFAULT 0` | Copy limit frozen at issue + staff grants |
| S5 | `document_request.issued_by INT NULL` FK → `users` | Which staff issued a walk-in |
| S6 | `document_request.revoked_at DATETIME NULL`, `revoked_by INT NULL` FK → `users`, `revoke_reason TEXT NULL` | Revoke |
| S7 | `document_request.fee_note VARCHAR(255) NULL` | Walk-in waive/override reason |
| S8 | **New table `document_copies`**: `id`, `docreq_id` FK, `copy_no`, `kind ENUM('original','reprint','granted')`, `qr_token CHAR(32) UNIQUE`, `printed_by_user INT NULL` FK → users, `printed_by_resident INT NULL` FK → resident_records, `printed_at`, UNIQUE(`docreq_id`,`copy_no`) | Per-copy number + QR + who/when |
| S9 | **New table `document_purpose`**: `id`, `doc_type` FK, `label VARCHAR(100)`, `sort_order`, `date_added`, `date_modified`, `archive` (+ seed §8) | Staff-editable purposes |
| S10 | `document_request_status` rows **`Awaiting Payment`**, **`Revoked`** | §4 |
| S11 | `payment_type` row **`Cash`** | D12 |
| S12 | `user_logs.user_id` NULL + `resident_id` FK + CHECK | §10.1 |
| S13 | Barangay Setting **`docreq_online_copies`** (default 3, min 1, max 10) | D5b. A settings key, not a column, but still a new setting in the catalog. |

`document_request.qr_code_value` stays: the request-level token keeps
pre-revision documents verifiable. New copies verify by
`document_copies.qr_token`.

## 12. Existing data

- **No real requests exist yet** (confirmed 2026-10-05: the deployed site
  has demo data only). So there's **no legacy hand-off flow**: after the
  migration, **re-run the demo seeder** so every environment starts in the new
  shape. As a safety net, **Phase 5's migration step** (not Phase 1's, which runs while the old flow is still live) **cancels** any request still in
  `Submitted` / `Evaluation` (status → `Revoked`, reason "Superseded by the
  2026-10 document request revision", one `user_logs` row each as the
  `system` actor) and prints how many it touched. Nothing is auto-issued:
  some of those requests may never have been paid.
  > If real requests ever exist before this ships, stop and revisit. The
  > discarded alternative was a one-off staff "Issue now" button on
  > legacy-status rows.
- **Existing `Completed` rows:** `channel` and `issued_at` backfilled;
  `copies_allowed` set to the current setting; no `document_copies` rows (their
  QR is `qr_code_value`, still verifiable).
- **Demo seeder** (`scripts/seed/seed-demo-data.php`) updated to produce the new
  shape (channels, purposes, copies, a revoked example).

## 13. Knock-on changes

| Area | Change |
|---|---|
| **Staff bell** (`includes/staff-notifications.php`) | Remove the Document Requests queue count (no queue any more). |
| **SMS** (`notify_resident_of_docreq()`) | Messages become: issued ("ready, print from My Documents"), revoked (+ reason). No Evaluation/Rejected messages. |
| **PayMongo webhook** | On `link.payment.paid` for a request in `Awaiting Payment`: issue it in the same transaction as the Revenue row (QR, `issued_at`, validity, `copies_allowed`) + audit row as System + SMS. Late/duplicate deliveries stay idempotent. |
| **Verify page** (`modules/verify-document.php`) | Accept a `document_copies.qr_token` → show "Copy n of N, printed …". Show **REVOKED** for revoked requests. Keep the legacy `qr_code_value` / ref-code paths. |
| **Printout** (`includes/document-print.php`) | Copy line, per-copy QR, N copies per print job for walk-in. |
| **Data retention** (§10.3 note below) | `docreq_unissued` → applies to **Awaiting Payment never paid** (no fee, nothing issued). `docreq_released` keeps erasing personal details, but **keeps `purpose_id`** (a category, not personal data). Custom "Other" text is erased with the rest, so an erased "Other" request no longer blocks a duplicate. Counts from `issued_at`. |
| **Revenue** (`modules/admin/revenue/`) | Channel column/filter; Cash appears; walk-in amounts are real now. |
| **Permissions** (`includes/permissions-catalog.php`) | **New:** `document_walkin.issue`, `document_requests.revoke`, `document_requests.grant_copy` (Chairman + Secretary defaults). **Retired (Phases 3–5, as each old action goes; NOT Phase 1):** `document_requests.add` / `.edit` / `.process` (removed from the catalog; their `role_permissions` rows deleted). Seed via `scripts/migrations/migrate-permissions.php --apply`. |
| **Sidebar** (`includes/admin-sidebar.php`) | Document Requests visible with `document_requests.view` **or** `document_walkin.issue`; links to the first tab the user can open. |
| **Resident portal** | Services card / chatbot rules (`includes/chatbot-rules.php`) / Terms copy: "issued instantly after payment, up to 3 copies". |
| **Docs** | CLAUDE.md module map + revision note, `docs/MODULE_SPEC.md` 2.3 + 1.1.1/1.1.2, README.md module tables, `docs/testing/REGRESSION_CHECKLIST.md`, `docs/testing/TESTING_GUIDE.md`, retire the earlier walk-in-is-free plan (done: its file was removed 2026-10-09). |

**§10.3 note (retention vs. copies):** `docreq_released` defaults to **30
days** after release, while validity defaults to **6 months**. With the
defaults, a resident can print copies for **30 days**, not 6 months: after the
retention erase the printable details are gone. The UI shows this as
"print by". If the adviser expects copies to be printable for the whole
validity period, the retention period for released requests has to be raised
(Settings → Data Retention, max 365). **Raise this with the adviser.**

## 14. Build phases

Each phase is independently testable and committable.

| Phase | Scope | Notes |
|---|---|---|
| **1. Schema + foundations** ✅ | `scripts/migrations/migrate-docreq-revision.php` (S1–S12) + `DATABASE_SCHEMA.sql`, S13 catalog entry (not on a settings page yet), `log_resident_activity()` (online submit already uses it), Audit Trail actor column + Actor type filter, new permission keys seeded (old ones kept), `channel` replaces `resident_id IS NULL`, `docreq_issued_on()` for every release-date read | Done 2026-10-05. No visible workflow change; the old flow still works. |
| **2. Purposes** ✅ | `document_purpose` CRUD (Settings → Document Purposes, `document_settings.edit`), shared `includes/document-purposes.php` + `initPurposeSelect()`, purpose dropdown + Other on the resident form and the (soon retired) staff walk-in form, `purpose_id` + label snapshot | Done 2026-10-05. Phase 3's Walk-in Issuance reuses `render_purpose_fields()`. |
| **3. Walk-in Issuance** ✅ | `includes/docreq-tabs.php`, `walkin.php`, `resident-search.php` + `initWalkinForm()` (search, amount, warning), `issue_walkin` + `reprint`, `includes/document-copies.php`, multi-copy printout, per-copy QR on the verify page (pulled forward from Phase 4, or printed copies wouldn't verify), Cash, Revenue amount, "Issued today", `require_any_permission()` for print, `document_requests.add` retired | Done 2026-10-05. **Deviations:** form.php keeps its edit mode (online requests still in review) and the add mode redirects to Walk-in Issuance; the list tab is labelled "Requests" until Phase 4 renames it. **Decided:** walk-in amount defaults to fee × copies; free = waive with a reason (replaces the earlier "walk-in is free" plan; tell the officials/adviser). |
| **4. Issued Documents** ✅ | List rework as the "Issued Documents" tab (Issued / Expired / Revoked / Awaiting review / All, channel + document filters, search incl. purpose, copies + amount + valid-until columns), detail page with copy history, Reprint, Grant extra copy, Revoke, Revoke & Re-issue (prefills Walk-in Issuance), verify page REVOKED (copy token, request token and ref code), chatbot + resident view handle Revoked, retention also erases revoked requests, Archive refused on issued documents, staff bell links to Awaiting review | Done 2026-10-05. **Deviations:** advance / reject / edit NOT retired (online requests still need review until Phase 5; moved there). Closed a Phase 3 leak: a walk-in linked to a resident showed a Download button in their portal; now read-only (D15) and download.php refuses walk-ins. |
| **5. Online instant** ✅ | Locked details, PayMongo-only, ₱0 instant path, duplicate rule, webhook issues the document, My Documents + Print a copy (FOR UPDATE), walk-in rows read-only, SMS rewrite, bell removal, show the copies setting on Barangay Settings, cancel leftover Submitted / Evaluation rows (§12), retire edit / advance / reject + form.php + _form.php and `document_requests.edit` / `.process` (moved from Phase 4) | Done 2026-10-05: `includes/document-online.php` (issue, availability, duplicate rule, print state, SMS); resident controller actions submit / print_copy / cancel (cancel of an unpaid request was added); webhook issues on payment, logs as `system`, and doesn't issue a request cancelled before payment ("refund may be owed"). **Decisions made while building:** a printed copy can be reopened for 15 minutes (DOCREQ_COPY_REOPEN_MINUTES); copy labels count against the original limit ("Copy 2 of 3"), granted ones read "Extra copy", so paper and the verify page agree; payment-acknowledgement "resend" moved from `document_requests.process` to `.view`; Archive (unpaid requests only) uses `document_requests.revoke`. Live PayMongo link creation not exercised in testing (outward call); the webhook path was, with signed test deliveries. |
| **6. Cleanup + docs** ✅ | Retention rule updates, chatbot/Terms copy, seeder, CLAUDE.md / MODULE_SPEC / README / REGRESSION_CHECKLIST / TESTING_GUIDE, qa-security-reviewer pass on the new endpoints | Done 2026-10-05. `docreq_unissued` now also deletes online requests left unpaid (and cancelled ones) after its period; `docreq_released` reworded as the printing window, counted from issue, also covers revoked ones (both tested on throwaway rows). Chatbot answers, Terms §2/§3/§5/§6 (incl. "valid as printed", plan D4) and the home tile reworded. Staff Reprint now also refuses an expired document (D5e, was only enforced for residents). TESTING_GUIDE Part A and REGRESSION_CHECKLIST A5–A7, B2, B4, D, E, G, H rewritten + new Part K. **Not done, on purpose:** the seeder: it deliberately seeds only accounts + announcements ("census data is entered through the app"), so it gets no sample document requests; it inserts nothing the revision changed. **Security review** done inline (no subagent): escaping, prepared SQL, CSRF + per-action permissions, SQL-level ownership, row-locked copy count, webhook signature first, fixed-value redirects, textContent in JS. No findings; one accepted minor race (two simultaneous submits can both pass the duplicate check → two documents, no data damage). |

## 15. For the adviser (sign-off list)

1. Removing staff review of document requests (supersedes the proposal's 2.3 flow).
2. Schema additions S1–S13 (not in the approved data dictionary).
3. `user_logs` gaining a `resident_id` actor (resident actions in the Audit Trail).
4. Copy limit is a **numbered-copy deterrent**, not hard copy protection (§6).
5. Retention vs. copies: 30-day default print window vs. 6-month validity (§13 note).
6. Online document requests become PayMongo-only (E-Wallet / Bank Transfer dropped online).
7. Clearance blotter rule (D3, from the Punong Barangay interview): unsettled case as respondent blocks it; Settled does not; walk-in "different person" override is audit-logged.
