# Documentation

| File | What it is |
|---|---|
| [`FEATURES.md`](FEATURES.md) | What the system does and who can use it, on one page. |
| [`SCREENSHOTS.md`](SCREENSHOTS.md) | What it looks like. |
| [`MODULE_SPEC.md`](MODULE_SPEC.md) | The functional spec, module by module, with dated revisions. |
| [`DATABASE_SCHEMA.sql`](DATABASE_SCHEMA.sql) | The database schema and data dictionary. `scripts/setup/setup-database.php` imports it. |

## Guides

| File | What it is |
|---|---|
| [`SETUP.md`](guides/SETUP.md) | Run it on your own PC with XAMPP. |
| [`DEPLOYMENT_GUIDE.md`](guides/DEPLOYMENT_GUIDE.md) | Shared hosting with a domain and HTTPS, including the cron jobs. |
| [`ENV.md`](guides/ENV.md) | Every `.env` setting and a safe default. |
| [`CENSUS_WORKFLOW.md`](guides/CENSUS_WORKFLOW.md) | How the census is run: rounds, field work, review, the quarterly CBMR and reports. |
| [`TESSERACT_SETUP.md`](guides/TESSERACT_SETUP.md) | Optional text reading for the ID photo check. |

## Testing

| File | What it is |
|---|---|
| [`TESTING_GUIDE.md`](testing/TESTING_GUIDE.md) | How to test locally, including PayMongo through a tunnel. |
| [`REGRESSION_CHECKLIST.md`](testing/REGRESSION_CHECKLIST.md) | The click-through test for the whole system. |
| [`SQLI_AUDIT.md`](testing/SQLI_AUDIT.md) | SQL injection audit of 2026-09-14. It predates the newer code. |

The automated tests are in [`../tests/`](../tests/README.md).
