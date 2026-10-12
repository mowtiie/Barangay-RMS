# Build Roadmap & Model Guide

Status: every phase below is built (see `MODULE_SPEC.md` and `plans/` for the later revisions).
How the work was run in Claude Code, phase by phase, without burning tokens on the wrong model.

## How model switching works (so the table below makes sense)
- `/model` mid-session switches instantly and keeps your conversation 
  `/model sonnet`, `/model opus`, `/model haiku`, or a full ID like
  `/model claude-sonnet-5-5`.
- `/model opusplan` is a hybrid: **Opus plans, Sonnet executes**, very
  good fit for "design this module" → "now build it" pairs.
- Switching models **invalidates the prompt cache**, so the next turn
  re-reads your whole context at full price. Switch at phase
  boundaries, not mid-task.
- Subagents (see `.claude/agents/`) each pin their own `model:` field
  in frontmatter (`sonnet`, `opus`, `haiku`, `inherit`, or a full ID),
  so you don't have to remember to flip `/model` for routine delegated
  work, the agent brings its own model with it.
- Default assumption below: **Sonnet is the workhorse.** Only step up
  to Opus for genuinely hard reasoning (security review, tricky
  concurrency/scheduling bugs), and step down to Haiku for mechanical,
  repetitive, low-ambiguity work.

## Before Phase 0
Drop `CLAUDE.md`, `docs/`, and `.claude/` (from this bundle) into the
project root, `git init`, then open the folder in Claude Code.

---

### Phase 0: Environment & scaffolding
**Build:** XAMPP folder layout, `/config/db.php` (PDO connection),
`.env` + loader, `.gitignore`, session bootstrap, base `.htaccess`.
**Model:** `/model haiku`, boilerplate, low ambiguity.
**Agent:** none (main session).

### Phase 1: Database implementation
**Build:** Run `docs/DATABASE_SCHEMA.sql` in phpMyAdmin; sanity-check
FKs; confirm the two proposed tables (`households`,
`survey_submissions`) with your adviser if needed.
**Model:** `/model sonnet` (schema correctness matters). Use
`/model opusplan` if you want Opus to double-check relationships first.
**Agent:** `db-architect`.

### Phase 2: Authentication & RBAC core
**Build:** Login/logout, session handling, `password_hash()`, a
role-guard helper used by every protected page, CSRF token helper.
**Model:** `/model sonnet`, security-sensitive, worth the reasoning.
**Agent:** `backend-dev`.

### Phase 3: Core admin CRUD modules
**Build, in order:** Resident Records (build this one carefully, it's
the reference pattern) → Officials & Staff → Household Records →
Blotter Records.
**Model:** `/model sonnet` for Resident Records (establishes the
pattern). Switch to `/model haiku` for the next three once the pattern
is set, tell Claude explicitly "follow the exact same
controller/view/query pattern as Resident Records."
**Agent:** `backend-dev` + `frontend-ui` for forms/tables.

### Phase 4: Utilities: Staff Accounts, activity logging, Backup/Restore
**Build:** Admin user management with `user_access`; a single shared
`log_activity()` helper wired into every mutating action from Phases
2-3 retroactively (surfaced through the Audit Trail report in Phase 5,
not a separate Utilities viewer, see the 2026-09 revision note in
`docs/MODULE_SPEC.md`); `mysqldump`/phpMyAdmin export trigger + restore,
logged to `backup_logs`.
**Model:** `/model sonnet` for the logging helper (cross-cutting,
easy to get subtly wrong) and the restore path; `/model haiku` for the
export wrapper script itself.
**Agent:** `backend-dev`.

### Phase 5: Document Request (staff side), Revenue, Reports
**Build:** Secretary-side request review/approve/release + QR
generation and its verification page; Revenue Records reading from
`transactions`; the six report types with filters + print view.
**Model:** `/model sonnet` for QR verification and report filtering
logic; `/model haiku` once the first report template exists, to churn
out the remaining five.
**Agent:** `backend-dev`, `frontend-ui`.

### Phase 6: Residents Portal shell & registration
**Build:** Home/Services/About/Announcements pages; registration flow
with GPS check + government-ID upload + admin verification queue.
**Model:** `/model sonnet`, file-upload validation and geolocation
have real edge cases.
**Agent:** `backend-dev`, `frontend-ui`.

### Phase 7: E-services: Document Request (resident side), Tracker, Survey
**Build:** Public document-request form (the 4 canonical docs),
tracker with the 3 statuses, survey form + the duplicate-check/
verification workflow into `survey_submissions`.
**Model:** `/model sonnet`, the duplicate-matching logic against
existing residents is the non-trivial part.
**Agent:** `backend-dev`.

### Phase 8: Court Reservation
**Build:** Availability calendar (booked/blocked/open), conflict
prevention on submit, approve/reject queue, notification stub.
**Model:** `/model sonnet` to build it; escalate to `/model opus` only
if you hit a genuinely tricky double-booking/race-condition bug that
Sonnet can't untangle in 1-2 tries.
**Agent:** `backend-dev`.

### Phase 9: Announcements (staff side), Notifications, Chatbot
**Build:** Announcement CRUD + resident notification panel + SMS
fallback stub; rule-based/keyword FAQ chatbot.
**Model:** `/model haiku`, mechanical CRUD plus simple keyword
matching, no deep reasoning needed.
**Agent:** `frontend-ui`, `backend-dev`.

### Phase 10: PayMongo integration (test mode)
**Build:** Checkout/payment-link creation, webhook handling, marking
`transactions`/`document_request` on success.
**Model:** `/model sonnet`, third-party API + webhook error handling
deserves real attention.
**Agent:** `backend-dev`.

### Phase 11: Security hardening & QA pass
**Build:** Audit every query for prepared statements, every output for
escaping, every page for the correct role guard, CSRF coverage, RA
10173 spot-check (what PII is exposed to which role).
**Model:** `/model opus` (or `/model opusplan` to plan the audit, then
Sonnet to fix what it finds), this is the one phase where the extra
reasoning is worth paying for across the whole codebase.
**Agent:** `qa-security-reviewer`.

### Phase 12: Deployment prep (demo/defense-ready)
**Build:** Shared-hosting config, SSL/HTTPS, PayMongo test-mode
credentials for the demo, an anonymized sample-data seeder for the
public evaluation deployment (never real resident PII pre-defense).
**Model:** `/model haiku` for config/scripts; `/model sonnet` if you
hit host-specific debugging.
**Agent:** `backend-dev`.

---

## Rough token-saving cheat sheet
- **Haiku:** repeating an established pattern, config/boilerplate,
  simple CRUD once the first instance exists, wrapper scripts, seed
  data.
- **Sonnet (default):** anything security-sensitive, anything with a
  real workflow/state machine (survey verification, court booking,
  document status), first-of-its-kind modules, third-party API
  integration.
- **Opus (sparingly):** the full-codebase security/RBAC audit before
  defense, and any bug that survives two Sonnet attempts.
- Batch same-model work together before switching, every switch
  reloads your context at full price.
