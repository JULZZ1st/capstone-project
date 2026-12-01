# Report Generator Design

## Goal

A single tabbed Reports page giving Admin and Staff CSV and PDF exports across seven report types, each backed by its own builder service and gated by granular, per-tab permissions.

## SRS Requirements Traceability

Verbatim from the SRS backups, each checked against current code:

| ID | Requirement | Status |
|---|---|---|
| FR-REP-02 | Authorized users shall view inventory quantities and stock movement information in the inventory report. | ✅ `InventoryReportBuilder` |
| FR-REP-03 | Admin and Staff shall view the Financial Ledger report for cash contributions and disbursement activity available to their role. | ✅ `FinancialLedgerReportBuilder` |
| FR-REP-04 | Admin and Staff shall view in-kind audit information that traces contribution items to inventory movements. | ✅ `InKindAuditReportBuilder` |
| FR-REP-05 | Admin and Staff shall view the Philanthropy Roster / Donor Giving Summary report. | ✅ `DonorGivingSummaryReportBuilder` |
| FR-REP-06 | List filters: donations by date/donor/amount/item/category; inventory by item search/category/status; reports by period/date. | ✅ (the donation/inventory list filters live in their own modules; report-level filters below) |
| FR-REP-07 | Report pages that support export shall provide the available PDF or CSV action. | ✅ every tab has both |
| FR-REP-08 | Report tabs, data, and export actions shall be available to Admin and Staff within the active workspace, subject to role/workspace checks. | ✅ `ReportAccess` |
| FR-AUD-01..04 | Record activity for review/movement/disbursement/reconciliation actions; Admin and Staff can view/filter a read-only audit interface; each event has actor/action/timestamp/entity; nobody can edit or delete audit records. | ✅ `AuditTrailReportBuilder` over `SecurityActivityEvent`, read-only, no edit/delete route exists |

**Documentation status note**: older revisions of `docs/PROJECT_REQUIREMENTS.md`, `docs/TEAM_TASK_ASSIGNMENT.md`, and `docs/pdf-export-setup.md` stated that PDF export was "planned" or "outstanding." The current documents have been corrected. `barryvdh/laravel-dompdf` is installed (`composer.json`), and all 7 report tabs already export PDF via dedicated exporter classes (see below).

## Architecture

- Controller: `App\Http\Controllers\ReportController` — 1 index route + 14 export routes (CSV+PDF × 7 tabs)
- Builders (`app/Services/Reports/*`): `FinancialLedgerReportBuilder`, `DonorGivingSummaryReportBuilder`, `InKindAuditReportBuilder`, `InventoryReportBuilder`, `AuditTrailReportBuilder` — plus `ReconciliationReportBuilder`/`Annex11ReportBuilder`, already documented in `docs/pages-documentation/bank-reconciliation-design.md`
- Access control: `App\Support\Authorization\ReportAccess`
- View: `resources/views/reports/index.blade.php` + two partials

## Report Tabs

| Tab | Filters | Builder | Who sees it by default |
|---|---|---|---|
| Financial Report | year, month | `FinancialLedgerReportBuilder` (full ledger incl. disbursements) | Admin only |
| Financial Ledgers | year, month | same builder, summary-card view (excludes disbursement rows from its own panel) | Admin, Staff |
| Inventory Report | search, category, status, year, month | `InventoryReportBuilder` | Admin, Staff |
| Audit Trail Report | from, to | `AuditTrailReportBuilder` | Admin only |
| Reconciliation Report (+ Annex 11) | period | `ReconciliationReportBuilder`/`Annex11ReportBuilder` | Admin, Staff |
| In-Kind Audits | year, month | `InKindAuditReportBuilder` | Admin, Staff |
| Philanthropy Roster | search, year, month, sort | `DonorGivingSummaryReportBuilder` | Admin, Staff |

**"Financial Report" vs. "Financial Ledgers"**: these are two tabs sharing one builder — Financial Report is the Admin-only full ledger including disbursement rows, Financial Ledgers is the Admin+Staff summary-card view. Their PDF output is generated from the same template and differs only in filename. This is an intentional split by audience, not a bug, though it reads as duplicated at first glance.

## Permission Model

`ReportAccess`: Admin always sees all 7 tabs. A Staff account with **no** granular report permissions assigned gets a 5-tab baseline (`financial-ledgers`, `inventory`, `reconciliation`, `in-kind-audits`, `philanthropy-roster` — `financial` and `audit` are never in the Staff baseline). Once *any* `view_reports_*` permission is granted to that Staff account (via System Administration), their tabs narrow to only the ones matching the keys they were given: `view_reports_donations` (financial/financial-ledgers/philanthropy-roster), `view_reports_inventory` (inventory/in-kind-audits), `view_reports_disbursements` (financial/financial-ledgers), `view_reports_reconciliation`, `view_reports_audit`.

## Page

A single filter toolbar at the top (fields change per selected tab: month/year, search+sort, or a from/to date range) and an Export dropdown per tab offering both PDF and CSV. Tab content renders inline or via an `@include`d partial for Philanthropy Roster and In-Kind Audits.

## Known Limitations

1. **Two unreachable `<form class="hidden">` blocks exist** — a leftover duplicate set of filter/export controls inside the Philanthropy Roster and Reconciliation partials, superseded by the single toolbar at the top of the page. They render but are never visible or interactive.
2. **The Audit Trail report doesn't follow the Builder→dedicated-Exporter pattern used everywhere else** — its CSV/PDF are built inline in the controller rather than through their own exporter class. Functionally correct, just structurally inconsistent.
3. Several other docs (named above) still say PDF export is unimplemented — that claim is now corrected in this document; those other docs have been updated or stubbed to point here.

## Testing

- `tests/Feature/ReportGeneratorTest.php`

## Files

`app/Http/Controllers/ReportController.php`, `app/Services/Reports/*`, `app/Support/Authorization/ReportAccess.php`, `config/system_security.php`, `resources/views/reports/*`
