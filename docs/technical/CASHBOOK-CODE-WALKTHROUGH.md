# Cashbook (COA Annex 8) Code Walkthrough

This document is a defense-oriented walkthrough of the current Laravel implementation. File paths and line references were checked against the repository at the time this document was written. The report is an application walkthrough; it is not independent COA certification.

## 1. Module overview

### Purpose

The Cashbook module builds a period-scoped view of supported cash activity, separates Local Treasury and bank balances, records internal treasury-to-bank deposits, records bank adjustments, and supports monthly certification. The central calculation class is [`CashbookService`](../../app/Services/Cashbook/CashbookService.php#L13-L18).

The supported source records are:

- verified cash/electronic contributions, including cleared incoming cheques;
- actual released `CashDisbursementPayment` records;
- `CashbookBankDeposit` internal transfers; and
- `CashbookAdjustingEntry` records.

Cash Advance and Petty Cash are rendered as unsupported sections in the current view. They are not separate accounting ledgers in this module.

### Roles

- **Staff** can open the Cashbook, record a bank deposit, record an adjustment, and submit a completed month for Admin verification. The request objects enforce Staff authorization for deposit and submission actions ([`StoreCashbookBankDepositRequest`](../../app/Http/Requests/Cashbook/StoreCashbookBankDepositRequest.php#L15-L31), [`SubmitCashbookRequest`](../../app/Http/Requests/Cashbook/SubmitCashbookRequest.php#L10-L17)).
- **Admin** can review a pending certification, verify and lock it, or return it for correction. [`ReviewCashbookRequest`](../../app/Http/Requests/Cashbook/ReviewCashbookRequest.php#L9-L10) restricts those requests to Admin.
- Both roles can read the Cashbook subject to the authenticated workspace and role middleware in [`routes/web.php`](../../routes/web.php#L42-L58).

### Main pages and routes

| Page/action | URL | Route name | Implementation |
|---|---|---|---|
| Cashbook view | `/cashbook` | `cashbook.index` | [`CashbookController::index`](../../app/Http/Controllers/CashbookController.php#L27-L33) |
| Record bank deposit form | `/cashbook/bank-deposits/create` | `cashbook.bank-deposits.create` | [`CashbookController::createBankDeposit`](../../app/Http/Controllers/CashbookController.php#L35-L50) |
| Save bank deposit | `/cashbook/bank-deposits` | `cashbook.bank-deposits.store` | [`CashbookController::storeBankDeposit`](../../app/Http/Controllers/CashbookController.php#L68-L111) |
| Bank adjustment form | `/cashbook/adjusting-entries/create` | `cashbook.adjusting-entries.create` | [`CashbookController::createAdjustingEntry`](../../app/Http/Controllers/CashbookController.php#L53-L66) |
| Save adjustment | `/cashbook/adjusting-entries` | `cashbook.adjusting-entries.store` | [`CashbookController::storeAdjustingEntry`](../../app/Http/Controllers/CashbookController.php#L113-L135) |
| Submit certification | `/cashbook/certification/submit` | `cashbook.certification.submit` | [`CashbookController::submit`](../../app/Http/Controllers/CashbookController.php#L137-L146) |
| Verify certification | `/cashbook/certification/{certification}/verify` | `cashbook.certification.verify` | [`CashbookController::verify`](../../app/Http/Controllers/CashbookController.php#L148-L154) |
| Return certification | `/cashbook/certification/{certification}/return` | `cashbook.certification.return` | [`CashbookController::returnForCorrection`](../../app/Http/Controllers/CashbookController.php#L156-L162) |

## 2. File location map

| Concern | Verified location |
|---|---|
| Main Blade page | [`resources/views/cashbook/index.blade.php`](../../resources/views/cashbook/index.blade.php#L18-L145) |
| Deposit Blade form | [`resources/views/cashbook/bank-deposit.blade.php`](../../resources/views/cashbook/bank-deposit.blade.php#L17-L34) |
| Adjustment Blade form | [`resources/views/cashbook/bank-adjustment.blade.php`](../../resources/views/cashbook/bank-adjustment.blade.php#L17-L35) |
| Page JavaScript | Inline script in [`index.blade.php`](../../resources/views/cashbook/index.blade.php#L147-L170); the period selects use `data-report-autosubmit` at lines 73–79 |
| Routes | [`routes/web.php`](../../routes/web.php#L48-L58) |
| Controller | [`app/Http/Controllers/CashbookController.php`](../../app/Http/Controllers/CashbookController.php#L25-L212) |
| Calculation service | [`app/Services/Cashbook/CashbookService.php`](../../app/Services/Cashbook/CashbookService.php#L13-L201) |
| Certification model | [`app/Models/CashbookCertification.php`](../../app/Models/CashbookCertification.php#L8-L16) |
| Deposit model | [`app/Models/CashbookBankDeposit.php`](../../app/Models/CashbookBankDeposit.php#L9-L17) |
| Adjustment model | [`app/Models/CashbookAdjustingEntry.php`](../../app/Models/CashbookAdjustingEntry.php#L8-L24) |
| Supporting migrations | [`2026_12_04_000003_add_cashbook_annex8_support.php`](../../database/migrations/2026_12_04_000003_add_cashbook_annex8_support.php#L11-L79), [`2026_12_04_000004_add_source_contribution_to_cashbook_deposits.php`](../../database/migrations/2026_12_04_000004_add_source_contribution_to_cashbook_deposits.php#L11-L24), [`2026_12_04_000001_create_cashbook_adjusting_entries_table.php`](../../database/migrations/2026_12_04_000001_create_cashbook_adjusting_entries_table.php#L21-L40) |
| Request validation | [`StoreCashbookBankDepositRequest`](../../app/Http/Requests/Cashbook/StoreCashbookBankDepositRequest.php#L15-L66), [`StoreCashbookAdjustingEntryRequest`](../../app/Http/Requests/Cashbook/StoreCashbookAdjustingEntryRequest.php#L14-L75), [`SubmitCashbookRequest`](../../app/Http/Requests/Cashbook/SubmitCashbookRequest.php#L10-L46), [`ReviewCashbookRequest`](../../app/Http/Requests/Cashbook/ReviewCashbookRequest.php#L9-L10) |
| PDF template | [`resources/views/reports/pdf/cashbook-annex-8.blade.php`](../../resources/views/reports/pdf/cashbook-annex-8.blade.php#L19-L73) |
| PDF/CSV controller export | [`CashbookController::exportCsv`](../../app/Http/Controllers/CashbookController.php#L164-L181), [`CashbookController::exportPdf`](../../app/Http/Controllers/CashbookController.php#L183-L188) |
| Report Generator export | [`ReportController::cashbookSummaryCsv`](../../app/Http/Controllers/ReportController.php#L111-L121), [`ReportController::cashbookSummaryPdf`](../../app/Http/Controllers/ReportController.php#L123-L132) |
| Tests | [`CashbookAnnex8Test`](../../tests/Feature/CashbookAnnex8Test.php#L23-L188), [`ChequeStatusTest`](../../tests/Feature/ChequeStatusTest.php#L26-L127), [`ReportGeneratorTest`](../../tests/Feature/ReportGeneratorTest.php#L101-L146) |

## 3. Button-by-button code walkthrough

The visible controls below are grouped by page. The execution pattern is:

> Button/control → Blade form or JavaScript → named route → controller method → request/service/model → redirect or rendered response.

### Cashbook index

| Visible control | UI source and line | Route and method | Backend flow and result |
|---|---|---|---|
| **Export → PDF** | [`index.blade.php`](../../resources/views/cashbook/index.blade.php#L22-L29) | `GET /cashbook/export/pdf`, `cashbook.export.pdf` | `CashbookController::exportPdf` calls `CashbookService::build`, renders `reports.pdf.cashbook-annex-8`, and downloads the PDF. |
| **Export → CSV** | Same menu, lines 22–29 | `GET /cashbook/export/csv`, `cashbook.export.csv` | `CashbookController::exportCsv` calls the same builder and streams the grouped rows. |
| **Export → Print** | Same menu, line 29 | Browser `window.print()` | Browser-only print; no database write. The menu close behavior is implemented at [`index.blade.php`](../../resources/views/cashbook/index.blade.php#L147-L170). |
| **Month/year filters** | Selects at [`index.blade.php`](../../resources/views/cashbook/index.blade.php#L71-L80) | `GET /cashbook`, `cashbook.index` | `CashbookController::index` validates the period bounds and passes the selected period to `CashbookService::build`. Invalid periods return HTTP 422. |
| **Bank Adjustment** | Link at [`index.blade.php`](../../resources/views/cashbook/index.blade.php#L83-L83) | `GET /cashbook/adjusting-entries/create`, `cashbook.adjusting-entries.create` | Staff-only route; renders the adjustment form with a selected period. |
| **Record Bank Deposit** | Link at [`index.blade.php`](../../resources/views/cashbook/index.blade.php#L84-L84) | `GET /cashbook/bank-deposits/create`, `cashbook.bank-deposits.create` | Staff-only route; calculates available local cash and eligible verified cash donations before rendering the form. |
| **Submit for Admin verification** | Form/button at [`index.blade.php`](../../resources/views/cashbook/index.blade.php#L128-L133) | `POST /cashbook/certification/submit`, `cashbook.certification.submit` | `SubmitCashbookRequest` checks Staff, period completion, and certification date. `CashbookController::submit` writes `cashbook_certifications` and a `SecurityActivityEvent`. |
| **Verify and lock** | Admin form at [`index.blade.php`](../../resources/views/cashbook/index.blade.php#L136-L136) | `POST /cashbook/certification/{certification}/verify`, `cashbook.certification.verify` | Admin-only request; controller requires `pending_verification`, sets `verified`, records verifier/time, and audits. |
| **Return for correction** | Admin form at the same line | `POST /cashbook/certification/{certification}/return`, `cashbook.certification.return` | Admin-only request; requires a reason, sets `returned_for_correction`, and audits. |

### Record Bank Deposit form

The form is in [`resources/views/cashbook/bank-deposit.blade.php`](../../resources/views/cashbook/bank-deposit.blade.php#L20-L34). It displays Deposit Date, Amount, Deposit Slip/Bank Reference Number, Bank Account, Source of Funds, optional Remarks, and a required supporting document.

1. **Record Bank Deposit** submits `POST cashbook.bank-deposits.store`.
2. [`StoreCashbookBankDepositRequest`](../../app/Http/Requests/Cashbook/StoreCashbookBankDepositRequest.php#L15-L66) requires Staff, a valid date in the selected month, a positive amount, a workspace-unique reference, a configured bank account, a verified physical cash contribution, and a PDF/JPG/JPEG/PNG file up to 10 MB. It rejects future dates, locked months, and amounts larger than the selected source's remaining amount.
3. `CashbookController::storeBankDeposit` repeats the available-cash check, then runs a transaction. It locks the source contribution, sums previous allocations, stores `CashbookBankDeposit`, creates one `BankLedgerEntry` with a unique `cashbook_bank_deposit_id`, and writes `cashbook_bank_deposit_created` to `SecurityActivityEvent` ([controller lines 68–110](../../app/Http/Controllers/CashbookController.php#L68-L110)).
4. On validation failure, Laravel redirects back with errors and old input. On success, the user is redirected to the selected Cashbook period.

### Bank Adjustment form

The form is in [`resources/views/cashbook/bank-adjustment.blade.php`](../../resources/views/cashbook/bank-adjustment.blade.php#L20-L35). The save button submits the date, adjustment type, reference, amount, particulars, bank account, explanation, direction, and optional evidence.

`StoreCashbookAdjustingEntryRequest` validates Staff authorization, date/month, workspace-unique reference, positive amount, configured account, and evidence type/size ([lines 14–75](../../app/Http/Requests/Cashbook/StoreCashbookAdjustingEntryRequest.php#L14-L75)). The controller normalizes the direction for interest, charges, tax, and manual adjustments, stores `CashbookAdjustingEntry` and evidence inside a transaction, then creates a `cashbook_adjusting_entry_created` audit event ([lines 113–134](../../app/Http/Controllers/CashbookController.php#L113-L134)).

### Certification controls

The submit request creates or updates one certification keyed by year and month. It rejects an already locked certification, requires the month to have ended, and records the preparer and date ([`CashbookController.php`](../../app/Http/Controllers/CashbookController.php#L137-L145)). Admin verification changes the certification to `verified`; the view displays the actual certification status and users, not a hardcoded final label.

## 4. Important technical workflows

### 4.1 Beginning, movement, and ending balances

`CashbookService::buildRange` loads all source rows through the period end, splits rows before the selected start into opening rows, sorts selected-period rows by date/reference, and applies deltas to running Local Treasury and bank balances ([`CashbookService.php`](../../app/Services/Cashbook/CashbookService.php#L91-L130)).

For each row:

```php
'local_delta' => $localCollection - $localDeposit - $localOutflow,
'bank_delta' => $bankDeposit - $bankOutflow,
```

This is implemented in [`CashbookService::row`](../../app/Services/Cashbook/CashbookService.php#L193-L199). The report then returns beginning balance, total external cash in/out, ending balance, and separate Local Treasury/bank balances.

### 4.2 Source selection and cheque treatment

`sourceRows` reads verified, non-voided cash contributions, approved released payments, bank deposits, and adjustments ([`CashbookService.php`](../../app/Services/Cashbook/CashbookService.php#L133-L177)). Check/cheque/PDC contributions are skipped unless `cheque_status` is `Cleared` or the linked ledger is reconciled ([lines 143–146](../../app/Services/Cashbook/CashbookService.php#L143-L146)).

### 4.3 Local Treasury and LANDBANK

Cash contributions use the local account. Bank transfers and cleared check/PDC contributions use the bank account. Bank account filtering is applied in `sourceRows`; the row deltas then produce `ending_local_balance` and `ending_bank_balance` ([`CashbookService.php`](../../app/Services/Cashbook/CashbookService.php#L150-L155)).

### 4.4 Treasury-to-bank deposit without double counting

`CashbookBankDeposit` contributes `local_deposit` and `bank_deposit`, but its `external_inflow` and `external_outflow` are zero ([`CashbookService.php`](../../app/Services/Cashbook/CashbookService.php#L167-L170)). The available cash source list subtracts previously allocated amounts from each verified cash contribution ([`CashbookService.php`](../../app/Services/Cashbook/CashbookService.php#L20-L29)). This is why an internal deposit moves cash between columns without creating new income.

### 4.5 Monthly Annex 8 export

The controller calls the same `CashbookService::build` used by the page, then either writes the CSV rows or renders [`cashbook-annex-8.blade.php`](../../resources/views/reports/pdf/cashbook-annex-8.blade.php#L19-L73). The Report Generator also injects `CashbookService` and calls `buildReport` through [`ReportController`](../../app/Http/Controllers/ReportController.php#L111-L132), so daily/monthly/yearly report data is not calculated in a second ledger service.

### 4.6 Period locking and carry-forward

Cashbook deposit and adjustment requests check the selected certification and reject verified/locked periods ([`StoreCashbookBankDepositRequest.php`](../../app/Http/Requests/Cashbook/StoreCashbookBankDepositRequest.php#L57-L62), [`StoreCashbookAdjustingEntryRequest.php`](../../app/Http/Requests/Cashbook/StoreCashbookAdjustingEntryRequest.php#L57-L75)). Reconciliation period carry-forward is implemented by `ReconciliationPeriodService`, which is the source for bank reconciliation opening balances; the Cashbook itself reads prior source rows to derive its opening balances rather than copying a manually entered total.

## 5. Database relationships

| Table/model | Key fields and relationships | Used by |
|---|---|---|
| `cashbook_certifications` / `CashbookCertification` | `workspace_id`; unique year/month; `prepared_by`, `verified_by`, `returned_by` FK to `users` | Certification status, maker-checker, lock state |
| `cashbook_bank_deposits` / `CashbookBankDeposit` | `workspace_id`, `created_by`, `source_contribution_id` FK to `contributions`, bank/date/reference/amount | Internal Local Treasury-to-bank deposits |
| `cashbook_adjusting_entries` / `CashbookAdjustingEntry` | `workspace_id`, `created_by` FK to `users`, bank account/date/type/amount/evidence | Bank interest, charge, tax, or manual adjustments |
| `bank_ledger_entries` / `BankLedgerEntry` | `cashbook_bank_deposit_id` unique FK; optional `matched_contribution_id`; withdrawal match relations; reconciliation discrepancies | Bank-side statement and matching record |
| `contributions` / `Contribution` | Verified donation source; may link to a bank ledger entry | Cashbook inflow and cleared cheque source |
| `cash_disbursement_payments` / `CashDisbursementPayment` | Released payment, date, method, amount, bank account | Cashbook outflow |
| `security_activity_events` / `SecurityActivityEvent` | `actor_id`, action, metadata, timestamp | Audit history for mutations |

The Cashbook migrations create actual foreign keys for the relationships shown in the table. The model relationship methods are visible in [`CashbookBankDeposit.php`](../../app/Models/CashbookBankDeposit.php#L9-L17), [`CashbookCertification.php`](../../app/Models/CashbookCertification.php#L8-L16), and [`BankLedgerEntry.php`](../../app/Models/BankLedgerEntry.php#L61-L101). Workspace filtering is also applied by the application workspace context and model scopes; not every business relationship is a database FK.

## 6. Short code snippets for defense

### Balance calculation

```php
$localOpening = (float) $openingRows->sum('local_delta');
$bankOpening = (float) $openingRows->sum('bank_delta');
$localBalance = $localOpening;
$bankBalance = $bankOpening;
```

Source: [`CashbookService.php` lines 95–108](../../app/Services/Cashbook/CashbookService.php#L95-L108). The service starts with activity before the period, then applies each selected-period row to a running local and bank balance.

### Atomic bank deposit posting

```php
$deposit = DB::transaction(function () use ($request, $data): CashbookBankDeposit {
    $source = Contribution::query()->lockForUpdate()->...->first();
    // validate remaining allocation, create deposit, create BankLedgerEntry, audit
});
```

Source: [`CashbookController.php` lines 75–107](../../app/Http/Controllers/CashbookController.php#L75-L107). The row lock and transaction protect the remaining source amount and make the deposit plus ledger/audit write atomic.

### Locked certification rejection

```php
abort_if($certification->exists && $certification->isLocked(), 422,
    'A verified Cashbook cannot be changed.');
```

Source: [`CashbookController.php` lines 137–145](../../app/Http/Controllers/CashbookController.php#L137-L145). The write is refused before the certification is changed.

## 7. Panelist technical Q&A

| Question | Answer with code reference |
|---|---|
| Where is the Cashbook button implemented? | The visible controls are in [`resources/views/cashbook/index.blade.php`](../../resources/views/cashbook/index.blade.php#L22-L145); the named routes are in [`routes/web.php`](../../routes/web.php#L48-L58). |
| How is ending balance calculated? | `buildRange` sums pre-period deltas for opening values, applies selected-period row deltas, and returns local plus bank ending balances ([`CashbookService.php`](../../app/Services/Cashbook/CashbookService.php#L91-L130)). |
| How does a bank deposit avoid duplicate income? | Available cash subtracts allocated source amounts and the internal transfer row has zero external inflow/outflow ([`CashbookService.php`](../../app/Services/Cashbook/CashbookService.php#L20-L29), [L167-L170](../../app/Services/Cashbook/CashbookService.php#L167-L170)). |
| How are Staff/Admin permissions enforced? | Routes use role middleware, Form Requests authorize Staff/Admin, and the view only renders review actions for Admin ([`routes/web.php`](../../routes/web.php#L52-L58), [`ReviewCashbookRequest.php`](../../app/Http/Requests/Cashbook/ReviewCashbookRequest.php#L9-L10)). |
| Why cannot locked records be edited? | Deposit/adjustment validation checks the locked certification and returns a validation error ([`StoreCashbookBankDepositRequest.php`](../../app/Http/Requests/Cashbook/StoreCashbookBankDepositRequest.php#L57-L62)). |
| How does PDF export get its data? | `CashbookController::exportPdf` calls `CashbookService::build` and passes the resulting array to the Annex 8 Blade PDF view ([`CashbookController.php`](../../app/Http/Controllers/CashbookController.php#L183-L188)). |
| What is not implemented? | Cash Advance, Petty Cash, and a full accounts-receivable subledger are outside the current Cashbook source rows; scanned-statement OCR is not a Cashbook feature. |

## 8. Quick code navigation index

| Feature | UI button/control | Route | Controller | Service | Database table | File:line |
|---|---|---|---|---|---|---|
| Open period | Month/year selects | `cashbook.index` | `index` | `build` | Read source tables | [`index.blade.php#L71-L80`](../../resources/views/cashbook/index.blade.php#L71-L80) |
| Record deposit | Record Bank Deposit | `cashbook.bank-deposits.store` | `storeBankDeposit` | `availableLocalCash` | `cashbook_bank_deposits`, `bank_ledger_entries` | [`CashbookController.php#L68-L110`](../../app/Http/Controllers/CashbookController.php#L68-L110) |
| Bank adjustment | Save Bank Adjustment | `cashbook.adjusting-entries.store` | `storeAdjustingEntry` | — | `cashbook_adjusting_entries` | [`CashbookController.php#L113-L134`](../../app/Http/Controllers/CashbookController.php#L113-L134) |
| Submit certification | Submit for Admin verification | `cashbook.certification.submit` | `submit` | — | `cashbook_certifications`, `security_activity_events` | [`CashbookController.php#L137-L145`](../../app/Http/Controllers/CashbookController.php#L137-L145) |
| Verify/return | Verify and lock / Return | `cashbook.certification.verify/return` | `verify`, `returnForCorrection` | — | `cashbook_certifications`, `security_activity_events` | [`CashbookController.php#L148-L162`](../../app/Http/Controllers/CashbookController.php#L148-L162) |
| Build Annex 8 | Read-only ledger | — | `index` / report controller | `CashbookService::buildRange` | contributions, payments, deposits, adjustments | [`CashbookService.php#L91-L177`](../../app/Services/Cashbook/CashbookService.php#L91-L177) |
| Export PDF/CSV | Export menu | `cashbook.export.pdf/csv` | `exportPdf`, `exportCsv` | `CashbookService::build` | Read source tables | [`CashbookController.php#L164-L188`](../../app/Http/Controllers/CashbookController.php#L164-L188) |

## Current implementation limitations

- The Cashbook implementation supports Local Treasury, bank, verified contributions, released payments, internal deposits, and adjustments. Cash Advance, Petty Cash, and a full AR ledger are not implemented in these source rows.
- A daily or yearly Report Generator summary is not the official monthly Annex 8 certification.
- The code creates an Annex 8-style PDF and CSV; that output should not be described as independent COA certification.
