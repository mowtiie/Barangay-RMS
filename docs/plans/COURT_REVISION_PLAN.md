# Court Reservation Revision Plan (2026-10, per adviser)

**Status:** approved in discussion 2026-10-06 (balanced policy, §4).
**ALL PHASES (1–5) DONE 2026-10-06.** Local DB migrated; the deployed DB
still needs `php scripts/migrations/migrate-court-revision.php --apply` **when this
code is deployed** (the code expects the new columns). Open items are the
adviser sign-offs in §13. Manual click-through: `docs/testing/REGRESSION_CHECKLIST.md`
A9, A10 and Part L.

> **Notes on how it was built:**
> - Approve / reject are gone from the code (the migration turns any
>   legacy `Pending` row into Confirmed or Cancelled).
> - The "confirmation screen" is My Reservations itself: a PayMongo Link
>   has no return URL, so the resident's next visit shows a "confirmed"
>   summary + an "Updated" badge for anything that changed (the bell's
>   resident_seen flag).
> - Residents see reschedule dates and who asked, not the staff's reason
>   (it can hold internal notes from the phone call).
> - The two policy settings (§4) were added in Phase 2, not 4, because the
>   booking form's policy text reads them.
> - The data retention rule keeps its key `court_unapproved` (so saved
>   settings still apply) but is now labelled "Unpaid court reservations"
>   and also covers unpaid Cancelled rows.
> - The acknowledgement email says "confirmed" only when the reservation
>   is Confirmed at send time, so a late payment that lost its slot isn't
>   told it's confirmed.
**Modules affected:** 1.1.4 Court Reservation (resident), Court Reservations
(staff), 2.6 Revenue Records, 2.8.5 Barangay Settings, 2.7 Audit Trail,
Terms of Service.

> This replaces the staff approval step (`Pending → Approved / Rejected`)
> described in `docs/MODULE_SPEC.md` 1.1.4 and the written proposal. Record it
> as a **2026-10 adviser revision** in CLAUDE.md, MODULE_SPEC.md and README.md
> when Phase 1 lands. Every schema change below is **not in the approved data
> dictionary, so confirm it with the adviser** (consolidated list in §9).
> Same shape as the Document Request revision (`docs/plans/DOCREQ_REVISION_PLAN.md`).

---

## 1. What the adviser asked for

1. **No evaluation step.** A reservation is already paid, the slot is free and
   the resident is verified, so there is nothing for staff to review. Booking
   must be quick, with no hassle and no work added for staff.
2. **Cancel or reschedule.** If the court suddenly can't be used at a reserved
   time, staff cancel the reservation or move it to a later date and time,
   from a new court reservation management screen.
3. **Manual refunds.** The barangay contacts the resident, they agree on
   cancel or reschedule, then staff carry it out in the system. The system
   does not move money.

## 2. Decisions log

| # | Decision | Source |
|---|---|---|
| C1 | Payment confirmed → reservation is **Confirmed** immediately. Approve/Reject removed. | Adviser |
| C2 | Staff can **Cancel** (with reason) or **Reschedule** a Confirmed reservation. | Adviser |
| C3 | Refunds happen outside the system; the system **tracks** them: Refund due → Refunded (date, staff, note). | Adviser + user 2026-10-06 |
| C4 | Residents **cannot cancel** or get a refund on their own. The policy is shown clearly before payment, with a required "I understand" checkbox, and repeated on the confirmation and in Terms of Service. | User 2026-10-06 |
| C5 | A reschedule may go **beyond the booking window** (`court_booking_horizon_days`) but must stay **within court hours**. Not blocked, no overlap, in the future. | User 2026-10-06 |
| C6 | A cancelled and refunded payment **stays in Revenue Records**, marked "Refunded". Totals do not change. | User 2026-10-06 |
| C7 | **Late payment** (arrives after the payment window expired): auto-confirm if the slot is still free; otherwise Refund due. | User 2026-10-06 (recommended) |
| C8 | **Balanced policy** (§4): one free reschedule on the resident's request at least N days ahead; staff may make exceptions for valid reasons; barangay-declared suspensions count as barangay-initiated. | User 2026-10-06, **needs adviser approval** |
| C9 | Overlap prevention moves from the approval step to the booking step (§6). | Technical consequence of C1 |

## 3. The new flow

### 3.1 Resident

1. Pick a date on the calendar, a start/end time inside court hours, a purpose.
2. Read the reservation policy (§4) and tick **"I understand and agree"** (required).
3. Submit → the slot is held as **Pending Payment** for the payment window
   (`court_payment_window_minutes`) → PayMongo checkout.
4. PayMongo confirms → **Confirmed** at once. SMS + bell notification; the
   Electronic Payment Acknowledgement email also says the reservation is confirmed.
5. My Reservations shows: Confirmed / Rescheduled (old → new time) /
   Cancelled (reason + refund status) / Expired.

No staff step anywhere in this path.

### 3.2 Staff (court reservation management)

- **Reservations list:** defaults to *upcoming Confirmed*. Filter by status,
  date range, refund status. Same list conventions as the other modules
  (`render_filter_bar()`, sorting, selection toolbar).
- **View** a reservation → actions:
  - **Reschedule:** new date + start/end. Who asked: *Barangay* or *Resident*
    (§4). Reason (required). Checks in §6.
  - **Cancel:** reason (required). Sets Refund due if it was paid.
  - **Mark refunded:** date, note (how it was paid back / reference no.).
- **Blocked Dates:** blocking a day that has Confirmed reservations shows
  them in the success message with a link to each (today it only says
  "N reservations still on the books").

## 4. Reservation policy (balanced version, needs adviser approval)

| Situation | What happens |
|---|---|
| Barangay can't provide the court (event, repair, emergency use) | Staff **reschedule** (no limit) or **cancel + refund**, as agreed with the resident. |
| Barangay suspends activities (typhoon signal, declared calamity) | Treated as barangay-initiated: reschedule or refund. |
| Resident's plans change, asks **at least N days** before (default 3) | **One free reschedule** per reservation. No refund. |
| Resident asks **less than N days** before, for a valid reason (illness, death in the family, calamity) | Staff **may** reschedule at their discretion (reason recorded). |
| Resident doesn't show up, or cancels late with no valid reason | Fee is not refunded. |
| Resident wants their money back because they no longer need the court | Not offered. Fees are non-refundable once confirmed. |

**Settings** (2.8.5 Barangay Settings, "Court reservations" group):
`court_reschedule_notice_days` (default 3) and
`court_resident_reschedule_limit` (default 1). The policy text reads both, so
it can't drift from the rule.

**Draft resident-facing text** (booking form, confirmation, Terms of Service):

> **Reservation policy.** Your reservation is confirmed as soon as your
> payment goes through. Reservations are paid in advance and **cannot be
> cancelled or refunded at your request**.
> - Need a different date? Contact the barangay hall at least **3 days**
>   before your reservation and we will move it once, free of charge.
> - For an emergency (illness, death in the family, calamity), contact us
>   even if it is less than 3 days before. We will try to help.
> - If the barangay has to cancel or move your reservation, we will contact
>   you to arrange a new schedule or a refund of your full payment.

Enforcement: the system does **not** hard-block a resident-requested
reschedule inside N days or over the limit. It warns staff and requires
them to tick "Exception for a valid reason" (recorded). Staff discretion
is part of the policy.

## 5. Statuses

| Status | Holds the slot | Meaning |
|---|---|---|
| Pending Payment | yes | Booked, waiting for PayMongo, expires after the window. |
| **Confirmed** | yes | Paid. Replaces both `Pending` and `Approved`. |
| **Cancelled** | no | Cancelled by staff (barangay-initiated). |
| Expired | no | Never paid in time. |
| Rejected | no | Legacy only (rows from before this revision). No longer set. |

"Rescheduled" is not a status: the reservation stays Confirmed with the new
time, and the change is in the history table (§9). Refund state is a separate
column, so a Cancelled reservation can be *Refund due* or *Refunded*.

## 6. Preventing double-booking without an approval step

Today the `slot_lock` UNIQUE index only blocks an **identical** slot; partial
overlaps (9–12 vs 10–11) were caught when staff approved. Without approval:

- **One lock per date.** Booking, the webhook's confirm, and reschedule all
  take `GET_LOCK('court:<date>')` (MySQL/MariaDB named lock; works on shared
  hosting), then check, then write, then release. Two requests for the same
  date are serialized; other dates stay parallel.
- **Overlap check covers Confirmed + Pending Payment** (unexpired), not only
  Approved. An unpaid hold blocks overlapping times for the payment window,
  so two residents can never both pay for overlapping slots.
- `slot_lock` stays as a second guard; its expression adds `Cancelled` to the
  statuses that release it.
- Reschedule checks the target date's lock (and the old date's, in a fixed
  order to avoid deadlock).

## 7. Payment webhook

Paid event, under the date lock:

- Row is **Pending Payment** → Confirmed, `confirmed_at = NOW()`, notify.
- Row is **Expired** (late payment, C7) → if not blocked and no overlap →
  Confirmed ("confirmed after a late payment", logged); otherwise stays
  Expired with **Refund due**.
- Row is Cancelled → Refund due (if not already Refunded).

The transaction row, idempotency guard, and acknowledgement email are unchanged.

## 8. Notifications and audit

- **Resident** (SMS if opted in + bell): Confirmed, Rescheduled (old → new),
  Cancelled (reason, "the barangay will contact you about your refund"),
  Refunded.
- **Staff bell:** the court "pending queue" count is removed (there is no
  queue). Replaced with **Refunds due** for `court_reservations.manage`.
- **Audit:** staff actions via `log_activity()` (action + record #id only,
  per the audit-message convention). Resident booking and policy acceptance
  via `log_resident_activity()`. Confirmation by the webhook is attributed
  to the `system` actor.

## 9. Schema changes (all need adviser sign-off)

`court_reservations`:

| Column | Type | Why |
|---|---|---|
| `status` values | `Confirmed`, `Cancelled` added; `Pending`/`Approved` migrated | §5 |
| `slot_lock` | regenerate: NULL when status IN (Rejected, Expired, **Cancelled**) | §6 |
| `confirmed_at` | DATETIME NULL | when payment confirmed it |
| `policy_accepted_at` | DATETIME NULL | proof the resident agreed to the policy (C4) |
| `cancel_reason` | TEXT NULL | shown to the resident |
| `cancelled_by` | INT NULL FK users | |
| `cancelled_at` | DATETIME NULL | |
| `refund_status` | VARCHAR(10) NULL: `Due` / `Refunded` | C3 |
| `refunded_at` | DATETIME NULL | |
| `refunded_by` | INT NULL FK users | |
| `refund_note` | VARCHAR(255) NULL | how it was paid back |

New table **`court_reservation_reschedules`** (history; the audit log
description deliberately carries no details):

```sql
CREATE TABLE court_reservation_reschedules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT NOT NULL,
  old_time_start DATETIME NOT NULL,
  old_time_end DATETIME NOT NULL,
  new_time_start DATETIME NOT NULL,
  new_time_end DATETIME NOT NULL,
  requested_by VARCHAR(10) NOT NULL,      -- 'Barangay' | 'Resident'
  is_exception TINYINT(1) NOT NULL DEFAULT 0, -- resident request outside the policy (§4)
  reason TEXT NOT NULL,
  staff_id INT NOT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_crr_reservation FOREIGN KEY (reservation_id) REFERENCES court_reservations(id),
  CONSTRAINT fk_crr_staff FOREIGN KEY (staff_id) REFERENCES users(id)
) ENGINE=InnoDB;
```

`barangay_settings`: two new keys (§4), no schema change.

## 10. Existing data (migration script)

`scripts/migrations/migrate-court-revision.php` (dry run by default, `--apply`):

1. Add columns, regenerate `slot_lock`, create the history table.
2. `Approved` → `Confirmed`.
3. `Pending` (paid, waiting for staff): oldest first, → `Confirmed` if it
   doesn't overlap a Confirmed row; otherwise → `Cancelled`, reason
   "Overlapping booking at system changeover", `refund_status = Due`. The
   script prints these so staff can contact the residents.
4. Paid `Rejected`/`Expired` rows (today's "Refund due" badge) →
   `refund_status = Due`.
5. Update `docs/DATABASE_SCHEMA.sql`; run on local DB; deployed DB needs it too.

## 11. Knock-on changes

| File / area | Change |
|---|---|
| `includes/constants.php` | `COURT_STATUS_CONFIRMED`, `COURT_STATUS_CANCELLED`; keep legacy constants for old rows. |
| `includes/court-reservations.php` | date-lock helper, overlap check (Confirmed + live Pending Payment), reschedule + cancel helpers, badge colours, calendar reads Confirmed (and shows held slots as reserved), policy text function. |
| `modules/resident/court-reservation/` | policy notice + required checkbox; confirmation screen; My Reservations shows reschedule history, cancel reason, refund status. |
| `modules/webhooks/paymongo-webhook.php` | §7. |
| `modules/admin/court-reservations/` | list replaces queue; `view.php` gets Reschedule / Cancel / Mark refunded; controller drops approve/reject; blocked dates lists affected reservations. |
| `includes/permissions-catalog.php` | `court_reservations.decide` → `court_reservations.manage` (Cancel / Reschedule / Mark refunded). Default Chairman + Secretary. Migrate existing grants. |
| `includes/staff-notifications.php` | §8. |
| `modules/admin/revenue/index.php` | "Refunded" badge on the row; totals unchanged (C6). |
| `includes/data-retention.php` | `court_unapproved` rule: label → "expired / cancelled court reservations without a payment". Paid ones are never deleted (existing rule). |
| `includes/payment-acknowledgement.php` | court email mentions the reservation is confirmed. |
| `modules/resident/partials/terms-content.php` | reservation policy section (reads the settings). |
| `modules/admin/barangay-settings/` | two new settings. |
| `includes/chatbot-rules.php` | court answer: confirmed on payment, policy summary. |
| Docs | `MODULE_SPEC.md` 1.1.4, `README.md`, `CLAUDE.md` module map, `DATABASE_SCHEMA.sql`, `docs/testing/REGRESSION_CHECKLIST.md` A9. |

## 12. Build phases

| Phase | Scope |
|---|---|
| 1 | Schema + migration script + constants + permission rename; docs recorded as a 2026-10 revision. |
| 2 | Booking: date lock, new overlap check, policy checkbox + `policy_accepted_at`, resident audit. Webhook: Confirmed + late payment. Notifications on confirm. |
| 3 | Staff: reservations list, view with Reschedule / Cancel / Mark refunded, history table, blocked-dates links, staff bell. |
| 4 | Resident: My Reservations states, confirmation screen, policy in Terms, settings, chatbot. |
| 5 | Revenue badge, data retention label, acknowledgement email text, regression checklist; full click-through. |

## 13. For the adviser (sign-off list)

1. Approval step removed; payment confirms the reservation (C1).
2. The **reservation policy** in §4 (balanced version): no refunds at the
   resident's request; one free reschedule with N days' notice; staff
   exceptions for valid reasons; barangay suspensions count as
   barangay-initiated. Confirm N (3 days) and the limit (1).
3. Refunded payments stay in Revenue Records, marked Refunded (C6).
4. Late payments auto-confirm when the slot is still free (C7).
5. Schema additions in §9 (columns + `court_reservation_reschedules`), not in
   the approved data dictionary.
6. The written proposal still describes staff approval; MODULE_SPEC 1.1.4 will
   be updated to match.

> 2026-11-08 (defense panel T2): the section 4 rules are unchanged. The policy text is now longer, with headings for payment, cancelling, rescheduling, emergencies and a barangay-initiated change, and is shown in full on the booking form (`court_policy_groups()`).
