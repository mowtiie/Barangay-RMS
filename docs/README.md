# docs/: project documentation

Start with the two files at the top: they say what the system is and what the
database holds. Everything else is grouped by what you are trying to do.

## Core (this folder)

| File | What it is |
|---|---|
| [`MODULE_SPEC.md`](MODULE_SPEC.md) | The functional spec, module by module, with every dated revision. Read before building or changing a module. |
| [`DATABASE_SCHEMA.sql`](DATABASE_SCHEMA.sql) | The data dictionary and ERD source. `scripts/setup/setup-database.php` imports it, and it already contains every migration. Each addition outside the approved dictionary is flagged in a comment. |
| [`ROADMAP.md`](ROADMAP.md) | Build order, and which model or subagent fits each phase. |
| [`PROTOTYPE_STATUS.md`](PROTOTYPE_STATUS.md) | A snapshot of the prototype as of 2026-09-04, kept because the testing guide cites its sections. **Out of date**: use `MODULE_SPEC.md` and the regression checklist for the current system. |

## [`guides/`](guides/): running the system

| File | What it is |
|---|---|
| [`SETUP.md`](guides/SETUP.md) | Run it on your own PC with XAMPP. |
| [`DEPLOYMENT_GUIDE.md`](guides/DEPLOYMENT_GUIDE.md) | Put it on shared hosting with a domain and HTTPS, including the cron jobs. |
| [`ENV.md`](guides/ENV.md) | Every `.env` setting, what it does and a safe default. |
| [`BEFORE_DEFENSE_CHECKLIST.md`](guides/BEFORE_DEFENSE_CHECKLIST.md) | What to confirm and run, from three weeks before to the morning of the defense, with the adviser sign-offs and a table of what to do when something fails |
| [`DEFENSE_DEMO_GUIDE.md`](guides/DEFENSE_DEMO_GUIDE.md) | Step-by-step script for presenting the system at the defense, one chapter per role, with a real-world scenario, panel Q&A and honest limits. |
| [`CENSUS_WORKFLOW.md`](guides/CENSUS_WORKFLOW.md) | How the census is run: rounds, field work, review, the quarterly CBMR and reports, with a procedure per role and the edge cases. |

## [`testing/`](testing/): checking that it works

| File | What it is |
|---|---|
| [`TESTING_GUIDE.md`](testing/TESTING_GUIDE.md) | How to test locally, including PayMongo through a tunnel. |
| [`REGRESSION_CHECKLIST.md`](testing/REGRESSION_CHECKLIST.md) | The click-through test for the whole system, in parts (A to M). |
| [`SQLI_AUDIT.md`](testing/SQLI_AUDIT.md) | The SQL-injection audit of 2026-09-14 (247 query sites, no injection found; one design note about Restore to discuss with the adviser). It predates the newer code, so re-run it before the defense. |

## [`plans/`](plans/): why a feature is the way it is

One document per revision or proposal, with its status at the top.

| File | Status |
|---|---|
| [`DOCREQ_REVISION_PLAN.md`](plans/DOCREQ_REVISION_PLAN.md) | Document requests without staff review (2026-10). All phases done; adviser sign-offs open. |
| [`COURT_REVISION_PLAN.md`](plans/COURT_REVISION_PLAN.md) | Court reservations without staff approval (2026-10). All phases done; adviser sign-offs open. |
| [`OTP_PLAN.md`](plans/OTP_PLAN.md) | One-time codes at registration and login. Built (2026-10-04). |
| [`CENSUS_FIELDS_PLAN.md`](plans/CENSUS_FIELDS_PLAN.md) | Census fields, the household roster, survey rounds, the CBMR and the new reports (section 7). Built 2026-10-09. |
| [`SEO_PLAN.md`](plans/SEO_PLAN.md) | Search and share previews. Code done; the off-site steps are pending. |
| [`ID_BACK_PHOTO_PLAN.md`](plans/ID_BACK_PHOTO_PLAN.md) | Back-of-ID photo at registration. **Proposed, not built**; waiting for the adviser. |
| [`superseded/2FA_PLAN.md`](plans/superseded/2FA_PLAN.md) | Authenticator-app 2FA for staff. Replaced by the OTP plan; kept as a possible later upgrade. Nothing in it is built. |

## [`thesis/`](thesis/): the capstone paper

Its own workspace, with its own README. Nothing here is served by the website.
