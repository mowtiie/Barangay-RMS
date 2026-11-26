# Online Skills Adoption Plan (2026-11)

**Status:** Draft, nothing installed. `frontend-design` is parked (user 2026-11-07).
**What it is:** a short, safe way to add third-party Claude Code skills to this project before defense.
No change to the app, schema or stack. Skills are instructions only; none is added to the repo until reviewed.

## 1. Why

The built-in review tools (`/security-review`, `/code-review`, the `qa-security-reviewer` agent) are generic.
Community skills add PHP-specific and header/deployment checks. The goal is a second opinion on security
before the demo, not new features.

## 2. Decisions

| # | Decision | Source |
|---|---|---|
| K1 | Install only to the **project** (`.claude/skills/`), not user-wide, so the team sees the same set. | Proposed |
| K2 | **Read the full `SKILL.md` and any scripts before installing.** Reject anything that downloads, runs shell, or phones home. | Proposed |
| K3 | No skill may introduce a framework, Composer-heavy tooling or a JS build step. Flag and drop it. | CLAUDE.md tech stack |
| K4 | Skills are **report only** for audits. Fixes are made by us, through the normal module pattern. | Working agreements |
| K5 | `frontend-design` is parked. Revisit only for the public Residents Portal pages, never the admin CRUD pattern. | User 2026-11-07 |
| K6 | The skills' output must follow project writing rules (no em-dashes, `BARANGAY_NAME`, comments only when needed). Check before committing anything they suggest. | CLAUDE.md |

## 3. Candidates

| Skill | Use here | Priority | Risk to check |
|---|---|---|---|
| Netresearch `security-audit-skill` | PHP/OWASP audit of auth, uploads, payments | 1 | Aimed at TYPO3; ignore framework-only findings. Its Composer package is not wanted (K3), use the skill folder only. |
| `check-secure-headers` | CSP, HSTS, X-Frame-Options, cache headers for the HTTPS deployment | 2 | CSP may break inline scripts or Leaflet/PayMongo; test before enforcing. |
| `check-insecure-design` | Rate limiting, lockout, TOCTOU in court booking and payment flows | 3 | Overlaps `login_attempts` and the `slot_lock` guard already built. |
| GitHub `security-review` | General cross-check | 4 | Overlaps the built-in `/security-review`; skip if redundant. |
| `skill-creator` (Anthropic) | Turn project rules into project skills | Optional | None known. |
| `webapp-testing` (Anthropic) | Playwright run of `REGRESSION_CHECKLIST.md` | Optional | Adds Playwright; may conflict with K3. Chrome automation already covers it. |
| `frontend-design` (Anthropic) | Public portal polish | Parked | See K5. `LICENSE.txt` not yet read. |

## 4. Phases

1. **Vet.** For each priority 1 to 3 skill, read the raw repo files (`SKILL.md`, scripts, LICENSE). Record the commit hash
   reviewed and the licence in the table below. Drop any that fail K2 or K3.
2. **Install to the project.** Copy the vetted folder into `.claude/skills/<name>/`, pinned to the reviewed commit.
   Commit with the source URL in the message. Restart Claude Code so it loads.
3. **Dry run on a small target.** Run each audit on one module (suggest `modules/admin/users/` and the PayMongo webhook).
   Compare with `docs/testing/SQLI_AUDIT.md` and the Phase 11 audit so known findings are not re-reported as new.
4. **Triage.** Put real findings in `docs/testing/` as a dated report. Mark each fixed, accepted or false positive.
   Fix through the usual module pattern; re-run the REGRESSION_CHECKLIST sections touched.
5. **Headers.** If the headers skill is kept, apply changes to Apache `.htaccess` / `includes/` in report-only CSP first,
   then enforce after checking Leaflet maps, the consent modal and PayMongo redirects.
6. **Close.** Note adopted skills and their pinned commits in `docs/guides/` (one short file). Update the Paper Impact Map
   if the Testing chapter should mention the extra audit (`/paper-sync`).

## 5. Vetting log (fill in during Phase 1)

| Skill | Source URL | Commit reviewed | Licence | Scripts or network calls | Verdict |
|---|---|---|---|---|---|
| security-audit-skill | | | | | |
| check-secure-headers | | | | | |
| check-insecure-design | | | | | |

## 6. Open items

- Whether the adviser wants the extra audit mentioned in the Testing chapter (confirm before defense).
- The first search was through aggregator sites only; confirm each repo's maintenance status and star count directly.
- Deployed `.env` and hosting headers may differ from local XAMPP, so header findings need a check on the real host.
