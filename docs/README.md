# docs/: project documentation

Start with the two files at the top: they say what the system is and what the
database holds. Everything else is grouped by what you are trying to do.

## Core (this folder)

| File | What it is |
|---|---|
| [`MODULE_SPEC.md`](MODULE_SPEC.md) | The functional spec, module by module, with every dated revision. Read before building or changing a module. |
| [`DATABASE_SCHEMA.sql`](DATABASE_SCHEMA.sql) | The data dictionary and ERD source. `scripts/setup/setup-database.php` imports it, and it already contains every migration. Each addition outside the approved dictionary is flagged in a comment. |
| [`ROADMAP.md`](ROADMAP.md) | Build order, and which model or subagent fits each phase. |

## [`guides/`](guides/): running the system

| File | What it is |
|---|---|
| [`SETUP.md`](guides/SETUP.md) | Run it on your own PC with XAMPP. |
| [`DEPLOYMENT_GUIDE.md`](guides/DEPLOYMENT_GUIDE.md) | Put it on shared hosting with a domain and HTTPS, including the cron jobs. |
| [`ENV.md`](guides/ENV.md) | Every `.env` setting, what it does and a safe default. |
| [`BEFORE_DEFENSE_CHECKLIST.md`](guides/BEFORE_DEFENSE_CHECKLIST.md) | What to confirm and run, from three weeks before to the morning of the defense, with the adviser sign-offs and a table of what to do when something fails |
| [`DEFENSE_DEMO_GUIDE.md`](guides/DEFENSE_DEMO_GUIDE.md) | Step-by-step script for presenting the system at the defense, one chapter per role, with a real-world scenario, panel Q&A and honest limits. |
| [`CENSUS_WORKFLOW.md`](guides/CENSUS_WORKFLOW.md) | How the census is run: rounds, field work, review, the quarterly CBMR and reports, with a procedure per role and the edge cases. |
| [`DOWNTIME_COPY.md`](guides/DOWNTIME_COPY.md) | The read-only laptop copy at the hall for when the internet is down. |

## [`study/`](study/): preparing for the defense

| File | What it is |
|---|---|
| [`STACK_MAP.md`](study/STACK_MAP.md) | How the system works, in one read. Start here. |
| [`WHERE_TO_CHANGE.md`](study/WHERE_TO_CHANGE.md) | A lookup for "where do I change X?" when the panel asks for a live change. |
| [`DEFENSE_QA.md`](study/DEFENSE_QA.md) | Questions the panel may ask about the code, with short honest answers. |
| [`DRILLS.md`](study/DRILLS.md) | 24 practice tasks with a tested answer key. |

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
| [`CENSUS_FIELDS_PLAN.md`](plans/CENSUS_FIELDS_PLAN.md) | Census fields, the household roster, survey rounds, the CBMR and the new reports (section 7). Partly built; indigenous / 4Ps and relationship to the household head are parked until the real census form. |
| [`STAFF_ACCOUNTS_PLAN.md`](plans/STAFF_ACCOUNTS_PLAN.md) | Staff account safeguards: last-administrator guard, Chairman notices, temporary password at first login. Phases 1a and 1b built. |
| [`SEO_PLAN.md`](plans/SEO_PLAN.md) | Search and share previews. Code done; the off-site steps are pending. |
| [`PAYMONGO_CHECKOUT_PLAN.md`](plans/PAYMONGO_CHECKOUT_PLAN.md) | PayMongo Links vs Checkout Sessions. **Draft**, nothing changed in code; confirm with the adviser. |
| [`PHP_RCE_PATCH_PLAN.md`](plans/PHP_RCE_PATCH_PLAN.md) | Patching a PHP remote-code-execution problem. **Draft**, nothing done yet. |
| [`ID_BACK_PHOTO_PLAN.md`](plans/ID_BACK_PHOTO_PLAN.md) | Back-of-ID photo at registration. **Proposed, not built**; waiting for the adviser. |
| [`PAPER_SYNC_AGENT_PLAN.md`](plans/PAPER_SYNC_AGENT_PLAN.md) | A `paper-sync` agent (`/paper-sync`) that reports what the paper needs after a system change. Phase 1 (report mode) built; drafts, dictionaries, diagrams and screenshots are later phases. |
| [`ID_VALIDATION_PLAN.md`](plans/ID_VALIDATION_PLAN.md) | Screening the registration ID photo (is it an ID, does it look fake), from the head panelist's critique. **Proposed, not built.** |

## [`thesis/`](thesis/): the capstone paper

Its own workspace, with its own README. Nothing here is served by the website.
