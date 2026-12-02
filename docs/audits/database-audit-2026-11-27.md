# BDMS Database Audit — current live schema

**Audited database:** `barangay_donation_system`

**Verification:** read-only MySQL `information_schema.TABLES`, `COLUMNS`, `KEY_COLUMN_USAGE`, and `STATISTICS`, cross-checked with current Laravel migrations and models.
**Scope:** all live base tables, including framework, junction, historical, and diagnostic tables. No record values were queried.

## Schema totals

| Measure | Current live database |
|---|---:|
| Tables | **42** |
| Columns | **499** |
| Physical FK column relationships | **70** |

The earlier audit dated 2026-11-27 described a different snapshot. Its counts and removal conclusions must not be applied to this live database. `donations`, `cash_transactions`, `legacy_donors`, `cache_locks`, and `password_reset_tokens` are present. `bank_match_suggestions` and `inventory_donor_alerts` appear in current source/migrations but are absent from the live schema, so they are excluded from the live inventory. A migration file or Eloquent relationship does not by itself prove a physical FK exists.

## Relationship rules

A row with an FK belongs to the referenced table. Its parent can have many such rows unless the FK has a single-column unique index, in which case the relationship is at most one-to-one. Nullable FKs make that relationship optional. The current physical one-to-one FKs are:

- `bank_ledger_entries.matched_contribution_id` → `contributions.id` (unique child FK, optional)
- `cash_disbursement_payments.cash_disbursement_id` → `cash_disbursements.id` (unique child FK)
- `reconciliation_discrepancies.cleared_bank_ledger_entry_id` → `bank_ledger_entries.id` (unique child FK, optional)
- `user_security_profiles.user_id` → `users.id` (unique child FK)

Many-to-many relationships use junction tables: `workspace_memberships` links `users` and `workspaces` (and records a `role_id`); `security_permission_user` links `users` and `security_permissions`; `bank_withdrawal_disbursement_matches` links `bank_ledger_entries` and `cash_disbursements`. Each junction also has its own columns and constraints below. The four PSGC location tables relate through codes in application logic; the live database has no physical FKs between them.

## Complete ERD-ready table and column inventory

Every row below is a live column. **PK** means primary key, **FK** means a physical foreign key, and **UQ** denotes a single-column unique index. A dash under Default means SQL `NULL` or no explicit default; use the Null column to distinguish them. Types use MySQL's actual `COLUMN_TYPE`.

### Identity and security

#### `users` — 14 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `role_id` | `bigint unsigned` | FK | Yes | — | `roles.id` |
| `first_name` | `varchar(100)` | — | No | — | — |
| `last_name` | `varchar(100)` | — | No | — | — |
| `name` | `varchar(255)` | — | No | — | — |
| `email` | `varchar(255)` | UQ | No | — | — |
| `email_verified_at` | `timestamp` | — | Yes | — | — |
| `password` | `varchar(255)` | — | No | — | — |
| `must_change_password` | `tinyint(1)` | — | No | `0` | — |
| `status` | `varchar(50)` | — | No | `active` | — |
| `last_login_at` | `timestamp` | — | Yes | — | — |
| `remember_token` | `varchar(100)` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `users_email_unique` (`email`).

**Physical relationships:** `role_id` → `roles.id` (parent has many children).

#### `roles` — 6 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `name` | `varchar(255)` | UQ | No | — | — |
| `display_name` | `varchar(255)` | — | No | — | — |
| `description` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `roles_name_unique` (`name`).

**Physical relationships:** none declared from this table.

#### `security_permissions` — 7 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `key` | `varchar(255)` | UQ | No | — | — |
| `name` | `varchar(255)` | — | No | — | — |
| `description` | `text` | — | Yes | — | — |
| `sort_order` | `int unsigned` | — | No | `0` | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `security_permissions_key_unique` (`key`).

**Physical relationships:** none declared from this table.

#### `security_permission_user` — 6 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `user_id` | `bigint unsigned` | FK | No | — | `users.id` |
| `security_permission_id` | `bigint unsigned` | FK | No | — | `security_permissions.id` |
| `granted_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `security_permission_user_unique` (`user_id`, `security_permission_id`).

**Physical relationships:** `granted_by` → `users.id` (parent has many children); `security_permission_id` → `security_permissions.id` (parent has many children); `user_id` → `users.id` (parent has many children).

#### `user_security_profiles` — 8 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `user_id` | `bigint unsigned` | FK, UQ | No | — | `users.id` |
| `two_factor_enabled` | `tinyint(1)` | — | No | `0` | — |
| `two_factor_enforced` | `tinyint(1)` | — | No | `0` | — |
| `two_factor_verified_at` | `timestamp` | — | Yes | — | — |
| `security_key_suffix` | `varchar(16)` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `user_security_profiles_user_id_unique` (`user_id`).

**Physical relationships:** `user_id` → `users.id` (at most one child).

#### `security_activity_events` — 11 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `user_id` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `actor_id` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `action` | `varchar(255)` | — | No | — | — |
| `summary` | `varchar(255)` | — | No | — | — |
| `metadata` | `json` | — | Yes | — | — |
| `ip_address` | `varchar(45)` | — | Yes | — | — |
| `occurred_at` | `timestamp` | — | No | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** `actor_id` → `users.id` (parent has many children); `user_id` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

### Workspaces and diagnostics

#### `workspaces` — 6 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `name` | `varchar(255)` | — | No | — | — |
| `slug` | `varchar(255)` | UQ | No | — | — |
| `status` | `varchar(50)` | — | No | `active` | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `workspaces_slug_unique` (`slug`).

**Physical relationships:** none declared from this table.

#### `workspace_memberships` — 8 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | No | — | `workspaces.id` |
| `user_id` | `bigint unsigned` | FK | No | — | `users.id` |
| `role_id` | `bigint unsigned` | FK | No | — | `roles.id` |
| `status` | `varchar(50)` | — | No | `active` | — |
| `created_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `workspace_memberships_workspace_id_user_id_unique` (`workspace_id`, `user_id`).

**Physical relationships:** `created_by` → `users.id` (parent has many children); `role_id` → `roles.id` (parent has many children); `user_id` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `workspace_backfill_issues` — 7 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `table_name` | `varchar(100)` | — | No | — | — |
| `record_id` | `bigint unsigned` | — | No | — | — |
| `issue_type` | `varchar(100)` | — | No | — | — |
| `details` | `text` | — | No | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `workspace_backfill_issue_unique` (`table_name`, `record_id`, `issue_type`).

**Physical relationships:** none declared from this table.

### Donations and historical records

#### `donors` — 23 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `donor_type` | `varchar(50)` | — | No | `individual` | — |
| `first_name` | `varchar(255)` | — | Yes | — | — |
| `middle_name` | `varchar(255)` | — | Yes | — | — |
| `suffix` | `varchar(255)` | — | Yes | — | — |
| `last_name` | `varchar(255)` | — | Yes | — | — |
| `full_name` | `varchar(255)` | — | No | — | — |
| `contact_person` | `varchar(255)` | — | Yes | — | — |
| `address` | `varchar(255)` | — | No | — | — |
| `contact_number` | `varchar(255)` | — | No | — | — |
| `email` | `varchar(255)` | — | Yes | — | — |
| `tin` | `varchar(30)` | — | Yes | — | — |
| `notes` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |
| `barangay` | `varchar(255)` | — | Yes | — | — |
| `city_municipality` | `varchar(255)` | — | Yes | — | — |
| `province` | `varchar(255)` | — | Yes | — | — |
| `region` | `varchar(255)` | — | Yes | — | — |
| `barangay_area` | `varchar(255)` | — | Yes | — | — |
| `status` | `varchar(50)` | — | No | `active` | — |
| `preferred_contact_method` | `varchar(50)` | — | Yes | — | — |

**Physical relationships:** `workspace_id` → `workspaces.id` (parent has many children).

#### `legacy_donors` — 18 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `donor_type` | `varchar(50)` | — | No | `individual` | — |
| `first_name` | `varchar(255)` | — | Yes | — | — |
| `last_name` | `varchar(255)` | — | Yes | — | — |
| `full_name` | `varchar(255)` | — | No | — | — |
| `contact_person` | `varchar(255)` | — | Yes | — | — |
| `address` | `varchar(255)` | — | No | — | — |
| `barangay` | `varchar(255)` | — | Yes | — | — |
| `city_municipality` | `varchar(255)` | — | Yes | — | — |
| `province` | `varchar(255)` | — | Yes | — | — |
| `barangay_area` | `varchar(255)` | — | Yes | — | — |
| `status` | `varchar(50)` | — | No | `active` | — |
| `contact_number` | `varchar(255)` | — | No | — | — |
| `preferred_contact_method` | `varchar(50)` | — | Yes | — | — |
| `email` | `varchar(255)` | — | Yes | — | — |
| `notes` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** none declared from this table.

#### `campaigns` — 10 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `name` | `varchar(255)` | — | No | — | — |
| `slug` | `varchar(255)` | — | No | — | — |
| `description` | `text` | — | Yes | — | — |
| `status` | `varchar(255)` | — | No | — | — |
| `starts_at` | `timestamp` | — | Yes | — | — |
| `ends_at` | `timestamp` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `campaigns_workspace_slug_unique` (`workspace_id`, `slug`).

**Physical relationships:** `workspace_id` → `workspaces.id` (parent has many children).

#### `contributions` — 40 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `receipt_number` | `varchar(32)` | UQ | Yes | — | — |
| `donor_id` | `bigint unsigned` | FK | No | — | `donors.id` |
| `campaign_id` | `bigint unsigned` | FK | Yes | — | `campaigns.id` |
| `created_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `verified_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `type` | `varchar(255)` | — | No | — | — |
| `status` | `varchar(255)` | — | No | — | — |
| `amount` | `decimal(12,2)` | — | Yes | — | — |
| `purpose_type` | `varchar(30)` | — | Yes | — | — |
| `purpose_name` | `varchar(255)` | — | Yes | — | — |
| `payment_method` | `varchar(255)` | — | Yes | — | — |
| `payment_method_name` | `varchar(255)` | — | Yes | — | — |
| `reference_number` | `varchar(100)` | — | Yes | — | — |
| `check_number` | `varchar(100)` | — | Yes | — | — |
| `bank_name` | `varchar(150)` | — | Yes | — | — |
| `registered_bank_account` | `varchar(150)` | — | Yes | — | — |
| `reconciliation_bank_account` | `varchar(255)` | — | Yes | — | — |
| `official_receipt_number` | `varchar(100)` | — | Yes | — | — |
| `certificate_requested` | `tinyint(1)` | — | No | `0` | — |
| `certificate_status` | `varchar(30)` | — | No | `not_requested` | — |
| `certificate_issued_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `certificate_issued_at` | `timestamp` | — | Yes | — | — |
| `deed_declined` | `tinyint(1)` | — | No | `0` | — |
| `deed_decline_reason` | `text` | — | Yes | — | — |
| `document_review_status` | `varchar(40)` | — | No | `not_required` | — |
| `document_request_reason` | `text` | — | Yes | — | — |
| `documents_requested_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `documents_requested_at` | `timestamp` | — | Yes | — | — |
| `donor_tin` | `varchar(30)` | — | Yes | — | — |
| `notes` | `text` | — | Yes | — | — |
| `photo_path` | `varchar(255)` | — | Yes | — | — |
| `received_at` | `timestamp` | — | Yes | — | — |
| `verified_at` | `timestamp` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |
| `voided_at` | `timestamp` | — | Yes | — | — |
| `voided_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `void_reason` | `text` | — | Yes | — | — |

**Unique indexes:** `contributions_receipt_number_unique` (`receipt_number`); `contributions_workspace_payment_reference_unique` (`workspace_id`, `payment_method`, `reference_number`).

**Physical relationships:** `campaign_id` → `campaigns.id` (parent has many children); `certificate_issued_by` → `users.id` (parent has many children); `created_by` → `users.id` (parent has many children); `documents_requested_by` → `users.id` (parent has many children); `donor_id` → `donors.id` (parent has many children); `verified_by` → `users.id` (parent has many children); `voided_by` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `contribution_items` — 18 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `contribution_id` | `bigint unsigned` | FK | No | — | `contributions.id` |
| `name` | `varchar(255)` | — | No | — | — |
| `category` | `varchar(255)` | — | No | — | — |
| `category_description` | `varchar(255)` | — | Yes | — | — |
| `subcategory` | `varchar(255)` | — | Yes | — | — |
| `quantity` | `decimal(12,2)` | — | No | — | — |
| `unit` | `varchar(255)` | — | No | — | — |
| `condition` | `varchar(255)` | — | No | — | — |
| `expiration_date` | `date` | — | Yes | — | — |
| `brand` | `varchar(150)` | — | Yes | — | — |
| `model` | `varchar(150)` | — | Yes | — | — |
| `serial_number` | `varchar(150)` | — | Yes | — | — |
| `estimated_value` | `decimal(12,2)` | — | Yes | — | — |
| `notes` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** `contribution_id` → `contributions.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `contribution_evidence` — 12 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | No | — | `workspaces.id` |
| `contribution_id` | `bigint unsigned` | FK | No | — | `contributions.id` |
| `document_type` | `varchar(50)` | — | No | `supporting_evidence` | — |
| `disk` | `varchar(50)` | — | No | `local` | — |
| `path` | `varchar(255)` | — | No | — | — |
| `original_name` | `varchar(255)` | — | No | — | — |
| `mime_type` | `varchar(100)` | — | No | — | — |
| `size` | `bigint unsigned` | — | No | — | — |
| `uploaded_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** `contribution_id` → `contributions.id` (parent has many children); `uploaded_by` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `donations` — 8 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `donor_id` | `bigint unsigned` | FK | No | — | `legacy_donors.id` |
| `donation_type` | `varchar(255)` | — | No | — | — |
| `amount` | `decimal(10,2)` | — | No | — | — |
| `description` | `text` | — | Yes | — | — |
| `received_at` | `timestamp` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** `donor_id` → `legacy_donors.id` (parent has many children).

#### `cash_transactions` — 9 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `donor_name` | `varchar(255)` | — | No | — | — |
| `amount` | `decimal(10,2)` | — | No | — | — |
| `purpose` | `varchar(255)` | — | No | — | — |
| `received_at` | `timestamp` | — | Yes | — | — |
| `status` | `varchar(255)` | — | No | `verified` | — |
| `notes` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** none declared from this table.

### In-kind inventory

#### `inventory_categories` — 7 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `key` | `varchar(255)` | — | No | — | — |
| `label` | `varchar(255)` | — | No | — | — |
| `is_active` | `tinyint(1)` | — | No | `1` | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `inventory_categories_workspace_key_unique` (`workspace_id`, `key`).

**Physical relationships:** `workspace_id` → `workspaces.id` (parent has many children).

#### `inventory_subcategories` — 8 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `inventory_category_id` | `bigint unsigned` | FK | No | — | `inventory_categories.id` |
| `key` | `varchar(255)` | — | No | — | — |
| `label` | `varchar(255)` | — | No | — | — |
| `is_active` | `tinyint(1)` | — | No | `1` | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `inventory_subcategories_inventory_category_id_key_unique` (`inventory_category_id`, `key`).

**Physical relationships:** `inventory_category_id` → `inventory_categories.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `inventory_units` — 7 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `key` | `varchar(255)` | — | No | — | — |
| `label` | `varchar(255)` | — | No | — | — |
| `is_active` | `tinyint(1)` | — | No | `1` | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `inventory_units_workspace_key_unique` (`workspace_id`, `key`).

**Physical relationships:** `workspace_id` → `workspaces.id` (parent has many children).

#### `inventory_items` — 23 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `name` | `varchar(255)` | — | No | — | — |
| `category` | `varchar(255)` | — | No | — | — |
| `inventory_subcategory_id` | `bigint unsigned` | FK | Yes | — | `inventory_subcategories.id` |
| `unit` | `varchar(255)` | — | No | `piece` | — |
| `quantity` | `int` | — | No | `0` | — |
| `current_quantity` | `decimal(12,2)` | — | No | `0.00` | — |
| `minimum_reserve_quantity` | `decimal(12,2)` | — | No | `0.00` | — |
| `estimated_unit_value` | `decimal(12,2)` | — | Yes | — | — |
| `expires_at` | `date` | — | Yes | — | — |
| `batch_number` | `varchar(100)` | — | Yes | — | — |
| `storage_location` | `varchar(255)` | — | No | `Main Storage` | — |
| `notes` | `text` | — | Yes | — | — |
| `description` | `text` | — | Yes | — | — |
| `received_at` | `timestamp` | — | Yes | — | — |
| `last_audited_at` | `timestamp` | — | Yes | — | — |
| `last_movement_at` | `timestamp` | — | Yes | — | — |
| `status` | `varchar(255)` | — | No | `received` | — |
| `created_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `updated_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** `created_by` → `users.id` (parent has many children); `inventory_subcategory_id` → `inventory_subcategories.id` (parent has many children); `updated_by` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `inventory_stock_movements` — 13 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `inventory_item_id` | `bigint unsigned` | FK | No | — | `inventory_items.id` |
| `created_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `movement_type` | `varchar(255)` | — | No | — | — |
| `quantity` | `decimal(12,2)` | — | No | — | — |
| `quantity_before` | `decimal(12,2)` | — | No | — | — |
| `quantity_after` | `decimal(12,2)` | — | No | — | — |
| `reason` | `varchar(255)` | — | No | — | — |
| `reference_number` | `varchar(100)` | — | Yes | — | — |
| `remarks` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** `created_by` → `users.id` (parent has many children); `inventory_item_id` → `inventory_items.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

### Fund requests and payments

#### `cash_disbursements` — 37 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `amount` | `decimal(12,2)` | — | No | — | — |
| `purpose` | `text` | — | No | — | — |
| `emergency_category` | `varchar(255)` | — | No | `Other Emergency` | — |
| `recipient` | `varchar(255)` | — | Yes | — | — |
| `payee_address` | `varchar(255)` | — | Yes | — | — |
| `province` | `varchar(255)` | — | Yes | — | — |
| `city_municipality` | `varchar(255)` | — | Yes | — | — |
| `barangay` | `varchar(255)` | — | Yes | — | — |
| `payee_tin` | `varchar(30)` | — | Yes | — | — |
| `fund_source` | `varchar(255)` | — | Yes | — | — |
| `obr_number` | `varchar(255)` | — | Yes | — | — |
| `dv_number` | `varchar(30)` | — | Yes | — | — |
| `treasurer_certified_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `treasurer_certified_at` | `timestamp` | — | Yes | — | — |
| `treasurer_certification_notes` | `text` | — | Yes | — | — |
| `requested_date` | `date` | — | Yes | — | — |
| `notes` | `text` | — | Yes | — | — |
| `supporting_reference` | `varchar(255)` | — | Yes | — | — |
| `requested_by` | `bigint unsigned` | FK | No | — | `users.id` |
| `approved_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `status` | `varchar(255)` | — | No | `pending` | — |
| `signed_voucher_status` | `varchar(30)` | — | No | `missing` | — |
| `signed_voucher_request_reason` | `text` | — | Yes | — | — |
| `signed_voucher_requested_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `signed_voucher_requested_at` | `timestamp` | — | Yes | — | — |
| `payment_status` | `varchar(30)` | — | No | `not_disbursed` | — |
| `disbursed_at` | `timestamp` | — | Yes | — | — |
| `approved_at` | `timestamp` | — | Yes | — | — |
| `rejected_at` | `timestamp` | — | Yes | — | — |
| `rejection_reason` | `text` | — | Yes | — | — |
| `voided_at` | `timestamp` | — | Yes | — | — |
| `voided_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `void_reason` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `cash_disbursements_workspace_id_dv_number_unique` (`workspace_id`, `dv_number`).

**Physical relationships:** `approved_by` → `users.id` (parent has many children); `requested_by` → `users.id` (parent has many children); `signed_voucher_requested_by` → `users.id` (parent has many children); `treasurer_certified_by` → `users.id` (parent has many children); `voided_by` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `disbursement_vouchers` — 16 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | No | — | `workspaces.id` |
| `cash_disbursement_id` | `bigint unsigned` | FK | No | — | `cash_disbursements.id` |
| `document_type` | `varchar(50)` | — | No | `signed_voucher` | — |
| `review_status` | `varchar(30)` | — | No | `pending_review` | — |
| `disk` | `varchar(50)` | — | No | `local` | — |
| `path` | `varchar(255)` | — | No | — | — |
| `original_name` | `varchar(255)` | — | No | — | — |
| `mime_type` | `varchar(100)` | — | No | — | — |
| `size` | `bigint unsigned` | — | No | — | — |
| `uploaded_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `reviewed_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `reviewed_at` | `timestamp` | — | Yes | — | — |
| `review_reason` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** `cash_disbursement_id` → `cash_disbursements.id` (parent has many children); `reviewed_by` → `users.id` (parent has many children); `uploaded_by` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `cash_disbursement_payments` — 12 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | No | — | `workspaces.id` |
| `bank_account` | `varchar(255)` | — | Yes | — | — |
| `cash_disbursement_id` | `bigint unsigned` | FK, UQ | No | — | `cash_disbursements.id` |
| `payment_date` | `date` | — | No | — | — |
| `amount` | `decimal(12,2)` | — | No | — | — |
| `payment_method` | `varchar(30)` | — | No | — | — |
| `reference_number` | `varchar(255)` | — | Yes | — | — |
| `released_by` | `bigint unsigned` | FK | No | — | `users.id` |
| `released_at` | `timestamp` | — | No | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `cash_disbursement_payments_cash_disbursement_id_unique` (`cash_disbursement_id`).

**Physical relationships:** `cash_disbursement_id` → `cash_disbursements.id` (at most one child); `released_by` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `dv_number_sequences` — 6 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | No | — | `workspaces.id` |
| `period` | `varchar(7)` | — | No | — | — |
| `last_number` | `int unsigned` | — | No | `0` | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `dv_number_sequences_workspace_id_period_unique` (`workspace_id`, `period`).

**Physical relationships:** `workspace_id` → `workspaces.id` (parent has many children).

### Bank reconciliation

#### `bank_reconciliations` — 37 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `bank_account` | `varchar(255)` | — | Yes | — | — |
| `date` | `date` | — | No | — | — |
| `period_start` | `date` | — | Yes | — | — |
| `period_end` | `date` | — | Yes | — | — |
| `opening_balance` | `decimal(10,2)` | — | No | `0.00` | — |
| `book_opening_balance` | `decimal(12,2)` | — | Yes | — | — |
| `bank_ending_balance` | `decimal(12,2)` | — | Yes | — | — |
| `cash_in` | `decimal(10,2)` | — | No | `0.00` | — |
| `calculated_bank_cash_in` | `decimal(12,2)` | — | No | `0.00` | — |
| `cash_out` | `decimal(10,2)` | — | No | `0.00` | — |
| `calculated_bank_cash_out` | `decimal(12,2)` | — | No | `0.00` | — |
| `financial_ledger_cash_in` | `decimal(12,2)` | — | No | `0.00` | — |
| `financial_ledger_cash_out` | `decimal(12,2)` | — | No | `0.00` | — |
| `closing_balance` | `decimal(10,2)` | — | No | `0.00` | — |
| `financial_ledger_ending_balance` | `decimal(12,2)` | — | Yes | — | — |
| `reconciliation_difference` | `decimal(12,2)` | — | Yes | — | — |
| `accounting_adjustment` | `decimal(12,2)` | — | No | `0.00` | — |
| `adjusted_bank_balance` | `decimal(12,2)` | — | Yes | — | — |
| `adjusted_book_balance` | `decimal(12,2)` | — | Yes | — | — |
| `unresolved_discrepancy_amount` | `decimal(12,2)` | — | No | `0.00` | — |
| `status` | `varchar(255)` | — | No | `draft` | — |
| `prepared_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `submitted_at` | `timestamp` | — | Yes | — | — |
| `approved_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `approved_at` | `timestamp` | — | Yes | — | — |
| `rejection_reason` | `text` | — | Yes | — | — |
| `correction_requested_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `correction_requested_at` | `timestamp` | — | Yes | — | — |
| `correction_count` | `int unsigned` | — | No | `0` | — |
| `locked_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `locked_at` | `timestamp` | — | Yes | — | — |
| `calculated_at` | `timestamp` | — | Yes | — | — |
| `notes` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** `approved_by` → `users.id` (parent has many children); `correction_requested_by` → `users.id` (parent has many children); `locked_by` → `users.id` (parent has many children); `prepared_by` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `bank_ledger_entries` — 22 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `bank_account` | `varchar(255)` | — | Yes | — | — |
| `statement_id` | `varchar(255)` | — | No | — | — |
| `duplicate_fingerprint` | `varchar(64)` | — | Yes | — | — |
| `description` | `varchar(255)` | — | No | — | — |
| `reference_number` | `varchar(100)` | — | Yes | — | — |
| `amount` | `decimal(12,2)` | — | No | — | — |
| `transaction_date` | `date` | — | No | — | — |
| `transaction_type` | `varchar(255)` | — | No | `deposit` | — |
| `payment_method` | `varchar(255)` | — | Yes | — | — |
| `status` | `varchar(255)` | — | No | `unmatched` | — |
| `matched_contribution_id` | `bigint unsigned` | FK, UQ | Yes | — | `contributions.id` |
| `matched_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `matched_at` | `timestamp` | — | Yes | — | — |
| `reconciled_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `reconciled_at` | `timestamp` | — | Yes | — | — |
| `notes` | `text` | — | Yes | — | — |
| `discrepancy_amount` | `decimal(12,2)` | — | Yes | — | — |
| `discrepancy_reason` | `text` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `bank_ledger_entries_matched_contribution_id_unique` (`matched_contribution_id`); `bank_ledger_entries_workspace_statement_unique` (`workspace_id`, `statement_id`).

**Physical relationships:** `matched_by` → `users.id` (parent has many children); `matched_contribution_id` → `contributions.id` (at most one child); `reconciled_by` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

#### `bank_withdrawal_disbursement_matches` — 6 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `bank_ledger_entry_id` | `bigint unsigned` | — | No | — | — |
| `cash_disbursement_id` | `bigint unsigned` | UQ | No | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `bank_withdrawal_disbursement_unique` (`bank_ledger_entry_id`, `cash_disbursement_id`); `cash_disbursement_single_withdrawal_unique` (`cash_disbursement_id`).

**Physical relationships:** `workspace_id` → `workspaces.id` (parent has many children).

#### `reconciliation_discrepancies` — 29 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `workspace_id` | `bigint unsigned` | FK | Yes | — | `workspaces.id` |
| `bank_reconciliation_id` | `bigint unsigned` | FK | No | — | `bank_reconciliations.id` |
| `reported_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `bank_ledger_entry_id` | `bigint unsigned` | FK | Yes | — | `bank_ledger_entries.id` |
| `system_record_type` | `varchar(255)` | — | Yes | — | — |
| `system_record_id` | `bigint unsigned` | — | Yes | — | — |
| `type` | `varchar(255)` | — | No | — | — |
| `custom_type` | `varchar(120)` | — | Yes | — | — |
| `classification` | `varchar(255)` | — | No | — | — |
| `amount` | `decimal(12,2)` | — | No | — | — |
| `explanation` | `text` | — | No | — | — |
| `resolution_explanation` | `text` | — | Yes | — | — |
| `evidence_reference` | `varchar(255)` | — | Yes | — | — |
| `evidence_path` | `varchar(255)` | — | Yes | — | — |
| `resolution_evidence_path` | `varchar(255)` | — | Yes | — | — |
| `resolution_status` | `varchar(255)` | — | No | `unresolved` | — |
| `admin_review_status` | `varchar(255)` | — | No | `pending` | — |
| `admin_reviewed_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `admin_reviewed_at` | `timestamp` | — | Yes | — | — |
| `admin_review_note` | `text` | — | Yes | — | — |
| `adjustment_amount` | `decimal(12,2)` | — | No | `0.00` | — |
| `carry_forward` | `tinyint(1)` | — | No | `0` | — |
| `resolved_by` | `bigint unsigned` | FK | Yes | — | `users.id` |
| `resolved_at` | `timestamp` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |
| `cleared_bank_ledger_entry_id` | `bigint unsigned` | FK, UQ | Yes | — | `bank_ledger_entries.id` |
| `cleared_at` | `timestamp` | — | Yes | — | — |

**Unique indexes:** `reconciliation_discrepancies_cleared_bank_ledger_entry_id_unique` (`cleared_bank_ledger_entry_id`).

**Physical relationships:** `cleared_bank_ledger_entry_id` → `bank_ledger_entries.id` (at most one child); `admin_reviewed_by` → `users.id` (parent has many children); `bank_ledger_entry_id` → `bank_ledger_entries.id` (parent has many children); `bank_reconciliation_id` → `bank_reconciliations.id` (parent has many children); `reported_by` → `users.id` (parent has many children); `resolved_by` → `users.id` (parent has many children); `workspace_id` → `workspaces.id` (parent has many children).

### Location reference data

#### `regions` — 5 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `code` | `varchar(10)` | PK | No | — | — |
| `name` | `varchar(255)` | — | No | — | — |
| `short_name` | `varchar(255)` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** none declared from this table.

#### `provinces` — 5 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `code` | `varchar(10)` | PK | No | — | — |
| `name` | `varchar(255)` | — | No | — | — |
| `region_code` | `varchar(10)` | — | No | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** none declared from this table.

#### `cities` — 8 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `code` | `varchar(10)` | PK | No | — | — |
| `name` | `varchar(255)` | — | No | — | — |
| `region_code` | `varchar(10)` | — | No | — | — |
| `province_code` | `varchar(10)` | — | Yes | — | — |
| `is_city` | `tinyint(1)` | — | No | `0` | — |
| `city_class` | `varchar(255)` | — | Yes | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** none declared from this table.

#### `barangays` — 5 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `code` | `varchar(10)` | PK | No | — | — |
| `name` | `varchar(255)` | — | No | — | — |
| `city_code` | `varchar(10)` | — | No | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |
| `updated_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** none declared from this table.

### Laravel infrastructure

#### `migrations` — 3 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `int unsigned` | PK | No | —; auto_increment | — |
| `migration` | `varchar(255)` | — | No | — | — |
| `batch` | `int` | — | No | — | — |

**Physical relationships:** none declared from this table.

#### `sessions` — 6 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `varchar(255)` | PK | No | — | — |
| `user_id` | `bigint unsigned` | — | Yes | — | — |
| `ip_address` | `varchar(45)` | — | Yes | — | — |
| `user_agent` | `text` | — | Yes | — | — |
| `payload` | `longtext` | — | No | — | — |
| `last_activity` | `int` | — | No | — | — |

**Physical relationships:** none declared from this table.

#### `password_reset_tokens` — 3 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `email` | `varchar(255)` | PK | No | — | — |
| `token` | `varchar(255)` | — | No | — | — |
| `created_at` | `timestamp` | — | Yes | — | — |

**Physical relationships:** none declared from this table.

#### `cache` — 3 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `key` | `varchar(255)` | PK | No | — | — |
| `value` | `mediumtext` | — | No | — | — |
| `expiration` | `int` | — | No | — | — |

**Physical relationships:** none declared from this table.

#### `cache_locks` — 3 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `key` | `varchar(255)` | PK | No | — | — |
| `owner` | `varchar(255)` | — | No | — | — |
| `expiration` | `int` | — | No | — | — |

**Physical relationships:** none declared from this table.

#### `jobs` — 7 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `queue` | `varchar(255)` | — | No | — | — |
| `payload` | `longtext` | — | No | — | — |
| `attempts` | `tinyint unsigned` | — | No | — | — |
| `reserved_at` | `int unsigned` | — | Yes | — | — |
| `available_at` | `int unsigned` | — | No | — | — |
| `created_at` | `int unsigned` | — | No | — | — |

**Physical relationships:** none declared from this table.

#### `job_batches` — 10 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `varchar(255)` | PK | No | — | — |
| `name` | `varchar(255)` | — | No | — | — |
| `total_jobs` | `int` | — | No | — | — |
| `pending_jobs` | `int` | — | No | — | — |
| `failed_jobs` | `int` | — | No | — | — |
| `failed_job_ids` | `longtext` | — | No | — | — |
| `options` | `mediumtext` | — | Yes | — | — |
| `cancelled_at` | `int` | — | Yes | — | — |
| `created_at` | `int` | — | No | — | — |
| `finished_at` | `int` | — | Yes | — | — |

**Physical relationships:** none declared from this table.

#### `failed_jobs` — 7 columns

| Column | MySQL type | Key | Null | Default / extra | References |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | PK | No | —; auto_increment | — |
| `uuid` | `varchar(255)` | UQ | No | — | — |
| `connection` | `text` | — | No | — | — |
| `queue` | `text` | — | No | — | — |
| `payload` | `longtext` | — | No | — | — |
| `exception` | `longtext` | — | No | — | — |
| `failed_at` | `timestamp` | — | No | `CURRENT_TIMESTAMP`; DEFAULT_GENERATED | — |

**Unique indexes:** `failed_jobs_uuid_unique` (`uuid`).

**Physical relationships:** none declared from this table.

## Complete physical FK edge list

| Child table.column | Parent table.column | Cardinality from parent | Nullable child |
|---|---|---|---|
| `bank_ledger_entries.matched_by` | `users.id` | zero or many | Yes |
| `bank_ledger_entries.matched_contribution_id` | `contributions.id` | zero or one | Yes |
| `bank_ledger_entries.reconciled_by` | `users.id` | zero or many | Yes |
| `bank_ledger_entries.workspace_id` | `workspaces.id` | zero or many | Yes |
| `bank_reconciliations.approved_by` | `users.id` | zero or many | Yes |
| `bank_reconciliations.correction_requested_by` | `users.id` | zero or many | Yes |
| `bank_reconciliations.locked_by` | `users.id` | zero or many | Yes |
| `bank_reconciliations.prepared_by` | `users.id` | zero or many | Yes |
| `bank_reconciliations.workspace_id` | `workspaces.id` | zero or many | Yes |
| `bank_withdrawal_disbursement_matches.workspace_id` | `workspaces.id` | zero or many | Yes |
| `campaigns.workspace_id` | `workspaces.id` | zero or many | Yes |
| `cash_disbursement_payments.cash_disbursement_id` | `cash_disbursements.id` | zero or one | No |
| `cash_disbursement_payments.released_by` | `users.id` | zero or many | No |
| `cash_disbursement_payments.workspace_id` | `workspaces.id` | zero or many | No |
| `cash_disbursements.approved_by` | `users.id` | zero or many | Yes |
| `cash_disbursements.requested_by` | `users.id` | zero or many | No |
| `cash_disbursements.signed_voucher_requested_by` | `users.id` | zero or many | Yes |
| `cash_disbursements.treasurer_certified_by` | `users.id` | zero or many | Yes |
| `cash_disbursements.voided_by` | `users.id` | zero or many | Yes |
| `cash_disbursements.workspace_id` | `workspaces.id` | zero or many | Yes |
| `contribution_evidence.contribution_id` | `contributions.id` | zero or many | No |
| `contribution_evidence.uploaded_by` | `users.id` | zero or many | Yes |
| `contribution_evidence.workspace_id` | `workspaces.id` | zero or many | No |
| `contribution_items.contribution_id` | `contributions.id` | zero or many | No |
| `contribution_items.workspace_id` | `workspaces.id` | zero or many | Yes |
| `contributions.campaign_id` | `campaigns.id` | zero or many | Yes |
| `contributions.certificate_issued_by` | `users.id` | zero or many | Yes |
| `contributions.created_by` | `users.id` | zero or many | Yes |
| `contributions.documents_requested_by` | `users.id` | zero or many | Yes |
| `contributions.donor_id` | `donors.id` | zero or many | No |
| `contributions.verified_by` | `users.id` | zero or many | Yes |
| `contributions.voided_by` | `users.id` | zero or many | Yes |
| `contributions.workspace_id` | `workspaces.id` | zero or many | Yes |
| `disbursement_vouchers.cash_disbursement_id` | `cash_disbursements.id` | zero or many | No |
| `disbursement_vouchers.reviewed_by` | `users.id` | zero or many | Yes |
| `disbursement_vouchers.uploaded_by` | `users.id` | zero or many | Yes |
| `disbursement_vouchers.workspace_id` | `workspaces.id` | zero or many | No |
| `donations.donor_id` | `legacy_donors.id` | zero or many | No |
| `donors.workspace_id` | `workspaces.id` | zero or many | Yes |
| `dv_number_sequences.workspace_id` | `workspaces.id` | zero or many | No |
| `inventory_categories.workspace_id` | `workspaces.id` | zero or many | Yes |
| `inventory_items.created_by` | `users.id` | zero or many | Yes |
| `inventory_items.inventory_subcategory_id` | `inventory_subcategories.id` | zero or many | Yes |
| `inventory_items.updated_by` | `users.id` | zero or many | Yes |
| `inventory_items.workspace_id` | `workspaces.id` | zero or many | Yes |
| `inventory_stock_movements.created_by` | `users.id` | zero or many | Yes |
| `inventory_stock_movements.inventory_item_id` | `inventory_items.id` | zero or many | No |
| `inventory_stock_movements.workspace_id` | `workspaces.id` | zero or many | Yes |
| `inventory_subcategories.inventory_category_id` | `inventory_categories.id` | zero or many | No |
| `inventory_subcategories.workspace_id` | `workspaces.id` | zero or many | Yes |
| `inventory_units.workspace_id` | `workspaces.id` | zero or many | Yes |
| `reconciliation_discrepancies.cleared_bank_ledger_entry_id` | `bank_ledger_entries.id` | zero or one | Yes |
| `reconciliation_discrepancies.admin_reviewed_by` | `users.id` | zero or many | Yes |
| `reconciliation_discrepancies.bank_ledger_entry_id` | `bank_ledger_entries.id` | zero or many | Yes |
| `reconciliation_discrepancies.bank_reconciliation_id` | `bank_reconciliations.id` | zero or many | No |
| `reconciliation_discrepancies.reported_by` | `users.id` | zero or many | Yes |
| `reconciliation_discrepancies.resolved_by` | `users.id` | zero or many | Yes |
| `reconciliation_discrepancies.workspace_id` | `workspaces.id` | zero or many | Yes |
| `security_activity_events.actor_id` | `users.id` | zero or many | Yes |
| `security_activity_events.user_id` | `users.id` | zero or many | Yes |
| `security_activity_events.workspace_id` | `workspaces.id` | zero or many | Yes |
| `security_permission_user.granted_by` | `users.id` | zero or many | Yes |
| `security_permission_user.security_permission_id` | `security_permissions.id` | zero or many | No |
| `security_permission_user.user_id` | `users.id` | zero or many | No |
| `user_security_profiles.user_id` | `users.id` | zero or one | No |
| `users.role_id` | `roles.id` | zero or many | Yes |
| `workspace_memberships.created_by` | `users.id` | zero or many | Yes |
| `workspace_memberships.role_id` | `roles.id` | zero or many | No |
| `workspace_memberships.user_id` | `users.id` | zero or many | No |
| `workspace_memberships.workspace_id` | `workspaces.id` | zero or many | No |

## Source and drift notes

- Live metadata determines the table, column, type, nullability, key, and FK inventory above. The Laravel models explain intended one-to-one and many-to-many use, but do not add constraints to the database.
- The `migrations` table and framework tables are listed because they exist. Historical tables remain listed regardless of current UI usage.
- The source contains migrations and models for `bank_match_suggestions` and `inventory_donor_alerts`, but neither is in this live database. Investigate migration status before relying on those features; this audit makes no schema changes.
- Some application relationships use `workspace_id` without a live physical FK. Such columns are shown as ordinary columns unless `information_schema` confirms the FK.
