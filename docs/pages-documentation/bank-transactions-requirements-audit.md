# Bank Transactions Must-Have Requirements Audit

## Audit scope and evidence basis

Audit date: 2026-12-06

This is a source-and-runtime audit only. No financial records, migrations, seed data, or application functionality were changed for this audit.

The canonical SRS in `docs/BDMS-SRS-v1.1.corrected.docx` contains six Must bank-reconciliation requirements (`FR-BNK-01` through `FR-BNK-06`). The 16-item checklist below is the expanded Bank Transactions Must-Have checklist represented by the project’s Bank Transactions task requirements and supporting documentation. The distinction matters: the expanded items are audited individually, but an expanded item is not described as an SRS requirement unless the SRS explicitly supports it.

Evidence reviewed:

- Routes: `routes/web.php:114-148`.
- Controller and operational aggregation: `app/Http/Controllers/BankReconciliationController.php:77-496`.
- Policies: `app/Policies/BankLedgerEntryPolicy.php`, `app/Policies/BankReconciliationPolicy.php`.
- Authoritative services: `app/Services/BankReconciliation/ImportBankStatement.php`, `ReconcileLedgerEntry.php`, `MatchWithdrawalDisbursements.php`, `UpdateChequeStatus.php`, `ReconciliationPeriodService.php`.
- Models/schema: `app/Models/BankLedgerEntry.php`, `Contribution.php`, `CashDisbursementPayment.php`, `database/migrations/2026_07_25_000001_create_bank_ledger_entries_table.php`, transaction-type and cheque-status migrations.
- UI: `resources/views/bank-reconciliation/index.blade.php`, `resources/views/bank-reconciliation/partials/cheque-tracker.blade.php`, details/manage/create-period views.
- Reports/exports: `app/Services/Reports/OperationalReportBuilder.php`, `app/Http/Controllers/ReportController.php`, `resources/views/reports/index.blade.php`, PDF views, and `docs/pages-documentation/bank-transactions.md`.

## Status summary

| # | Requirement | Status |
|---:|---|---|
| 1 | Authenticated, workspace-scoped Bank Transactions access for Admin and Staff | Fully Implemented |
| 2 | Separate Deposit and Withdrawal operational workflows/pages | Partially Implemented |
| 3 | Explicit deposit/withdrawal transaction classification and source aggregation | Fully Implemented |
| 4 | Validated CSV/XLSX import and manual transaction entry | Fully Implemented |
| 5 | Duplicate statement-identifier detection | Fully Implemented |
| 6 | Duplicate transaction detection beyond statement identifier | Fully Implemented |
| 7 | Duplicate/statement transactions are visibly traceable in the operational UI | Partially Implemented |
| 8 | Donation linkage and incoming reconciliation | Fully Implemented |
| 9 | Fund Request linkage and outgoing reconciliation | Fully Implemented |
| 10 | Regular Cheque versus PDC classification | Partially Implemented |
| 11 | PDC maturity-date tracking | Not Implemented |
| 12 | Incoming cheque clearance and actual Cashbook update | Partially Implemented |
| 13 | Prevention of duplicate outgoing cheque deductions | Fully Implemented |
| 14 | Reconciliation, discrepancy, period-lock, and audit workflow | Fully Implemented |
| 15 | Operational/report/export consistency and filter correctness | Partially Implemented |
| 16 | Staff/Admin parity with role-appropriate actions and bounded list usability | Partially Implemented |

The overall module is therefore **Partially Implemented against the expanded 16-item checklist**. The core bank-reconciliation workflow is substantially implemented, but a standalone PDC/maturity workflow and visibly separate Deposit/Withdrawal pages are not present, and the operational landing-page aggregation does not fully expose every reconciliation/status field shown in the Report Generator.

## Detailed compliance checklist

### 1. Authenticated, workspace-scoped access for Admin and Staff — Fully Implemented

**Implementation location and functionality.** `/bank-reconciliation` is protected by the authenticated application layout and `BankLedgerEntryPolicy::viewAny()`. The policy requires an active workspace and the `admin` or `staff` role. Bank ledger model queries use the `WorkspaceScoped` concern and bank-account scoping. Reconciliation period actions additionally use `BankReconciliationPolicy`, which separates Staff preparation/submit/resolve from Admin review/approve/reopen.

**Supporting coverage.** `BankReconciliationTest::test_guest_is_redirected_from_bank_reconciliation_index`, `authorized_user_can_view_the_workspace`, `staff_cannot_review_a_discrepancy`, `only_admin_can_reopen_an_approved_period_and_reason_is_audited`, and `StaffRoleTest::test_staff_sees_operations_but_not_system_administration` passed. Playwright showed the Staff context without Administration navigation and the Admin context with it.

**Remaining gaps.** No material gap found for the current Admin/Staff role model. The phrase “separate Deposit and Withdrawal pages” is assessed separately below; it is not an authorization gap.

### 2. Separate Deposit and Withdrawal operational workflows/pages — Partially Implemented

**Implementation location and functionality.** The landing page is a single `Bank Transactions` route with a `Deposits & Withdrawals` tab (`resources/views/bank-reconciliation/index.blade.php`). Staff’s `+ Record Deposit` links to the dedicated Cashbook deposit form (`cashbook.bank-deposits.create`); `+ Record Withdrawal` links to Fund Requests (`disbursements.index`). Reconciliation has a separate create-period page and details/manage routes. There are not separate `/bank-transactions/deposits` and `/bank-transactions/withdrawals` page controllers.

**Supporting coverage.** `BankReconciliationTest::test_treasurer_can_manually_create_bank_withdrawal_for_review`, `admin_can_manually_create_bank_withdrawal_for_review`, `staff_can_create_and_import_withdrawals_server_side`, and Staff role tests passed. Playwright at 1365×768 verified the combined tab and the Deposit/Withdrawal links in Staff; Admin did not see the Staff-only deposit-preparation link.

**Remaining gaps.** If the Must-Have means distinct pages with independent routes, this is not complete. The current design is a combined read-only landing view with links into the authoritative Cashbook and Fund Request workflows. No new pages were inferred or implemented during this audit.

### 3. Explicit deposit/withdrawal classification and authoritative source aggregation — Fully Implemented

**Implementation location and functionality.** `bank_ledger_entries.transaction_type` is additive schema support with `deposit` as the historical default and `withdrawal` as the explicit outgoing type. `BankLedgerEntry::incoming()` and `withdrawalsToReview()` enforce the split. `bankTransactionsData()` combines ledger deposits, verified unlinked electronic contributions, released bank-transfer/check payments, and posted Cashbook adjustments without creating a second transaction table. The landing table labels Deposit versus Withdrawal and shows Source/Purpose, references, linked records, amounts, and operational status.

**Supporting coverage.** Import and withdrawal creation tests passed, including `imported_withdrawal_rows_appear_under_outgoing_review` and `check_payments_are_included_in_financial_ledger_outflow`. Report Generator regression coverage also verifies the filtered operational aggregation.

**Remaining gaps.** The landing-page balance uses `CashbookService` metrics, while its visible row set includes traceability rows that may not be posted Cashbook movements. This is documented behavior, but the UI does not label every statement-only row as non-posting as prominently as the reconciliation details page.

### 4. Validated CSV/XLSX import and manual transaction entry — Fully Implemented

**Implementation location and functionality.** `ImportBankStatement` validates required headers and fields, transaction type, amount, date, supported CSV/XLSX parsing, selected-period date bounds, and legacy `.xls` rejection. `RecordManualBankStatementTransactionRequest` validates manual rows. Imports run in a database transaction and recalculate draft/review periods after successful import. Staff and Admin can access the authorized bank-ledger operations according to the policies.

**Supporting coverage.** All 10 `BankStatementImportRegressionTest` cases passed, including malformed files, duplicate headers, UTF-8 BOM, invalid amount rollback, and audit-failure rollback. `BankReconciliationTest` import/manual-entry cases passed.

**Remaining gaps.** No gap found in the tested validation path. Importing a Cashbook deposit can enrich an existing linked ledger row rather than creating another row, which is correct but should remain part of operator training.

### 5. Duplicate statement-identifier detection — Fully Implemented

**Implementation location and functionality.** `bank_ledger_entries.statement_id` is unique in the base migration. `ImportBankStatement` checks existing identifiers before each row and reports the identifier; the manual request uses `Rule::unique`. The import transaction prevents partial persistence when a later row fails.

**Supporting coverage.** `BankReconciliationTest::test_duplicate_statement_ids_are_rejected_without_partial_import`, `BankStatementImportRegressionTest::test_duplicate_csv_headers_are_rejected_instead_of_overwriting_data`, and rollback cases passed.

**Remaining gaps.** The database unique key is global to the table rather than visibly workspace-scoped in the original base migration. Runtime workspace isolation and the model concern are present, but a dedicated cross-workspace uniqueness regression test was not found in the focused suite.

### 6. Duplicate transaction detection beyond statement identifier — Fully Implemented

**Implementation location and functionality.** `ImportBankStatement::isDuplicateEntry()` rejects an existing row with the same transaction type, date, amount, and reference; without a reference it uses description. `StoreBankWithdrawalRequest` rejects the same bank account, withdrawal reference, date, and amount. Cashbook deposit import/enrichment checks the authoritative deposit by account/date/amount/reference. Withdrawal matching also prevents reuse of a disbursement and already-reconciled withdrawal.

**Supporting coverage.** `BankReconciliationTest::test_duplicate_withdrawal_reference_date_amount_is_rejected`, `test_import_duplicate_withdrawal_reference_date_amount_is_rejected`, `test_same_disbursement_cannot_be_matched_to_more_than_one_withdrawal`, `test_already_reconciled_withdrawal_cannot_be_matched_again`, and related import rollback tests passed.

**Remaining gaps.** Duplicate matching is deterministic but not a fuzzy duplicate-review queue. Similar rows with different references/descriptions are rejected only when the implemented tuple matches; operators still need discrepancy handling for ambiguous statement data.

### 7. Duplicate/statement transactions are visibly traceable — Partially Implemented

**Implementation location and functionality.** The operational table displays statement/reference number, date, source/purpose, linked record, amount, and status. Reconciliation details and history expose matched/reconciled rows, discrepancy references, and audit history. Duplicate imports are rejected rather than displayed as duplicate candidates.

**Supporting coverage.** `test_duplicate_statement_ids_are_rejected_without_partial_import`, history/detail tests, and Playwright snapshots of the Deposits & Withdrawals and reconciliation tabs passed.

**Remaining gaps.** There is no dedicated “Duplicate” status/column or duplicate-resolution view on the landing page. Duplicate detection is an import/validation behavior and reconciliation discrepancy classification, not a first-class displayed transaction state. If the Must-Have requires operators to see duplicate candidates in a list, this is incomplete.

### 8. Donation linkage and incoming reconciliation — Fully Implemented

**Implementation location and functionality.** Deposits link to `Contribution` through `matched_contribution_id` or Cashbook deposit `source_contribution_id`. `ReconcileLedgerEntry` requires a verified, active electronic cash contribution, exact amount, correct bank account, non-future reconciliation date, and no existing ledger link before marking the bank row reconciled. The UI links real donation references and does not fabricate links.

**Supporting coverage.** `BankReconciliationTest::test_incoming_matching_uses_documented_received_date_not_encoding_or_verification_time`, `deposit_cannot_match_a_future_dated_contribution`, `unverified_electronic_contributions_are_not_match_candidates`, `treasurer_can_reconcile_a_matched_entry`, `reconciled_entry_no_longer_appears_in_the_workspace`, and audit-log tests passed. Playwright verified linked operational donation references in the Staff context.

**Remaining gaps.** Incoming cheque donations are intentionally not eligible for the electronic contribution matching service; their clearance remains a separate operational status/reconciliation concern, assessed in item 12.

### 9. Fund Request linkage and outgoing reconciliation — Fully Implemented

**Implementation location and functionality.** Released `CashDisbursementPayment` rows with `bank_transfer` or `check` are displayed as withdrawals and linked to OBR/DV/Fund Request records. `MatchWithdrawalDisbursements` locks rows, requires approved active non-voided disbursements, valid payment method/account/date, matching check references where applicable, exact total for finalization, and prevents a disbursement from being matched elsewhere. One withdrawal may match multiple disbursements.

**Supporting coverage.** The full `BankReconciliationTest` withdrawal section and all `WithdrawalMatchSuggestionTest` cases passed, covering one-to-many totals, suggestions, rejection, reference mismatch, finalization, duplicate matching, and history. Playwright verified Fund Request-linked rows in the Staff fixture.

**Remaining gaps.** No material gap found in the tested linkage and matching workflow.

### 10. Regular Cheque versus PDC classification — Partially Implemented

**Implementation location and functionality.** Incoming records use `Contribution.payment_method = check`; outgoing records use `CashDisbursementPayment.payment_method = check`. The Report Generator’s Cheque/PDC filter supports an explicit `pdc` payment method only and does not infer PDC from dates. The operational Bank Transactions tracker displays cheque rows and explicitly states that no standalone PDC register exists.

**Supporting coverage.** `ChequeStatusTest` verifies source-record status updates and invalid transitions. `BankReconciliationTest::test_check_number_and_check_date_can_suggest_a_bank_statement_match` and check-payment matching tests passed. Source inspection confirms no `pdc` enum/form field in the contribution or payment schema.

**Remaining gaps.** There is no operational Instrument column or PDC registration workflow on the dedicated tracker, and no regular-cheque/PDC classification persisted for existing `check` rows. The Report Generator exposes an explicit PDC filter path but current source data does not produce PDC rows unless a supported source already contains that value.

### 11. PDC maturity-date tracking — Not Implemented

**Implementation location and functionality.** The schema has `check_date`, `bank_deposit_date`, payment date, cheque status date, and supporting status metadata, but no maturity-date column, maturity event, PDC register, or maturity scheduler. `UpdateChequeStatus` tracks status dates and evidence dates, not PDC maturity.

**Supporting coverage.** No test was found for maturity date creation, validation, maturity filtering, or automatic transition. Existing cheque tests intentionally cover only the supported status transitions.

**Remaining gaps.** A compliant PDC workflow would need an additive source field/model, classification validation, maturity-date rules, display/filter/export support, and tests. This audit does not implement those features.

### 12. Incoming cheque clearance and actual Cashbook update — Partially Implemented

**Implementation location and functionality.** `UpdateChequeStatus` updates the existing `Contribution` status, date, reference, explanation, optional private supporting document, and audit event. Its code deliberately does not create a donation, Cashbook deposit, or bank-ledger row. Incoming reconciliation can mark an existing electronic bank row reconciled; there is no cheque-status action that posts a new Cashbook movement. Uncleared incoming cheques are excluded from available cash by the documented/reporting rules.

**Supporting coverage.** `ChequeStatusTest::test_staff_can_update_source_cheque_status_without_creating_accounting_postings` confirms no duplicate posting. `BankReconciliationTest` covers incoming date/matching constraints and Cashbook integration. Playwright displayed the uncleared-cash guidance.

**Remaining gaps.** If the requirement expects cheque clearance itself to perform an actual Cashbook update, it is not implemented. The current design intentionally requires the authoritative deposit/reconciliation workflow to create or recognize the accounting movement, preventing status changes from double-posting. The missing piece is a documented, tested, explicit bridge from cleared incoming cheque evidence to one existing Cashbook deposit—not an extra posting.

### 13. Prevention of duplicate outgoing cheque deductions — Fully Implemented

**Implementation location and functionality.** A released payment is the single outgoing source row. The tracker/status service only updates source metadata. `MatchWithdrawalDisbursements` stores reconciliation matches and rejects already-matched/reconciled items. Cashbook and Report Generator calculations consume released payments/posted outflows once; clearance status does not create another deduction.

**Supporting coverage.** `ChequeStatusTest::test_staff_can_update_source_cheque_status_without_creating_accounting_postings`, `BankReconciliationTest::test_already_reconciled_withdrawal_cannot_be_matched_again`, `same_disbursement_cannot_be_matched_to_more_than_one_withdrawal`, `check_payments_are_included_in_financial_ledger_outflow`, and withdrawal finalization tests passed.

**Remaining gaps.** No gap found in the covered payment/reconciliation path. Bounced/cancelled status does not automatically reverse a payment; the documentation correctly treats reversal as a separate audited accounting correction.

### 14. Reconciliation, discrepancy, period-lock, and audit workflow — Fully Implemented

**Implementation location and functionality.** Staff creates/imports/matches/reports/resolves/submits; Admin reviews, accepts/corrects, approves/locks, rejects, and reopens. `ReconciliationPeriodGuard`, `ReconciliationApprovalService`, `ReconciliationDiscrepancyService`, and policies enforce dates, balances, maker-checker boundaries, discrepancy evidence/status, and lock restrictions. Security events record imports, matches, status updates, decisions, and resolutions.

**Supporting coverage.** The focused suite passed all 94 tests/603 assertions. It includes period scoping, overlap/carry-forward, approval/reopen, discrepancy review/resolution, evidence, audit, matching, import, and role tests. Browser verification showed Admin review/history controls and Staff preparation controls in separate contexts.

**Remaining gaps.** The SRS itself records a policy clarification: a `Correction Required` discrepancy must later be Admin-accepted before Staff can resolve it. That behavior is implemented and documented, but the business owner should confirm that this is the intended process.

### 15. Operational, Report Generator, and export consistency — Partially Implemented

**Implementation location and functionality.** The Report Generator reuses `OperationalReportBuilder` and exports filtered bank/cheque rows. It exposes richer report filters and status/reconciliation fields than the landing tab. The operational page uses `bankTransactionsData()` and client-side period/type/search filtering; reconciliation details use the authoritative period services. Official PDF/CSV routes preserve authorization and filtered data.

**Supporting coverage.** Report Generator regression tests passed in the prior implementation run, and the current audit’s reconciliation/import/cheque suites passed. Playwright verified the operational Staff/Admin tabs and zero browser console errors.

**Remaining gaps.** The operational landing page is not a server-paginated, exportable transaction list and its KPI cards are Cashbook bank metrics rather than a simple sum of visible statement rows. It also does not expose the Report Generator’s full reconciliation-status column or explicit instrument filter. The two surfaces are intentionally based on authoritative sources, but their visible fields and filtering capabilities are not identical. A requirement that demands pixel/data-field parity across operational pages, Report Generator, and exports remains partial.

### 16. Staff/Admin parity with role-appropriate actions and bounded usability — Partially Implemented

**Implementation location and functionality.** Both roles render the same `bank-reconciliation.index` Blade view and the same three tabs/data shape. Policies and Blade `@can` checks hide Staff preparation actions from Admin and Admin review actions from Staff. The reconciliation details page provides bounded feeds and pagination; the operational landing table is scrollable but is not server-paginated. The cheque tracker has client-side filters and does not implement five-row pagination on the operational page.

**Supporting coverage.** `StaffRoleTest` and `BankReconciliationTest` cover role boundaries. Playwright at 1365×768/100% verified Staff and Admin contexts, shared tabs, role-specific actions, and zero console errors.

**Remaining gaps.** “Identical report data” is true for the shared read-only page when the same workspace state is loaded, but role-specific action visibility is intentionally different. The operational tables should gain server-side pagination or a bounded query if the Must-Have requires five-row paging and normal page scrolling for every Bank Transactions view; that behavior currently exists more consistently in the Report Generator than on the operational landing page.

## Verification record

### Laravel

Command executed:

```text
php artisan test tests/Feature/BankReconciliationTest.php tests/Feature/BankStatementImportRegressionTest.php tests/Feature/ChequeStatusTest.php tests/Feature/WithdrawalMatchSuggestionTest.php tests/Feature/StaffRoleTest.php --stop-on-failure
```

Result: **94 passed, 603 assertions, 33.12 seconds**. These are isolated feature tests using the project test harness; no development financial records were modified.

### Playwright MCP

Browser verification used the local development server with isolated authenticated contexts:

- Staff: opened `/bank-reconciliation`, inspected Deposits & Withdrawals, Cheque & PDC Tracker, and Bank Statement Reconciliation; verified Staff-visible Record Deposit/New Reconciliation preparation controls, linked records, cheque statuses, and filters.
- Admin: opened the same route and tabs; verified the same data surface, Admin navigation, review/history visibility, and absence of Staff-only preparation controls.
- Viewport: **1365×768**, CSS/browser zoom **100%**.
- Browser console: **0 errors**.
- No state-changing form was submitted during browser verification.

The browser inspection also confirmed the current implementation’s central gap: the dedicated page is a tabbed Bank Transactions landing view, not three separate Deposit, Withdrawal, and PDC pages; and the visible cheque tracker has no explicit PDC maturity field.

## Remaining-gap priority

1. Clarify whether “separate Deposit and Withdrawal pages” means separate routes or the current tabbed landing page plus links to Cashbook/Fund Requests.
2. Decide whether PDC is in the approved scope. If yes, add an additive, authoritative classification and maturity workflow rather than inferring PDC from a check date.
3. Define the approved accounting event for incoming cheque clearance. Any bridge to Cashbook must be idempotent and must reuse the existing deposit/ledger records.
4. Add a visible duplicate-review state/list only if operators must inspect duplicate candidates rather than receive import validation errors.
5. Align operational landing-page pagination, filters, and displayed reconciliation/instrument fields with the already richer Report Generator contract if full surface parity is a Must-Have.
