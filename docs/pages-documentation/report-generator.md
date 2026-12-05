# Report Generator

The Report Generator is a read-only reporting surface at `/reports`. It reuses the Cashbook, Bank Reconciliation, Donations, Fund Requests, Inventory, and donor reporting sources. It does not create accounting rows or recalculate financial records. Report selection uses a grouped custom menu with Accounting & Audit and Daily Operations sections; it is approximately 320px wide, stays above report table headers, and closes on selection, outside click, and Escape. The filter toolbar keeps the report selector, period/date controls, report-specific filters, and Export action aligned at desktop widths.

## Report types

| Report | Purpose | Source | Filters | Export |
|---|---|---|---|---|
| Cashbook Ledger (COA Annex 8) | Official monthly cashbook with local-treasury and bank balances | `CashbookService` and its contribution, payment, deposit, and adjustment rows | Monthly official period; legacy daily/yearly controls remain available for the report shell | Existing Cashbook PDF, CSV, Print |
| Bank Transactions (Deposits & Withdrawals) | Bank statement movements and reconciliation state | `BankLedgerEntry` | Daily/monthly/yearly, status, deposit/withdrawal type | Reconciliation PDF/CSV routes |
| Cheque & PDC Report | Incoming and outgoing cheque/PDC lifecycle records | `Contribution` and `CashDisbursementPayment` | Daily/monthly/yearly, cheque status | Reconciliation export routes; detailed lifecycle status remains in Bank Reconciliation |
| Bank Reconciliation (COA Annex 11) | Official reconciliation statement | Existing `Annex11ReportBuilder` and locked reconciliation period | Selected reconciliation period; Draft/Final policy | Annex 11 PDF/CSV and Print |
| Fund Requests Report | Requests, approval status, and released amounts | `CashDisbursement` and its payment relation | Daily/monthly/yearly, request status | Financial PDF/CSV routes |
| Donations Report | Recorded donation receipts and verification state | `Contribution` and donor relation | Daily/monthly/yearly, contribution status | Financial PDF/CSV routes |
| Inventory Report | Current inventory and period movements | Existing `InventoryReportBuilder` | Daily/monthly/yearly and existing inventory state logic | Existing Inventory PDF/CSV |
| In-Kind Audits | Auditable stock movement history | Existing `InKindAuditReportBuilder` / `InventoryStockMovement` | Daily/monthly/yearly | Existing In-Kind PDF/CSV |
| Donor Report | Giving totals by donor, including in-kind estimates | Existing `DonorGivingSummaryReportBuilder` | Daily/monthly/yearly, donor search, sort | Existing donor PDF/CSV |

## Calculation and integrity rules

- Philippine peso values use two decimal places in report tables and exports.
- Financial Ledger periods are explicit date ranges. Daily uses the selected date, monthly uses the selected calendar month, and yearly uses the selected calendar year. This prevents records from another month (for example September records in a December 2026 report) from leaking into the result.
- Verified, active contributions are the only contribution rows included in available-funds calculations. Voided and cancelled records do not increase available cash.
- Uncleared incoming cheques and PDCs remain reportable lifecycle records but are not treated as available cash. Existing Cashbook and reconciliation services remain authoritative for cash availability.
- Approved fund requests are commitments; only an actual recorded payment is a cash-out event. The Financial Ledger PDF renders receipts and cash-out disbursements in separate tables so a cash-out row cannot appear under Settled Cash Receipts.
- No report writes donations, bank ledger entries, payments, inventory movements, or reconciliation adjustments.

## Permissions and exports

Report access continues through `ReportAccess` and the existing Staff/Admin permission boundary. Staff retain operational reports, including Fund Requests and Donations, through the existing `financial-ledgers` operational permission scope; the legacy consolidated Financial Report remains Admin-only. Admin retains administrative financial and audit routes. Annex 11 export restrictions remain server-side: Draft exports are marked as draft, final exports require the configured Annex 11 identity and a zero adjusted variance, and locked periods remain authoritative.

PDF and CSV exports use the existing report routes/builders. Print uses the browser print action where the report supports it. Export links carry the selected period and report-specific status/type filters where the underlying exporter supports those filters.

## Empty states and limitations

Each report shows an explicit empty state for a period with no matching records. Bank Transactions and Cheque/PDC exports use the filtered operational exporter, while the full reconciliation workflow remains the authoritative detailed view. Official Annex 8 remains monthly because its certification and locking workflow is monthly by design.

## Testing

Automated regression coverage run during this implementation:

- `php artisan test tests/Feature/FinancialLedgerReportBuilderTest.php tests/Feature/ReportGeneratorTest.php`
- `php artisan route:list --name=reports --except-vendor`
- PHP syntax checks for the new builder, request, controller, and financial ledger builder.

Browser verification must be run against the local application with Playwright at 100% zoom for the nine report selections, period changes, status/type filters, empty states, and export menu. The browser run should also confirm that a December 2026 Financial Ledger contains no September rows, that Cash Out is not inside the Settled Cash Receipts table, that the grouped menu renders both sections for Staff, and that selection/outside-click/Escape close the menu.

Latest verification: Admin and Staff were checked at a 1365×768 viewport (100% CSS scale). The grouped menu rendered both sections; Staff could select Fund Requests Report and Donations Report while Financial Report remained unavailable; selecting a report closed the menu; Escape closed an open menu; Daily/Monthly/Yearly controls remained visible for applicable operational reports; Bank Transactions displayed `Export` rather than `Export Annex 11`; the menu rendered above the report table; and Playwright reported no console errors. Screenshots: `output/playwright/report-generator-toolbar-dropdown-100-percent.png`, `output/playwright/report-generator-grouped-dropdown-100-percent.png`, and `output/playwright/report-generator-staff-100-percent.png`.
