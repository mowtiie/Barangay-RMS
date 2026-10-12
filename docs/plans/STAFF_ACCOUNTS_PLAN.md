# Staff Accounts (formerly System Users): Hardening Plan

**Status:** Phases 1a and 1b BUILT (2026-10-12): the last-administrator guard and the Chairman
notices (`includes/staff-accounts.php`, `modules/admin/users/`). Phase 2 was BUILT DIFFERENTLY after
the first version: the administrator sets a **temporary password** (as most offices do) and the person
must replace it at first login. That screen (`modules/admin/first-login.php`, gate in
`require_login()`) also shows a **staff responsibilities notice** once, again whenever
`STAFF_NOTICE_VERSION` goes up. The emailed setup link was removed; a staff "Forgot your password?"
code reset remains (`modules/admin/forgot-password.php`). Columns added to `users`:
`must_change_password`, `notice_version`, `notice_acknowledged_at` (`migrate-staff-notice.php`; not in the
approved data dictionary, confirm with the adviser). Still open: 1c (rename), Phase 3 (Chairman approval,
adviser sign-off needed) and Phase 4 (policy; the notice wording is a start).
**Module:** 2.8.1 Staff Accounts (`modules/admin/users/`). Today only the System Administrator
can use it (`require_role([ROLE_ADMIN])`).
**Why now:** a review of the module on 2026-10-12 against how industry and government
offices manage privileged accounts found four gaps (section 1). They matter because the
adviser's 2026-09 revision made the Administrator an IT role that must not see resident data.
**Related:** `docs/plans/OTP_PLAN.md` (staff already log in with an emailed code),
`includes/account-recovery.php`, `includes/mail-helper.php`, the Audit Trail report.

## 1. What is wrong today

| # | Gap | Where it shows |
|---|---|---|
| G1 | **The Administrator can create a Chairman or Secretary account, set its password and log in as that person.** That sidesteps "the Administrator cannot see resident data". The Audit Trail records the creation, but nothing prevents or flags it. | `users/controller.php` `handle_add()`; the role drop-down lists every role |
| G2 | **No limit or approval when creating another System Administrator.** | same |
| G3 | **No guard against losing the last administrator.** You cannot archive yourself, but you can change your own role, and you can archive the only other admin. | `handle_edit()`, `handle_archive()` |
| G4 | **The admin knows every initial password and nothing forces a change at first login.** | `handle_add()`, `handle_edit()` |
| G5 | **Naming (done 2026-10-13).** "System Users" suggested every user of the system. The module manages only staff accounts; residents have their own. | menu label and page titles |

## 2. Principles (the industry pattern, scaled to a barangay)

1. **Separation of duties (maker-checker):** whoever creates a privileged account must not be the one who approves it.
2. **The admin never learns a user's password:** the user sets it, by a one-time code or link.
3. **No admin lockout:** the system must always keep at least one active administrator, and ideally two named ones.
4. **Every change is visible to someone who is not an admin:** the Chairman is told, and the Audit Trail keeps the record.
5. **Disable, never delete:** accounts are archived, as today.

## 3. Decisions to confirm

| Question | Proposed answer |
|---|---|
| Who approves new privileged accounts? | The **Chairman**. Roles needing approval: System Administrator, Barangay Chairman, Barangay Secretary. Barangay Health Worker accounts do not (low risk), but the Chairman is still told. |
| How many administrators? | **At most two, named, designated in writing by the Chairman** (a primary and a backup). Enforced by the policy (Phase 4). The system warns above two and does not block, so the backup is never refused. |
| How does a new user get a password? | An emailed one-time code sets it (Phase 2). The admin never sees it. |
| Who approves the very first Chairman account? | The bootstrap script (`scripts/setup/`), run by the developer or administrator at install, the same way `create-admin.php` is today. |
| Menu label | **Staff Accounts** (module number 2.8.1 stays). Needs the adviser's nod because the approved spec says "System Users"; renamed in code and docs 2026-10-13. |

## 4. Phase 1: safeguards that need no new tables

Small, safe, can ship alone.

**1a. Last-administrator guard** (`modules/admin/users/controller.php`, `form.php`)
- The role field is read-only when you edit **your own** account; the server also rejects a change.
- Refuse to archive or demote an account if it is the **last active** System Administrator. Applies to single archive, bulk archive (the existing skip callback) and edit.
- Show a short reason in the flash message.

**1b. Notify the Chairman of every staff-account change**
- On add, role change, archive, and "sign out remembered devices", email every active Chairman account: who did it (admin's name), what, which account (name and role), when.
- Use the same email outbox as the payment acknowledgements (`email_log`, sent by the cron or the next page load) so a mail failure never blocks the admin's action.
- No personal data beyond the staff member's name and role; same "record number only" rule as the audit log for the log line itself.

**1c. Rename the label to Staff Accounts** (menu, page titles, the paper). Only after the adviser agrees.

## 5. Phase 2: the admin no longer knows passwords

No new table is expected; the one-time-code table already supports staff accounts (`includes/otp.php`).

**2a. Staff "set or forgot password" by emailed code**
- A staff login page link "Forgot or first-time password": enter username or email, receive a 6-digit code (answered the same for known and unknown accounts), then set a new password.
- Built from the resident flow in `includes/account-recovery.php` (same lockout counting, same wording, sign out remembered devices after a change, notice to the old email).
- Today the admin resets staff passwords by editing the account; that stays as an emergency path but is logged and notified (1b).

**2b. Creating an account**
- The admin form drops the password fields. The account is created with a random unusable hash and a one-time code is emailed to the new user so they set their own password.
- Until they do, the account cannot log in.

**2c. Admin password reset** becomes "send a reset code to the user's email" instead of typing a new password.

## 6. Phase 3: Chairman approval (needs the adviser)

**Schema (not in the approved data dictionary, confirm with adviser)**
- `users.account_status VARCHAR(10) NOT NULL DEFAULT 'Active'` (`Active` or `Pending`)
- `users.approved_by INT NULL` (FK users), `users.approved_at DATETIME NULL`
- Migration `scripts/migrations/migrate-staff-approval.php` (dry run by default, existing accounts become Active).

**Behaviour**
- Creating, or changing the role **to** System Administrator, Chairman or Secretary makes the account (or change) **Pending**. A Pending account cannot log in; the existing session revalidation (`SESSION_REVALIDATE_SECONDS`) already signs out archived accounts and can do the same.
- A new permission `staff_accounts.approve`, default **Chairman only**. The Chairman sees a "Waiting for approval" list on Staff Accounts, with approve or reject and a required reason when rejecting.
- The admin cannot approve their own request. A Chairman cannot approve their own account either (bootstrap script covers the first one).
- The staff notification bell gets one more queue: "Staff accounts waiting for approval" (Chairman).
- Every request, approval and rejection is logged by record number.
- The Chairman gets an email for each request (1b already sends the notice).

**Edge cases to settle**
- A pending role change on an existing account: keep the old role until approved.
- The only Chairman is unavailable: the policy (Phase 4) names an emergency path, which is the bootstrap script run with the adviser's knowledge.

## 7. Phase 4: policy and paper (no code)

- **Staff Account Policy**, one page, signed by the Chairman (outline in section 10).
- **Designation form:** name, role, start date, signature, one per new staff account.
- **Quarterly access review:** the Chairman prints the active staff list (role, created by, last login) and signs that each is still needed. A read-only "Staff accounts" printout for the Chairman may be added to the Reports menu.
- Add the policy to the handover note, the Demo Guide (Chapter 5) and `docs/guides/BEFORE_DEFENSE_CHECKLIST.md`.
- Mention in the paper: separation of duties, maker-checker, no shared accounts, disable not delete.

## 8. Testing

- Admin cannot change their own role, cannot archive or demote the last active admin (single, bulk, edit); can when a second admin exists.
- Chairman receives an email for add, role change, archive and device sign-out; admin's action still succeeds when mail is down.
- New account cannot log in until its owner sets a password by code; wrong or expired codes are refused; the admin's screen never shows a password.
- Phase 3: Pending accounts cannot log in; admin cannot approve their own request; Chairman approves; rejection needs a reason; the audit log shows each step; the Secretary and BHW get 403 on the approve list.
- Add the steps to `docs/testing/REGRESSION_CHECKLIST.md` (Staff Accounts section) and the Demo Guide.
- Regression: existing logins, OTP, remembered devices and the Role Permissions matrix still work.

## 9. For the adviser (sign-off list)

1. Rename "System Users" to "Staff Accounts" (module number unchanged; already renamed in code and docs, 2026-10-13).
2. Chairman approval for creating or promoting Administrator, Chairman and Secretary accounts, and the three new columns on `users`.
3. Staff set their own passwords by emailed code; the Administrator does not know them.
4. At most two named administrators, designated in writing by the Chairman.
5. The Chairman is emailed on every staff-account change.
6. Confirm this still fits "the Administrator is an IT role only" (the written proposal still says full access).

## 10. Staff Account Policy (outline for Phase 4)

1. Each staff account belongs to one named person. No shared accounts.
2. The Chairman authorises every new account in writing before it is created.
3. Roles follow the approved role table; nobody holds a higher role than the job needs.
4. At most two System Administrators, named by the Chairman; the backup keeps their credentials sealed with the Chairman.
5. Passwords are set by the owner, never by the administrator, and are never written down or shared.
6. Accounts of people who leave or change role are archived the same day.
7. The Chairman reviews the Audit Trail monthly and signs the active staff list every quarter.
8. Emergency access is through the developer or the second administrator, recorded in the log.

## 11. Build order and effort

| Phase | What | Size | Needs sign-off |
|---|---|---|---|
| 1a | Last-admin guard | small | no |
| 1b | Chairman email notices | small | no |
| 2 | Staff set password by code; admin no longer types passwords | medium | recommended |
| 1c | Rename to Staff Accounts | trivial | yes |
| 3 | Chairman approval, 3 columns, approve list, bell | medium to large | **yes** |
| 4 | Policy, form, review checklist, paper text | writing only | no |

Docs to update when built: `CLAUDE.md` (roles and module map), `docs/MODULE_SPEC.md` 2.8.1,
`README.md`, `docs/DATABASE_SCHEMA.sql`, `docs/guides/BEFORE_DEFENSE_CHECKLIST.md`.
