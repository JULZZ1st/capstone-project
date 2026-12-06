# Staff Role

## Implementation status

Implemented. The application now has two runtime roles: `admin` and `staff`. Staff combines the operational Treasurer and Bookkeeper responsibilities. Admin remains the approver and auditor.

## Responsibilities and permission matrix

| Module | Staff | Admin (Approver + Auditor) |
|---|---|---|
| Donations and inventory | Create, record, maintain stock, and stock out; upload supporting documents for own submissions | Verify, reject, request missing documents, issue certificates, and administer donation review; administrative inventory controls |
| Fund Requests | Create requests and record releases | Approve or reject requests |
| Bank transactions and reconciliation | Record deposits/cheques, match transactions, reconcile, submit reports and discrepancies | Review and approve reconciliation reports; reopen/review under Admin workflow |
| Cashbook | View verified/approved ledger activity and add bank adjustments | View, audit, and administer through existing Admin controls |
| Report Generator | Generate/export the existing Staff operational PDF/CSV reports | Generate/export all report tabs and audit reports |
| System Administration | No access; direct requests return 403 | Full user, role, permission, and audit-log access |

Policies, Form Requests, route middleware, controller authorization, workspace scoping, and `ReportAccess` enforce the matrix. Sidebar hiding is supplemental only.

## Navigation and restricted modules

Staff sees the grouped sidebar in workflow order: Overview (Dashboard), Daily Operations (Donations Portal, In-Kind Inventory, Fund Requests), Accounting & Audit (Cashbook, Bank Reconciliation), and Reporting (Report Generator). The Administration group and System Administration link are omitted entirely for Staff; workspace management also remains Admin-only. Staff direct requests to those routes return HTTP 403. Admin sees the same workflow groups plus the Administration group.

## Donation, inventory, and Fund Request workflows

Staff continues using the existing donation and inventory controllers, policies, reusable Blade components, and workspace-scoped models to record donations, maintain inventory, stock out items, and upload evidence for their own pending submissions. Donation verification, rejection, missing-document requests, certificate issuance, and restricted approvals remain Admin-only. Staff can create Fund Requests and record eligible releases; Admin approval/rejection remains separated by policy and maker-checker rules.

## Cashbook and adjusting entries

`CashbookController` and `CashbookService` reuse authoritative source records:

- verified, non-voided cash contributions;
- payments for approved, non-voided cash disbursements;
- workspace-scoped `cashbook_adjusting_entries` for interest income, bank charges, and other supported adjustments.

The page shows dates, references, descriptions, inflows, outflows, sources, and running balances. Staff can print the page and download CSV. Adjusting entries require a date, reference, description, explanation, direction, and amount; duplicate references are rejected. Mutation audit middleware plus the explicit `cashbook_adjusting_entry_created` event record the action. Original donations and disbursements remain read-only through this workflow.

## Bank transactions and reconciliation

Staff can create reconciliation periods, upload statements, record deposits and cheques, review suggested matches, confirm matches, reconcile ledger entries, resolve unlocked discrepancies, and submit periods. Existing duplicate prevention, validation, record locking, workspace isolation, and audit trails are preserved. Admin alone can approve, reject, reopen, or review reconciliation decisions.

Discrepancy reports are submitted through the existing `ReconciliationDiscrepancyService` with explanations and supporting evidence. They remain available to Admin for review and approval.

## Reports and approvals

Staff receives the existing operational report set exposed by `ReportAccess`, including financial ledgers and reconciliation reports, with PDF/CSV export routes. Admin receives all report tabs, including audit reports. Direct report URLs call the same authorization service and return 403 when outside the role’s allowed set.

Admin approval is separate from Staff preparation for donations, Fund Requests, and reconciliation. The existing policies also prevent maker-checker violations where applicable.

## Role consolidation and database changes

The runtime Bookkeeper role, dedicated seeder, password environment variable, role-specific middleware, login branch, and navigation/report branches were removed. `2026_12_04_000002_consolidate_bookkeeper_role_into_staff.php` safely reassigns any existing non-admin Bookkeeper users and workspace memberships to Staff, then removes the unused role row when no references remain. User IDs, password hashes, financial records, memberships, and audit events are preserved.

The existing `cashbook_adjusting_entries` table and migration are retained. No ledger duplication or destructive reset was introduced.

## Seeders and test account

Use the existing Staff account seeding flow:

```bash
php artisan db:seed --class=RoleSeeder
php artisan db:seed --class=DemoAccountSeeder
```

The development seed chain creates active Admin and Staff demo accounts for controlled local testing. Exact account identifiers and passwords are intentionally excluded from this documentation.

Apply the consolidation migration safely with:

```bash
php artisan migrate --path=database/migrations/2026_12_04_000002_consolidate_bookkeeper_role_into_staff.php --force
```

The existing shared development database had an unrelated migration-history mismatch, so the exact migration path is preferred over a reset or `migrate:fresh`.

## Key implementation files

- `config/auth_defaults.php`, `app/Models/Role.php`, `routes/web.php`;
- `app/Policies/BankLedgerEntryPolicy.php`, `app/Policies/BankReconciliationPolicy.php`, and `app/Support/Authorization/ReportAccess.php`;
- `app/Http/Controllers/CashbookController.php`, `app/Services/Cashbook/CashbookService.php`, and `resources/views/cashbook/index.blade.php`;
- `app/Models/CashbookAdjustingEntry.php` and the two cashbook/consolidation migrations;
- System Administration account/filter request, service, query, and Blade component files;
- `tests/Feature/StaffRoleTest.php` and the existing auth/reconciliation/report regression suites.

## Testing and known limitations

Cashbook-specific permissions remain unchanged under the Staff consolidation: Staff prepares the Cashbook, records bank deposits and bank adjustments, and submits monthly periods; Admin verifies/returns periods and audits them. The detailed Annex 8 behavior is documented in [`cashbook.md`](cashbook.md), including the explicit unsupported Cash Advance and Petty Cash sections.

Run the focused role and regression tests:

```bash
php artisan test tests/Feature/StaffRoleTest.php tests/Feature/Auth/SeededAccountLoginTest.php tests/Feature/BankReconciliationTest.php tests/Feature/ReportGeneratorTest.php tests/Feature/SystemSecurityStaffAccountTest.php
```

Actual verification completed:

- RBAC/regression Laravel run: 137 tests passed, 850 assertions. This included Staff login/navigation, Cashbook permissions, reconciliation, reports, System Administration restrictions, staff-account management, and workflow integrity.
- Operational workflow Laravel run: 114 tests passed, 610 assertions. This included donation recording and Admin verification, inventory stock operations, fund-request creation/releases, maker-checker approval/rejection, signed-voucher controls, reconciliation report access, and Annex 11 export behavior.
- Combined reported total: 251 passing tests and 1,460 assertions across the two runs.
- The database role audit returned exactly two role rows: `admin` (`Admin`) and `staff` (`Staff`). User assignments were 6 Admin and 14 Staff; workspace memberships were also 6 Admin and 14 Staff. No Secretary, Treasurer, or Bookkeeper role assignments remained.
- Playwright Staff session logged in successfully, `/cashbook` loaded, and the sidebar rendered the grouped order `OVERVIEW`, `DAILY OPERATIONS`, `ACCOUNTING & AUDIT`, and `REPORTING`, containing Dashboard, Donations Portal, In-Kind Inventory, Fund Requests, Cashbook, Bank Reconciliation, and Report Generator. The Administration group and System Administration link were absent. At a 1280px desktop viewport the sidebar measured 256px wide with no page overflow. Screenshot: `output/playwright/sidebar-staff-grouped.png`.
- Playwright Admin session rendered the same four workflow groups followed by `ADMINISTRATION`, with System Administration in the final position and no page overflow at a 1280px desktop viewport. Screenshot: `output/playwright/sidebar-admin-grouped.png`.
- Playwright completed the Staff Cashbook adjusting-entry workflow with development reference `AUDIT-STAFF-20261204-INT`. The page confirmed “Cashbook adjusting entry recorded,” displayed the entry, and calculated a 1.00 inflow and 1.00 ending balance. Screenshot: `output/playwright/staff-final-cashbook-adjustment.png`.
- Playwright direct access to `/system-security` returned HTTP 403 for Staff. An Admin session showed the System Administration link and loaded `/system-security` successfully.
- Admin and Staff credentials were tested using development demo accounts only. The Playwright adjustment is retained as development audit data; it does not alter an original donation or disbursement.

### Migration-history mismatch

The shared development database was inspected without deleting or resetting anything. `php artisan migrate:status` reports these migrations as pending:

- `2025_01_01_000000_create_regions_table`
- `2025_01_01_000001_create_provinces_table`
- `2025_01_01_000002_create_cities_table`
- `2025_01_01_000003_create_barangays_table`

However, the corresponding `regions`, `provinces`, `cities`, and `barangays` tables already exist, and the current repository contains `2026_11_28_000001_create_psgc_tables.php` rather than those four 2025 migration files. A normal `php artisan migrate --force` was attempted as a non-destructive diagnostic and stopped at the first pending region migration with MySQL error 1050 (“Table `regions` already exists”). No data or migration rows were changed by that failed attempt. The database also reports other historical pending migrations unrelated to Staff RBAC. This must be reconciled by the project owner through a reviewed migration-history/data-dictionary decision; no destructive workaround was applied here.

### Remaining issues and limitations

- The detailed fund-request, reconciliation-submission, and Admin-approval workflows were exercised by Laravel feature tests. Playwright directly exercised the Staff login, sidebar, Cashbook adjustment, and restricted System Administration request; a full browser-only fund-request/reconciliation approval run was not performed in this audit.
- Staff report access intentionally remains the existing operational `ReportAccess` set, while Admin receives all report tabs. If the phrase “all PDF/CSV reports” in the matrix is intended to include Staff audit or administrative reports, the current policy is narrower and requires a product decision before changing it.
- The migration-history mismatch and the other pending migrations remain unresolved by design. No commit or push is part of this audit.

The detailed Cashbook page is the authoritative operational view; the existing financial-ledger report template is reused for reporting rather than inventing an official COA layout. The configured shared database has an older migration-history mismatch, so the exact consolidation migration path should be used instead of a full migration/reset. No commit or push is part of this change.
# Bank Transactions access

Staff can view the Bank Transactions tabs and use the existing Cashbook deposit and Fund Request workflows where their current permissions allow. Staff cannot approve or lock reconciliation periods, and the tab page does not create alternate financial records.

## COA Annex 11 exports and maker-checker controls

Official Annex 11 identity settings—telephone number, bank branch, current account number, and City/Municipal Accountant—are Admin-only System Administration settings. Changes are recorded in the security audit trail. Staff can view the export state and download draft PDF/CSV/Print reports for review; those reports are labelled `DRAFT — NOT FOR OFFICIAL SUBMISSION` and warn when configuration is incomplete.

Final Annex 11 PDF, CSV, and Print output is available to both Staff and Admin only after the period is Approved & Locked, the adjusted variance is ₱0.00, no blocking discrepancies remain, and all four official settings are configured. The server applies the same checks to Report Generator and direct export URLs. If configuration is incomplete, the final-export message is: `COA Annex 11 details must be configured by the Admin before exporting the final report.`

The workflow remains maker-checker: Staff prepare statements, matches, reconciling items, and draft reports; an independent Admin reviews, approves, and locks the period. Locked periods and their finalized Annex 11 configuration/signatory snapshot are read-only. Staff cannot edit official settings, approve their own period, or bypass the final export checks.
