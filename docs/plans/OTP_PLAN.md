# One-Time Code (OTP) Verification: Implementation Plan

**Status:** BUILT (2026-10-04), except the optional fresh code before
Restore (§8a). Code: `includes/otp.php`, `includes/trusted-devices.php`,
`modules/resident/otp.php`, `modules/admin/verify-otp.php`; migration
`scripts/migrations/migrate-otp.php`; test steps in `docs/testing/REGRESSION_CHECKLIST.md`
Part I. Deviations from this plan are noted inline as "Built:".
**Requested by:** the adviser, OTP when residents register and log in.
**Supersedes:** the earlier staff-only authenticator-app 2FA plan (removed; see git history,
written before the system could send email). That approach stays a
possible later upgrade for staff; this plan covers staff with the same
email/SMS codes as residents instead.

## Decisions so far

| Question | Decision |
|---|---|
| Who | **Residents and staff** (all four staff roles). |
| Channel | **Email always first** (the PHPMailer setup from the payment acknowledgements). **SMS (Semaphore) only as a fallback** ("Send by SMS instead") when the email doesn't arrive, saves SMS credits. No per-account "preferred channel". |
| Registration | **Email verification only.** The mobile number is not verified at registration (SMS credits). |
| Every login? | **No, "Remember this device" for 30 days**, residents and staff alike. |
| System Administrator | Gets OTP like all staff, plus the safeguards in section 8a. |
| Demo accounts | The old seeded accounts (`@demo-*.invalid`, could never receive codes) were **deleted 2026-10-04**. New seeds are the user's own plan, and must use reachable emails/numbers. |

## 1. Registration (residents)

Order (changed 2026-11, defense panel, `DEFENSE_FEEDBACK_PLAN.md` A1): **consent → fill in the whole form → Register →
"Confirm your email" page → enter the 6-digit code → account created and sent for staff review.**

- Built: `modules/resident/register.php` validates everything, then keeps the details in the session
  (`$_SESSION['reg_pending']`, password already hashed) and the ID photo in `uploads/id-verification/pending/`, emails the
  code and goes to `register-confirm.php`. The account row is created only when the code is right
  (`includes/resident-registration.php`), saved with `resident_records.email_verified_at`.
- Nothing about an unproven address reaches the database or the Secretary's queue. The one thing stored before the code
  is the ID photo, in a deny-all folder, swept after an hour (`register_pending_sweep()`); the waiting details expire
  after 30 minutes (`REGISTER_PENDING_SECONDS`).
- The confirm page has Resend code (60 s wait), and Start over (`register.php?restart=1`) for a wrong email. A lost
  session means filling the form in again.
- Email only, no SMS at registration (decided 2026-10-04, saves credits).
- Staff verification of the ID afterwards is unchanged.
- *Superseded:* the earlier order was consent, then email and "Send code", then the rest of the form unlocked, so
  nothing was stored for an unproven address. It was reversed on the panel's request.

## 2. Login (residents and staff)

1. Password checked exactly as today (same lockout).
2. Correct password, and (residents) the account is Verified, and this
   browser is **not** a trusted device → send a code, show the code step.
   - Residents: the login modal switches to "Enter the 6-digit code sent
     to m•••@gmail.com" (login.php returns `{ok:true, otp_required:true}`).
   - Staff: `modules/admin/login.php` redirects to a new
     `modules/admin/verify-otp.php` page.
3. Correct code → the real session is created (`create_session()` as today).
   Optional "Remember this device" checkbox on the code step.
4. Pending/Rejected residents get today's messages, no code sent.

Until step 3 the session only holds a pending marker
(`pending_otp_account`, expires in 10 minutes), never `user_id` /
`user_access`, so a half-finished login fails every `require_login()` /
`require_permission()` check.

**Channel at login:** the code always goes to the account's email first.
The code step shows **"Text the code to (masked number) instead"** at once
(2026-10-19), without waiting for the email timeout, and after an SMS it
offers "Email the code instead". The 60-second resend wait is per channel,
so switching is immediate; email and SMS share the same hourly caps
(`OTP_HOURLY_LIMIT`, `OTP_IP_HOURLY_LIMIT`). A new code replaces the
earlier open one. With no mobile number, the Barangay Hall note shows
straight away.

**Existing accounts:** the first successful code login also sets
`email_verified_at`, so no separate "confirm your email" campaign is needed.

## 3. Remember this device

- On opt-in, a random token goes in a `Secure; HttpOnly; SameSite=Lax`
  cookie; only its hash is stored (`trusted_devices`).
- Period: **30 days**, residents and staff (decided 2026-10-04).
- Revoked: on expiry; by the person ("Sign out of remembered devices" in
  My Profile / a staff equivalent); by the System Administrator for staff
  (Staff Accounts, next to the account); by the Secretary for a resident
  (Resident Records), e.g. a lost phone.
- The password is still required on a trusted device, only the code is skipped.

## 4. Code rules (registration and login)

- 6 digits, `random_int()`; only a hash stored, never logged.
- Expires in 10 minutes; 5 wrong tries kill it; a new code replaces the old.
- Resend: once per 60 s; at most 5 codes per destination and per IP per
  hour (stops inbox/SMS flooding, and caps SMS cost).
- Wrong codes count toward the existing `login_attempts` lockout.
- Sent immediately (not via the email_log queue, the person is waiting);
  a send failure shows "couldn't send the code, try again / use the other
  channel".
- Message: the code, its purpose ("to finish registering" / "to log in"),
  the 10-minute limit, and "Never share this code. If you didn't request
  it, ignore this message." SMS kept to one segment (≤160 chars).

## 5. SMS specifics (fallback only)

- Uses `includes/sms-helper.php`'s Semaphore setup. Semaphore also has a
  dedicated OTP endpoint with priority routing, check it during the build
  (not confirmed yet) rather than the regular messages endpoint.
- OTP texts must **not** be written to `sms_log` with the code in them;
  log "OTP sent" without the code, or skip the log.
- Costs money per message (check current Semaphore pricing), one reason
  email stays the default.
- Contact numbers aren't unique today; codes go to the account's own
  number, so that's fine for login, but it matters if SMS ever becomes a
  way to *look up* an account (it won't, in this plan).

## 6. Schema changes (not in the approved data dictionary: confirm with adviser)

- **`otp_codes`**: purpose (`register` | `login`), `user_id` NULL FK,
  `resident_id` NULL FK, channel, destination (for registration, before
  an account exists), `code_hash`, attempts, `expires_at`, `consumed_at`,
  IP, `date_added`. New retention rule: deleted after 1 day.
- **`trusted_devices`**: `user_id` NULL FK / `resident_id` NULL FK,
  `token_hash`, label (browser/OS, for the "remembered devices" list),
  `expires_at`, `last_used_at`, `date_added`. Deleted on expiry.
- **`resident_records`**: `email_verified_at`.
- **`users`**: `email_verified_at`.
  (No `otp_channel` / `contact_verified_at`: SMS is only a fallback and
  numbers aren't verified at registration.)

## 7. Audit and logging

- Staff events go to the Audit Trail via `log_activity()` (action only, no
  codes/PII): "OTP sent", "OTP verified", "Failed OTP attempt",
  "Remembered devices cleared for user #id".
- Residents can't write `user_logs` (its FK points at staff `users`, the
  existing limitation); resident OTP events go to `error_log` like resident
  logins do today. Staff actions *on* a resident (clearing their devices)
  are logged normally.

## 8. Safety switches and recovery

- `.env` **`OTP_ENABLED`** (blank = on), like `DATA_RETENTION_ENABLED`:
  an emergency off-switch if mail/SMS fails on defense day. Deliberately
  not an admin-page toggle.
- Lost access to the email/number: residents → barangay hall, Secretary
  corrects it in Resident Records (cleared `*_verified_at`, devices
  revoked); staff → System Administrator in Staff Accounts.
- System Administrator locked out → `scripts/setup/create-admin.php` (CLI) or a
  new CLI option to reset an account's channel.
- Log-only mail mode (`MAIL_HOST` blank) writes codes to
  `uploads/mail-preview/`, usable for local testing only.

## 8a. The System Administrator

Gets OTP like every staff account. Two extra issues:

1. **The Administrator can get around OTP for other staff.** Staff Accounts
   lets the Administrator change any staff member's email, contact number
   and password, so they could redirect, e.g., the Chairman's codes to
   themselves and log in as the Chairman, undoing the "Administrator is
   IT-only, no resident data" revision (2026-09). Safeguards:
   - Changing a staff member's email, number or password emails the
     **old** address: "Your login details were changed by the System
     Administrator. Contact the Barangay Chairman if this wasn't you."
   - The same change revokes that account's remembered devices and
     clears `email_verified_at`.
   - Clear Audit Trail entries ("Changed login email of user #2"), which
     the Chairman reviews.
2. **Recovering the Administrator.** Nobody in the app is above them, so
   it goes through the server: `scripts/setup/create-admin.php` or a new CLI
   option to reset an account's email, documented in the deployment guide.

**Optional, for the adviser:** require a fresh code before Backup &
Restore's Restore (it replaces the whole database), even on a remembered
device. Not built by default.

## 8b. User experience

- **Registration:** the code is asked on its own page, `register-confirm.php`, right after the form is
  submitted (see section 1).
- **Wording:** the code step is always **"Confirm your email"**, never
  "verify": "verification" already means staff reviewing the ID, and residents shouldn't think they're approved.
- **Code box:** one input, `inputmode="numeric"`,
  `autocomplete="one-time-code"` (phones offer to auto-fill from the
  message), paste allowed, auto-submits at 6 digits. Shows the masked
  destination ("sent to m•••@gmail.com") and a resend countdown.
- **Email:** the subject carries the code ("482913 is your Barangay
  Balibago, Lian verification code") so it can be read from the phone
  notification; sender "Barangay Balibago Lian". The screen says "Check your Spam or Promotions
  folder."
- **Remember this device:** unchecked by default, with "Don't tick this
  on a shared or public computer."
- **Dead end:** no email and no contact number on file → "Still no code?
  Visit the Barangay Hall to update your email."
- **Errors:** specific and recoverable: "That code is incorrect, 3 tries
  left", "This code expired. [Send a new one]", "Too many codes
  requested. Try again in 12 minutes."
- **Defense day:** remember the demo laptop beforehand; show one live
  code login; `OTP_ENABLED=0` as the last resort.
- Not planned (adviser can ask): a "new login to your account" email; a
  Tagalog line in the code message.

## 9. Build order

1. Migration (`scripts/migrations/migrate-otp.php`) + schema doc.
2. `includes/otp.php`: issue / verify / rate limits / send via email or SMS.
3. `includes/trusted-devices.php`: issue / check / revoke.
4. Resident login (modal step) + resident registration (email step).
5. Staff login (`verify-otp.php`).
6. Remembered-devices list + "sign out of remembered devices" (resident
   profile, staff equivalent); revoke actions in Staff Accounts / Resident
   Records; the section 8a old-address notice on staff login-detail changes.
7. Retention rules, Privacy Policy text, `.env.example`, deployment guide,
   README, `docs/testing/REGRESSION_CHECKLIST.md` section.

## Open questions

None for the build. Decided 2026-10-04: section 8a safeguards are built;
the fresh code before Restore stays an adviser option, not built.
