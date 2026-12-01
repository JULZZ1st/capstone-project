# Database Cleanup Final Implementation Report

## Status

Phase 3 implementation is complete for the two approved tables. The live database now contains **37 tables, 460 columns, and 93 applied migrations**. Only `password_reset_tokens` and `cache_locks` were removed. No other tables, columns, relationships, or application features were changed.

Two new reversible migration files were prepared and tested only against isolated databases:

- `database/migrations/2026_11_28_000001_remove_unused_password_reset_tokens_table.php`
- `database/migrations/2026_11_28_000002_remove_unused_cache_locks_table.php`

The expected post-migration clone and the actual original database both verified at **37 tables and 460 columns**. Existing business data was preserved.

## Before-and-after schema verification

| Database | Tables | Columns | Migration rows | State |
|---|---:|---:|---:|---|
| Original before migration `barangay_donation_import_20261113_112405` | 39 | 466 | 91 | Verified pre-change |
| Fresh clone before migrations | 39 | 466 | 91 | Verified backup restore |
| Fresh clone after proposed migrations | 37 | 460 | 93 | Isolated regression |
| Fresh clone after rollback | 39 | 466 | 91 | Exact schema count restored |
| Fresh-install clone with all migrations and seed | 37 | 460 | 93 | Fresh installation verified |

The two removed tables contain no business data in the original verification: `password_reset_tokens` had 0 rows and `cache_locks` had 0 rows. `cache` and `migrations` were not changed.

## Backup and recovery

A new full schema-and-data MySQL dump was created before Phase 3 testing:

- `C:\Users\HP\AppData\Local\Temp\bdms_phase3_20261128.sql`
- Size: 3,760,546 bytes
- SHA-256: `F362B73552D3A2BF7DF61CD99E5BA9F8F81C7B94B1C40DE66B4D6F4D1E609A38`
- Restore clone: `bdms_phase3_restore_20261128`
- Test clone: `bdms_phase3_test_20261128`
- Fresh-install clone: `bdms_phase3_fresh_20261128`

Both restore and test clones reported 39 tables before migration testing. The test clone was restored from the complete dump after migration rollback and after browser regression. Before approval, the original connection was checked separately and had no destructive operation. After approval, only the two named migrations were executed against it; no business-record write was performed.

## Dependency and configuration findings

The actual `.env` uses `SESSION_DRIVER=file`, `QUEUE_CONNECTION=database`, and `CACHE_STORE=database`. The tracked `.env.example` defaults to database sessions, database queues, and database cache. `composer.json` also defines a `dev:hot` workflow that starts `php artisan queue:listen --tries=1`, so queue storage is part of the documented development runtime.

Source inspection found no password-reset route, no scheduled task, no application `ShouldQueue` job, no dispatch call, and no active `Cache::lock` or `Cache::block` call. Laravel configuration still exposes those contracts, so configuration changes must be explicit rather than inferred from empty tables.

## Individual migration tests

### `password_reset_tokens`

- Existing rows: 0; foreign-key dependents: none.
- Direct and indirect application use: no route, controller, Blade form, or service invokes password reset; `config/auth.php` only declares the default broker table.
- Proposed migration: drops the table; rollback recreates the exact `email` primary key, `token`, and nullable `created_at` schema from the original migration.
- Clone test: migration completed; table was absent during all route regression; rollback recreated it; migration ledger returned from 93 to 91 rows.
- Playwright: Admin login/logout and Secretary login/authorization were successful with the table absent. Operational routes returned 200; Staff received expected 403 for system-security and workspaces.
- Classification: **PROVEN SAFE IN CURRENT APPLICATION - APPROVAL REQUIRED**.
- Consequence: password recovery is not currently exposed. Any future recovery route must add an approved replacement token store before being enabled.

### `cache_locks`

- Existing rows: 0; foreign-key dependents: none.
- Direct and indirect use: application search found no explicit lock call. Laravel `RateLimiter` in `vendor/laravel/framework` uses cache counters and does not call `DatabaseStore::lock`; the login rate-limiter path succeeded while this table was absent. No installed package beyond Laravel, Dompdf, PSGC, Tinker, and development packages was found to introduce a lock operation in the inspected application scope.
- Proposed migration: drops the table; rollback recreates the exact `key` primary key, `owner`, and `expiration` schema from the cache migration.
- Clone test: migration completed; table stayed absent through Admin and Secretary route regression and report/inventory exports; rollback recreated it.
- Framework probe: an explicit `cache()->store('database')->lock(...)` correctly failed while the table was absent. This confirms the capability is removed, not that the current app invokes it.
- Classification: **PROVEN SAFE FOR CURRENT SOURCE USAGE - APPROVAL REQUIRED**.
- Consequence: future atomic cache locks, package locks, or rate-limit implementations that explicitly use locks would require a replacement lock store or migration rollback.

### `jobs`, `job_batches`, and `failed_jobs`

These tables were not migrated out. They remain required by the current deployment contract:

- `.env` selects `QUEUE_CONNECTION=database`.
- `config/queue.php` maps database queue storage to `jobs`, batching to `job_batches`, and the default failed-job provider to `failed_jobs`.
- `composer.json` starts `queue:listen` in the documented `dev:hot` workflow.
- Direct clone probes produced missing-table SQL exceptions when each table was removed while database queue configuration remained active.

No active business job was found, but that does not make the configured queue listener safe to disable. Removing these tables would require an approved configuration and deployment change, with a documented consequence for asynchronous reliability, retries, and failed-job history. They are **REQUIRED - FRAMEWORK/DEPLOYMENT** and were retained.

### Retained tables

The following were not part of the proposed implementation and remain present: `sessions`, `workspace_backfill_issues`, `user_security_profiles`, `campaigns`, `cache`, and `migrations`. `sessions` is retained because the tracked deployment example defaults to database sessions even though the current local `.env` uses files. `workspace_backfill_issues` is actively read and written by `WorkspaceBackfill`; `user_security_profiles` contains 3 records and has security-model/migration dependencies; `campaigns` remains linked by `contributions_campaign_id_foreign`; `cache` and `migrations` were explicitly retained by scope.

## Fresh-install and rollback verification

The fresh-install clone ran all migrations, including the two new migrations, and completed `DemoAccountSeeder`. It produced 3 seeded users, 37 tables, 460 columns, and 93 migration rows. The migration-only test clone successfully rolled both new migrations back and returned to 39 tables, 466 columns, and 91 migration rows. No historical applied migration file was edited.

## Regression results

### Automated tests

| Test | Result |
|---|---|
| PHPUnit Feature suite against final MySQL schema | **PASS: 532 tests, 3,204 assertions** |
| Baseline PHPUnit suite (SQLite) | **PASS: 533 tests, 3,205 assertions** |
| JavaScript tests | **PASS: 6/6** |
| Vite production build | **PASS: 56 modules transformed** |
| Laravel test result-cache persistence | Not used; `--do-not-cache-result` was required because the sandbox rejected PHPUnit's result-cache directory path |

### Playwright on the isolated 37-table clone

Admin login succeeded. The following returned HTTP 200 and rendered against the clone with `password_reset_tokens` and `cache_locks` absent: dashboard, donors, donations, donation create, inventory, inventory create, inventory categories, disbursements, disbursement create, bank reconciliation, reports, system security, workspaces, and all three PSGC location endpoints. Report and inventory downloads completed for financial CSV/PDF and inventory CSV/PDF/summary PDF. Browser console errors: 0 during the successful Admin flow.

Secretary login succeeded. Dashboard, donors, donations, inventory, disbursements, bank reconciliation, and reports returned 200. System-security and workspaces returned the expected 403. The only console error was the expected 403 resource response.

Post-deployment browser checks produced no unexpected console errors. The Laravel log contained the previously observed workspace-backfill warning records and an earlier local tooling stack trace; no new missing-table SQL exception was produced by the final read-only checks.

The migration test verified candidate absence before and after route regression using `information_schema`. A separate rollback verified restoration to 39 tables; the final regression clone was then migrated back to the approved 37-table state for the MySQL PHPUnit and Playwright checks.

### Post-deployment read-only checks on the original database

After migration, Admin authenticated and all 16 checked routes returned the expected results: dashboard, donors, donations, donation create, inventory, inventory create, inventory categories, disbursements, disbursement create, bank reconciliation, reports, system security, workspaces, and the three PSGC endpoints all returned 200. Secretary authenticated and received 200 for operational routes plus the expected 403 for system-security and workspaces. No unexpected browser console error was observed in the Admin check.

### Business workflow coverage

Route and export rendering were verified through Playwright. Browser write forms were not submitted against the clone. The final-schema MySQL PHPUnit suite did execute the repository's donation, in-kind, inventory, disbursement, reconciliation, security, workspace, report, upload, and authorization tests after the approved migrations, with 532 tests and 3,204 assertions passing. This provides automated write-path coverage, while browser-specific write behavior remains a limitation.

## Final schema and implementation result

The owner approved the two migrations, and they were applied to the original database after the clone and backup gates passed. The final schema is:

- **37 tables**
- **460 columns**
- **93 applied migration rows**
- Removed: `password_reset_tokens`, `cache_locks`
- Retained: the other 37 physical tables, including `sessions`, `jobs`, `job_batches`, `failed_jobs`, `workspace_backfill_issues`, `user_security_profiles`, `campaigns`, `cache`, and `migrations`

The original database independently verified at 37 tables, 460 columns, and 93 applied migrations after deployment. The two removed tables are absent from `information_schema`.

## Documentation and ERD synchronization status

`BDMS-Physical-ERD.drawio` was regenerated from final `information_schema` and validated as three-page XML with 37 current table entities and 460 column rows. `docs/audits/database-table-column-usage-audit.md` was synchronized to 37 tables, 460 columns, and 93 migrations; its Phase 3 removal-history section preserves the earlier 39/466/91 observations. Prior audit files remain historical.

## Remaining risks

- Deployment may use database sessions even though the current local `.env` uses files.
- Queue workers and the documented `dev:hot` queue listener still require `jobs` and `failed_jobs`; batches remain configured.
- Removing `cache_locks` removes database-backed lock capability.
- Password recovery is currently absent; enabling it later without an approved replacement token store would regress authentication recovery.
- Financial write workflows and file-upload workflows were not runtime-tested against the 37-table clone.
- Passing these tests does not guarantee zero future regression risk.

