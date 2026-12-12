# Demo Flow and Accounting Audit

Barangay Donation Management System — Capstone Defense Guide

This guide describes the current implementation as found in the Laravel codebase. It is intended for a live defense demonstration, not as an independent COA certification.

Status labels used below:

- **IMPLEMENTED** — supported by the current routes, services, validation, views, and tests.
- **PARTIAL** — available only for some records or fixtures, has a documented limitation, or requires a manual step.
- **NOT IMPLEMENTED** — not provided by the current application.

## 1. STEP-BY-STEP LIVE DEMO

### 1.1 Demo prerequisites

Before presenting:

1. Start the Laravel application with the intended local workspace selected.
2. Confirm that the database has an active workspace, one Admin account, and one Staff account. Use the controlled credentials configured for the local defense environment; do not display passwords in the presentation.
3. Confirm that the active workspace, bank account, and 2026 reporting periods are the same for every screen being compared.
4. Confirm that the application has verified donations, released disbursements, at least one bank transaction, and—if demonstrated—cheque/PDC records with persisted instrument values.
5. Confirm the required system and bank configuration before attempting a final Annex 11 export.
6. Use a fresh browser session for each role. Do not use `migrate:fresh`, `migrate:reset`, or a production database.

The local-only `CapstoneDefenseDemoSeeder` creates locked periods for June–October 2026 and November business records. It explicitly does **not** guarantee a locked November period. The November reconciliation seeders create or correct a November draft/period only when their guarded preconditions are satisfied. Therefore, verify the actual status on screen before saying that November is locked.

The December Cashbook view can be shown as a draft/open period by selecting December 2026. A view with no certification is not the same as an approved or verified period.

### 1.2 Staff: view the Cashbook and prepare a period

#### A. Open the December Cashbook preview

1. Sign in as Staff.
2. Open **Cashbook**, or go directly to `/cashbook?year=2026&month=12`.
3. Confirm the selected month is December 2026.

Expected result:

- The page displays the COA Annex 8-style Cashbook preview.
- Four KPIs are shown: Beginning Balance, Total Cash In, Total Cash Out, and Ending Cash Balance.
- Local Treasury and LandBank balances are shown separately.
- The grouped ledger table shows beginning, movement, running, and ending balances.
- The certification area shows the actual current status. If no certification exists, it is a draft/open state—not a hardcoded final state.
- Cash Advance and Petty Cash are identified as outside the current system scope.
- Staff does not receive Admin-only verification controls.

Viewing and filtering do not modify database records.

#### B. Record a treasury-to-bank deposit, if the fixture requires one

Use this only in an open, unlocked period and only when the amount is supported by available local cash.

1. From Cashbook, choose **Record Bank Deposit**.
2. Select the source cash account, destination bank account, deposit date, amount, reference, and supporting document.
3. Submit the form.

Expected result:

- The request is accepted only for a valid workspace, account, amount, date, and mutable period.
- One authoritative Cashbook bank-deposit record and its corresponding bank ledger record are created.
- Local cash decreases and bank cash increases by the same internal-transfer amount.
- Combined cash and income do not increase. The transfer is not treated as a new donation.
- The action is recorded in the audit trail.

This action modifies database records. Do not repeat it merely to make a screenshot.

#### C. Submit Cashbook certification

1. Review the selected period and its balances.
2. Use the Staff certification action only when the period is complete.
3. Submit the period for verification.

Expected result:

- The status changes to the configured pending-verification state.
- Staff cannot verify the period themselves.
- The submitted values and actor are preserved for Admin review.

Submission modifies the certification and audit records.

### 1.3 Staff: demonstrate Bank Transactions

#### A. Deposits page

1. Open `/bank-reconciliation/deposits`.
2. Confirm the **Deposits** tab is active.
3. Use the search, period, status, and date controls without pressing Apply; the current toolbar applies changes automatically and resets pagination.

Expected result:

- KPI cards show Total Deposits and the deposit count.
- The table shows date, reference, source of funds, linked donation, amount, status, and supporting-document availability where applicable.
- Five-row server-side pagination is used.
- Operational statuses are not silently replaced by reconciliation statuses.

#### B. Withdrawals page

1. Open `/bank-reconciliation/withdrawals`.
2. Confirm the **Withdrawals** tab is active.
3. Filter by date or status and search for a known reference.

Expected result:

- KPI cards show Total Withdrawals and the withdrawal count.
- The table shows date, reference, purpose, linked Fund Request or disbursement, amount, status, and supporting-document availability.
- Approved and released payments are distinguished from merely approved requests.
- A direct manual withdrawal may include a withdrawal slip. The slip is validated, stored privately, audited, and available to an authorized viewer from the transaction details.

Recording a withdrawal or uploading a slip modifies database records. Searching and filtering do not.

#### C. Cheque and PDC Tracker

1. Open `/bank-reconciliation/cheques`.
2. Use the instrument, direction, status, period, date, and search controls.
3. Open a cheque detail page to show its reference, direction, linked record, amount, status, instrument type, maturity date, and evidence.

Expected result:

- `Regular Cheque` and `Post-Dated Cheque (PDC)` come from persisted values.
- Historical records without a stored classification are not fabricated into PDCs.
- A PDC cannot be deposited or cleared before its maturity date.
- The tracker uses five-row pagination and the status badge reflects the recorded lifecycle state.

To change a status, the authorized user must provide the required status date, reference, explanation, and supporting evidence where required. Status changes are audited and modify database records.

#### D. Clear an incoming cheque, if a prepared fixture is available

1. Confirm that the incoming cheque belongs to a verified, active donation.
2. Confirm that a PDC has reached maturity.
3. Provide the clearance reference, date, explanation, and valid supporting evidence.
4. Set the status to Cleared.

Expected result:

- The application checks the cheque, maturity, workspace, account, and locked-period rules.
- Exactly one authoritative bank ledger/Cashbook link is created or an existing matching deposit is reused.
- The cleared amount increases the correct bank balance and available cash once.
- The donation is not recognized a second time and the clearance is not treated as a treasury-to-bank transfer.
- Repeating the action does not create a second posting.

An uncleared, bounced, or cancelled incoming cheque does not contribute to available cash. Outgoing cheque clearance does not create another Cashbook deduction.

### 1.4 Staff: prepare bank reconciliation

1. Open `/bank-reconciliation/reconciliation`.
2. Open an existing draft period or create a period only when the opening balance, month boundaries, bank account, and previous locked period satisfy the workflow rules.
3. Upload a CSV/XLSX statement when available.
4. Review matched, unmatched, duplicate, and discrepant rows.
5. Attach evidence or resolve an allowed discrepancy.
6. Submit the draft for Admin review.

Expected result:

- Imported rows are compared with system records using the existing reconciliation services.
- Duplicate imports are rejected atomically and do not create ledger entries.
- A scanned PDF can be stored as supporting evidence, but it is not automatically parsed or matched.
- The period remains draft until Staff submits it.
- Staff cannot approve or lock the period.

Statement import, evidence upload, discrepancy resolution, and submission modify database records and audit history.

### 1.5 Admin: verify, approve, and lock

1. Sign out and sign in as Admin.
2. Open `/cashbook` and select the same workspace, bank account, and period used by Staff.
3. Review pending Cashbook certification and verify or return it.
4. Open `/bank-reconciliation/reconciliation` and review the same draft.
5. Check matched rows, unresolved items, evidence, adjusted balances, and variance.
6. Approve and lock only when the period meets the configured rules.

Expected result:

- Admin sees the same underlying balances and records as Staff for the same scope.
- Maker-checker rules prevent the preparer from approving their own work.
- A locked period becomes read-only for normal mutations.
- The approval, lock event, actor, timestamp, and supporting evidence remain auditable.
- Unresolved items are counted from actual blocking/unresolved records; an Approved & Locked label is not used to hide discrepancies.

Approval, verification, locking, return, and controlled reopening modify database records and audit history.

### 1.6 Report Generator demo

Open `/reports` and use the custom grouped report selector.

#### Cashbook Ledger (COA Annex 8)

1. Select **Cashbook Ledger (COA Annex 8)**.
2. Select Daily, Monthly, or Yearly.
3. Choose the reporting date/month/year and bank account where applicable.

Expected result:

- Monthly view uses the official Annex 8 builder and grouped ledger structure.
- Daily view is a read-only daily summary and is not labeled as an official monthly Annex 8 document.
- Yearly view shows January–December beginning balance, cash in, cash out, and ending balance.
- KPI values and exported values come from the same CashbookService source as the dedicated Cashbook page.
- The report view does not provide operational recording or certification actions.

#### Bank Transactions

1. Select **Bank Transactions (Deposits & Withdrawals)**.
2. Choose the period type, date scope, status, and transaction type.

Expected result:

- The three KPIs are Total Deposits, Total Withdrawals, and Net Bank Movement.
- Net Bank Movement is deposits minus withdrawals; it is not the Bank Book Balance.
- The table includes source/linked-record information, operational status, type, amount, and reconciliation information where available.
- Filters affect KPIs, rows, and supported exports.

#### Cheque & PDC Report

1. Select **Cheque & PDC Report**.
2. Filter by instrument, direction, status, period, date, and search.

Expected result:

- KPIs show cleared, pending/uncleared, and bounced/cancelled amounts and counts.
- The report includes instrument type and maturity date when persisted.
- Incoming uncleared instruments are excluded from available cash.
- The report uses the same status-resolution logic as the operational tracker.

#### Bank Reconciliation (COA Annex 11)

1. Select **Bank Reconciliation (COA Annex 11)**.
2. Select the period.
3. Review the four KPI cards, adjusted bank/book breakdown, variance, reconciling-item schedule, and Prepared By/Approved By details.

Expected result:

- The report uses the Annex11ReportBuilder and reconciliation services.
- The display separates unadjusted balances, adjusted balances, timing items, accepted items, and blocking discrepancies.
- Draft export is available subject to the export policy. Final Annex 11 export requires the configured settings, an approved/locked period, zero variance, and no blocking discrepancies.

### 1.7 Exports

Use the export menu on the relevant page or report.

- Cashbook: PDF, CSV, and Print where the current export menu supports them. Monthly exports use the Annex 8 builder; daily/yearly summaries are labeled as summaries.
- Bank Reconciliation: Annex 11 PDF/CSV/Print where supported and permitted by `Annex11ExportPolicy`.
- Operational reports: PDF/CSV where supported.

Expected result:

- Export labels identify the selected report, such as **Export Annex 8** or **Export Annex 11**.
- Draft/final and configuration restrictions are enforced server-side.
- Exporting generates a response and does not itself create a new financial transaction.
- The current source inspection confirms parsed CSV monetary data in tests. A successful PDF download is not proof that PDF content was independently parsed or semantically verified; do not claim PDF-content verification without a separate artifact check.

## 2. ACCOUNTING & AUDIT WORKFLOW

### 2.1 Cash-basis bookkeeping

The system recognizes activity from verified and eligible records, not from every request or promise:

- Verified donations are recognized according to their payment method and account.
- Actual released disbursement payments create cash outflow; an approved but unreleased Fund Request is not itself a cash payment.
- An incoming cheque is not available cash until the recorded clearance workflow succeeds.
- A PDC remains excluded until its maturity and clearance requirements are satisfied.
- Bounced and cancelled instruments do not add available cash.

### 2.2 COA Annex 8

The CashbookService builds the monthly Annex 8 view from authoritative contributions, released payment records, internal bank-deposit records, and approved adjusting entries. It calculates opening activity, local and bank movement, running balances, and ending balances for the selected period.

The monthly view is the official-style Annex 8 report preview. Daily and yearly views are reporting summaries and must not be presented as official monthly Annex 8 documents. Cash Advance and Petty Cash sections remain outside the implemented system scope.

### 2.3 COA Annex 11

The reconciliation service compares bank-ledger activity with verified electronic contributions, actual bank payments, timing items, accepted adjustments, and prior-period balances. It produces unadjusted and adjusted bank/book balances, unresolved and blocking discrepancy information, and a reconciliation variance.

The final export policy requires the configured bank and barangay information, an approved and locked period, zero variance, and no blocking discrepancies. The application provides an Annex 11 workflow and templates; that does not constitute independent COA certification.

### 2.4 Staff/Admin responsibilities

The current authorization model is maker-checker based:

| Responsibility | Staff | Admin |
|---|---:|---:|
| Prepare donations and supporting documents | IMPLEMENTED | Read/review |
| Verify, reject, or request donation documents | No | IMPLEMENTED |
| Prepare Fund Requests and payment records | IMPLEMENTED | Read/review |
| Approve/reject Fund Requests and payments | No | IMPLEMENTED |
| Record operational deposits, withdrawals, and adjustments | IMPLEMENTED, subject to workflow | Review |
| Update cheque/PDC status when authorized | IMPLEMENTED, subject to workflow | Review/control |
| Prepare/import a reconciliation draft | IMPLEMENTED | Review |
| Approve and lock reconciliation | No | IMPLEMENTED |
| Verify or return Cashbook certification | No | IMPLEMENTED |
| Read reports and permitted exports | IMPLEMENTED | IMPLEMENTED |

The exact action is still checked by route middleware, policies, workspace scoping, and service validation. A user cannot approve their own maker transaction.

### 2.5 Period locking and carry-forward

Reconciliation periods must be complete calendar months, use a valid bank account, follow the immediately preceding locked period, and carry forward the correct opening balance. Locked periods cannot be recalculated or casually edited. Corrections require the controlled workflow and remain auditable.

The Cashbook and reconciliation guards also reject posting or cheque clearance into a locked period. This protects historical financial records rather than silently rewriting them.

### 2.6 Validation, audit history, and workspace isolation

Financial actions are protected by authenticated role access, workspace scoping, status checks, amount/date validation, duplicate detection, supporting-document rules, and locked-period guards. Important mutations create audit/security events, including cheque status changes, incoming-cheque posting, certification, reconciliation, and import results.

### 2.7 Why a bank deposit does not double-count cash

A treasury-to-bank deposit is an internal transfer. The Cashbook source rows record a local decrease and bank increase, while external cash-in and cash-out remain zero. The available local-cash calculation also subtracts previously allocated bank deposits from eligible donation sources. Therefore the same money is not recognized again as income and does not create a second donation.

Incoming cheque clearance follows a different path: the cleared amount is recognized in the bank account once through an existing matching ledger record or one idempotent clearance record. It is not a new donation and not an internal treasury transfer.

## 3. PANELIST Q&A / WHAT-IF SCENARIOS

### What happens to a PDC before maturity?

The persisted instrument type is `pdc` and its maturity date is nullable for legacy records but required when recording a PDC. Deposit, pending-clearance, and cleared transitions before the maturity date are rejected. The instrument remains outside available cash.

### What happens when an incoming cheque is cleared?

The incoming donation must be verified and active, and the clearance must include the required reference and explanation. The service locks the contribution, checks the period, reuses a matching deposit where possible, and creates or links exactly one bank ledger/Cashbook posting. Repeating the operation is idempotent.

### What happens when a cheque bounces or is cancelled?

The recorded status is shown as Bounced or Cancelled and does not contribute available cash. The application does not silently create a reversal or rewrite a locked period; a controlled correction workflow is required if an accounting correction is appropriate.

### What happens when an outgoing cheque is cleared?

The outgoing amount is already represented by the actual payment/disbursement flow. Clearance does not create a second Cashbook deduction.

### What happens when the same statement is uploaded twice?

The import validator identifies duplicate rows/import matches and rejects them atomically. Duplicate rows are visible in the import result/history and do not create financial records or change Cashbook balances.

### Can the system read a scanned PDF bank statement?

**PARTIAL.** PDF files can be stored as supporting documents. The current implementation does not claim automatic OCR, parsing, or matching for scanned PDFs. Use a supported CSV/XLSX statement for automated import, or manually encode and review rows while retaining the scan as evidence.

### How are locked-period corrections handled?

Normal mutation, recalculation, and cheque clearance are blocked for locked periods. Use the authorized reopen/correction process, preserve the audit trail, and never edit historical records directly during a defense demonstration.

### What is the scope of petty cash, cash advances, and accounts receivable?

Cash Advance and Petty Cash are displayed as outside the current Cashbook scope. A full accounts-receivable subledger is not demonstrated by these modules. Do not present these areas as implemented accounting ledgers.

### Is this independent COA certification?

No. The application provides Cashbook and Bank Reconciliation workflows, validations, audit history, and Annex 8/11-style exports. The capstone demonstration must describe the result as system support and report generation, not as independent certification by a government auditor.

## 4. DEMO READINESS CHECKLIST

### 4.1 Implementation readiness

| Feature | Status | Defense guidance |
|---|---|---|
| Cashbook monthly grouped ledger and balances | IMPLEMENTED | Use the dedicated Cashbook page and monthly Report Generator view. |
| Cashbook daily and yearly summaries | IMPLEMENTED | Clearly label them summaries, not official monthly Annex 8 documents. |
| Treasury-to-bank deposit | IMPLEMENTED | Demonstrate once in an open period; explain its neutral combined-cash effect. |
| Cashbook certification and Admin verification | IMPLEMENTED | Show the actual status; do not force Verified. |
| Deposit and Withdrawal pages | IMPLEMENTED | Use the four dedicated Bank Transactions routes. |
| Donation and Fund Request linkage | IMPLEMENTED | Use actual linked IDs and released/verified records. |
| Withdrawal-slip storage and authorized viewing | IMPLEMENTED | Use a prepared direct-withdrawal fixture if one exists. |
| Regular Cheque/PDC classification and maturity | IMPLEMENTED for new classified records; legacy values may be null | Do not fabricate historical classifications. |
| Incoming cheque clearance posting | IMPLEMENTED | Requires verified evidence, maturity, mutable period, and idempotent posting. |
| Exclusion of uncleared incoming instruments | IMPLEMENTED | Confirm the available-cash result before and after a valid clearance. |
| No duplicate outgoing-cheque deduction | IMPLEMENTED | Explain that actual released payment is the accounting event. |
| CSV/XLSX statement comparison and duplicate rejection | IMPLEMENTED | Show matched, unmatched, duplicate, and discrepant results. |
| Scanned PDF automatic matching | NOT IMPLEMENTED | Store the PDF and use a supported structured statement for matching. |
| Reconciliation draft, approval, and locked period | IMPLEMENTED, fixture-dependent | Confirm the actual status and variance before presenting. |
| November 2026 locked period | PARTIAL / fixture-dependent | The canonical demo seeder locks June–October and creates November business records, but does not guarantee a locked November period. |
| December 2026 draft Cashbook view | IMPLEMENTED as an open/uncertified view; data is fixture-dependent | Select December 2026 and show the actual Draft/open status. |
| Annex 11 final export restrictions | IMPLEMENTED | Final export requires configuration, approved/locked status, zero variance, and no blocking items. |
| Cash Advance, Petty Cash, and full AR subledger | NOT IMPLEMENTED / out of scope | State the limitation plainly. |

### 4.2 Required live checks

- [ ] The browser is connected to the intended workspace.
- [ ] Admin and Staff accounts are active and use separate sessions.
- [ ] The selected bank account is the same on Cashbook, Reconciliation, Bank Transactions, and Reports.
- [ ] At least one prior period is visibly locked and read-only.
- [ ] December 2026 is selected and its actual certification state is visible.
- [ ] November 2026 status has been checked rather than assumed.
- [ ] Verified donation and released disbursement records exist for the demonstrated period.
- [ ] At least one cheque/PDC fixture has real persisted instrument and maturity values.
- [ ] A valid supporting document is available if clearance or withdrawal-slip upload will be shown.
- [ ] Annex 11 configuration is complete if a final export is required.
- [ ] A structured CSV/XLSX statement is available if statement matching will be shown.
- [ ] Export files can be downloaded to a temporary, excluded location.
- [ ] No passwords, private documents, temporary downloads, or browser artifacts will be added to Git.

### 4.3 Demo actions that modify records

| Action | Modifies records? | Safe presentation approach |
|---|---:|---|
| Open, filter, or compare pages | No | Safe to repeat. |
| Generate/download an export | No financial transaction | Use a temporary output location and do not commit it. |
| Record donation, deposit, withdrawal, adjustment, or payment | Yes | Use one prepared fixture only. |
| Upload a supporting document | Yes | Use a non-sensitive demonstration file. |
| Change cheque/PDC status or clear a cheque | Yes | Use an isolated, valid, unlocked fixture. |
| Import a bank statement | Yes | Use a disposable isolated period and a known CSV/XLSX file. |
| Resolve discrepancy or submit a draft | Yes | Record the expected status change before clicking. |
| Verify, approve, lock, reopen, or configure a period | Yes | Perform only with Admin and only when the defense database is disposable. |
| Run a demo seeder | Yes | Local-only preparation; never run against production or an established historical database. |

### 4.4 Safe alternatives for incomplete fixtures

1. If November is not actually locked, demonstrate the existing locked October period and then show November as draft/business data. Say that the current fixture does not guarantee a November lock.
2. If no matured PDC exists, show the persisted PDC form and tracker fields, then explain the maturity validation without inventing a cleared record.
3. If no valid incoming cheque evidence exists, show the read-only details and clearance rules rather than creating a false posting.
4. If the Annex 11 configuration or variance is incomplete, show the draft report and server-side final-export restriction.
5. If only a scanned statement is available, show that it is stored as evidence and use structured CSV/XLSX data for matching.

## Source-of-truth references inspected

The guide is based on the current implementation in these areas:

- Routes: `routes/web.php`
- Cashbook: `app/Http/Controllers/CashbookController.php`, `app/Services/Cashbook/CashbookService.php`, `resources/views/cashbook/index.blade.php`
- Bank Transactions: `app/Http/Controllers/BankReconciliationController.php`, `app/Services/BankReconciliation/UpdateChequeStatus.php`, `app/Services/BankReconciliation/ClearIncomingCheque.php`, `resources/views/bank-reconciliation/`
- Reconciliation: `app/Services/BankReconciliation/ReconciliationPeriodService.php`, `app/Services/Reports/Annex11ExportPolicy.php`
- Report Generator: `app/Http/Controllers/ReportController.php`, `app/Http/Requests/Reports/ReportIndexRequest.php`, `resources/views/reports/`
- Authorization: `app/Policies/ContributionPolicy.php`, `app/Policies/CashDisbursementPolicy.php`, route role middleware, and workspace middleware
- Data models: `app/Models/Contribution.php`, `app/Models/CashDisbursementPayment.php`, bank-ledger, reconciliation, Cashbook, and certification models
- Demo preparation: `database/seeders/CapstoneDefenseDemoSeeder.php`, `November2026FundRequestBankDemoSeeder.php`, `November2026Period12CorrectionSeeder.php`, and related guarded seeders
- Regression coverage: Cashbook Annex 8, cheque status, Bank Transactions pages, bank-statement import, reconciliation periods, Annex 11, Report Generator, disbursement workflow, RBAC, and UI workflow tests under `tests/`

The migrations for cheque instrument/maturity fields, supporting documents, Cashbook Annex 8 support, bank-ledger documents, and Annex 11 snapshots are additive. Existing records must be preserved; legacy records without an instrument classification must remain visibly unclassified rather than being assigned a fabricated type.

## Final presentation assessment

**Ready for demonstration:** the dedicated Cashbook, Bank Transactions, Cheque/PDC, Reconciliation, and Report Generator navigation; role-based maker-checker workflows; Cashbook and Annex 11 calculations; treasury-to-bank transfer handling; cheque maturity validation; incoming-clearance idempotency; duplicate statement rejection; locked-period protection; and supported CSV/PDF export controls, subject to the actual fixture and export-policy checks above.

**Needs attention before claiming a complete scripted scenario:** a guaranteed November 2026 locked-period fixture, automatic scanned-PDF statement matching, and any out-of-scope Cash Advance, Petty Cash, or accounts-receivable ledger behavior. These should be presented with the safe alternatives above, not simulated by changing historical records or hardcoding balances.

The system can support the capstone accounting and audit demonstration, but the demonstration must distinguish implemented behavior, fixture-dependent behavior, and scope limitations. Must-Have completion does not constitute independent COA certification.
