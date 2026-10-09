# Two-Factor Authentication (2FA)  Implementation Plan

**Status:** SUPERSEDED (2026-10-04) by `docs/plans/OTP_PLAN.md`, which covers
staff with email/SMS codes. Kept as a possible later upgrade for staff
(authenticator app). Planning only  nothing in this doc is built yet. Flagging per
CLAUDE.md's "confirm schema deviations with the adviser" convention: the
two new tables/columns below are **not in the original data dictionary**.

## Scope decision

**Staff logins only** (`modules/admin/login.php`  System Administrator,
Chairman, Secretary, BHW). The resident portal is out of scope: residents
already re-prove identity per-transaction (gov-ID at registration, GPS
distance flag), and adding a second factor to a public self-service portal
used by the whole barangay is a much bigger UX/support burden for a
capstone demo than securing four fixed staff accounts.

**Method: TOTP** (RFC 6238  Google Authenticator / Authy / Microsoft
Authenticator, any compatible app), not SMS or email OTP. Reasoning
(carried over from the earlier discussion):
- No new server infrastructure. SMS today is `includes/sms-helper.php`'s
  `sms_log` **stub** (no paid gateway wired up); email has no mailer at
  all (`includes/helpers.php` only has `is_valid_email()` for format
  validation). TOTP needs neither  it's math (HMAC-SHA1 over a shared
  secret + the current 30-second time step), computable entirely in PHP
  with no external call at login time.
- No Composer package needed  CLAUDE.md rules out a Composer-heavy
  stack; TOTP is short enough (~40 lines) to hand-roll as a plain
  `includes/totp-helper.php`, same pattern as `paymongo-helper.php` /
  `sms-helper.php`.
- Works during the live defense even if the venue's wifi/mail delivery is
  flaky  the code is generated locally on the phone, nothing round-trips
  through us at verify time.
- Tradeoff: each of the 4 staff members does a one-time QR-scan enrollment
  step. Fine for a small, fixed staff roster; would not scale to
  self-service residents.

## Schema changes (flag for adviser sign-off)

Two additions to `docs/DATABASE_SCHEMA.sql`, same "proposed addition" flag
style as `households` / `survey_submissions` / `login_attempts`.

**1. Columns on `users`:**

```sql
ALTER TABLE users
  ADD COLUMN twofa_secret     VARCHAR(64)  NULL     COMMENT 'Base32 TOTP shared secret, NULL until enrolled',
  ADD COLUMN twofa_enabled    TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN twofa_enrolled_at DATETIME    NULL;
```

`twofa_secret` is a shared secret, not a password  it doesn't get
`password_hash()`'d (the server must be able to recompute the same code
the app shows), but it's exactly as sensitive as a password, so it never
appears in a log, an error message, or `user_logs.description`.

**2. New table `user_backup_codes`** (single-use recovery codes, shown
once at enrollment, for the "phone was reset/lost" case):

```sql
CREATE TABLE user_backup_codes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  code_hash VARCHAR(255) NOT NULL,   -- password_hash(), same as users.password
  used_at DATETIME NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_backup_codes_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
```

10 codes generated at enrollment (and on any "regenerate" action),
each usable exactly once (`used_at` set on consumption). Follows the
`login_attempts` precedent (Phase 11) of a small security-only table that
isn't part of the original ERD.

Migration script: `scripts/migrations/migrate-2fa.php` (dry-run by default,
`--apply` to run), idempotent via `column_exists()` / `SHOW TABLES LIKE`
checks  same shape as `scripts/migrations/migrate-notification-preferences.php`.

## New helper: `includes/totp-helper.php`

Mirrors the existing `*-helper.php` files (`paymongo-helper.php`,
`sms-helper.php`). No external dependency.

- `totp_generate_secret(): string`  20 random bytes, Base32-encoded.
- `totp_provisioning_uri(string $secret, string $label): string` 
  builds the `otpauth://totp/...` URI the authenticator app scans.
  Label = `Barangay Balibago, Lian RMS:{username}`.
- `totp_current_code(string $secret, ?int $timestamp = null): string` 
  the RFC 6238 algorithm itself (HMAC-SHA1 of the 30-second time step,
  dynamic truncation, 6 digits). Used internally by verify, and by a
  CLI test script during development.
- `totp_verify(string $secret, string $code): bool`  checks the
  submitted code against the current step **and the one step before/after**
  (±30s clock-drift tolerance, standard practice), constant-time
  comparison (`hash_equals()`), and enforces that a given code cannot be
  replayed within its own validity window (see rate-limit note below).

**QR rendering:** no network call at enrollment time either  vendor a
small single-file vanilla-JS QR generator (e.g. the public-domain
`qrcode.js`, ~30 KB) into `assets/js/vendor/qrcode.min.js` and render the
`otpauth://` URI to a `<canvas>` client-side. Matches the "no
framework/bundler" rule and means enrollment works even if the deployment
box has no outbound internet (no dependency on a Google Charts–style QR
API).

## Login flow change

`modules/admin/login.php` currently calls `create_session()` immediately
after `verify_password()` succeeds. That becomes two steps:

1. **Password check succeeds, `users.twofa_enabled = 1`:** do **not**
   call `create_session()` yet. Set a short-lived, narrowly-scoped
   pending-auth marker (`$_SESSION['pending_2fa_user_id']`,
   `$_SESSION['pending_2fa_since']`)  deliberately *not* the real
   `user_id`/`user_access` session keys, so a request that only got past
   step 1 still fails every `require_role()` / `require_permission()`
   check. Redirect to a new `modules/admin/verify-2fa.php`.
2. **`verify-2fa.php`:** prompts for the 6-digit app code (or a backup
   code). On success: consume the pending marker, call `create_session()`
   exactly as today, `log_activity($user_id, '2FA verified')`. On
   failure: same generic-error + rate-limit treatment as password
   failures  reuse the `login_attempts` throttle keyed on
   `"2fa:{username}"` + IP so this can't be brute-forced either (a 6-digit
   TOTP code is only ~1,000,000 possibilities; without a limiter that's
   crackable in minutes). Pending marker expires after a short TTL (e.g.
   3 minutes) so an abandoned login can't be resumed later.
3. **Password check succeeds, `twofa_enabled = 0`:** unchanged  logs in
   immediately, exactly as today.

**Enrollment enforcement:** first login after 2FA is turned on for a role
redirects to `modules/admin/setup-2fa.php` (forced) instead of
`admin_landing_url()`, same pending-marker mechanism, until the account
has a `twofa_secret` on file. No standing staff profile page exists yet
to hang this off, so this is its own small module
(`modules/admin/setup-2fa.php` + `verify-2fa.php`, no controller.php
needed  two isolated forms, not a CRUD list).

## Administration

- **Who can turn 2FA on/off globally, and reset a locked-out user:** the
  System Administrator, via System Users (2.8.1)  fits the existing
  "Admin = IT role, manages System Users" scope from the 2026-09 RBAC
  revision, and needs no new `require_role()` exception. Add a
  **"Reset 2FA"** row-action next to each staff user (clears
  `twofa_secret`/`twofa_enabled`/backup codes, forces re-enrollment on
  next login) for the lost-phone case. Logged to `user_logs` via
  `log_activity()` exactly like every other System Users action, visible
  on the Audit Trail report.
- Whether enrollment is **mandatory for every staff role** or a per-role
  toggle is a scope question for the adviser (see below)  the plan above
  supports either (a `twofa_enabled` flag per user makes it trivial to
  phase in role-by-role, e.g. Admin + Chairman first).

## Audit Trail entries (via existing `log_activity()`, no new helper)

Following the existing `audit-log-message-format` convention  action +
record id only, no PII:

- `"Enabled 2FA"` / `"Disabled 2FA"` (self-service)
- `"2FA verified"` (successful login step 2)
- `"Failed 2FA attempt"` (wrong code  mirrors "Failed login attempt")
- `"Reset 2FA for user #{id}"` (Admin action against another account)
- `"Regenerated backup codes"`

## Open questions for the adviser

1. **Mandatory for all four roles, or optional/self-service opt-in?**
   Mandatory is the stronger RA 10173 posture (least-privilege accounts
   guarding resident PII should all be behind 2FA) but adds friction to
   every demo login  worth flagging explicitly before defense.
2. **Recovery path if both the phone and backup codes are lost:** the
   plan above relies on the System Administrator's "Reset 2FA" action.
   Confirm that's acceptable versus, e.g., requiring two staff members to
   co-sign a reset.
3. Confirm the two schema additions (`users` columns +
   `user_backup_codes`) are fine to add to `docs/DATABASE_SCHEMA.sql` as
   another "proposed addition" alongside `households` /
   `survey_submissions` / `login_attempts`.

## Build order (once approved)

1. `scripts/migrations/migrate-2fa.php` + schema doc update.
2. `includes/totp-helper.php` (+ a CLI smoke-test script, no framework
   needed  TOTP has known-answer test vectors in RFC 6238 to check
   against).
3. Vendor the QR JS lib into `assets/js/vendor/`.
4. `modules/admin/setup-2fa.php` (enrollment: generate secret, show QR +
   manual key, confirm with one code, show backup codes once).
5. `modules/admin/verify-2fa.php` (login step 2) + the pending-marker
   change in `modules/admin/login.php` + `includes/auth-helpers.php`
   (new `login_2fa_is_locked_out()` etc., reusing the `login_attempts`
   shape).
6. "Reset 2FA" row-action on System Users (2.8.1).
7. Regression pass: add a 2FA section to `docs/testing/REGRESSION_CHECKLIST.md`
   (enroll, login with correct code, login with stale/wrong code, backup
   code consumption, admin reset, lockout after N failed codes).
