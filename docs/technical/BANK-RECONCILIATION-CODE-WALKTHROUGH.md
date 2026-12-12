# Bank Reconciliation (COA Annex 11) Code Walkthrough

This document explains the current Laravel bank-reconciliation implementation using verified repository paths, classes, functions, and line references. It is a technical defense guide, not independent COA certification.

## 1. Module overview

### Purpose

The module creates monthly reconciliation periods, imports structured bank statements, displays bank and system records side by side, matches deposits and withdrawals, records discrepancies, submits periods for review, and allows an independent Admin to approve and lock a balanced period.

The main business services are:

- [`ReconciliationPeriodService`](../../app/Services/BankReconciliation/ReconciliationPeriodService.php#L19-L360) for period creation, carry-forward, recalculation, and balance computation;
- [`ImportBankStatement`](../../app/Services/BankReconciliation/ImportBankStatement.php#L19-L220) for CSV/XLSX parsing, duplicate detection, and atomic import;
- [`LedgerMatchFinder`](../../app/Services/BankReconciliation/LedgerMatchFinder.php) and [`ReconcileLedgerEntry`](../../app/Services/BankReconciliation/ReconcileLedgerEntry.php#L18-L90) for deposit matching;
- [`MatchWithdrawalDisbursements`](../../app/Services/BankReconciliation/MatchWithdrawalDisbursements.php#L13-L116) for outgoing matching;
- [`ReconciliationDiscrepancyService`](../../app/Services/BankReconciliation/ReconciliationDiscrepancyService.php#L48-L280) for discrepancy creation, Admin review, and resolution; and
- [`ReconciliationApprovalService`](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L17-L155) for submit, approve/lock, reject, reopen, and approval validation.

### Roles

- **Staff** prepares a draft, uploads or manually records statement transactions, matches eligible records, reports discrepancies, resolves an Admin-accepted item with evidence, and submits the period.
- **Admin** reviews discrepancies, rejects or requests correction, approves/locks a valid period, and reopens an approved period only under the later-period safeguard.
- Matching is intentionally read-only for Admin while an Admin is reviewing a submitted period. This state is calculated near the top of [`details.blade.php`](../../resources/views/bank-reconciliation/details.blade.php#L24-L48).

### Main routes/pages

The four dedicated navigation routes are in [`routes/web.php`](../../routes/web.php#L122-L161):

| Page/action | URL | Route name |
|---|---|---|
| Deposits | `/bank-reconciliation/deposits` | `bank-reconciliation.deposits` |
| Withdrawals | `/bank-reconciliation/withdrawals` | `bank-reconciliation.withdrawals` |
| Cheque & PDC Tracker | `/bank-reconciliation/cheques` | `bank-reconciliation.cheques` |
| Reconciliation list | `/bank-reconciliation/reconciliation` | `bank-reconciliation.reconciliation` |
| Create period | `/bank-reconciliation/periods/create` | `bank-reconciliation.periods.create` |
| Period details/matching | `/bank-reconciliation/periods/{period}` | `bank-reconciliation.periods.show` |
| Import statement | `POST /bank-reconciliation/import` | `bank-reconciliation.import` |
| Manual statement row | `POST /bank-reconciliation/periods/{period}/statement-transactions` | `bank-reconciliation.periods.statement-transactions.store` |
| Submit/approve/reject/reopen | `/bank-reconciliation/periods/{period}/...` | `periods.submit`, `periods.approve`, `periods.reject`, `periods.reopen` |

The old `/bank-reconciliation` index remains in the codebase as a compatibility/overview route. The dedicated pages are rendered by `BankReconciliationController::depositsPage`, `withdrawalsPage`, `chequesPage`, and `reconciliationPage` ([controller lines 50–128](../../app/Http/Controllers/BankReconciliationController.php#L50-L128)).

## 2. File location map

| Concern | Verified location |
|---|---|
| Dedicated page Blade | [`resources/views/bank-reconciliation/transactions.blade.php`](../../resources/views/bank-reconciliation/transactions.blade.php#L1-L93) |
| Period details/matching Blade | [`resources/views/bank-reconciliation/details.blade.php`](../../resources/views/bank-reconciliation/details.blade.php#L1-L220) and its dialogs/scripts through line 1800 |
| Create-period page/modal | [`resources/views/bank-reconciliation/create-period.blade.php`](../../resources/views/bank-reconciliation/create-period.blade.php#L1-L9) and [`partials/new-period-modal.blade.php`](../../resources/views/bank-reconciliation/partials/new-period-modal.blade.php) |
| Legacy overview/index | [`resources/views/bank-reconciliation/index.blade.php`](../../resources/views/bank-reconciliation/index.blade.php#L1-L55) |
| Discrepancy review | [`pending-discrepancies.blade.php`](../../resources/views/bank-reconciliation/pending-discrepancies.blade.php#L1-L52), [`review-pending-discrepancy.blade.php`](../../resources/views/bank-reconciliation/review-pending-discrepancy.blade.php#L1-L52) |
| Frontend JavaScript | Inline scripts in `transactions.blade.php` lines 59–93 and `details.blade.php` lines 861 onward; matching board and modal handlers are in the latter file |
| Controller | [`app/Http/Controllers/BankReconciliationController.php`](../../app/Http/Controllers/BankReconciliationController.php#L48-L128) and mutation methods at lines 797–1234 |
| Period service | [`ReconciliationPeriodService.php`](../../app/Services/BankReconciliation/ReconciliationPeriodService.php#L19-L360) |
| Import service | [`ImportBankStatement.php`](../../app/Services/BankReconciliation/ImportBankStatement.php#L19-L220) |
| Approval service | [`ReconciliationApprovalService.php`](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L17-L155) |
| Discrepancy service | [`ReconciliationDiscrepancyService.php`](../../app/Services/BankReconciliation/ReconciliationDiscrepancyService.php#L48-L280) |
| Matching services | [`LedgerMatchFinder.php`](../../app/Services/BankReconciliation/LedgerMatchFinder.php#L15-L94), [`ReconcileLedgerEntry.php`](../../app/Services/BankReconciliation/ReconcileLedgerEntry.php#L12-L90), [`MatchWithdrawalDisbursements.php`](../../app/Services/BankReconciliation/MatchWithdrawalDisbursements.php#L13-L116) |
| Period model | [`app/Models/BankReconciliation.php`](../../app/Models/BankReconciliation.php#L8-L96) |
| Discrepancy model | [`app/Models/ReconciliationDiscrepancy.php`](../../app/Models/ReconciliationDiscrepancy.php#L8-L145) |
| Ledger model | [`app/Models/BankLedgerEntry.php`](../../app/Models/BankLedgerEntry.php#L12-L101) |
| Core migrations | [`create_bank_reconciliations_table`](../../database/migrations/2026_06_29_000006_create_bank_reconciliations_table.php#L11-L25), [`period integrity`](../../database/migrations/2026_10_12_000001_add_reconciliation_period_integrity_fields.php#L11-L36), [`matching fields`](../../database/migrations/2026_10_12_000002_add_reconciliation_matching_fields.php#L11-L19), [`discrepancies`](../../database/migrations/2026_10_12_000003_create_reconciliation_discrepancies_table.php#L11-L25), [`bank account`](../../database/migrations/2026_11_05_000001_add_bank_account_to_reconciliation_periods.php#L11-L36), [`statement documents`](../../database/migrations/2026_12_04_000005_add_statement_documents_to_bank_reconciliations.php#L10-L27) |
| Annex 11 builder/export | [`Annex11ReportBuilder.php`](../../app/Services/Reports/Annex11ReportBuilder.php#L17-L215), [`Annex11PdfExporter.php`](../../app/Services/Reports/Annex11PdfExporter.php#L8-L15), [`Annex11ExportPolicy.php`](../../app/Services/Reports/Annex11ExportPolicy.php#L8-L73), [`annex-11.blade.php`](../../resources/views/reports/pdf/annex-11.blade.php#L45-L138) |
| Related tests | [`BankReconciliationTest.php`](../../tests/Feature/BankReconciliationTest.php#L24-L1998), [`ReconciliationPeriodTest.php`](../../tests/Feature/ReconciliationPeriodTest.php#L26-L726), [`ReconciliationIntegrityTest.php`](../../tests/Feature/ReconciliationIntegrityTest.php#L26-L205), [`BankStatementImportRegressionTest.php`](../../tests/Feature/BankStatementImportRegressionTest.php#L21-L128), [`Annex11ReportTest.php`](../../tests/Feature/Annex11ReportTest.php#L17-L288) |

## 3. Button-by-button code walkthrough

### Dedicated Deposits and Withdrawals pages

The shared page builds four tabs at [`transactions.blade.php` lines 7–24](../../resources/views/bank-reconciliation/transactions.blade.php#L7-L24). The active deposit/withdrawal toolbar is at lines 26–40:

| Control | Route/method | Backend |
|---|---|---|
| **Deposits** tab | `GET bank-reconciliation.deposits` | `depositsPage()` calls `bankTransactionsPage('deposits')`. |
| **Withdrawals** tab | `GET bank-reconciliation.withdrawals` | `withdrawalsPage()` calls `bankTransactionsPage('withdrawals')`. |
| Search | GET query on the same dedicated route | Inline JavaScript debounces for 350 ms, removes `page`, and submits the form ([`transactions.blade.php`](../../resources/views/bank-reconciliation/transactions.blade.php#L74-L92)). |
| Period/status/date filters | GET query on the same route | `bankTransactionsPage` filters the in-memory authoritative rows and creates a five-row paginator ([`BankReconciliationController.php`](../../app/Http/Controllers/BankReconciliationController.php#L76-L94)). |
| **Record Deposit** | `GET cashbook.bank-deposits.create` | Opens the Cashbook-authoritative deposit form. The button is at `transactions.blade.php` line 39. |
| **Record Withdrawal** | `GET disbursements.index` | Opens the operational Fund Request/disbursement workflow. The button is at line 39 for the withdrawal variant. |

The table at [`transactions.blade.php` lines 41–48](../../resources/views/bank-reconciliation/transactions.blade.php#L41-L48) reads date, reference, purpose/source, linked record, supporting document, amount, and operational status. It does not create financial records merely by filtering.

### Cheque and PDC Tracker

The tracker is included by [`transactions.blade.php` lines 50–51](../../resources/views/bank-reconciliation/transactions.blade.php#L50-L51) from [`partials/cheque-tracker.blade.php`](../../resources/views/bank-reconciliation/partials/cheque-tracker.blade.php). Its controls are server filters for search, period, instrument type, direction, status, and dates. The controller applies those filters, creates a five-row paginator, and calculates pending/cleared/unsuccessful counts ([`BankReconciliationController.php`](../../app/Http/Controllers/BankReconciliationController.php#L96-L116)).

Cheque detail/status buttons use these routes from [`routes/web.php`](../../routes/web.php#L134-L141):

- `GET/POST bank-reconciliation.cheques.incoming.edit/status` for an incoming `Contribution`;
- `GET/POST bank-reconciliation.cheques.outgoing.edit/status` for an outgoing `CashDisbursementPayment`;
- `GET bank-reconciliation.cheques.incoming.details` and `.outgoing.details` for read-only details; and
- matching document routes for authorized evidence access.

`UpdateChequeStatusRequest` validates the lifecycle status, status date, reference, explanation, and optional PDF/JPG/JPEG/PNG evidence ([`UpdateChequeStatusRequest.php`](../../app/Http/Requests/BankReconciliation/UpdateChequeStatusRequest.php#L9-L23)). `BankReconciliationController::updateIncomingChequeStatus` and `updateOutgoingChequeStatus` delegate to `UpdateChequeStatus` at lines 619–635 of the controller. PDC maturity and allowed transitions are service rules, not UI-only checks.

### Create reconciliation period

The **New Reconciliation** button is rendered in the reconciliation branch at [`transactions.blade.php` lines 52–54](../../resources/views/bank-reconciliation/transactions.blade.php#L52-L54), and the detailed modal is in `details.blade.php`. Submission uses `POST bank-reconciliation.periods.store`, which is handled by [`BankReconciliationController::createPeriod`](../../app/Http/Controllers/BankReconciliationController.php#L804-L856).

`CreateReconciliationPeriodRequest` requires a valid bank account, complete calendar month, opening balance, bank ending balance, statement source, and a matching file type when a statement is uploaded ([`CreateReconciliationPeriodRequest.php`](../../app/Http/Requests/BankReconciliation/CreateReconciliationPeriodRequest.php#L32-L62)). The service then rejects overlaps, unfinished prior periods, skipped months, and incorrect carry-forward opening balances ([`ReconciliationPeriodService.php`](../../app/Services/BankReconciliation/ReconciliationPeriodService.php#L54-L177)). The result is a `draft` period and a recalculated balance set.

### Import bank statement

The import form is in the period-details page/dialog. Its POST action is `bank-reconciliation.import`, routed to [`BankReconciliationController::import`](../../app/Http/Controllers/BankReconciliationController.php#L1061-L1147). The request accepts CSV/TXT/XLSX up to 10 MB ([`ImportBankStatementRequest.php`](../../app/Http/Requests/BankReconciliation/ImportBankStatementRequest.php#L12-L29)).

`ImportBankStatement::handle`:

1. Parses CSV or XLSX rows (`rows`, `csvRows`, and `xlsxRows`).
2. Applies the mutable-period guard and selected-period date range.
3. Detects existing statement IDs, same transaction fingerprints, and duplicates inside the uploaded file.
4. Throws `DuplicateBankTransactionsException` before writes when duplicates exist.
5. Otherwise runs one database transaction, reuses a Cashbook deposit ledger when the exact source record exists, creates new `BankLedgerEntry` rows, recalculates draft/review periods, and writes an audit event ([`ImportBankStatement.php`](../../app/Services/BankReconciliation/ImportBankStatement.php#L27-L128)).

Scanned PDF is a supported evidence source in period creation but is not parsed by `ImportBankStatement`; structured CSV/XLSX is the implemented import path.

### Automatic and manual matching

On the details page, Staff selects system records and bank rows. The page creates the matching forms at [`details.blade.php` lines 791–838](../../resources/views/bank-reconciliation/details.blade.php#L791-L838). Deposit matching posts `bank-reconciliation.reconcile`; the controller calls `ReconcileLedgerEntry`. Withdrawal matching posts `bank-reconciliation.withdrawals.matches.store`, while **Confirm match** posts `.withdrawals.reconcile` and calls `MatchWithdrawalDisbursements`.

Request validation checks direction, amount, account, date, and eligible status. For example, `ReconcileLedgerEntryRequest` rejects a future-dated contribution ([`ReconcileLedgerEntryRequest.php`](../../app/Http/Requests/BankReconciliation/ReconcileLedgerEntryRequest.php#L13-L47)). A withdrawal match can select multiple approved disbursements only when the selected amount balances; otherwise it requires a discrepancy reason ([`StoreWithdrawalDisbursementMatchRequest.php`](../../app/Http/Requests/BankReconciliation/StoreWithdrawalDisbursementMatchRequest.php#L16-L105)).

### Report discrepancy and resolve discrepancy

The transaction-details modal exposes **Report Discrepancy** while the period is draft ([`details.blade.php` lines 777–778](../../resources/views/bank-reconciliation/details.blade.php#L777-L778)). The POST action is `bank-reconciliation.discrepancies.store`; the controller calls `ReconciliationDiscrepancyService::create` ([`BankReconciliationController.php`](../../app/Http/Controllers/BankReconciliationController.php#L939-L979)).

The service accepts only the declared discrepancy types/classifications, positive amount, explanation, optional evidence, and valid system record linkage. Admin review uses `bank-reconciliation.discrepancies.review` and the two decisions `accepted` or `correction_requested`; resolution uses `.resolve` and requires a resolution explanation, with optional evidence. Those actions are handled at controller lines 980–1059 and service methods [`review`](../../app/Services/BankReconciliation/ReconciliationDiscrepancyService.php#L172-L237) and [`resolve`](../../app/Services/BankReconciliation/ReconciliationDiscrepancyService.php#L238-L280).

### Staff submission, Admin approval, rejection, and reopening

The period controls use these POST routes:

| Button | Route | Controller | Service behavior |
|---|---|---|---|
| **Submit for Review** | `bank-reconciliation.periods.submit` | `submitPeriod` line 904 | `ReconciliationApprovalService::submit` checks Staff/preparer and submission-safe discrepancies. |
| **Approve & Lock** | `bank-reconciliation.periods.approve` | `approvePeriod` line 918 | `approve` recalculates, validates evidence, zero variance, matching, and independent Admin, then writes `approved_locked`. |
| **Reject/Return for correction** | `bank-reconciliation.periods.reject` | `rejectPeriod` line 925 | `reject` changes the period to draft, records reason/count, and audits. |
| **Reopen** | `bank-reconciliation.periods.reopen` | `reopenPeriod` line 932 | `reopen` requires an approved period and rejects reopening when a later period exists for the same account. |

The approval service uses row locks and an audit helper ([`ReconciliationApprovalService.php`](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L17-L155)). It requires a retained statement document when a statement source is declared, a bank ending balance, zero adjusted variance, no blocking discrepancy, and no blocking unmatched bank row ([lines 82–150](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L82-L150)).

## 4. Important technical workflows

### 4.1 Creating a period and carrying balances forward

`ReconciliationPeriodService::create` requires the first through last day of one calendar month. It locks the previous period row, rejects overlaps and unfinished periods, requires the immediately following month, and requires the opening bank balance to equal the previous locked bank ending balance ([`ReconciliationPeriodService.php`](../../app/Services/BankReconciliation/ReconciliationPeriodService.php#L54-L177)). Unresolved timing items marked for carry-forward are copied into the new period.

### 4.2 Recalculating bank and book balances

`calculateBalances` refuses locked periods, sums bank deposits/withdrawals for the selected account and dates, sums verified electronic contributions, sums actual approved bank payments, adds resolved accounting adjustments, and uses the Cashbook bank delta for the book side ([`ReconciliationPeriodService.php`](../../app/Services/BankReconciliation/ReconciliationPeriodService.php#L180-L250)). It writes calculated cash in/out, book balances, adjusted balances, unresolved amount, variance, and calculation time to the period row.

### 4.3 Matching and duplicate prevention

Matching requires the bank account, direction, dates, amount, and eligible source status. The statement import compares statement IDs and fingerprints before insertion. The duplicate branch throws before the transaction begins ([`ImportBankStatement.php`](../../app/Services/BankReconciliation/ImportBankStatement.php#L35-L78)); the write branch has a second statement-ID check inside the transaction ([lines 80–126](../../app/Services/BankReconciliation/ImportBankStatement.php#L80-L126)).

### 4.4 Discrepancy approval rules

The period details page distinguishes Staff submission-safe items from strict Admin approval blockers ([`details.blade.php`](../../resources/views/bank-reconciliation/details.blade.php#L59-L82)). `ReconciliationApprovalService::validateForApproval` evaluates actual evidence, status, discrepancy type, matching state, amount, and variance; it does not treat an approved label as proof that every item is resolved.

### 4.5 Annex 11 report and PDF export

`Annex11ReportBuilder::build` loads the period and related discrepancies, classifies timing differences and accounting adjustments, calculates unadjusted/adjusted balances, builds the schedule, and reports blocking count ([`Annex11ReportBuilder.php`](../../app/Services/Reports/Annex11ReportBuilder.php#L17-L119)). The report preview is rendered by [`reconciliation-annex-11.blade.php`](../../resources/views/reports/partials/reconciliation-annex-11.blade.php#L18-L78).

`ReportController::reconciliationAnnex11Pdf` builds the report, calls `Annex11ExportPolicy::assertCanExport`, and delegates PDF creation to `Annex11PdfExporter` ([`ReportController.php`](../../app/Http/Controllers/ReportController.php#L329-L343)). Draft exports may be available for review. Final approved exports require complete configuration, zero variance, and zero blocking discrepancies ([`Annex11ExportPolicy.php`](../../app/Services/Reports/Annex11ExportPolicy.php#L39-L68)). The exporter renders the Blade view and downloads it ([`Annex11PdfExporter.php`](../../app/Services/Reports/Annex11PdfExporter.php#L8-L15)).

### 4.6 Locked-period protection and audit

Period services lock rows during recalculation/approval, reject recalculation for locked periods, and preserve actor/reason/timestamps. The approval service writes actions such as `bank_reconciliation_submitted`, `bank_reconciliation_approved`, `bank_reconciliation_rejected`, and `bank_reconciliation_reopened` through `SecurityActivityEvent` ([`ReconciliationApprovalService.php`](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L152-L155)). Import and matching also create audit entries in their services/controllers.

## 5. Database relationships

| Table/model | Key relationships | Read/write role |
|---|---|---|
| `bank_reconciliations` / `BankReconciliation` | `workspace_id`, `bank_account`, period dates/status; `preparer`, `statementUploader`, `approver`; has many discrepancies | Period state, raw/calculated balances, statement metadata, lock/approval fields |
| `bank_ledger_entries` / `BankLedgerEntry` | `workspace_id`; optional `matched_contribution_id`; `cashbook_bank_deposit_id`; many-to-many disbursement matches; has many discrepancies | Imported/manual bank statement rows and match status |
| `reconciliation_discrepancies` / `ReconciliationDiscrepancy` | `bank_reconciliation_id` FK; optional bank entry/system record IDs; reporter/reviewer/resolver users; cleared ledger FK | Discrepancy evidence, Admin decision, resolution, carry-forward |
| `bank_withdrawal_disbursement_matches` | bank ledger entry ↔ cash disbursement pivot with workspace | One bank withdrawal matched to one or more approved disbursements |
| `contributions` | Application-level candidate/matched relationship and optional ledger FK | Incoming verified donations and cheque clearance |
| `cash_disbursements` / `cash_disbursement_payments` | Disbursement/payment relationship; payment used for bank outflow/matching | Actual released outgoing funds |
| `cashbook_bank_deposits` | Optional source contribution FK and one ledger link | Internal deposits reused by import/matching |
| `security_activity_events` | `actor_id` and metadata | Audit trail; application-level references to periods/records |

Actual FKs are declared in the migration links in the file map. Some candidate and system-record associations use `system_record_type`/`system_record_id` and are application-level polymorphic references rather than database-enforced foreign keys.

## 6. Short code snippets for defense

### Duplicate rejection before writes

```php
if ($duplicates !== []) {
    throw DuplicateBankTransactionsException::make($duplicates, count($preparedRows));
}
```

Source: [`ImportBankStatement.php` lines 62–78](../../app/Services/BankReconciliation/ImportBankStatement.php#L62-L78). The duplicate result is thrown before the insert transaction, so rejected rows do not affect financial totals.

### Opening-balance carry-forward

```php
if (bccomp((string) $data['opening_balance'],
    (string) $previous->bank_ending_balance, 2) !== 0) {
    throw ValidationException::withMessages([
        'opening_balance' => 'The opening balance must equal the previous locked period bank ending balance.'
    ]);
}
```

Source: [`ReconciliationPeriodService.php` lines 128–140](../../app/Services/BankReconciliation/ReconciliationPeriodService.php#L128-L140). This prevents a later period from starting with a tampered opening balance.

### Approval and locking

```php
$period->forceFill([
    'status' => 'approved_locked',
    'approved_by' => $actor->id,
    'approved_at' => now(),
    'locked_by' => $actor->id,
    'locked_at' => now(),
])->save();
```

Source: [`ReconciliationApprovalService.php` lines 31–42](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L31-L42). The service performs validation before this write and records the audit event afterward.

### Annex 11 final export gate

```php
$eligible = $isFinalized
    && $this->isConfigurationComplete($configuration)
    && $varianceBalanced
    && $blockingDiscrepancies === 0;
```

Source: [`Annex11ExportPolicy.php` lines 39–55](../../app/Services/Reports/Annex11ExportPolicy.php#L39-L55). An approved status alone is not enough for final export.

## 7. Panelist technical Q&A

| Question | Answer with code reference |
|---|---|
| Where is the reconciliation button implemented? | The dedicated tabs are in [`transactions.blade.php`](../../resources/views/bank-reconciliation/transactions.blade.php#L7-L24); period and matching controls are in [`details.blade.php`](../../resources/views/bank-reconciliation/details.blade.php#L771-L858). Routes are in [`routes/web.php`](../../routes/web.php#L122-L161). |
| How is a reconciliation period created? | `CreateReconciliationPeriodRequest` validates the input, `BankReconciliationController::createPeriod` delegates to `ReconciliationPeriodService::create`, and the service enforces complete months, no overlap, sequential periods, and carry-forward ([controller](../../app/Http/Controllers/BankReconciliationController.php#L804-L856), [service](../../app/Services/BankReconciliation/ReconciliationPeriodService.php#L54-L177)). |
| How are duplicate statements prevented? | `ImportBankStatement` detects duplicate IDs/fingerprints before the transaction, then checks statement IDs again inside the transaction ([`ImportBankStatement.php`](../../app/Services/BankReconciliation/ImportBankStatement.php#L35-L126)). |
| How are Staff/Admin permissions enforced? | Route middleware, Form Request `authorize` methods, model policies/Gates, and service checks are layered. For example, create-period uses `Gate::authorize('prepare')` ([`BankReconciliationController.php`](../../app/Http/Controllers/BankReconciliationController.php#L131-L147)), while approval requires an independent Admin in the approval service ([`ReconciliationApprovalService.php`](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L31-L50)). |
| Why cannot locked records be edited? | `calculateBalances` throws for a locked period and approval/reconciliation guards reject mutation; the period service uses row locks while updating ([`ReconciliationPeriodService.php`](../../app/Services/BankReconciliation/ReconciliationPeriodService.php#L180-L193)). |
| How is discrepancy approval validated? | `validateForApproval` recalculates, checks the retained statement, raw balance, zero variance, blocking discrepancy reasons, and unmatched bank rows ([`ReconciliationApprovalService.php`](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L82-L150)). |
| How does the PDF export retrieve its data? | `ReportController::reconciliationAnnex11Pdf` calls `Annex11ReportBuilder::build`, applies `Annex11ExportPolicy`, and calls `Annex11PdfExporter::handle` ([`ReportController.php`](../../app/Http/Controllers/ReportController.php#L329-L343)). |
| Does a scanned PDF get automatically matched? | No. The request can retain a scanned PDF as evidence, but `ImportBankStatement` parses CSV/XLSX/TXT, not OCR/PDF statements. This is a deliberate partial feature. |
| What is not claimed? | The module provides Annex 11-style workflow/export controls. It does not independently certify COA compliance, and unresolved or unsupported items must remain visible. |

## 8. Quick code navigation index

| Feature | UI button | Route | Controller | Service | Database table | File:line |
|---|---|---|---|---|---|---|
| Dedicated pages | Deposits/Withdrawals/Cheques/Reconciliation tabs | `bank-reconciliation.*` | `depositsPage`, `withdrawalsPage`, `chequesPage`, `reconciliationPage` | `bankTransactionsPage` | read models | [`BankReconciliationController.php#L50-L128`](../../app/Http/Controllers/BankReconciliationController.php#L50-L128) |
| New period | New Reconciliation | `periods.store` | `createPeriod` | `ReconciliationPeriodService::create` | `bank_reconciliations` | [`ReconciliationPeriodService.php#L54-L177`](../../app/Services/BankReconciliation/ReconciliationPeriodService.php#L54-L177) |
| Import | Upload statement | `bank-reconciliation.import` | `import` | `ImportBankStatement::handle` | `bank_ledger_entries` | [`ImportBankStatement.php#L27-L128`](../../app/Services/BankReconciliation/ImportBankStatement.php#L27-L128) |
| Deposit match | Confirm donation match | `bank-reconciliation.reconcile` | `reconcile` | `ReconcileLedgerEntry::handle` | `bank_ledger_entries`, `contributions` | [`details.blade.php#L791-L814`](../../resources/views/bank-reconciliation/details.blade.php#L791-L814) |
| Withdrawal match | Save selection/Confirm match | `withdrawals.matches.store/reconcile` | `storeWithdrawalMatches`, `finalizeWithdrawal` | `MatchWithdrawalDisbursements::handle` | ledger/pivot/disbursement | [`details.blade.php#L826-L838`](../../resources/views/bank-reconciliation/details.blade.php#L826-L838) |
| Discrepancy | Report/Review/Resolve | `discrepancies.store/review/resolve` | methods at 939–1059 | `ReconciliationDiscrepancyService` | `reconciliation_discrepancies` | [`BankReconciliationController.php#L939-L1059`](../../app/Http/Controllers/BankReconciliationController.php#L939-L1059) |
| Submit | Submit for Review | `periods.submit` | `submitPeriod` | `ReconciliationApprovalService::submit` | period + audit | [`ReconciliationApprovalService.php#L17-L30`](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L17-L30) |
| Approve | Approve & Lock | `periods.approve` | `approvePeriod` | `ReconciliationApprovalService::approve` | period + audit | [`ReconciliationApprovalService.php#L31-L42`](../../app/Services/BankReconciliation/ReconciliationApprovalService.php#L31-L42) |
| Annex 11 PDF | Export Annex 11 | `reports.reconciliation.annex11` | `reconciliationAnnex11Pdf` | `Annex11ReportBuilder`, `Annex11PdfExporter` | read period/discrepancies | [`ReportController.php#L329-L343`](../../app/Http/Controllers/ReportController.php#L329-L343) |

## Current implementation limitations

- Structured CSV/XLSX/TXT statement import is implemented; scanned PDF storage is supported, but scanned-PDF OCR and automatic matching are not implemented.
- Matching and approval require actual dates, amounts, account, status, evidence, and discrepancy conditions. The UI cannot safely manufacture a balanced period.
- The Annex 11 PDF/CSV workflow is policy-gated and report-builder driven. It must not be described as independent COA certification.
- The legacy overview route remains for compatibility, but the current dedicated navigation routes are the four routes documented above.
