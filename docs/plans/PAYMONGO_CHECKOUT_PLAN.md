# PayMongo checkout methods plan (DRAFT, not approved)

Status: draft for review. Nothing in code has changed.
Not in the approved proposal (it names PayMongo, not Links vs Checkout Sessions): confirm with the adviser.

## 1. Problem

Other groups show card and e-wallet checkout in test mode. Ours sends a Payment Link
(`create_payment_link()`, `POST /v1/links`) with only `amount`, `description`, `remarks`, so the
hosted page offers only the methods the PayMongo account has enabled. We have not yet confirmed
what that page shows for our test account.

## 2. Step 0: observe before changing (no code)

1. Set a fee of at least 100 pesos (Fees page; the Links API minimum is `PAYMONGO_MIN_AMOUNT_CENTAVOS`).
2. Run one online document request and one court reservation to the PayMongo page with test keys.
3. Record which methods appear (card, GCash, Maya, GrabPay, QR Ph, banks).
4. If cards and e-wallets already show: stop here, no code change. Only a dashboard step is left
   (Developers, Payment Methods, enable for test mode).
5. If they do not show and the dashboard cannot enable them: continue to section 3.

## 3. Proposed change: Checkout Sessions with an explicit method list

| Item | Now (Links) | Proposed (Checkout Sessions) |
|---|---|---|
| Create call | `POST /v1/links` | `POST /v1/checkout_sessions` |
| Methods | Account defaults | `payment_method_types`: `card`, `gcash`, `paymaya`, `grab_pay` (QR Ph and banks only if enabled) |
| Paid event | `link.payment.paid` | `checkout_session.payment.paid` (keep `payment.paid`) |
| Failed event | none | `payment.failed` |
| Lifetime | reusable until paid | expires; "Complete Payment" must create a new session |
| Our reference | link `remarks` | session `reference_number` plus `metadata` (ref_code, kind) |

Line items: one item, amount in centavos, `currency` PHP, name from the document/court description.
Success and cancel URLs: back to the tracker / my-reservations page.

### Files likely touched

- `includes/paymongo-helper.php`: add `create_checkout_session()`; keep `create_payment_link()` until cutover; add the new event names; amount and id extraction for the session shape.
- `modules/webhooks/paymongo-webhook.php`: accept `checkout_session.payment.paid` and `payment.failed`; match by stored session id, falling back to `reference_number` / metadata (the current 6-char ref_code regex fallback stays).
- `modules/resident/document-request/controller.php` (line ~187) and `modules/resident/court-reservation/controller.php` (line ~202): call the new function.
- "Complete Payment" retry path in the tracker and my-reservations: create a fresh session when the stored one is expired or unknown.
- `.env.example` and `docs/guides/ENV.md` §4: no new setting expected. A `PAYMONGO_METHODS` list is optional; blank = the default four.
- `docs/MODULE_SPEC.md`, `README.md`, regression checklist (payment rows): update wording from "payment link" to "checkout".

### Database

No new tables. Reuse `paymongo_link_id` and `paymongo_checkout_url` for the session id and URL
(`cs_...` fits). Flag for the adviser: the column names then say "link" but hold a session; a rename
is optional and would be a migration on `document_request` and `court_reservations`.

## 4. Risks and open decisions

1. Session expiry: unpaid sessions expire. Decide the retry behavior (new session on "Complete Payment") and confirm the court slot lock outlives a session, since the reservation row is inserted before payment.
2. Double payment: an old session could still be paid after a new one is created. Webhook already guards on one `transactions` row per request; add a check for the court path and log the duplicate.
3. Amount check: keep `paymongo_audit_amount_mismatch()` on the new payload shape.
4. Webhook registration: add the new events in the PayMongo dashboard for both local (ngrok) and deployed URLs.
5. Method availability is account-level. Live mode needs activation per method, so the defense stays on test mode.
6. Minimum amount: Checkout Sessions may allow different minimums than Links; verify against the API reference before relaxing `PAYMONGO_MIN_AMOUNT_CENTAVOS`.
7. Keep Links as a fallback behind one switch until the new flow passes testing.

## 5. Phases

1. Observe (section 2). Decision point: stop or continue.
2. Helper: `create_checkout_session()`, event and payload parsing, unit-style checks with sample payloads.
3. Webhook: new events, matching, idempotency, failed event.
4. Wire document requests, then court reservations, including the retry path.
5. Test in test mode: card success and failure, GCash, Maya, GrabPay, cancel, expiry, repeated webhook delivery, mismatched amount. Add rows to `docs/testing/REGRESSION_CHECKLIST.md`.
6. Docs: MODULE_SPEC, README, ENV guide; adviser sign-off noted here.

## 6. Adviser sign-off

- [ ] Links to Checkout Sessions change accepted
- [ ] Column naming left as is or renamed
