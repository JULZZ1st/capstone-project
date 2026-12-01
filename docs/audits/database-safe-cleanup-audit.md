# Database Safe Cleanup Audit

## Executive summary

The live Laravel connection was independently checked before any cleanup test. It contains **39 tables, 466 columns, and 91 applied migration rows**. The migration directory contains 87 migration files, so the applied migration count is not the same as the file count. A complete local SQL backup was created and imported into two separate databases. Both imports contained 39 tables.

Ten requested candidate tables were investigated one at a time in the disposable clone. No table was approved for permanent removal. The clone was restored after each test, and the final clone again contained all 39 tables. The original database, application source, migrations, ERD, and prior audit reports were not modified.

Baseline verification passed: the Laravel suite completed with 533 passing tests, JavaScript tests passed 6/6, and the Vite production build passed. Browser testing was performed with the seeded Admin and Secretary accounts. The cleanup result is therefore **retain all 39 tables pending approval and any future configuration-specific review**.

## Audit methodology

The investigation reconciled the live `information_schema`, Laravel migrations, Eloquent models, routes, controllers, services, tests, seeders, configuration, the physical ERD, and the previous table/column usage audit. Candidate decisions required both dependency evidence and an isolated runtime test. Browser tests used MCP Playwright against temporary Laravel servers pointed at the clone. No browser test was run against the original database for a write operation.

The existing `database-table-column-usage-audit.md` remains the exhaustive column-level inventory: all 39 live tables and all 466 columns are individually documented there. This report focuses on safe table removal evidence and does not replace that report.

## Schema verification and backup

| Source | Result |
|---|---:|
| Live MySQL tables | 39 |
| Live MySQL columns | 466 |
| Applied migration rows | 91 |
| Migration files on disk | 87 |
| Previous audit claim | 41 tables / 506 columns / 91 migrations |

The previous 41-table classification was internally inconsistent: its displayed categories add to 39, not 41. The current live information schema is the authoritative count for this audit.

Backup and restoration evidence:

- Full schema-and-data dump: `C:\Users\HP\AppData\Local\Temp\bdms_cleanup_20261128.sql`
- Backup size: 3,760,856 bytes
- SHA-256: `5c4b5ee93e9eccd194520d9264a64ae53f523ec9d7e2c90644fa08ea05f8e6b4`
- Restore database: `bdms_cleanup_restore_20261128`
- Disposable test database: `bdms_cleanup_test_20261128`
- Verification: source, restore, and test databases each reported 39 tables.

The original connection was never used for a drop or destructive SQL operation. Disposable checkpoint dumps were created before each candidate test and restored immediately after the test.

## Baseline tests

| Test | Expected result | Observed result | Status |
|---|---|---|---|
| Laravel automated suite | Existing tests complete without new failures | 533 passed; no cleanup-related failure observed | PASS |
| JavaScript tests | All existing JS tests pass | 6 passed | PASS |
| Vite build | Production assets compile | Vite build completed successfully | PASS |
| Seeded Admin login | Admin can authenticate | Login succeeded | PASS |
| Seeded Secretary login | Staff can authenticate | Login succeeded | PASS |
| Original Admin route matrix | Operational and admin pages respond | Operational pages 200; expected admin pages accessible | PASS |
| Original Secretary route matrix | Operational pages work and admin pages are denied | Operational pages 200; system-security/workspaces 403 | PASS |

The full Laravel suite uses `RefreshDatabase` in many feature tests. Running it against a schema with a candidate physically dropped would invoke migrations and recreate that table, so it is not claimed as a valid dropped-schema regression test. Dropped-schema behavior was tested through the isolated clone, direct schema checks, application route smoke tests, browser role tests, and captured framework SQL/log errors.

## Complete current table inventory

The following is the complete 39-table inventory from the live schema. Classification reflects current evidence and the one-table-at-a-time tests.

| Table | Current role | Classification |
|---|---|---|
| `bank_ledger_entries` | Bank reconciliation ledger | REQUIRED - ACTIVE |
| `bank_reconciliations` | Reconciliation records | REQUIRED - ACTIVE |
| `bank_withdrawal_disbursement_matches` | Withdrawal-to-disbursement matches | REQUIRED - ACTIVE |
| `barangays` | PSGC location reference | REQUIRED - ACTIVE |
| `cache` | Laravel database cache store | REQUIRED - FRAMEWORK |
| `cache_locks` | Laravel database cache lock store | UNRESOLVED - RETAIN |
| `campaigns` | Campaign reference linked by contributions | REMOVAL FAILED - RESTORED |
| `cash_disbursement_payments` | Disbursement payment records | REQUIRED - ACTIVE |
| `cash_disbursements` | Fund disbursement workflow | REQUIRED - ACTIVE |
| `cities` | PSGC location reference | REQUIRED - ACTIVE |
| `contribution_evidence` | Donation attachments/evidence | REQUIRED - ACTIVE |
| `contribution_items` | Donation line items | REQUIRED - ACTIVE |
| `contributions` | Donation headers | REQUIRED - ACTIVE |
| `disbursement_vouchers` | Voucher records | REQUIRED - ACTIVE |
| `donors` | Donor profiles | REQUIRED - ACTIVE |
| `dv_number_sequences` | Voucher numbering | REQUIRED - ACTIVE |
| `failed_jobs` | Laravel failed-job framework table | UNRESOLVED - RETAIN |
| `inventory_categories` | Inventory categories | REQUIRED - ACTIVE |
| `inventory_items` | Inventory stock items | REQUIRED - ACTIVE |
| `inventory_stock_movements` | Stock movement history | REQUIRED - ACTIVE |
| `inventory_subcategories` | Inventory subcategories | REQUIRED - ACTIVE |
| `inventory_units` | Inventory units | REQUIRED - ACTIVE |
| `job_batches` | Laravel queue batch framework table | UNRESOLVED - RETAIN |
| `jobs` | Laravel database queue table | UNRESOLVED - RETAIN |
| `migrations` | Laravel migration ledger | REQUIRED - FRAMEWORK |
| `password_reset_tokens` | Laravel authentication contract table | UNRESOLVED - RETAIN |
| `provinces` | PSGC location reference | REQUIRED - ACTIVE |
| `reconciliation_discrepancies` | Reconciliation discrepancy records | REQUIRED - ACTIVE |
| `regions` | PSGC location reference | REQUIRED - ACTIVE |
| `roles` | Authorization roles | REQUIRED - ACTIVE |
| `security_activity_events` | Security/audit events | REQUIRED - ACTIVE |
| `security_permission_user` | User permission pivot | REQUIRED - ACTIVE |
| `security_permissions` | Permission definitions | REQUIRED - ACTIVE |
| `sessions` | Laravel session contract table | UNRESOLVED - RETAIN |
| `user_security_profiles` | Security profile/2FA-adjacent records | UNRESOLVED - RETAIN |
| `users` | Accounts and authentication | REQUIRED - ACTIVE |
| `workspace_backfill_issues` | Workspace backfill diagnostics | UNRESOLVED - RETAIN |
| `workspace_memberships` | Workspace membership and role scope | REQUIRED - ACTIVE |
| `workspaces` | Workspace isolation root | REQUIRED - ACTIVE |

## Candidate investigation and removal tests

Every candidate was inspected for row count, foreign-key dependents, source references, configuration dependencies, and clone behavior. A checkpoint was created before each drop. All successful drops were restored; no candidate remains removed.

### `campaigns`

- Clone rows before test: 0.
- Dependency: `contributions.campaign_id` has the actual foreign key `contributions_campaign_id_foreign` referencing `campaigns`.
- Expected result: removal should be rejected while the foreign key exists.
- Observed result: MySQL rejected `DROP TABLE campaigns` with error 3730 because `contributions` references it.
- Status: PASS for dependency protection; removal failed and the checkpoint was retained.
- Classification: `REMOVAL FAILED - RESTORED`.

### `workspace_backfill_issues`

- Clone rows before test: 0; no dependent foreign key.
- Source evidence: `app/Services/Workspaces/WorkspaceBackfill.php` writes this table at lines 49, 59, and 254. `tests/Feature/WorkspaceBackfillTest.php` invokes the service and asserts this table at lines 55, 94, 96, and 100.
- Expected result: ordinary pages might survive, but backfill and its tests must remain available.
- Observed result: drop succeeded and the ordinary Admin route smoke returned 200, but source and test dependencies remain. Table was restored.
- Status: NOT APPROVED for removal.
- Classification: `UNRESOLVED - RETAIN`.

### `jobs`

- Clone rows before test: 0; no dependent foreign key.
- Configuration evidence: the application has the Laravel database queue connection available and `QUEUE_CONNECTION=database` in the inspected environment.
- Expected result: ordinary synchronous pages may survive, but queue dispatch would fail without the table.
- Observed result: drop succeeded and route smoke returned 200. No active `app/Jobs` dispatch was found in the inspected source scope. The table was restored because this is a configured framework contract, not proof of safe deletion.
- Status: NOT APPROVED for removal.
- Classification: `UNRESOLVED - RETAIN`.

### `job_batches`

- Clone rows before test: 0; no dependent foreign key.
- Expected result: ordinary pages may survive if no batches are created.
- Observed result: drop succeeded and route smoke returned 200. Laravel queue batch infrastructure remains configuration-dependent. The table was restored.
- Status: NOT APPROVED for removal.
- Classification: `UNRESOLVED - RETAIN`.

### `failed_jobs`

- Clone rows before test: 0; no dependent foreign key.
- Configuration evidence: the Laravel queue configuration exposes the database failed-job provider.
- Expected result: ordinary pages may survive, but failed-job recording must remain available when a queued task fails.
- Observed result: drop succeeded and route smoke returned 200. The table was restored because a passing smoke test cannot disprove future queue failure handling.
- Status: NOT APPROVED for removal.
- Classification: `UNRESOLVED - RETAIN`.

### `sessions`

- Clone rows before test: 0; no dependent foreign key.
- Configuration evidence: the current environment uses file sessions, while Laravel supports database sessions.
- Expected result: current file-session pages may survive, but changing `SESSION_DRIVER` to database would require this table.
- Observed result: drop succeeded; Admin logout and re-login succeeded and the route matrix returned 200. The table was restored.
- Status: NOT APPROVED for removal because safety is configuration-dependent.
- Classification: `UNRESOLVED - RETAIN`.

### `password_reset_tokens`

- Clone rows before test: 0; no dependent foreign key. No active forgot-password route/controller was found in the inspected application source.
- Expected result: current login/logout should survive, but future Laravel password-reset flow would require the table.
- Observed result: Admin logout and re-login succeeded after the drop. The table was restored.
- Status: NOT APPROVED for removal because the framework authentication contract remains available and no deletion approval was justified.
- Classification: `UNRESOLVED - RETAIN`.

### `user_security_profiles`

- Clone rows before test: 3; no dependent foreign key.
- Source evidence: `UserSecurityProfile` exists and the security-profile feature is represented in the application source. SQL capture of the Admin `/system-security` page returned 12 queries but none against `user_security_profiles`.
- Expected result: current system-security rendering may survive, but existing records and dormant security behavior must not be discarded.
- Observed result: drop succeeded and `/`, `/system-security`, `/donations`, and `/reports` returned 200. The table was restored with its 3 rows.
- Status: NOT APPROVED for removal; historical data and dormant feature evidence are unresolved.
- Classification: `UNRESOLVED - RETAIN`.

### `cache`

- Clone rows before test: 2; no dependent foreign key.
- Configuration evidence: the second isolated server used `CACHE_STORE=database`.
- Expected result: database-cache pages should fail if the table is removed.
- Observed result: the dashboard returned HTTP 500. Laravel logged `SQLSTATE[42S02]` for missing table `bdms_cleanup_test_20261128.cache`; the stack included `Illuminate\\Cache\\DatabaseStore`, `app/Support/Dashboard/DashboardMetrics.php:28`, and `app/Http/Controllers/DashboardController.php:13`. Other pages that did not hit the cache happened to return 200. The checkpoint was restored.
- Status: FAIL for removal; restoration completed immediately.
- Classification: `REQUIRED - FRAMEWORK`.

### `cache_locks`

- Clone rows before test: 0; no dependent foreign key.
- Source search found no active `Cache::lock` or `Cache::block` call, but this is the companion table for Laravel's database cache lock contract.
- Expected result: current pages might survive if no lock is acquired.
- Observed result: with database cache enabled, dashboard, reports, donations, and inventory returned 200 after the drop. The table was restored.
- Status: NOT APPROVED for removal because future atomic cache operations are configuration-dependent and the evidence is not sufficient to discard the framework table.
- Classification: `UNRESOLVED - RETAIN`.

## Final combined clone regression

After all candidate checkpoints were restored, the clone table count was again 39. Admin route smoke returned 200 for `/`, `/donors`, `/donations`, `/inventory`, `/disbursements`, `/bank-reconciliation`, `/reports`, `/system-security`, and `/workspaces`. Secretary route smoke returned 200 for operational pages and the expected 403 for `/system-security` and `/workspaces`. The isolated donor CRUD probe created, read, and removed a donor only in the clone. No persistent write was made to the original database.

The expected 403 page generated one browser console error entry because the page is intentionally forbidden. No unexpected application console error was observed during the successful route smoke. The database-cache removal test intentionally generated the documented SQL exception and was restored.

## Removal recommendations

No table meets the required standard for `REMOVAL CANDIDATE - TESTS PASSED`. The recommended action is to retain all 39 tables. In particular, do not remove `migrations`, `cache`, `campaigns`, `workspace_backfill_issues`, or any framework/authentication table based solely on an empty current row count.

No cleanup migration or rollback migration was created. If a future approved removal is requested, it must be implemented as a new reversible migration, after a fresh backup, cloned-database test, rollback test, fresh-install test, and a configuration review proving that the relevant Laravel driver cannot be selected in deployment. The `campaigns` foreign key must be resolved explicitly before any such proposal.

## Audit coverage and limitations

| Measure | Result |
|---|---:|
| Live tables verified | 39 |
| Current columns verified | 466 |
| Tables individually investigated for removal | 10 |
| Tables successfully removed and left removed in clone | 0 |
| Tables retained in final clone | 39 |
| Unresolved candidate tables | 8 |
| Runtime-verified role sessions | Admin and Secretary |
| Browser route features tested | Dashboard, donors, donations, inventory, disbursements, bank reconciliation, reports, system security, workspaces, location access in baseline |
| Laravel tests | 533 passed, 0 known failures |
| JavaScript tests | 6 passed, 0 failures |
| Build | Passed |

Limitations are explicit: the complete write workflows for approvals, payments, reconciliation imports, exports, and attachment uploads were not executed against the clone because they would create or alter business data beyond the focused donor CRUD probe. The Laravel suite's migration-refresh behavior prevents treating it as a dropped-schema test. No production or external MySQL server was used; the verified live connection was the configured local MySQL database.

## Final findings

1. The current physical schema is 39 tables and 466 columns, not the 41/506 figures in the previous audit.
2. The only directly observed removal failure was the `campaigns` foreign key dependency, which MySQL correctly blocked.
3. The `cache` test produced a reproducible dashboard failure under the database cache driver and is required framework infrastructure.
4. Empty tables are not sufficient evidence for deletion. Queue, session, password-reset, cache-lock, workspace-backfill, and security-profile tables remain unresolved or configuration-dependent.
5. Proposed final table count remains **39**. Across the recorded baseline and clone smoke checks, 539 automated tests passed and 0 known automated test failures were observed. No original database record, application source file, migration, ERD, or existing audit report was changed.

