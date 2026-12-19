# Prioritized Database Issue Checklist

Prepared from `docs/database/DATABASE-AUDIT-VERIFICATION.md` and the current repository state. This is a planning and handoff document only.

Verification basis: read-only MySQL metadata inspection, Laravel migration-status inspection, and source review. No database, application code, migration file, seed data, or existing audit document was modified.

## Priority summary

| Priority | Issues | Main decision |
|---|---:|---|
| P0 — High | Missing physical FKs on `bank_withdrawal_disbursement_matches` | Resolve or formally risk-accept before demonstrating bank matching/reconciliation. |
| P1 — High/Medium | Pending data-changing migrations, especially role collapse and inventory workspace repair | Review in dependency order; do not run as an unreviewed batch. |
| P2 — Medium | Seven active tables omitted from Julius's audit | Update the audit/documentation before defense handoff; no schema change is implied. |
| P3 — Low/Medium | Four historical tables absent from the live database | Record as historical/non-live; do not recreate without a retention or migration requirement. |
| P3 — Medium | Migration-ledger filename drift | Reconcile in deployment documentation/validation; do not rename historical migration records casually. |

## 1. Missing tables from Julius's audit

These four names appeared in repository history or migration-source analysis but were not returned by the live `information_schema.TABLES` query. Their absence does not prove that historical data was discarded; it confirms only that they are not tables in the inspected database.

### 1.1 `cash_donations`

- [ ] **Affected object:** `cash_donations`.
- **Current-system effect:** No current live table and no identified dependency in the canonical donation portal. Current cash donations use `contributions`.
- **Severity:** Low.
- **Required change:** Documentation update only, unless a separate approved data-retention or import requirement is discovered.
- **Safest fix:** Keep it documented as a historical/non-live source. Do not recreate it and do not infer data loss from its absence. Verify backups or historical import requirements separately.
- **Before capstone defense:** No, provided the defense documentation clearly identifies `contributions` as the current donation ledger and does not claim `cash_donations` is live.

### 1.2 `in_kind_donations`

- [ ] **Affected object:** `in_kind_donations`.
- **Current-system effect:** No current live table and no identified runtime dependency. Current in-kind donations use `contributions` plus `contribution_items`.
- **Severity:** Low.
- **Required change:** Documentation update only unless historical import/retention is required.
- **Safest fix:** Record it as a historical/non-live table name. Preserve any external backup or source export; do not create a replacement table solely to match the old audit.
- **Before capstone defense:** No, if the current in-kind flow and its canonical tables are documented accurately.

### 1.3 `inventory_transactions`

- [ ] **Affected object:** `inventory_transactions`.
- **Current-system effect:** No current live table and no identified runtime dependency. Current inventory history uses `inventory_stock_movements`, with return records in `inventory_movement_returns`.
- **Severity:** Low.
- **Required change:** Documentation update only unless historical import/retention is required.
- **Safest fix:** Document the replacement/current table graph; do not recreate or alias the old table without a confirmed consumer.
- **Before capstone defense:** No, if the active inventory history is represented by `inventory_stock_movements` and related tables.

### 1.4 `legacy_inventory_items`

- [ ] **Affected object:** `legacy_inventory_items`.
- **Current-system effect:** No current live table and no identified runtime dependency. Current inventory master data uses `inventory_items`.
- **Severity:** Low.
- **Required change:** Documentation update only unless historical import/retention is required.
- **Safest fix:** Mark it as historical/non-live and verify whether any backup or migration source must be retained. Do not recreate it for audit completeness alone.
- **Before capstone defense:** No, provided the active inventory table is identified correctly.

## 2. Current tables omitted from Julius's audit

These tables exist in the current database and are referenced by current models, controllers, services, routes, or feature tests. The issue is an audit/documentation omission, not evidence that the current application is missing these tables.

### 2.1 `bank_match_suggestions`

- [ ] **Affected object:** `bank_match_suggestions`; related workflow: `BankMatchSuggestion` and `WithdrawalMatchSuggestionFinder`.
- **Current-system effect:** Active. It stores suggestions for matching bank withdrawals to `cash_disbursements`; the live estimate was 0 rows, but the table is part of the current workflow.
- **Severity:** Medium.
- **Required change:** Documentation update. No code or schema change is indicated.
- **Safest fix:** Add it to the database inventory and explain that it is a workflow/support table. Keep its current physical FKs to `bank_ledger_entries` and `cash_disbursements`.
- **Before capstone defense:** Yes for the database documentation/handoff, especially if withdrawal matching is demonstrated; no database repair is required for this omission.

### 2.2 `cashbook_adjusting_entries`

- [ ] **Affected object:** `cashbook_adjusting_entries`; Annex 8 adjustments.
- **Current-system effect:** Active. Used by `CashbookController`, `CashbookService`, reports, and `CashbookAnnex8Test`; the live estimate was 1 row.
- **Severity:** Medium.
- **Required change:** Documentation update. No code or schema change is indicated.
- **Safest fix:** Add the table, its `created_by` and `workspace_id` relationships, and its role in Annex 8 to the audit inventory.
- **Before capstone defense:** Yes for accurate Annex 8 documentation; no migration is required solely because Julius omitted it.

### 2.3 `cashbook_bank_deposits`

- [ ] **Affected object:** `cashbook_bank_deposits`; Annex 8 deposit records and source-contribution links.
- **Current-system effect:** Active. Used by Cashbook and bank-ledger workflows; the live estimate was 1 row.
- **Severity:** Medium.
- **Required change:** Documentation update. No code or schema change is indicated.
- **Safest fix:** Add it to the audit inventory and document its links to `contributions`, `users`, `workspaces`, and `bank_ledger_entries`.
- **Before capstone defense:** Yes for accurate financial-module documentation; no schema change is required for the omission itself.

### 2.4 `cashbook_certifications`

- [ ] **Affected object:** `cashbook_certifications`; monthly Annex 8 submission and Admin verification state.
- **Current-system effect:** Active. Used by Cashbook submission/verification/return flows; the live estimate was 0 rows.
- **Severity:** Medium.
- **Required change:** Documentation update. No code or schema change is indicated.
- **Safest fix:** Add it to the inventory and describe the prepared, submitted, verified, and returned states and actor relationships.
- **Before capstone defense:** Yes for accurate Annex 8 and Admin-only approval documentation; no database change is required for the omission itself.

### 2.5 `inventory_donor_alerts`

- [ ] **Affected object:** `inventory_donor_alerts`; low-stock donor recommendation history.
- **Current-system effect:** Active feature support. It is referenced by `LowStockDonorRecommendationService`, the inventory controller, and feature tests; the live estimate was 0 rows.
- **Severity:** Medium.
- **Required change:** Documentation update. No code or schema change is indicated.
- **Safest fix:** Add it to the inventory section and identify its relationship to `inventory_items`, `users`, and `workspaces`.
- **Before capstone defense:** Yes if low-stock donor recommendations are in the stated scope; otherwise document it as an implemented supporting feature. No schema repair is indicated.

### 2.6 `inventory_movement_returns`

- [ ] **Affected object:** `inventory_movement_returns`; inventory return records.
- **Current-system effect:** Active. Used by the return controller/service and inventory tests; the live estimate was 0 rows.
- **Severity:** Medium.
- **Required change:** Documentation update. No code or schema change is indicated.
- **Safest fix:** Add it to the inventory inventory and document its `stock_movement_id` and `created_by` relationships.
- **Before capstone defense:** Yes if returns are included in the demonstrated inventory workflow; no schema change is required for the audit omission.

### 2.7 `system_settings`

- [ ] **Affected object:** `system_settings`; Annex 11 report configuration and system-administration settings.
- **Current-system effect:** Active even though the live row estimate was 0. It is used by system administration and Annex 11 export/report policy.
- **Severity:** Medium.
- **Required change:** Documentation update; confirm deployment configuration has the expected settings before demonstrating Annex 11.
- **Safest fix:** Add it to the audit inventory and document its workspace relationship and expected settings. Do not insert settings as part of this audit.
- **Before capstone defense:** Yes for accurate Annex 11 documentation and demo readiness. A database write is needed only if the application requires actual settings for the demonstration.

## 3. Missing physical foreign keys

### 3.1 `bank_withdrawal_disbursement_matches`

- [ ] **Affected objects:**
  - `bank_withdrawal_disbursement_matches.bank_ledger_entry_id` should reference `bank_ledger_entries.id`.
  - `bank_withdrawal_disbursement_matches.cash_disbursement_id` should reference `cash_disbursements.id`.
  - `database/migrations/2026_09_12_000003_create_bank_withdrawal_disbursement_matches_table.php` declares both relationships, but live MySQL metadata returned only the `workspace_id` FK.
- **Current-system effect:** Active financial workflow. The table is used for outgoing bank withdrawal matching and had an estimated 16 rows. Eloquent/application relationships operate, but the database does not enforce parent existence or the declared cascade behavior for these two columns.
- **Severity:** High.
- **Required change:** Database migration after a controlled read-only orphan check. An application-code change is not currently indicated.
- **Safest fix:** First inspect the live table definition and check for orphaned IDs without modifying data. If clean, add a dedicated repair migration with the two declared FKs and the intended delete actions. If orphaned rows exist, stop and resolve them through an approved data-reconciliation plan before adding constraints. Do not edit the already-run migration or manually alter the live table during a defense audit.
- **Before capstone defense:** Yes if bank withdrawal matching or reconciliation is demonstrated or claimed as production-safe. At minimum, the unresolved FK risk must be explicitly disclosed; the preferred outcome is a tested repair migration applied in a controlled environment.

## 4. Pending migrations

The configured database reported 120 migration ledger rows. These eight migration files are present in the checkout but pending. They should not be run as one unreviewed batch.

### 4.1 Remove empty legacy donation tables

- [ ] **Migration:** `database/migrations/2026_11_10_000001_remove_empty_legacy_donation_tables.php`.
- **Affected tables:** `donations` and `cash_transactions`.
- **Current-system effect:** Both tables exist with estimated 0 rows and are classified as legacy. The migration is data-destructive in intent, although it fails closed if either table is non-empty or has inbound FKs.
- **Severity:** Medium.
- **Required change:** Database migration after backup and retention review; documentation should record the decision.
- **Safest fix:** Confirm exact row counts, inbound FKs, backups, and any external consumers. If approved, run the guarded migration in a controlled deployment; otherwise leave it pending and document the deferral. Do not drop the tables manually.
- **Before capstone defense:** No, unless the defense/deployment process requires a clean migration ledger. It must be explicitly deferred or approved; it should not be silently ignored.

### 4.2 Add staff responsibility roles

- [ ] **Migration:** `database/migrations/2026_11_10_000002_add_staff_responsibility_roles.php`.
- **Affected tables:** `roles`, with possible downstream use by `users` and `workspace_memberships`.
- **Current-system effect:** Pending role rows `staff_1` and `staff_2` may be absent from the live database. This can affect staff-account/RBAC behavior if the current UI or configuration expects them.
- **Severity:** Medium.
- **Required change:** Database migration after confirming the intended RBAC model; no code change is indicated by the audit evidence.
- **Safest fix:** Reconcile this migration with the subsequent role-collapse migration and current Admin-only rules. Verify current role IDs and assignments before applying either migration.
- **Before capstone defense:** Yes if staff responsibility roles are part of the demonstrated scope; otherwise document that the live database has not received this role transition.

### 4.3 Collapse staff responsibility roles to `staff`

- [ ] **Migration:** `database/migrations/2026_11_11_000001_collapse_staff_responsibility_roles_to_staff.php`.
- **Affected tables:** `roles`, `users`, and `workspace_memberships`.
- **Current-system effect:** If `staff_1` or `staff_2` exists, this migration changes user and membership role assignments and deletes unused responsibility-role rows. Its rollback intentionally cannot restore the original mapping.
- **Severity:** High.
- **Required change:** Database migration/data transition after explicit RBAC approval; review current role assignments first.
- **Safest fix:** Take an approved backup/snapshot, record the current role assignments, confirm that collapsing to `staff` matches the current authorization design, then run in the intended migration order. Do not run it independently or use the irreversible `down()` as a rollback plan.
- **Before capstone defense:** Yes for RBAC consistency if the branch is expected to represent the final Admin/Staff model. Resolve through a controlled decision, not by blindly applying it to the demo database.

### 4.4 Remove password-reset token storage

- [ ] **Migration:** `database/migrations/2026_11_28_000001_remove_unused_password_reset_tokens_table.php`.
- **Affected table:** `password_reset_tokens`.
- **Current-system effect:** The table exists with estimated 0 rows. No current reset route was established in the verification; removal could still affect an unreviewed operational reset flow.
- **Severity:** Low.
- **Required change:** Database migration only after confirming password-reset configuration and operational procedures.
- **Safest fix:** Verify routes, password broker configuration, and support procedures. If unused, run the guarded `dropIfExists` migration during controlled deployment; otherwise keep the table and revise the migration plan.
- **Before capstone defense:** No, unless password reset is demonstrated or required by the deployment environment.

### 4.5 Remove cache-lock storage

- [ ] **Migration:** `database/migrations/2026_11_28_000002_remove_unused_cache_locks_table.php`.
- **Affected table:** `cache_locks`.
- **Current-system effect:** The table exists with estimated 0 rows, but the repository defaults `CACHE_STORE` to database. Removing it while database cache/locks are active could break cache lock operations.
- **Severity:** High.
- **Required change:** Configuration decision plus database migration, or migration deferral. No code change is indicated until the deployed cache driver is known.
- **Safest fix:** Confirm the actual deployed cache store and lock usage. If database cache is active, switch to a supported non-database store and verify it before removing the table; otherwise keep the table and defer the migration. Do not apply based on the table being empty.
- **Before capstone defense:** Yes as a configuration-safety decision if the pending migration is part of the deployment; the table itself need not be removed before the defense.

### 4.6 Correct Cebu city/province assignment

- [ ] **Migration:** `database/migrations/2026_12_03_000001_correct_cebu_city_province_assignment.php`.
- **Affected table:** `cities`, specifically code `730600000` / `City of Cebu` and its `province_code`.
- **Current-system effect:** Location lookup data may be incorrect until the migration runs. This affects donor address selection and other PSGC-based forms that use this row.
- **Severity:** Medium.
- **Required change:** Database migration; no application-code change is indicated.
- **Safest fix:** Confirm the current row and expected PSGC reference data in a read-only check, then apply the guarded correction in a controlled deployment and verify affected forms. Do not hand-edit the row outside migration history.
- **Before capstone defense:** Yes if Cebu location data is shown or used in the demo; otherwise it is a correctness fix that can be scheduled before deployment.

### 4.7 Backfill inventory-unit workspace ownership

- [ ] **Migration:** `database/migrations/2026_12_12_000002_backfill_inventory_unit_workspace.php`.
- **Affected table:** `inventory_units`, specifically the `half_sack` unit and a workspace with slug `legacy`.
- **Current-system effect:** Inventory units already have a `workspace_id` column, but workspace ownership may be incomplete. The migration is intended to assign `half_sack` only when a legacy workspace exists.
- **Severity:** High.
- **Required change:** Database migration after verifying workspace rows and current inventory-unit ownership; code change is not indicated.
- **Safest fix:** Run exact read-only checks for workspaces, inventory units, and workspace memberships. If the intended workspace exists and the assignment is correct, apply through the migration runner; if not, resolve tenant ownership first. Do not assume an estimated `TABLE_ROWS` value proves a workspace is absent.
- **Before capstone defense:** Yes if inventory is demonstrated under workspace-scoped behavior; at minimum, verify and disclose the current ownership state.

### 4.8 Repair inventory-unit workspace ownership

- [ ] **Migration:** `database/migrations/2026_12_12_000003_repair_inventory_unit_workspace.php`.
- **Affected table:** `inventory_units`, specifically `half_sack`; fallback selection uses an existing unit workspace or the first active workspace.
- **Current-system effect:** This is a second pending repair for the same ownership issue. It may assign `half_sack` using a broader fallback than the preceding backfill migration.
- **Severity:** High.
- **Required change:** Database migration sequencing/approval; possibly documentation clarification. No application-code change is indicated.
- **Safest fix:** Review the two inventory migrations together, verify their intended order and idempotency, and confirm the selected workspace before applying. Do not run this repair in isolation or rely on its fallback without tenant-owner approval.
- **Before capstone defense:** Yes if workspace-scoped inventory is part of the demo; otherwise it must still be resolved or explicitly documented before deployment.

## 5. Migration-ledger filename drift

- [ ] **Affected migration ledger entries:**
  - `2025_01_01_000000_create_regions_table`
  - `2025_01_01_000001_create_provinces_table`
  - `2025_01_01_000002_create_cities_table`
  - `2025_01_01_000003_create_barangays_table`
  - `2026_10_17_000004z_repair_legacy_destination_tables`
  - `2026_10_17_000004zz_repair_workspace_columns_on_restored_tables`
  - `2026_10_21_000001_fix_contributions_donor_foreign_key`
  - `2026_10_21_000002_make_gina_platform_only_super_admin`
- **Current-system effect:** The live migration ledger contains these names, while exact-name comparison with the current checkout finds no matching migration files for them. The schema may still be correct; this is a migration-history/deployment-validation ambiguity, not proof of a missing table or failed migration.
- **Severity:** Medium.
- **Required change:** Documentation and deployment-validation update. Do not modify the live `migrations` table or rename already-run migration files as a first response.
- **Safest fix:** Create a reviewed reconciliation map showing each ledger entry's replacement/current migration or historical origin. Update CI/deployment checks to understand the repository's migration history. Only use a new corrective migration if a concrete schema discrepancy is confirmed.
- **Before capstone defense:** No for application runtime, but yes for deployment handoff if the team relies on migration-status output as proof that the database is fully synchronized. The discrepancy should be disclosed in the technical documentation.

## Recommended order of work

1. **Before any financial demo:** resolve or formally risk-accept the two missing bank-match FKs after a read-only orphan check.
2. **Before applying pending migrations:** review the role migrations as a sequence, verify cache/password-reset configuration, and inspect inventory workspace ownership.
3. **Before final database documentation handoff:** add the seven active tables and mark the four historical names as non-live.
4. **Before deployment automation relies on migration status:** document the eight ledger filename mappings and update the comparison procedure.
5. **After any approved migration deployment:** rerun read-only metadata checks for tables, columns, FKs, indexes, views, triggers, and migration status.

## Defense readiness verdict

The four absent historical tables and the seven omitted audit tables do not by themselves require schema changes before the capstone defense. They do require accurate documentation so the team does not present a historical table as live or omit an active financial/inventory table.

The missing physical FKs and the pending role/inventory/configuration migrations are the material readiness items. They should be resolved, or explicitly risk-accepted with evidence and a deployment plan, before demonstrating the affected workflows as production-safe. No item in this checklist authorizes running a migration or changing the database.
