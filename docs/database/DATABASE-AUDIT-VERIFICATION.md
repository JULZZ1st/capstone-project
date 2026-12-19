# Database Audit Verification — Current BDMS Implementation

Verification date: 2026-12-14  
Repository branch: `gina`  
Original audit: [`DATABASE_AUDIT.md`](../../DATABASE_AUDIT.md), dated 2026-11-07  
Database: `barangay_donation_system`  
Driver: MySQL

## Executive summary

Julius's `DATABASE_AUDIT.md` is a strong static repository audit, but it is not a complete current-schema sign-off. Its live-database limitations were accurate at the time: the configured database could not then be inspected. This verification completed that missing phase using read-only MySQL `information_schema` queries and Laravel migration-status inspection.

Current live-schema findings:

- 49 InnoDB base tables exist.
- 653 columns and 96 physical foreign-key columns were returned by `information_schema`.
- No live views or triggers were found.
- 42 of the 46 tables listed in Julius's complete inventory still exist.
- Four originally inferred legacy tables are absent: `cash_donations`, `in_kind_donations`, `inventory_transactions`, and `legacy_inventory_items`.
- Seven current tables were missing from the original inventory: `bank_match_suggestions`, `cashbook_adjusting_entries`, `cashbook_bank_deposits`, `cashbook_certifications`, `inventory_donor_alerts`, `inventory_movement_returns`, and `system_settings`.
- The database has 120 migration ledger rows. Eight migration files in the current checkout are still pending; no migrations were run.
- The live `bank_withdrawal_disbursement_matches` table has only its `workspace_id` foreign key. Its expected foreign keys to `bank_ledger_entries` and `cash_disbursements`, declared by the migration, are absent from the live schema. This is the most important confirmed migration/schema inconsistency.

No application code, migration, schema, record, seed, or financial data was changed. Feature tests were inspected but not executed because normal Laravel tests write to a test database and this verification was required to remain read-only.

## Read-only method and evidence

The following read-only checks were used:

1. Read the original `DATABASE_AUDIT.md` without modifying it.
2. Ran `php artisan migrate:status --no-interaction`.
3. Bootstrapped the configured Laravel application only to issue read-only queries against:
   - `information_schema.TABLES`
   - `information_schema.COLUMNS`
   - `information_schema.KEY_COLUMN_USAGE`
   - `information_schema.REFERENTIAL_CONSTRAINTS`
   - `information_schema.STATISTICS`
   - `information_schema.VIEWS`
   - `information_schema.TRIGGERS`
   - the `migrations` table
4. Compared the live table names with the original audit's inventory and current migration/model/source references.

The row figures below are the MySQL InnoDB `TABLE_ROWS` metadata estimate. They are not exact counts and no business-record values were selected.

## Original audit versus current findings

| Original audit finding | Current verification | Result |
|---|---|---|
| Live database inspection was unavailable. | The configured MySQL database is reachable and metadata was returned. | Outdated limitation; now verified. |
| Complete inventory contained 46 tables, all with live existence marked Unknown. | 42 of those names exist live; four do not. | Static inventory was useful but incomplete as a live inventory. |
| Cashbook/Annex 8 tables were not listed. | `cashbook_adjusting_entries`, `cashbook_bank_deposits`, and `cashbook_certifications` exist and are used by current controllers/services/tests. | Missing from original audit. |
| Bank matching was represented by `bank_withdrawal_disbursement_matches`. | `bank_match_suggestions` is also live and used by the current suggestion workflow. | Missing current table. |
| Inventory maintenance was represented by stock movements only. | `inventory_donor_alerts` and `inventory_movement_returns` are live and used by current services/controllers/tests. | Missing current tables. |
| Annex 11 settings were not listed as a table. | `system_settings` exists and is read/written by system-security and Annex 11 report services. | Missing current table. |
| `cash_donations`, `in_kind_donations`, `inventory_transactions`, and `legacy_inventory_items` were treated as migration-source candidates. | None of these four tables exists in the current database. | Repository history only; not live tables. |
| `donations` and `cash_transactions` were classified as legacy. | Both exist, but each has an estimated 0 rows and current dashboard tests deliberately ignore them. | Classification remains appropriate. |
| `campaigns` was classified as retained legacy. | It exists with an estimated 2 rows and remains a physical parent of `contributions.campaign_id`; current UI does not expose campaign controls. | Classification remains appropriate; do not remove without historical/FK review. |
| Foreign-key claims were migration-inferred. | Live constraints were queried directly. Most match, but the two parent FKs on `bank_withdrawal_disbursement_matches` are absent. | One confirmed live migration/schema drift. |
| No triggers, views, routines, or procedures were statically found. | Live views and triggers query returned none. | Confirmed for views/triggers; routines were not found by the inspected metadata query. |

## Current table inventory and classification

Classification uses the original audit's terms with one additional practical label: **Maintenance** means an operational diagnostic table used by repair/backfill tooling rather than a normal end-user workflow.

| Table | Exists | Estimated rows | Current classification | Current usage/evidence |
|---|---:|---:|---|---|
| `bank_ledger_entries` | Yes | 45 | Active | `BankLedgerEntry`; bank pages, statement import, matching, reconciliation, reports. |
| `bank_match_suggestions` | Yes | 0 | Active | `BankMatchSuggestion`; `WithdrawalMatchSuggestionFinder`; controller suggestion/rejection workflow. |
| `bank_reconciliations` | Yes | 7 | Active | `BankReconciliation`; reconciliation periods, Annex 11, submission and Admin approval. |
| `bank_withdrawal_disbursement_matches` | Yes | 16 | Active, FK drift | `BankWithdrawalDisbursementMatch`; outgoing withdrawal matching. Parent FKs are absent live. |
| `barangays` | Yes | 42,160 | Active reference | PSGC seeder/package and location lookup used by donor forms. |
| `cache` | Yes | 4 | Requires investigation | Database cache table; depends on deployed `CACHE_STORE`. |
| `cache_locks` | Yes | 0 | Requires investigation / pending removal | Database cache lock table; a pending migration drops it, while database cache remains the default configuration. |
| `campaigns` | Yes | 2 | Legacy/retained | `Campaign` model and sample-data seeder; no current campaign UI; still referenced by `contributions.campaign_id`. |
| `cash_disbursement_payments` | Yes | 17 | Active | Actual payment/release records; cheque/PDC and supporting-document fields. |
| `cash_disbursements` | Yes | 30 | Active | Fund requests, approval, voucher, void, payment, and outgoing reconciliation workflows. |
| `cash_transactions` | Yes | 0 | Legacy | Older cash representation; current dashboard regression coverage proves it is ignored. |
| `cashbook_adjusting_entries` | Yes | 1 | Active | Annex 8 cashbook adjustments, reconciliation calculations, reports, and tests. |
| `cashbook_bank_deposits` | Yes | 1 | Active | Annex 8 bank deposits, source-contribution links, documents, and bank ledger links. |
| `cashbook_certifications` | Yes | 0 | Active | Monthly Cashbook submission, Admin verification/return, and clearance guard. |
| `cities` | Yes | 1,642 | Active reference | PSGC location lookup and donor address workflow. |
| `contribution_evidence` | Yes | 0 | Active | Donation receipts, bank-transfer proof, certificates, deeds, and document review. |
| `contribution_items` | Yes | 4 | Active | In-kind contribution lines linked to inventory items and stock-in movements. |
| `contributions` | Yes | 19 | Active | Canonical cash/in-kind donation ledger, verification, cheque/PDC, evidence, and reconciliation source. |
| `disbursement_vouchers` | Yes | 12 | Active | Voucher generation, signed-voucher upload, and Admin review. |
| `donations` | Yes | 0 | Legacy | Older donation representation; current portal uses `contributions`. Its live FK points to `legacy_donors`, not current `donors`. |
| `donors` | Yes | 13 | Active | Canonical donor profiles and contribution relationship. |
| `dv_number_sequences` | Yes | 3 | Active | Per-workspace disbursement-voucher number generation. |
| `failed_jobs` | Yes | 0 | Requires investigation | Laravel failed-job storage; depends on queue operations. |
| `inventory_categories` | Yes | 22 | Active | Database-backed inventory category reference data and CRUD. |
| `inventory_donor_alerts` | Yes | 0 | Active | Low-stock donor recommendation history; service, controller, and feature tests reference it. |
| `inventory_items` | Yes | 10 | Active | Current inventory balances and item master records. |
| `inventory_movement_returns` | Yes | 0 | Active | Return records for stock movements; current return controller/service and tests reference it. |
| `inventory_stock_movements` | Yes | 10 | Active | Stock-in, stock-out, adjustment, return, quantity-before/after history. |
| `inventory_subcategories` | Yes | 24 | Active | Inventory classification and item relationships. |
| `inventory_units` | Yes | 16 | Active | Database-backed units and workspace-scoped item validation. |
| `job_batches` | Yes | 0 | Requires investigation | Laravel queue-batch metadata; live worker configuration must confirm use. |
| `jobs` | Yes | 0 | Requires investigation | Database queue table; `.env.example` and Laravel config default to database queues. |
| `legacy_donors` | Yes | 2 | Legacy | Historical donor preservation/import source; no normal current workflow. |
| `migrations` | Yes | 120 | Active framework | Laravel migration ledger. |
| `password_reset_tokens` | Yes | 0 | Requires investigation / pending removal | No current reset route was established; a pending migration drops the table. |
| `provinces` | Yes | 82 | Active reference | PSGC location lookup and donor address workflow. |
| `reconciliation_discrepancies` | Yes | 6 | Active | Reconciliation discrepancy evidence, Admin review, resolution, and carry-forward handling. |
| `regions` | Yes | 18 | Active reference | PSGC location lookup and donor address workflow. |
| `roles` | Yes | 2 | Active | Admin/Staff role records and authorization relationships. |
| `security_activity_events` | Yes | 221 | Active | Security and business audit events, actor/user links, reports, and system administration. |
| `security_permission_user` | Yes | 92 | Active | User-to-security-permission assignments. |
| `security_permissions` | Yes | 11 | Active | Fine-grained permission definitions and security administration. |
| `sessions` | Yes | 0 | Requires investigation | Database session storage; default configuration is database-backed. |
| `system_settings` | Yes | 0 | Active | Annex 11 settings such as accountant, telephone, bank branch, and account number. |
| `user_security_profiles` | Yes | 12 | Active | Per-user security profile and two-factor policy fields. |
| `users` | Yes | 20 | Active | Authentication, actors, ownership, approvals, and audit references. |
| `workspace_backfill_issues` | Yes | 0 | Maintenance | Workspace assignment diagnostics used by backfill/repair tooling and tests. |
| `workspace_memberships` | Yes | 16 | Active | User-to-workspace membership and role assignment. |
| `workspaces` | Yes | 0 | Active schema | Workspace tenant boundary; current metadata estimate shows no rows and should be checked operationally. |

### Tables inferred by the original audit but absent live

These names occur in historical import/preservation migrations but were not returned by the live `information_schema.TABLES` query:

- `cash_donations`
- `in_kind_donations`
- `inventory_transactions`
- `legacy_inventory_items`

Their absence is not evidence that historical source data was safely discarded; it only establishes that these tables are not present in the inspected database.

### Live tables missing from the original audit

These are current implementation tables and should be included in any revised audit:

- `bank_match_suggestions`
- `cashbook_adjusting_entries`
- `cashbook_bank_deposits`
- `cashbook_certifications`
- `inventory_donor_alerts`
- `inventory_movement_returns`
- `system_settings`

## Live columns and primary keys

The following is the exact live column order returned from `information_schema.COLUMNS`. Every listed table uses the shown primary key; code columns such as PSGC codes and cache keys are intentional non-integer primary keys.

```text
bank_ledger_entries [PK id]: id, workspace_id, bank_account, statement_id, duplicate_fingerprint, description, reference_number, amount, transaction_date, transaction_type, payment_method, status, matched_contribution_id, cashbook_bank_deposit_id, matched_by, matched_at, reconciled_by, reconciled_at, notes, discrepancy_amount, discrepancy_reason, created_at, updated_at, supporting_document_path, supporting_document_original_name, supporting_document_mime_type, supporting_document_size
bank_match_suggestions [PK id]: id, workspace_id, bank_ledger_entry_id, cash_disbursement_id, status, score, match_reasons, reviewed_by, reviewed_at, created_at, updated_at
bank_reconciliations [PK id]: id, workspace_id, bank_account, date, period_start, period_end, opening_balance, book_opening_balance, bank_ending_balance, cash_in, calculated_bank_cash_in, cash_out, calculated_bank_cash_out, financial_ledger_cash_in, financial_ledger_cash_out, closing_balance, financial_ledger_ending_balance, reconciliation_difference, accounting_adjustment, adjusted_bank_balance, adjusted_book_balance, unresolved_discrepancy_amount, status, prepared_by, submitted_at, approved_by, approved_at, rejection_reason, correction_requested_by, correction_requested_at, correction_count, locked_by, locked_at, calculated_at, notes, annex11_configuration_snapshot, statement_source, statement_document_path, statement_document_original_name, statement_document_mime_type, statement_document_size, statement_document_uploaded_by, statement_document_uploaded_at, created_at, updated_at
bank_withdrawal_disbursement_matches [PK id]: id, workspace_id, bank_ledger_entry_id, cash_disbursement_id, created_at, updated_at
barangays [PK code]: code, name, city_code, created_at, updated_at
cache [PK key]: key, value, expiration
cache_locks [PK key]: key, owner, expiration
campaigns [PK id]: id, workspace_id, name, slug, description, status, starts_at, ends_at, created_at, updated_at
cash_disbursement_payments [PK id]: id, workspace_id, bank_account, cash_disbursement_id, payment_date, amount, payment_method, instrument_type, maturity_date, reference_number, released_by, released_at, created_at, updated_at, supporting_document_path, supporting_document_original_name, supporting_document_mime_type, supporting_document_size, cheque_status, cheque_status_date, cheque_status_reference, cheque_status_explanation, cheque_status_updated_by, cheque_status_updated_at, cheque_status_document_path, cheque_status_document_original_name, cheque_status_document_mime_type, cheque_status_document_size, cheque_status_document_uploaded_by, cheque_status_document_uploaded_at
cash_disbursements [PK id]: id, workspace_id, amount, purpose, expense_category, request_type, emergency_category, recipient, payee_address, province, city_municipality, barangay, payee_tin, fund_source, obr_number, dv_number, treasurer_certified_by, treasurer_certified_at, treasurer_certification_notes, treasurer_signature_path, treasurer_signature_hash, treasurer_signature_confirmed_at, requested_date, notes, supporting_reference, requested_by, approved_by, status, signed_voucher_status, signed_voucher_request_reason, signed_voucher_requested_by, signed_voucher_requested_at, payment_status, disbursed_at, approved_at, approver_signature_path, approver_signature_hash, approver_signature_confirmed_at, rejected_at, rejection_reason, voided_at, voided_by, void_reason, created_at, updated_at
cash_transactions [PK id]: id, donor_name, amount, purpose, received_at, status, notes, created_at, updated_at
cashbook_adjusting_entries [PK id]: id, workspace_id, created_by, bank_account, transaction_date, reference_number, description, explanation, direction, adjustment_type, amount, evidence_path, created_at, updated_at
cashbook_bank_deposits [PK id]: id, workspace_id, created_by, source_contribution_id, deposit_date, amount, reference_number, bank_account, remarks, supporting_document_path, supporting_document_original_name, supporting_document_mime_type, supporting_document_size, created_at, updated_at
cashbook_certifications [PK id]: id, workspace_id, year, month, status, prepared_by, submitted_at, verified_by, verified_at, returned_by, returned_at, remarks, treasurer_name, certification_date, created_at, updated_at
cities [PK code]: code, name, region_code, province_code, is_city, city_class, created_at, updated_at
contribution_evidence [PK id]: id, workspace_id, contribution_id, document_type, disk, path, original_name, mime_type, size, uploaded_by, created_at, updated_at
contribution_items [PK id]: id, workspace_id, contribution_id, inventory_item_id, name, category, category_description, subcategory, quantity, unit, condition, expiration_date, brand, model, serial_number, estimated_value, notes, created_at, updated_at, product_description, base_unit, conversion_factor, equivalent_quantity, estimated_unit_value
contributions [PK id]: id, workspace_id, receipt_number, donor_id, campaign_id, created_by, verified_by, type, status, amount, purpose_type, purpose_name, payment_method, instrument_type, maturity_date, payment_method_name, reference_number, check_number, bank_name, registered_bank_account, reconciliation_bank_account, official_receipt_number, certificate_requested, certificate_status, certificate_issued_by, certificate_issued_at, deed_declined, deed_decline_reason, document_review_status, document_request_reason, documents_requested_by, documents_requested_at, donor_tin, notes, photo_path, received_at, verified_at, created_at, updated_at, voided_at, voided_by, void_reason, check_date, bank_deposit_date, cheque_status, cheque_status_date, cheque_status_reference, cheque_status_explanation, cheque_status_updated_by, cheque_status_updated_at, cheque_status_document_path, cheque_status_document_original_name, cheque_status_document_mime_type, cheque_status_document_size, cheque_status_document_uploaded_by, cheque_status_document_uploaded_at
disbursement_vouchers [PK id]: id, workspace_id, cash_disbursement_id, document_type, review_status, disk, path, original_name, mime_type, size, uploaded_by, reviewed_by, reviewed_at, review_reason, created_at, updated_at
donations [PK id]: id, donor_id, donation_type, amount, description, received_at, created_at, updated_at
donors [PK id]: id, workspace_id, donor_type, first_name, middle_name, suffix, last_name, full_name, contact_person, address, contact_number, email, tin, notes, created_at, updated_at, barangay, city_municipality, province, region, barangay_area, status, preferred_contact_method
dv_number_sequences [PK id]: id, workspace_id, period, last_number, created_at, updated_at
failed_jobs [PK id]: id, uuid, connection, queue, payload, exception, failed_at
inventory_categories [PK id]: id, workspace_id, key, label, is_active, created_at, updated_at
inventory_donor_alerts [PK id]: id, workspace_id, inventory_item_id, status, triggered_at, handled_at, handled_by, created_at, updated_at
inventory_items [PK id]: id, sku, brand_name, workspace_id, name, category, inventory_subcategory_id, unit, base_unit_factor, base_unit, quantity, current_quantity, minimum_reserve_quantity, estimated_unit_value, expires_at, batch_number, storage_location, classification, notes, description, received_at, last_audited_at, last_movement_at, status, created_by, updated_by, created_at, updated_at
inventory_movement_returns [PK id]: id, stock_movement_id, created_by, quantity, returned_at, reference_number, idempotency_key, created_at, updated_at
inventory_stock_movements [PK id]: id, workspace_id, inventory_item_id, contribution_item_id, created_by, movement_type, quantity, quantity_before, quantity_after, reason, reference_number, remarks, created_at, updated_at, transaction_reference, batch_number, expected_return_at, responsible_party, processed_at, returned_quantity
inventory_subcategories [PK id]: id, workspace_id, inventory_category_id, key, label, is_active, created_at, updated_at
inventory_units [PK id]: id, workspace_id, key, label, is_active, created_at, updated_at
job_batches [PK id]: id, name, total_jobs, pending_jobs, failed_jobs, failed_job_ids, options, cancelled_at, created_at, finished_at
jobs [PK id]: id, queue, payload, attempts, reserved_at, available_at, created_at
legacy_donors [PK id]: id, donor_type, first_name, last_name, full_name, contact_person, address, barangay, city_municipality, province, barangay_area, status, contact_number, preferred_contact_method, email, notes, created_at, updated_at
migrations [PK id]: id, migration, batch
password_reset_tokens [PK email]: email, token, created_at
provinces [PK code]: code, name, region_code, created_at, updated_at
reconciliation_discrepancies [PK id]: id, workspace_id, bank_reconciliation_id, reported_by, bank_ledger_entry_id, system_record_type, system_record_id, type, custom_type, classification, amount, explanation, resolution_explanation, evidence_reference, evidence_path, resolution_evidence_path, resolution_status, admin_review_status, admin_reviewed_by, admin_reviewed_at, admin_review_note, adjustment_amount, carry_forward, resolved_by, resolved_at, created_at, updated_at, cleared_bank_ledger_entry_id, cleared_at
regions [PK code]: code, name, short_name, created_at, updated_at
roles [PK id]: id, name, display_name, description, created_at, updated_at
security_activity_events [PK id]: id, workspace_id, user_id, actor_id, action, summary, metadata, ip_address, occurred_at, created_at, updated_at
security_permission_user [PK id]: id, user_id, security_permission_id, granted_by, created_at, updated_at
security_permissions [PK id]: id, key, name, description, sort_order, created_at, updated_at
sessions [PK id]: id, user_id, ip_address, user_agent, payload, last_activity
system_settings [PK id]: id, workspace_id, key, value, created_at, updated_at
user_security_profiles [PK id]: id, user_id, two_factor_enabled, two_factor_enforced, two_factor_verified_at, security_key_suffix, created_at, updated_at
users [PK id]: id, role_id, first_name, last_name, name, email, email_verified_at, password, must_change_password, temporary_password_encrypted, status, last_login_at, remember_token, created_at, updated_at
workspace_backfill_issues [PK id]: id, table_name, record_id, issue_type, details, created_at, updated_at
workspace_memberships [PK id]: id, workspace_id, user_id, role_id, status, created_by, created_at, updated_at
workspaces [PK id]: id, name, slug, status, created_at, updated_at
```

## Physical foreign-key verification

The following relationships were returned by live MySQL metadata. All observed constraints use `ON UPDATE NO ACTION`; the delete action is shown in parentheses.

```text
bank_ledger_entries:
  cashbook_bank_deposit_id -> cashbook_bank_deposits.id (SET NULL)
  matched_by -> users.id (SET NULL)
  matched_contribution_id -> contributions.id (SET NULL)
  reconciled_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (SET NULL)
bank_match_suggestions:
  bank_ledger_entry_id -> bank_ledger_entries.id (CASCADE)
  cash_disbursement_id -> cash_disbursements.id (CASCADE)
  reviewed_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (CASCADE)
bank_reconciliations:
  approved_by -> users.id (SET NULL)
  correction_requested_by -> users.id (SET NULL)
  locked_by -> users.id (SET NULL)
  prepared_by -> users.id (SET NULL)
  statement_document_uploaded_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (SET NULL)
bank_withdrawal_disbursement_matches:
  workspace_id -> workspaces.id (SET NULL)
  NOTE: no live FK was returned for bank_ledger_entry_id or cash_disbursement_id.
campaigns:
  workspace_id -> workspaces.id (SET NULL)
cash_disbursement_payments:
  cash_disbursement_id -> cash_disbursements.id (CASCADE)
  cheque_status_updated_by -> users.id (SET NULL)
  released_by -> users.id (RESTRICT)
  workspace_id -> workspaces.id (CASCADE)
cash_disbursements:
  approved_by -> users.id (SET NULL)
  requested_by -> users.id (RESTRICT)
  signed_voucher_requested_by -> users.id (SET NULL)
  treasurer_certified_by -> users.id (SET NULL)
  voided_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (SET NULL)
cashbook_adjusting_entries:
  created_by -> users.id (RESTRICT)
  workspace_id -> workspaces.id (CASCADE)
cashbook_bank_deposits:
  created_by -> users.id (RESTRICT)
  source_contribution_id -> contributions.id (SET NULL)
  workspace_id -> workspaces.id (CASCADE)
cashbook_certifications:
  prepared_by -> users.id (SET NULL)
  returned_by -> users.id (SET NULL)
  verified_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (CASCADE)
contribution_evidence:
  contribution_id -> contributions.id (CASCADE)
  uploaded_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (CASCADE)
contribution_items:
  contribution_id -> contributions.id (RESTRICT)
  inventory_item_id -> inventory_items.id (RESTRICT)
  workspace_id -> workspaces.id (SET NULL)
contributions:
  campaign_id -> campaigns.id (SET NULL)
  certificate_issued_by -> users.id (SET NULL)
  cheque_status_document_uploaded_by -> users.id (SET NULL)
  cheque_status_updated_by -> users.id (SET NULL)
  created_by -> users.id (SET NULL)
  documents_requested_by -> users.id (SET NULL)
  donor_id -> donors.id (RESTRICT)
  verified_by -> users.id (SET NULL)
  voided_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (SET NULL)
disbursement_vouchers:
  cash_disbursement_id -> cash_disbursements.id (CASCADE)
  reviewed_by -> users.id (SET NULL)
  uploaded_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (CASCADE)
donations:
  donor_id -> legacy_donors.id (CASCADE)
donors:
  workspace_id -> workspaces.id (SET NULL)
dv_number_sequences:
  workspace_id -> workspaces.id (CASCADE)
inventory_donor_alerts:
  handled_by -> users.id (SET NULL)
  inventory_item_id -> inventory_items.id (CASCADE)
  workspace_id -> workspaces.id (CASCADE)
inventory_items:
  created_by -> users.id (SET NULL)
  inventory_subcategory_id -> inventory_subcategories.id (SET NULL)
  updated_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (SET NULL)
inventory_movement_returns:
  created_by -> users.id (SET NULL)
  stock_movement_id -> inventory_stock_movements.id (RESTRICT)
inventory_stock_movements:
  contribution_item_id -> contribution_items.id (RESTRICT)
  created_by -> users.id (SET NULL)
  inventory_item_id -> inventory_items.id (RESTRICT)
  workspace_id -> workspaces.id (SET NULL)
inventory_subcategories:
  inventory_category_id -> inventory_categories.id (CASCADE)
  workspace_id -> workspaces.id (SET NULL)
inventory_units:
  workspace_id -> workspaces.id (SET NULL)
reconciliation_discrepancies:
  cleared_bank_ledger_entry_id -> bank_ledger_entries.id (SET NULL)
  admin_reviewed_by -> users.id (SET NULL)
  bank_ledger_entry_id -> bank_ledger_entries.id (SET NULL)
  bank_reconciliation_id -> bank_reconciliations.id (CASCADE)
  reported_by -> users.id (SET NULL)
  resolved_by -> users.id (SET NULL)
  workspace_id -> workspaces.id (SET NULL)
security_activity_events:
  actor_id -> users.id (SET NULL)
  user_id -> users.id (SET NULL)
  workspace_id -> workspaces.id (SET NULL)
security_permission_user:
  granted_by -> users.id (SET NULL)
  security_permission_id -> security_permissions.id (CASCADE)
  user_id -> users.id (CASCADE)
system_settings:
  workspace_id -> workspaces.id (CASCADE)
user_security_profiles:
  user_id -> users.id (CASCADE)
users:
  role_id -> roles.id (RESTRICT)
workspace_memberships:
  created_by -> users.id (SET NULL)
  role_id -> roles.id (RESTRICT)
  user_id -> users.id (CASCADE)
  workspace_id -> workspaces.id (CASCADE)
```

### Relationships that are not physical foreign keys

- `reconciliation_discrepancies.system_record_type` plus `system_record_id` is an application-level polymorphic-style reference. MySQL does not enforce it.
- PSGC relationships such as `barangays.city_code`, `cities.province_code`, `cities.region_code`, and `provinces.region_code` are code-based references without physical foreign keys in the live schema.
- `sessions.user_id` is indexed by the Laravel session migration but has no physical FK.
- Eloquent relationships are not evidence of a database constraint. The missing parent FKs on `bank_withdrawal_disbursement_matches` demonstrate why both model and live-metadata checks are required.

## Current implementation verification

### Cashbook / COA Annex 8

Confirmed active tables:

- `cashbook_bank_deposits`: source contribution, date, amount, reference, bank account, supporting-document metadata.
- `cashbook_adjusting_entries`: inflow/outflow adjustments and evidence path.
- `cashbook_certifications`: monthly prepared/submitted/verified/returned state.

Relevant implementation evidence:

- `routes/web.php:48-58` exposes Cashbook, deposit, adjustment, submission, and Admin verification routes.
- `app/Http/Controllers/CashbookController.php:26-163` handles deposits, adjusting entries, submission, verification, and return-for-correction.
- `app/Services/Cashbook/CashbookService.php:13-172` computes available cash, bank deposits, adjustments, and certification state.
- `database/migrations/2026_12_04_000003_add_cashbook_annex8_support.php:12-65` creates the bank-deposit/certification structures and links deposits to bank ledger entries.
- `tests/Feature/CashbookAnnex8Test.php:19` covers Annex 8 deposit, adjustment, certification, locking, and bank-account behavior.

The original audit was incomplete here because all three Cashbook tables were absent from its inventory.

### Bank Transactions, cheque/PDC tracking, and reconciliation

Confirmed active tables:

- `bank_ledger_entries`
- `bank_reconciliations`
- `reconciliation_discrepancies`
- `bank_withdrawal_disbursement_matches`
- `bank_match_suggestions`
- `cashbook_bank_deposits`
- `contributions` and `cash_disbursement_payments` for incoming/outgoing cheque and PDC state

Relevant implementation evidence:

- `routes/web.php:122-164` exposes deposits, withdrawals, cheques, statement documents, discrepancy workflows, imports, matching, finalization, and reconciliation.
- `app/Http/Controllers/BankReconciliationController.php:49-66` provides the four bank-transaction pages.
- `app/Http/Controllers/BankReconciliationController.php:863-923` handles manual statement transactions, period submission, and Admin approval.
- `app/Http/Controllers/BankReconciliationController.php:1066-1239` handles statement import, withdrawal matching/finalization, and incoming ledger reconciliation.
- `app/Services/BankReconciliation/ImportBankStatement.php:19` imports statement rows and detects duplicates.
- `app/Services/BankReconciliation/UpdateChequeStatus.php:13` defines cheque-status transitions.
- `app/Services/BankReconciliation/ClearIncomingCheque.php:14` posts the incoming cheque clearance into the financial/bank flow.
- `app/Services/BankReconciliation/ReconciliationApprovalService.php:15` controls period submission, approval, rejection, and locking.
- `app/Services/BankReconciliation/WithdrawalMatchSuggestionFinder.php:10` uses `bank_match_suggestions`.
- `tests/Feature/BankTransactionPagesTest.php:16`, `BankStatementImportRegressionTest.php:17`, `ScannedBankStatementTest.php:14`, `ChequeStatusTest.php:22`, `BankReconciliationTest.php`, and `ReconciliationPeriodTest.php` provide current workflow evidence.

The database confirms these tables exist, but the physical FK gap in `bank_withdrawal_disbursement_matches` means the live database does not fully enforce the relationships declared by its migration.

### Fund requests and actual payments

The canonical outgoing-money model is `cash_disbursements` plus `disbursement_vouchers` and `cash_disbursement_payments`. This matches the current route/service/model design rather than the older `cash_transactions` representation.

- `routes/web.php:165-180` exposes the fund-request, voucher, payment, approval, rejection, and void flows.
- `app/Http/Controllers/DisbursementController.php:36` is the current controller.
- `app/Models/CashDisbursement.php:11` and `CashDisbursementPayment.php:9` are the current Eloquent models.
- `tests/Feature/DisbursementWorkflowTest.php:19` covers the current request/approval/payment workflow.
- Outgoing bank matching consumes approved, active disbursements through `bank_withdrawal_disbursement_matches`; this relationship is application-active even though two physical FKs are missing live.

### Donation Portal

The current donation model is `contributions`, `contribution_items`, and `contribution_evidence`, with `donors` and `users` relationships. The current portal routes are `routes/web.php:67-79`, and the controller is `app/Http/Controllers/DonationPortalController.php:32`.

`donations` remains a legacy model/table. Its live `donor_id` points to `legacy_donors`, which confirms that it is not the current donor/contribution graph.

### In-Kind Inventory

The active inventory graph is:

```text
inventory_categories -> inventory_subcategories -> inventory_items
contributions -> contribution_items -> inventory_items
inventory_items -> inventory_stock_movements -> inventory_movement_returns
inventory_items -> inventory_donor_alerts
```

Relevant evidence includes `app/Models/InventoryItem.php:10`, `InventoryStockMovement.php:9`, `InventoryMovementReturn.php:7`, and `InventoryDonorAlert.php:8`; inventory routes are `routes/web.php:81-119`; and feature coverage includes `InKindInventoryPostingTest.php:20`, `InventoryManagementTest.php`, `LowStockDonorRecommendationTest.php`, and `InventoryCategoryManagementTest.php`.

The original audit correctly identified the core inventory tables but omitted the return and donor-alert tables.

### System Administration and audit logging

The active security graph is:

```text
roles -> users -> workspace_memberships -> workspaces
users <-> security_permissions through security_permission_user
users -> user_security_profiles
users -> security_activity_events through user_id and actor_id
```

`routes/web.php:202-220` restricts System Administration routes to Admin. `app/Models/SecurityActivityEvent.php:9` and `app/Services/SystemSecurity/SystemSecurityDashboardQuery.php` support the audit trail. `SystemSetting` is used by `SystemSecurityController` and Annex 11 export policy, so `system_settings` is active despite an estimated zero rows. `tests/Feature/SystemSecurityAdministrationTest.php:13` and `SystemSecurityStaffAccountTest.php` cover the administration workflow.

## Migration status and schema consistency

`php artisan migrate:status --no-interaction` returned 120 current migration ledger rows. The following eight migration files are present in the checkout but remain **Pending** in the configured database:

```text
2026_11_10_000001_remove_empty_legacy_donation_tables
2026_11_10_000002_add_staff_responsibility_roles
2026_11_11_000001_collapse_staff_responsibility_roles_to_staff
2026_11_28_000001_remove_unused_password_reset_tokens_table
2026_11_28_000002_remove_unused_cache_locks_table
2026_12_03_000001_correct_cebu_city_province_assignment
2026_12_12_000002_backfill_inventory_unit_workspace
2026_12_12_000003_repair_inventory_unit_workspace
```

The migration ledger also contains eight names that do not exactly match a current migration filename: the four PSGC package migration names and historical `2026_10_17_000004z`, `2026_10_17_000004zz`, `2026_10_21_000001_fix_contributions_donor_foreign_key`, and `2026_10_21_000002_make_gina_platform_only_super_admin` entries. The repository contains reconciliation/repair migrations around these areas, so this is migration-history drift rather than proof of missing schema; it should be documented before deployment automation relies on filename-set equality.

The two latest Julius migrations are pending and were not executed:

- `database/migrations/2026_12_12_000002_backfill_inventory_unit_workspace.php`
- `database/migrations/2026_12_12_000003_repair_inventory_unit_workspace.php`

The live `inventory_units.workspace_id` column already exists, but the pending migrations may change data ownership for the `half_sack` unit. This requires a controlled deployment decision, not an audit-time migration run.

## Confirmed discrepancies, outdated findings, and missing items

### Confirmed accurate findings

- `contributions` is the canonical donation table used by the current portal, reports, inventory posting, and bank reconciliation.
- `cash_transactions` and `donations` are retained legacy representations and are not current dashboard sources.
- `campaigns` is retained but no longer has current campaign controls; its physical FK from `contributions` means it is not safe to drop solely from UI absence.
- `legacy_donors` is a migration/preservation source rather than the current donor table.
- Framework tables remain configuration-dependent and should not be classified by name alone.
- `workspace_backfill_issues` is maintenance/diagnostic data, not a normal transaction table.
- No cleanup should be performed from static usage evidence alone.

### Outdated or incomplete findings

- Live existence is no longer Unknown for the configured database; it is now confirmed for 49 tables.
- The original inventory omitted seven active/current tables listed above.
- The original inferred four legacy tables that are absent live should not be described as current database tables.
- The original FK section was necessarily migration-based. Live metadata shows the `bank_withdrawal_disbursement_matches` parent-FK gap.
- The original classification counts of 30 Active, 4 Possibly Unused, 8 Legacy, and 4 Requires Further Investigation describe the 46-row repository inventory, not the current 49-table live schema.

### Missing or incomplete physical relationships

1. `bank_withdrawal_disbursement_matches.bank_ledger_entry_id` has no live FK to `bank_ledger_entries.id`.
2. `bank_withdrawal_disbursement_matches.cash_disbursement_id` has no live FK to `cash_disbursements.id`.
3. The application and migration both assume these relationships, so orphan prevention and cascade behavior are currently not database-enforced.
4. `reconciliation_discrepancies.system_record_type/system_record_id` is intentionally application-level and must not be mistaken for a missing normal FK without reviewing the polymorphic design.

### Potentially unused or legacy tables requiring investigation

- `donations`, `cash_transactions`, and `campaigns`: live legacy/retained tables; `campaigns` has data and remains an FK parent.
- `legacy_donors`: live import/preservation table with estimated rows.
- `password_reset_tokens` and `cache_locks`: live but have pending removal migrations. The configured default session/cache/queue behavior must be confirmed before those migrations are applied.
- `sessions`, `cache`, `jobs`, `job_batches`, and `failed_jobs`: framework tables whose necessity depends on the deployed environment and worker configuration.
- `workspace_backfill_issues`: currently empty by metadata estimate but still referenced by maintenance code and tests.
- `workspaces`: metadata estimates zero rows while `workspace_memberships` has estimated rows. Because InnoDB `TABLE_ROWS` is approximate and no record values were queried, this requires an exact operational check before diagnosing tenant-data inconsistency.

## Risks and recommendations

1. **Repair or explicitly document the missing match-table FKs.** Compare the live `SHOW CREATE TABLE bank_withdrawal_disbursement_matches` with the migration and add a controlled repair migration only after confirming the table has no orphaned IDs. This verification did not modify it.
2. **Resolve pending migration sequencing before deployment.** The pending role, legacy-table, framework-table, PSGC, and inventory-unit migrations have different risk profiles and should not be applied as an unreviewed batch.
3. **Review migration-ledger filename drift.** Preserve the existing ledger history, but document the reconciliation migrations and renamed historical entries so deployment checks do not incorrectly report false missing migrations.
4. **Keep legacy tables until retention is approved.** `campaigns` and `legacy_donors` have live dependencies/data indicators; `donations` and `cash_transactions` should be archived or dropped only after confirming retention and external-consumer requirements.
5. **Verify runtime framework storage settings.** Confirm actual `SESSION_DRIVER`, `CACHE_STORE`, queue connection, workers, and password-reset behavior before applying pending removal migrations.
6. **Validate workspace ownership operationally.** Use exact read-only counts and orphan checks in an approved maintenance window, especially around `inventory_units.workspace_id` and workspace membership data.
7. **Re-run the metadata snapshot after any approved migration deployment.** Recheck tables, columns, FKs, indexes, views, triggers, and migration status; do not rely on model relationships alone.

## Final verdict on Julius's audit

**Verdict: substantially accurate as a static audit, but incomplete as a current live-schema audit and not sufficient for cleanup or deployment sign-off without this verification.**

The original report correctly identified the canonical business model, legacy candidates, configuration-dependent framework tables, and the need for live verification. Its explicit statement that live existence and constraints were Unknown was appropriate for its 2026-11-07 evidence. The current verification confirms most of its architectural conclusions, adds the seven recently implemented tables, confirms live table existence and approximate metadata, identifies eight pending migrations, and finds a concrete FK mismatch that static migration inspection did not reveal.

Julius's original `DATABASE_AUDIT.md` remains unchanged.

