# Database Cleanup Phase 2

## 1. Scope and outcome

This phase continued the evidence in `docs/audits/database-safe-cleanup-audit.md` rather than repeating its baseline. It focused on the eight unresolved candidates and separately investigated the deprecated `campaigns` feature and `contributions.campaign_id`.

The work used the verified disposable MySQL clone `bdms_cleanup_test_20261128`. The original database was never altered. Each candidate was removed from the clone only, verified absent before and after the regression check, and the clone was restored from the complete backup immediately afterward. A final combined test removed all eight unresolved candidates at once, ran the route smoke, confirmed all eight remained absent, and then restored the complete clone.

The evidence supports conditional removal proposals for four framework tables only if the deployment configuration is changed and locked first. No removal is approved for the original database.

## 2. Verified schema and clone state

| Measurement | Before each test | After final restore |
|---|---:|---:|
| Live/original tables | 39 | 39 |
| Live/original columns | 466 | 466 |
| Applied migration rows | 91 | 91 |
| Clone tables | 39 | 39 |
| Clone candidates absent during each isolated test | 1 | Restored |
| All eight candidates absent in combined test | 8 | Restored |

The backup and restore artifacts from phase 1 were reused:

- `C:\Users\HP\AppData\Local\Temp\bdms_cleanup_20261128.sql`
- SHA-256: `5c4b5ee93e9eccd194520d9264a64ae53f523ec9d7e2c90644fa08ea05f8e6b4`
- Restore database: `bdms_cleanup_restore_20261128`
- Disposable database: `bdms_cleanup_test_20261128`

The clone was restored by importing the complete schema-and-data dump, not by running Laravel migrations. This prevented `RefreshDatabase` or a migration run from recreating a removed candidate during the removal tests.

## 3. Configuration and source dependency review

Actual local deployment configuration in `.env` is `SESSION_DRIVER=file`, `QUEUE_CONNECTION=database`, and `CACHE_STORE=database`. The tracked `.env.example` defaults to database sessions, database queues, and database cache. Therefore, the local session result cannot be generalized to every deployment.

The application route list contains no password-reset route and no scheduled tasks (`php artisan schedule:list` reported no scheduled tasks). No active `app/Jobs` class or dispatch call was found in the inspected application scope. Laravel configuration still exposes database queue, batch, failed-job, session, password-reset, and database-cache-lock contracts.

The following direct references remain important:

- `config/queue.php`: database table `jobs`, batch table `job_batches`, and failed-job table `failed_jobs`.
- `config/session.php`: database is the framework default when `SESSION_DRIVER` is not set.
- `config/auth.php`: password broker table defaults to `password_reset_tokens`.
- `config/cache.php`: database cache uses `cache` and supports database lock storage.
- `app/Services/Workspaces/WorkspaceBackfill.php`: reads and writes `workspace_backfill_issues` at lines 49, 59, and 254.
- `app/Models/UserSecurityProfile.php` and its migration retain security-profile data; the clone contains 3 rows.
- `app/Models/Campaign.php`, `app/Models/Contribution.php`, `database/seeders/SampleBarangayDataSeeder.php`, and `tests/Feature/DonationsPortalTest.php` still reference campaigns or `campaign_id`.

## 4. Isolated candidate results

The browser regression route set was `/`, `/donors`, `/donations`, `/inventory`, `/disbursements`, `/bank-reconciliation`, and `/reports`. Every candidate test also queried `information_schema` after the route run to confirm the table remained absent before restoration.

### `sessions`

- Before: table existed with 0 rows; no foreign-key dependents.
- Removal: `DROP TABLE sessions` succeeded.
- Absent verification: `exists=false` before and after the route regression.
- Browser result: all seven route responses were HTTP 200 in a server configured with file sessions.
- Framework probe with the current clone configuration returned `file` and did not query the missing table.
- Evidence interpretation: current `.env` does not require the table, but `.env.example` and `config/session.php` support database sessions.
- Result: **CONDITIONAL REMOVAL CANDIDATE**, only if deployment configuration is permanently constrained to file, cookie, Redis, or another non-database session driver and the constraint is tested in deployment.

### `password_reset_tokens`

- Before: table existed with 0 rows; no foreign-key dependents.
- Removal: succeeded.
- Absent verification: `exists=false` before and after the route regression.
- Browser result: all seven route responses were HTTP 200. Login/logout had already succeeded in phase 1 with the table absent. No password-reset route is registered.
- Framework probe returned the configured broker table name but did not access it because no reset operation is exposed.
- Evidence interpretation: no current UI or controller path creates or reads reset tokens. A future reset route would require a replacement token store or this table.
- Result: **REMOVAL CANDIDATE - TESTS PASSED**, subject to documenting that password reset is intentionally unavailable and preventing a reset route from being enabled without a replacement store.

### `job_batches`

- Before: table existed with 0 rows; no foreign-key dependents.
- Removal: succeeded.
- Absent verification: confirmed before and after route regression.
- Browser result: all seven route responses were HTTP 200.
- Framework probe with database queue configuration failed with `SQLSTATE[42S02]` on `select count(*) as aggregate from job_batches`.
- Evidence interpretation: no active batch dispatch was found, but the current queue configuration still enables database batch storage.
- Result: **CONDITIONAL REMOVAL CANDIDATE** only after changing queue configuration to `sync` or a non-database queue and ensuring no worker or package uses `Bus::batch`.

### `failed_jobs`

- Before: table existed with 0 rows; no foreign-key dependents.
- Removal: succeeded.
- Absent verification: confirmed before and after route regression.
- Browser result: all seven route responses were HTTP 200.
- Framework probe with the database failed-job provider failed with `SQLSTATE[42S02]` on the missing `failed_jobs` table.
- Evidence interpretation: no queued application job was found, but the current `QUEUE_FAILED_DRIVER` default is database-backed.
- Result: **CONDITIONAL REMOVAL CANDIDATE** only after setting a non-database failed-job provider such as `null` or `file`, documenting the loss of database failed-job history, and confirming workers are not deployed.

### `jobs`

- Before: table existed with 0 rows; no foreign-key dependents.
- Removal: succeeded.
- Absent verification: confirmed before and after route regression.
- Browser result: all seven route responses were HTTP 200.
- Framework probe with database queue configuration failed with `SQLSTATE[42S02]` while selecting the queue table.
- Evidence interpretation: no active job class, dispatch call, or scheduled task was found. The table is required by the current `QUEUE_CONNECTION=database` setting, not by an observed business workflow.
- Result: **CONDITIONAL REMOVAL CANDIDATE** only after changing `QUEUE_CONNECTION` to `sync` or a verified external queue and confirming no workers depend on the database queue.

### `cache_locks`

- Before: table existed with 0 rows; no foreign-key dependents.
- Removal: succeeded.
- Absent verification: confirmed before and after route regression.
- Browser result: all seven route responses were HTTP 200.
- Framework probe of `cache()->store('database')->lock(...)` failed with `SQLSTATE[42S02]` on the missing `cache_locks` table.
- Source search found no active `Cache::lock` or `Cache::block` call. The normal dashboard cache path uses `cache`, not a lock.
- Result: **REMOVAL CANDIDATE - TESTS PASSED** only if a deployment review confirms no atomic cache locks, rate-limit locks, or package lock features are enabled. `cache` itself must remain.

### `workspace_backfill_issues`

- Before: table existed with 0 rows; no foreign-key dependents.
- Removal: succeeded.
- Absent verification: confirmed before and after route regression; all seven routes returned 200.
- Framework/source probe failed on `select count(*) as aggregate from workspace_backfill_issues`.
- `WorkspaceBackfill` actively reads and writes this table, and `WorkspaceBackfillTest` asserts its records. This is an application maintenance path, not hypothetical Laravel functionality.
- Result: **REQUIRED - ACTIVE**, retain.

### `user_security_profiles`

- Before: table existed with 3 rows; no foreign-key dependents.
- Removal: succeeded in the clone and the seven route responses were HTTP 200.
- Absent verification: confirmed before and after route regression.
- Framework/source probe failed on `select count(*) as aggregate from user_security_profiles`.
- SQL capture of Admin `/system-security` had 12 queries and none targeted this table, but the model, migration, security feature code, and existing rows remain.
- Result: **REQUIRED - HISTORICAL/SECURITY DATA**, retain. A dormant page is not evidence that its stored security records can be discarded.

## 5. Combined cleaned-schema test

All eight unresolved candidates were removed simultaneously from the clone:

`sessions`, `password_reset_tokens`, `job_batches`, `failed_jobs`, `jobs`, `cache_locks`, `workspace_backfill_issues`, and `user_security_profiles`.

Before restoration, all eight were confirmed absent through `information_schema`. With the isolated server configured as `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync`, and `CACHE_STORE=array`, the seven operational routes returned HTTP 200. This demonstrates that the currently exercised synchronous UI can run without those tables under an explicitly non-database configuration. It does not prove that queue, database-cache-lock, workspace-backfill, or security-profile operations work without their tables. The full backup was then imported and the clone returned to 39 tables.

## 6. Deprecated campaigns investigation

The clone contained 10 contribution rows, all with `campaign_id` NULL, and 0 campaign rows. The actual foreign key `contributions_campaign_id_foreign` prevents dropping `campaigns` directly. The live contribution schema also contains `contributions_campaign_id_index` and `contributions_campaign_id_status_index`.

In a separate clone-only simulation, the foreign key and both campaign indexes were removed, `contributions.campaign_id` was removed, and `campaigns` was dropped. The seven operational routes still returned HTTP 200, and the clone was restored afterward. This is only a schema simulation. It is not an approval to apply the change because:

- `Campaign` and `Contribution::campaign()` remain in application source.
- `SampleBarangayDataSeeder` still creates campaigns and assigns `campaign_id`.
- `DonationsPortalTest` explicitly asserts that `contributions.campaign_id` exists.
- The existing migration intentionally preserves the campaign schema and historical records.

Result: **UNRESOLVED - RETAIN**. Retirement requires a coordinated source change, seeder change, test change, a new reversible migration, and a historical-data decision. No such change was made.

## 7. Browser and workflow evidence

MCP Playwright used the seeded Admin and Secretary accounts without exposing credentials in this report. Admin and Secretary route access was verified in the phase-1 clone. In phase 2, the Secretary route matrix returned 200 for operational pages and 403 for `/system-security` and `/workspaces`, as expected.

Read-only location endpoints returned HTTP 200 for provinces, cities, and barangays. Report and inventory export routes were exercised. Successful downloads included inventory summary PDF, financial ledger CSV/PDF, in-kind audit CSV/PDF, inventory CSV/PDF, donor-giving CSV/PDF, and the Annex 11 PDF/CSV. Some report PDF routes require page filters or parameters and returned 422, which is recorded as a validation result rather than treated as a cleanup regression.

The earlier isolated donor CRUD probe created, read, and removed a donor only in the clone. No donations, inventory postings, fund approvals, payments, vouchers, bank imports, attachments, or reconciliation writes were submitted in this phase. Those write workflows remain **NOT TESTED in the dropped-table schema**, because the application would create business and financial records and the existing automated tests recreate schemas through `RefreshDatabase`.

## 8. Proposed configuration and migration gates

No migration was created or applied. If approval is later granted:

1. Lock `SESSION_DRIVER` to a non-database driver before considering `sessions`.
2. Lock `QUEUE_CONNECTION=sync` or an externally verified queue; set `QUEUE_FAILED_DRIVER=null` or `file`; disable batch usage before considering `jobs`, `job_batches`, and `failed_jobs`.
3. Keep `CACHE_STORE=database` and `cache`; remove `cache_locks` only after a source/package search and deployment review confirm no cache locks or rate-limit locks.
4. Keep `workspace_backfill_issues` and `user_security_profiles` until their application paths and historical/security data are formally retired.
5. Do not retire `campaigns` or `contributions.campaign_id` until source, seeders, tests, and historical records are migrated together.

Each approved table would require a new migration with an exact `down()` recreation from the current schema, a fresh backup, isolated up/down verification, fresh-install and seeding verification, and a complete post-change regression. No proposed migration is safe enough to write for the retained tables.

## 9. Final recommendations and risks

Recommended conditional removal candidates are `password_reset_tokens`, `cache_locks`, `jobs`, `job_batches`, and `failed_jobs`, but only with the configuration gates above. `sessions` is also conditional and cannot be recommended while the tracked deployment example defaults to database sessions. Recommended retained tables are `workspace_backfill_issues`, `user_security_profiles`, `campaigns`, `contributions`, `cache`, and `migrations`.

Risks remaining are configuration drift, an undiscovered package or worker using queue tables, an undiscovered cache lock call, future password-reset enablement, dormant security-profile behavior, and untested financial write workflows in a schema with tables removed. Passing route smoke does not guarantee zero future regressions.

No original database record, source file, migration, ERD, or existing audit report was changed. Temporary clone servers and helper scripts were used only for this investigation and are not application deliverables.

