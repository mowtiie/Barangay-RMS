# Testing Guide  Document Request & Court Reservation

Step-by-step functional test pass for **2.3 Document Request** (staff +
resident + PayMongo payment) and **1.1.4 / 2.4... Court Reservation**
(resident booking + staff approve/reject), covering the full local
environment setup needed to test PayMongo's real test-mode checkout
end-to-end through ngrok, and Semaphore's real SMS sending for the
notification hooks both modules share.

Full architecture notes live in `docs/PROTOTYPE_STATUS.md` (§1 "WORKING"
tables); every `.env` setting is in `docs/ENV.md`. This doc is the
day-of-testing checklist, including the ngrok setup in §3.

---

## 0. Before you start

**Demo fees were bumped for this test pass.** Originally done by editing
a hardcoded `DOCREQ_FEES` constant in `includes/document-fees.php`  that
constant no longer exists. Fees moved into the database (2.6.1 Document
Fee Settings, added after this guide was first written): `docreq_fee()`
now reads `document_type.fee_amount` live, editable by Chairman/Secretary
at **Document Fee Settings** in the admin sidebar, logged to the Audit
Trail on every change.

| Document | Old (approved fee schedule) | Now (testing only) |
|---|---|---|
| Barangay Clearance | ₱50 | **₱150** |
| Certificate of Indigency | ₱0 (free by design) | **₱100** |
| Certificate of Residency | ₱50 | **₱150** |
| Barangay ID | ₱30 | **₱100** |

This is required because PayMongo's Links API has a **₱100 minimum** and
can't process ₱0 at all  below that, `create_payment_link()` errors and
the request silently falls back to counter payment, so you'd never
actually see a checkout page. **Revert these via the Document Fee
Settings page before the defense/demo** (Indigency is free by design per
barangay ordinance  don't leave it at ₱100).

**Checklist:**
- [ ] XAMPP Apache + MySQL running (XAMPP Control Panel)
- [ ] `census_db` reachable  `http://localhost/phpmyadmin`
- [ ] PayMongo test-mode account + API keys in hand
- [ ] ngrok installed + authtoken configured (`ngrok config add-authtoken ...`)
- [ ] Semaphore account + API key in hand, credits loaded (§5)
- [ ] At least one test resident's contact number set to a real phone (§5)

---

## 1. Database  confirm the two Phase-10/11 ALTERs have run

These are **proposed additions** on top of `docs/DATABASE_SCHEMA.sql`'s
base schema (flagged there as such). Check in phpMyAdmin (`census_db` →
`document_request` → Structure) or run:

```sql
SHOW COLUMNS FROM document_request LIKE 'paymongo%';
SHOW COLUMNS FROM document_type LIKE 'fee_amount';
SHOW TABLES LIKE 'login_attempts';
SHOW TABLES LIKE 'role_permissions';
SHOW TABLES LIKE 'barangay_settings';
```

If `paymongo_link_id` / `paymongo_checkout_url` are missing, run:

```sql
ALTER TABLE document_request
  ADD COLUMN paymongo_link_id VARCHAR(64) NULL AFTER qr_code_value,
  ADD COLUMN paymongo_checkout_url VARCHAR(512) NULL AFTER paymongo_link_id;
```

If `fee_amount` is missing from `document_type` (2.6.1 Document Fee
Settings), run:

```sql
ALTER TABLE document_type ADD COLUMN fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00;
UPDATE document_type SET fee_amount = 150.00 WHERE id = 1; -- Barangay Clearance
UPDATE document_type SET fee_amount = 100.00 WHERE id = 2; -- Certificate of Indigency (demo value; normally free)
UPDATE document_type SET fee_amount = 150.00 WHERE id = 3; -- Certificate of Residency
UPDATE document_type SET fee_amount = 100.00 WHERE id = 4; -- Barangay ID
```

If `login_attempts` is missing, see `docs/PROTOTYPE_STATUS.md` §4 for the
`CREATE TABLE`. If `role_permissions` / `feature_flags` are missing, run:

```
php scripts/migrate-permissions.php --apply
```

(idempotent  safe to re-run; also seeds any newly-added permission key,
such as `document_settings.edit` / `barangay_settings.edit`, without
touching grants you've already customized).

If `barangay_settings` is missing (2.8.5 Barangay Settings), run:

```sql
CREATE TABLE barangay_settings (
  setting_key VARCHAR(50) PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL,
  date_modified DATETIME NULL,
  modified_by INT NULL,
  CONSTRAINT fk_bs_modby FOREIGN KEY (modified_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO barangay_settings (setting_key, setting_value) VALUES
  ('contact_phone', '(043) 000-0000'),
  ('contact_email', 'barangaybalibago.lian@gmail.com'),
  ('contact_address', 'Barangay Hall, Barangay Balibago, Lian, Batangas'),
  ('court_hour_open', '05:00'),
  ('court_hour_close', '23:00');
```

---

## 2. `.env`  PayMongo keys

Put the PayMongo **test-mode** keys in `.env` as shown in
[`docs/ENV.md` §5.2, Local + tunnel](ENV.md#52-local--tunnel-paymongo-testing)
(`PAYMONGO_WEBHOOK_SECRET` comes later, in §4 below). Leaving all three
`PAYMONGO_*` blank is a valid way to test everything *except* the
PayMongo checkout itself, if you want to skip §4–5 below.

---

## 3. Start ngrok and point PayMongo at it

PayMongo sends its webhook to a **public HTTPS URL**, which can't be
`localhost`. ngrok gives your XAMPP a temporary public address while you
test. Local development only: a live site registers its real domain
instead (`docs/DEPLOYMENT_GUIDE.md` Step 11).

**First time only:**
- Download ngrok for Windows from
  [ngrok.com/download](https://ngrok.com/download) and unzip it
  anywhere (e.g. `C:\ngrok\`).
- Sign up for a free ngrok account, copy your authtoken from its
  dashboard, and run once:
  ```
  ngrok config add-authtoken YOUR_TOKEN_HERE
  ```

**Every test session:**

1. In a terminal, from the ngrok folder: `ngrok http 80` (80 = Apache's
   port in XAMPP)
2. Copy the printed HTTPS forwarding URL, e.g.
   `https://a1b2c3d4.ngrok-free.app`
3. Update `.env`:
   ```
   APP_BASE_URL=https://a1b2c3d4.ngrok-free.app/Barangay-RMS
   ```
4. **Keep this terminal open for the whole test pass**  closing it kills
   the tunnel and invalidates the URL (free ngrok URLs also change on
   every restart, so if you stop/restart ngrok mid-session, redo this
   step and step 4 below).
5. Browsing the site itself can stay on `localhost`  PayMongo's Links
   product has no redirect-back to your app after checkout (see §4
   below), so nothing about the resident's own session needs to go
   through ngrok. The **only** thing that needs the public ngrok URL is
   the webhook registration in §4  that's PayMongo calling *you*,
   server-to-server, independent of whatever URL the resident is
   browsing from.

---

## 4. Register the webhook in the PayMongo Dashboard

1. PayMongo Dashboard (test mode) → **Developers → Webhooks → Add
   endpoint**.
2. URL: `https://a1b2c3d4.ngrok-free.app/Barangay-RMS/modules/webhooks/paymongo-webhook.php`
3. Events: subscribe to **`link.payment.paid`**  that's the only event
   PayMongo Links emits (there is no `link.payment.failed`; the
   dashboard won't offer it as an option, and that's expected, not a
   missing setting on your end).
4. Save, then open the new webhook and copy its **Signing secret**
   (`whsk_...`) into `.env`'s `PAYMONGO_WEBHOOK_SECRET`.
5. Optional sanity check: PayMongo's dashboard has a "Send test event"
   button  fire one and confirm it shows as delivered (2xx). At this
   point your webhook will reject it with 400 (no matching request yet),
   which is correct  you're just confirming ngrok → Apache → PHP is
   wired, not testing the actual flow yet.
6. Keep `http://127.0.0.1:4040` (ngrok's local inspector) open in a tab 
   it shows every request PayMongo sends, with headers/payload/response.
   This is the fastest way to debug a webhook that silently doesn't fire.

---

## 5. Semaphore  SMS setup

Announcements broadcasts and Court Reservation approve/reject both send a
real SMS through **Semaphore** (`includes/sms-helper.php`) if configured;
otherwise the attempt is only logged to `sms_log`, no message goes out.

1. Sign up at [semaphore.co](https://semaphore.co)  email + password, no
   business registration needed. The signup form has two required fields
   worth knowing about:
   - **Company Name**  free text, not verified against any registry.
     Put something descriptive, e.g. `Barangay Balibago RMS` or
     `STI College Balayan Capstone Project`.
   - **Reason For Using Semaphore**  e.g. "SMS notifications for a
     barangay records management system  a BSIT capstone project
     (announcement broadcasts and court reservation approve/reject
     alerts)."
2. Dashboard → **Account → API Key**  copy it.
3. **Load credits.** Semaphore is pay-per-SMS, no monthly fee  roughly
   ₱0.50–1.00/SMS depending on load size. ₱100–200 is plenty for a full
   testing pass plus the defense demo.
4. Put the key in `.env`'s `SEMAPHORE_API_KEY` and leave
   `SEMAPHORE_SENDER_NAME` blank for now, see
   [`docs/ENV.md` §4.4](ENV.md#44-sms-semaphore).
5. **Use a real phone number on the test data.** The seeded accounts use
   the real contact numbers in `scripts/seed-demo-data.php`; any
   resident you create by hand with a made-up number wastes a credit and
   nothing arrives. Before testing B2/B4 below (or the Announcements
   SMS-fallback banner), make sure the resident's contact number is your own
   phone: Resident Records → find/edit that resident → Contact No. → save.
6. No `SEMAPHORE_API_KEY` set = the feature silently no-ops to
   logging-only  a valid way to test everything except the actual SMS
   arriving, same fallback relationship PayMongo has with manual payment.

---

## 6. Test credentials

Accounts come from `scripts/seed-demo-data.php` (usernames there; only
password hashes, so use the passwords from your own notes), see
`docs/PROTOTYPE_STATUS.md` §0. Every
login sends a code to the account's email, so keep that mailbox open
(`docs/OTP_PLAN.md`).

| Role | Login | Account |
|---|---|---|
| Chairman | `modules/admin/login.php` | seeded Chairman |
| Secretary | `modules/admin/login.php` | seeded Secretary |
| Resident (Verified) | `modules/resident/login.php` | seeded resident |

Only one seeded resident exists. Scenarios below that name `juan.delacruz22`
mean this resident, and ones that need a second resident need
you to register another through the portal and have the Secretary verify
them.

Document Request + Court Reservation staff side = **Chairman or
Secretary** (Document Requests: Admin/Chairman/Secretary, but Admin is
403'd on everything operational per the RBAC revision  ignore any old
text that says Admin can touch it). Court Reservation staff side =
**Secretary only** (Chairman is 403'd there  different role set from
Document Requests, this is intentional, not a bug).

PayMongo test cards (test mode only, never real cards):

| Outcome | Card number | Expiry / CVC |
|---|---|---|
| Success | `4343 4343 4343 4345` | any future date / any 3 digits |
| Decline | `4111 1111 1111 1111` | any future date / any 3 digits |

---

## Part A  Document Request

### A1. Resident submits a request (manual payment path)

1. Log in as `juan.delacruz22` (resident portal).
2. Services → Document Request.
3. Fill the form  pick **Barangay Clearance**, payment type **E-Wallet**
   (non-PayMongo), submit.
4. **Expected:** redirected to the tracker; new row, status **Submitted**,
   fee ₱150, no payment prompt (manual payment types don't go through
   PayMongo at all).
5. Open the request's `view.php`.
   **Expected:** ref code shown (6 chars, no I/O), status Submitted, no
   QR yet (QR only generates on Completed).

### A2. Staff processes it through to completion

1. Log in as `secretary`.
2. Document Requests → find the new request (filter by Submitted).
3. Open it, **Advance to Evaluation**.
   **Expected:** status → Evaluation, `user_logs` gets an entry
   (Audit Trail report, if you want to check).
4. **Advance to Completed.**
   **Expected:** status → Completed, QR code now rendered on the page, a
   `transactions` row is created (check Revenue Records  new row, fee
   ₱150, linked to this request), fee marked Paid.
5. `print.php` from the request  **Expected:** printable letterhead
   sheet with the QR.
6. Scan/visit the QR's URL (or copy it)  `modules/verify-document.php?code=...`
   with **no login**.
   **Expected:** shows document type, ref code, resident name, purpose,
   release date. Genuine document confirmed publicly.

### A3. Resident tracks + downloads

1. Back in `juan.delacruz22`'s session → Request Tracker.
   **Expected:** status badge Completed (tracker's own badge colours:
   gray/orange/green  intentionally different palette from staff's
   orange/blue/green, not a bug if the colors don't match the admin
   queue).
2. Open the request → **Download Document** button now visible.
   **Expected:** browser print dialog opens (this *is* the "download" 
   no PDF library in the stack, it's print-to-PDF).

### A4. Staff walk-in intake (no resident account)

1. As `secretary`: Document Requests → **New Request** (walk-in).
2. Fill in a name manually, any of the 4 doc types, leave payment type as
   cash/counter.
   **Expected:** `resident_id` is NULL on this row (not tied to a portal
   account)  request created directly in Submitted, same workflow as A2
   from here.

### A5. Negative / edge cases

- Log in as a **Pending** resident (register a new one through the portal and leave it unverified) → Services
  → Document Request. **Expected:** form replaced by a "not verified yet"
  message, no submission possible.
- As `secretary`, try to edit a request that's already **Completed**.
  **Expected:** edit blocked.
- As `chairman`, open Document Requests. **Expected:** works (Chairman
  has this module). As `bhw`, try the URL directly. **Expected:** 403.
- As a resident, guess another resident's request id in the URL
  (`view.php?id=<not yours>`). **Expected:** behaves like the id doesn't
  exist (404-style), not an access-denied that confirms it exists 
  ownership is enforced in the SQL `WHERE`, not app-level.

---

### A6. PayMongo end-to-end checkout (the main event)

This is the one that needs ngrok live and the webhook registered (§3–4
above)  but only for the webhook itself; browsing the app can stay on
`localhost` (see the §3 step 5 note).

1. Log in as a second resident (keep `juan.delacruz22` free for a second scenario
   below).
2. Services → Document Request → pick **Certificate of Indigency** (₱100,
   the cheapest of the bumped fees), payment type **PayMongo (Test
   Mode)**, submit.
3. **Expected:** redirected to your own request page (`view.php`), NOT
   straight to PayMongo  with a flash message and a **Complete
   Payment  ₱100.00** button. PayMongo's Links product has no
   success_url/redirect-back field, so the app deliberately doesn't
   send your whole tab away; the button opens checkout in a **new tab**
   instead (`target="_blank"`), same pattern as the "Retry Payment"
   button already used.
4. Click **Complete Payment**, pay in the new tab with the **success**
   test card (`4343 4343 4343 4345`).
5. **Expected:** PayMongo shows its own generic success screen in that
   tab  it does **not** redirect anywhere, so there's nothing more to
   do there. Close it (or leave it) and switch back to your original
   RMS tab, which never left `view.php`.
6. Check ngrok's inspector (`127.0.0.1:4040`)  **Expected:** a POST to
   `/modules/webhooks/paymongo-webhook.php` with a 200 response, event
   `link.payment.paid`.
7. Refresh the RMS tab (`view.php`, or the resident tracker).
   **Expected:** `transac_status` = **Success** (not just "Paid"  that
   distinction matters, PayMongo-paid requests stay `Success` through
   completion, see A6-note below). A `transactions` row now exists with
   the real PayMongo amount and `payment_type` = PayMongo.
8. As `secretary`: try to **Advance to Evaluation** on this request
   *before* doing step 4–7 (i.e. test this on a second, fresh PayMongo
   request you leave unpaid). **Expected:** blocked  "Awaiting payment
   confirmation" shown instead of the advance button, until the webhook
   marks it Success.
9. Once paid (per steps 4–7), advance it through to Completed as in A2.
   **Expected:** the Completed-branch transaction insert is skipped
   (already exists from the webhook)  confirm only **one** `transactions`
   row exists for this request, not two.

**Failure-path variant:** repeat steps 1–4 with the **decline** card
(`4111 1111 1111 1111`).
**Expected:** PayMongo shows a decline screen in the checkout tab 
**no webhook fires at all** (PayMongo Links has no
`link.payment.failed` event; see §4 step 3). Back on the RMS tab,
`transac_status` stays **Pending** (never moves to Failed) and the
button still reads **Complete Payment**, not "Retry Payment"  a
Payment Link stays open and reusable rather than expiring after one
failed attempt, so clicking it again reopens the exact same checkout.

**If the webhook never fires:** check `127.0.0.1:4040` first  no request
at all means ngrok/PayMongo dashboard URL mismatch (re-check §3–4); a
request with a 400 response means signature verification failed (wrong
`PAYMONGO_WEBHOOK_SECRET`, see [`docs/ENV.md` §9](ENV.md#9-troubleshooting)).

---

## Part B  Court Reservation

### B1. Resident books a slot

1. Log in as `juan.delacruz22` → Services → Court Reservation.
2. **Expected:** month calendar, all future days green (open) except any
   already blocked/booked; past days greyed and non-clickable.
3. Click an open day → booking form appears below (date pre-filled).
4. Pick a time range within court hours (05:00–23:00), enter a purpose,
   submit.
5. **Expected:** redirected to My Reservations, new row status
   **Pending**. Recheck the calendar  that day is now **blue** (has a
   Pending request), still clickable (another non-overlapping time slot
   on the same day is still bookable).

### B2. Staff approves it

1. Log in as `secretary` → Court Reservations.
   **Expected:** pending queue shows the request with resident name +
   requested slot; read-only calendar mirrors the resident view's colour
   coding.
2. Approve it.
   **Expected:** status → Approved; on both the staff and resident
   calendars that day is now **red** (Approved reservations lock the day
   red, though it's still clickable for a genuinely non-overlapping time 
   the real conflict check happens on submit, the colour is just a
   heads-up); resident gets a real SMS via Semaphore (if `SEMAPHORE_API_KEY`
   is set in `.env`  check the resident's actual phone if you used a real
   number on that test resident record) and a row is written to `sms_log`
   either way (check via phpMyAdmin). Blank `SEMAPHORE_API_KEY` = row
   written, no real SMS sent  see `includes/sms-helper.php`.
3. `juan.delacruz22` → My Reservations. **Expected:** status Approved.

### B3. Double-booking is refused

1. As `juan.delacruz22` (or a second resident), try to book the **exact same**
   date + start + end time as the request approved in B2.
   **Expected:** refused at submit  "someone already has this slot" /
   equivalent message. This is a DB-level UNIQUE-constraint guard
   (`slot_lock` generated column), not just an app-level check.
2. Try a **different, non-overlapping** time on the same date.
   **Expected:** allowed  submits as a new Pending request.
3. Try a time range that **overlaps** (but isn't identical to) the
   Approved slot from B2  e.g. starts 30 min before it ends.
   **Expected:** refused with a clear "conflicts with an approved
   reservation" message (the overlap check, separate from the exact-match
   unique-key check).

### B4. Staff rejects with reason

1. Submit one more Pending request as a resident.
2. As `secretary`, open it in the queue and **Reject**  try submitting
   with an empty reason first.
   **Expected:** refused, reason is required.
3. Reject with a reason filled in.
   **Expected:** status → Rejected; resident's My Reservations shows the
   rejection reason under the badge; that day's slot is freed (no longer
   holds a red/blue lock  `slot_lock` goes NULL for Rejected rows) 
   confirm by re-checking the calendar shows it bookable again if it was
   the only reservation on that day.

### B5. Blocked dates (staff utility)

1. As `secretary` → Court Reservations → Blocked Dates.
2. Block a future date not yet booked, with a reason (e.g. "Fiesta").
   **Expected:** succeeds; that date turns **red** on both calendars,
   shown as a non-clickable `<div>` (not a link) with the reason as a
   tooltip.
3. As a resident, try to book that blocked date anyway via a crafted POST
   (or just confirm the UI gives no way in).
   **Expected:** server-side rejection even if attempted directly, not
   just a hidden UI.
4. Try blocking a date that already has Pending/Approved reservations on
   it.
   **Expected:** succeeds but with a warning shown (blocking doesn't
   auto-cancel existing bookings).
5. Try blocking a past date, or a date already blocked.
   **Expected:** both refused.
6. Unblock it. **Expected:** date returns to normal (green/blue/red per
   its actual bookings).

### B6. Role gates

- `chairman` → try the Court Reservations URL directly. **Expected:** 403
  (Court Reservations is Secretary-only on the staff side  deliberately
  a different role set from Document Requests, not a bug).
- `bhw` → same. **Expected:** 403.
- Verified-gate: log in as a Pending resident → Services → Court
  Reservation. **Expected:** blocked with a verification message, same
  gate as Document Request (Survey is the only e-service that's *not*
  verified-gated, if you want to cross-check that too while you're here).

### B7. Concurrency (optional  only if you want to re-prove it, not required for a normal pass)

Already verified in prior builds with real parallel processes (3-way race
on identical-slot booking, and a separate 3-way race on staff approving
overlapping requests)  see `docs/PROTOTYPE_STATUS.md` §2 for what was
proven. Not necessary to re-run manually through the UI; B3/B4 above
already exercise the same code paths sequentially, which is enough for a
functional pass.

---

## 7. After testing  cleanup

- [ ] Revert fees via **Document Fee Settings** (admin sidebar) to the
      original schedule (Clearance ₱50 / Indigency ₱0 / Residency ₱50 /
      Barangay ID ₱30)  **don't defend with the bumped test values.**
- [ ] Stop ngrok; set `APP_BASE_URL` back to
      `http://localhost/Barangay-RMS` in `.env`.
- [ ] Optional: delete the test webhook endpoint in the PayMongo dashboard,
      or leave it  it only fires on events from your own test-mode links.
- [ ] Check Revenue Records / court_reservations for test data you don't
      want in the next demo; `court-reservation-module` memory notes the
      DB was restored to empty court tables after the last full pass 
      decide if you want the same here, or reset and re-run `scripts/seed-demo-data.php`
      for a clean baseline (fresh/empty `users` table required  it
      refuses to run otherwise).
