# PayMongo checkout: E-Wallet and Credit/Debit Card

Defense panel items **G8** (E-Wallet and Credit/Debit Card at PayMongo checkout) and the data half of **M1** (Revenue shows the real payment method). Decisions made 2026-11-08:

1. Switch from the Links API to **Checkout Sessions**.
2. Record e-wallets as one group, **E-Wallet** (GCash, Maya, GrabPay); cards as **Credit/Debit Card**.
3. GrabPay is offered as well.

## Verified in test mode (2026-11-08)

- `POST /v1/checkout_sessions` with `payment_method_types: ["gcash","paymaya","grab_pay","card"]` is accepted on this account; the response echoes all four.
- Amounts of ₱1, ₱20, ₱30 and ₱100 were all accepted, so the old ₱100 Links floor is gone. `PAYMONGO_MIN_AMOUNT_CENTAVOS` is now ₱20 (a cautious floor: re-check it in live mode).
- The paid event is `checkout_session.payment.paid`; the method is at `payments[].attributes.source.type`, the order reference at `reference_number`.

## What changed

| Area | Change |
|---|---|
| `includes/paymongo-helper.php` | `create_checkout_session()` replaces `create_payment_link()`; `PAYMONGO_METHODS`; `paymongo_paid_payment()`, `paymongo_method_type_name()` |
| Resident document-request and court-reservation controllers | Create a session with return URLs back to the request or reservation; the session id is stored in the existing `paymongo_link_id` column, the URL in `paymongo_checkout_url` (no schema change) |
| `modules/webhooks/paymongo-webhook.php` | Handles `checkout_session.payment.paid` as well as `link.payment.paid` (links made before the switch still settle); reads amount and method from the paid payment; records `E-Wallet` or `Credit/Debit Card`; also sets `document_request.payment_type` |
| `payment_type` | New row `Credit/Debit Card` (`migrate-payment-methods.php`, schema seed). `E-Wallet` already existed (it is also a counter option, so the walk-in list still offers it; the card is hidden there). Old payments keep `PayMongo` |
| Lookups that meant "paid through PayMongo" | `online_payment_type_names()` plus a `paymongo_link_id IS NOT NULL` check, so a counter E-Wallet payment is never treated as online |

## Open items

- **Manual test needed** (MySQL was not running in the build session): the regression checklist entry "PayMongo checkout (G8)". Includes a duplicate webhook delivery.
- The webhook endpoint must also subscribe to `checkout_session.payment.paid` in the PayMongo dashboard.
- A checkout session may expire sooner than a payment link did. A court hold is swept by `court_expire_stale_pending_payments()` and a late payment is handled; for a document request whose session has lapsed, a "start a new checkout" action may be needed (not built, add if testing shows it).
- Revenue M1 (renaming the column and showing the method there) is the next step and now has the data it needs.
- Paper: the PayMongo section still describes payment links. Run `/paper-sync`.
