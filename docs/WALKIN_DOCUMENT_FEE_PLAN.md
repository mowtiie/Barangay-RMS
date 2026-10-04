# Walk-in Documents Are Free  Implementation Plan

**Status:** Planning only  nothing here is built yet.

> **SUPERSEDED for new walk-ins (2026-10).** `docs/DOCREQ_REVISION_PLAN.md`
> Phase 3 (Walk-in Issuance) records the amount actually collected at the
> counter, defaulting to fee × copies, with waiving allowed (reason
> required). **Decided 2026-10-05:** keep fee × copies as the default; a
> free walk-in is recorded by waiving the fee with a reason. This replaces
> this file's "walk-in is free" rule from barangay officials, so mention
> the change to the officials/adviser before defense.

## What changed

Confirmed with barangay officials: a document requested **in person at
the barangay hall is free**. The system currently doesn't reflect that 
`docreq_fee()` (`includes/document-fees.php`) charges the same
`document_type.fee_amount` regardless of channel, and every completed
request (walk-in or online) gets a Revenue Records transaction for that
amount (`modules/admin/document-requests/controller.php:393-426`). The
fix: **only an online (resident-portal) request owes the fee. A
staff-encoded walk-in is always ₱0.**

## No schema change needed

`document_request.resident_id` is already `NULL` specifically for
staff-encoded walk-ins (`docs/DATABASE_SCHEMA.sql:323`, "`NULL` for
staff-encoded walk-ins") and is permanently fixed at creation 
`handle_edit()` in `modules/admin/document-requests/controller.php`
never touches `resident_id` in its `UPDATE`, so a request's channel can't
drift after the fact. That column is already exactly the signal this
needs; no new column, no migration.

## The core change: one new helper, one call site fixed

`includes/document-fees.php` gets one addition:

```php
/**
 * The fee actually owed for a request, given its channel. A walk-in
 * (staff-encoded, $residentId === null) is always free; an online
 * (resident-portal) request owes document_type.fee_amount as before.
 */
function docreq_effective_fee(?int $residentId, int $docTypeId): float
{
    return $residentId === null ? 0.00 : docreq_fee($docTypeId);
}
```

`docreq_fee()` itself is untouched  it keeps meaning exactly what it
already means ("the online fee for this document type"), and every
resident-portal call site (below) is correct as-is, since a portal
submission is *always* the online channel by definition. The new
wrapper is only needed on the admin/staff side, where the same page
handles both channels.

**The one behavior-changing call site**
(`modules/admin/document-requests/controller.php:393-426`, the
"Approve & Release" transition): swap

```php
$fee = docreq_fee((int) $req['doc_type']);
```

for

```php
$fee = docreq_effective_fee(
    $req['resident_id'] !== null ? (int) $req['resident_id'] : null,
    (int) $req['doc_type']
);
```

Everything downstream of that one number  the `transactions` row,
Revenue Records, all six reports  already reads from what actually got
inserted there, so nothing else needs touching for the money to be
right. This is the one line that matters; everything else below is
display/copy so staff aren't confused by what they see on screen.

## Display call sites to update (so the UI matches the new rule)

- **`modules/admin/document-requests/view.php:66`**  the request detail
  page's "Fee" field currently always shows `docreq_fee()`. Switch to
  `docreq_effective_fee($r['resident_id'] ? (int) $r['resident_id'] :
  null, (int) $r['doc_type'])` so a walk-in shows "₱0.00 (free)"  reusing
  the `(free)` suffix the page already has for a ₱0 document type
  (`view.php:226`).
- **`modules/admin/document-requests/_form.php:94`** (the doc-type
  dropdown, shared by "Add Walk-in Request" and "Edit Request N")  this
  one needs a bit of care because the SAME partial renders for both a
  brand-new walk-in (always free) and an edit of an existing request
  that might be either channel. `form.php` already loads `$request`
  before including the partial  pass down one flag:
  `$is_walkin = !$editing || $request['resident_id'] === null;` (true
  for a new Add, true for editing an existing walk-in, false for editing
  an existing online request). The dropdown then shows " Free (walk-in)"
  when `$is_walkin`, else the real " ₱xx.xx" it shows today.
- **Resident-side call sites are correct as-is, no change:**
  `modules/resident/document-request/index.php:252` (request form
  dropdown), `modules/resident/document-request/view.php:51` (resident's
  own tracker), `modules/resident/document-request/controller.php:182`
  (fee used to size the PayMongo link)  a portal submission is always
  online, so `docreq_fee()` un-wrapped is already the right answer at
  every one of these.
- **`modules/webhooks/paymongo-webhook.php:217`**  also correct as-is:
  this fallback only ever runs for a PayMongo-paid request, and a
  PayMongo link is only ever created from the resident-side controller
  above  a walk-in never reaches this code path at all.

## Copy changes (so staff and the written spec match the new policy)

- **`modules/admin/document-settings/index.php`** (the Fees page)  its
  intro paragraph currently reads "Set the peso fee residents pay for
  each document ... " with no channel qualifier. Reword to "Set the fee
  residents pay when requesting a document **online**. A request made in
  person at the barangay hall is always free." so a Chairman/Secretary
  editing this doesn't think they're setting a walk-in price.
- **`modules/admin/document-requests/_form.php:115`**  while touching
  this file: its payment-method help text ("Actual online payment
  collection is added in a later phase (PayMongo)") is stale leftover
  copy from before Phase 10 shipped  PayMongo has been live since then.
  Worth fixing in the same pass since it's right next to the field this
  plan is already editing, even though it's not caused by this change.
- **`docs/MODULE_SPEC.md`, section 2.6.1**  currently describes one fee
  per document type with no channel split, already flagged
  `(new, 2026-09  confirm with adviser)`. Add a line noting the
  walk-in-is-free revision, same flag style: this is a further
  deviation from the *written* proposal on top of the one already
  pending adviser sign-off, even though the underlying policy fact
  (walk-in is free) is now confirmed with the barangay itself.

## What does NOT change

- Court Reservation fees (`includes/court-reservations.php`,
  `court_reservation_fee()`)  that service is online-only by design
  ("no pay-at-the-counter option ... that's the loophole this fee
  closes", `document-settings/index.php:159-161`), so there's no walk-in
  equivalent to make free.
- The `payment_type` field on the walk-in add/edit form stays as-is.
  It's functionally moot for a ₱0 walk-in (nothing to collect), but
  removing it is a separate, smaller UI-simplification call  flagging
  it here rather than folding it into this change; say the word if you
  want it dropped from the walk-in form too.

## Build order

1. `docreq_effective_fee()` in `includes/document-fees.php`.
2. Fix the release-time fee calc in
   `modules/admin/document-requests/controller.php` (the money-correctness
   fix  everything else is display).
3. `view.php` fee display.
4. `_form.php` / `form.php` dropdown + the `$is_walkin` flag + the stale
   payment-method help text.
5. `document-settings/index.php` copy.
6. `docs/MODULE_SPEC.md` 2.6.1 note.
7. Manual check: release one walk-in and one online request for the same
   document type → Revenue Records shows ₱0 for the walk-in, the real
   fee for the online one; edit an existing ONLINE request's doc type →
   dropdown still shows real fees, not "Free" (confirms the
   `$is_walkin` flag isn't accidentally true for every edit).
