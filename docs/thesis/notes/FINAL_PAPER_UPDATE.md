
### 12. Downtime copy for a hall with power but no internet (adviser, 2026-10-12)
- A laptop at the hall runs the system on XAMPP from a downloaded backup, set to lookups only (`.env` `READ_ONLY_MODE=1`): saves are refused,
  a banner shows the backup's date, and the emailed login code, automatic backups and data retention are off. `scripts/tools/downtime-restore.php`
  loads the backup and refuses to run on a live database. Guide: `docs/guides/DOWNTIME_COPY.md`. Photos are not in a backup, so they do not show.
- Paper: add to the Recommendations or Limitations (offline entry for the BHW was considered and not built) and to the deployment steps.
