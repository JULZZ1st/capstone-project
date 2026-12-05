# Bank Reconciliation Design

> The existing Bank Reconciliation workflow is presented inside the **Bank Transactions** module under the **Bank Statement Reconciliation** tab. The legacy `/bank-reconciliation` route, named routes, period records, statement uploads, matching, discrepancy review, Admin approval, and locked history remain unchanged.

## Goal

Provide Admin and Staff with a workspace for incoming and outgoing bank reconciliation, built around a period-based maker-checker workflow. Incoming deposits are matched to verified electronic contributions; outgoing withdrawals are matched to approved cash disbursements. Each reconciliation period moves through a draft → ready-for-review → approved/locked lifecycle (with reject and an audited reopen path), discrepancies are tracked and reviewed before a period can be approved, and an approved period can be exported as a COA Annex 11 Bank Reconciliation Statement PDF.

## Architecture

- Controller: `App\Http\Controllers\BankReconciliationController` (periods, discrepancies, withdrawals, imports, incoming matching)
- Reports controller: `App\Http\Controllers\ReportController` (reconciliation CSV/PDF/Annex 11 exports)
- Policies: `App\Policies\BankReconciliationPolicy` (period/discrepancy actions), `App\Policies\BankLedgerEntryPolicy` (ledger-entry view/create/import/match/reconcile actions)
- Form Requests: `App\Http\Requests\BankReconciliation\*` — `CreateReconciliationPeriodRequest`, `UpdateReconciliationPeriodRequest`, `CreateReconciliationDiscrepancyRequest`, `ReviewReconciliationDiscrepancyRequest`, `ResolveReconciliationDiscrepancyRequest`, `ReconciliationCorrectionRequest` (reject/reopen), `ImportBankStatementRequest`, `StoreBankWithdrawalRequest`, `StoreWithdrawalDisbursementMatchRequest`, `ReconcileLedgerEntryRequest`
- Services (`App\Services\BankReconciliation\*`):
  - `ReconciliationPeriodService` — period creation, balance/discrepancy recalculation, carry-forward timing clearance
  - `ReconciliationApprovalService` — submit / approve / reject / reopen lifecycle and approval validation
  - `ReconciliationDiscrepancyService` — create / update / review / resolve discrepancy lifecycle
  - `LedgerMatchFinder` — suggestion-only scorer for incoming matches (never persists)
  - `ReconcileLedgerEntry` — confirms an incoming deposit↔contribution match
  - `MatchWithdrawalDisbursements` — confirms outgoing withdrawal↔disbursement match(es)
  - `ImportBankStatement` — CSV/XLSX bank statement import
- Report services (`App\Services\Reports\*`): `Annex11ReportBuilder`, `Annex11PdfExporter`, `ReconciliationReportBuilder` (plain CSV/PDF export)
- Key views: `resources/views/bank-reconciliation/details.blade.php` (period workspace), `resources/views/reports/pdf/annex-11.blade.php`, `resources/views/reports/pdf/reconciliation.blade.php`, `resources/views/components/bank-reconciliation/*`
- Config: `config/bank_reconciliation.php` (match-scoring weights, bank profiles used by the Annex 11 export)

### Routes

| Method | URI | Route name | Action |
|---|---|---|---|
| GET | `/bank-reconciliation` | `bank-reconciliation.index` | list periods / workspace |
| GET | `/bank-reconciliation/pending-discrepancies` | `bank-reconciliation.discrepancies.pending` | Admin discrepancy review queue |
| GET | `/bank-reconciliation/pending-discrepancies/{discrepancy}` | `bank-reconciliation.discrepancies.pending.show` | review a single pending discrepancy |
| GET | `/bank-reconciliation/periods/{period}` | `bank-reconciliation.periods.show` | period details/workspace |
| POST | `/bank-reconciliation/periods` | `bank-reconciliation.periods.store` | create a draft period |
| PATCH | `/bank-reconciliation/periods/{period}` | `bank-reconciliation.periods.update` | edit draft balances / attach import |
| POST | `/bank-reconciliation/periods/{period}/submit` | `bank-reconciliation.periods.submit` | submit for review |
| POST | `/bank-reconciliation/periods/{period}/approve` | `bank-reconciliation.periods.approve` | approve (locks the period) |
| POST | `/bank-reconciliation/periods/{period}/reject` | `bank-reconciliation.periods.reject` | reject (back to draft) |
| POST | `/bank-reconciliation/periods/{period}/reopen` | `bank-reconciliation.periods.reopen` | reopen an approved/locked period (unlock) |
| POST | `/bank-reconciliation/periods/{period}/discrepancies` | `bank-reconciliation.discrepancies.store` | report a discrepancy |
| PATCH | `/bank-reconciliation/periods/{period}/discrepancies/{discrepancy}` | `bank-reconciliation.discrepancies.update` | edit an unresolved discrepancy |
| POST | `.../discrepancies/{discrepancy}/review/{decision}` | `bank-reconciliation.discrepancies.review` | Admin accepts or requests correction |
| POST | `.../discrepancies/{discrepancy}/resolve` | `bank-reconciliation.discrepancies.resolve` | Staff resolves an accepted discrepancy |
| GET | `.../discrepancies/{discrepancy}/evidence` | `bank-reconciliation.discrepancies.evidence` | download reported evidence |
| GET | `.../discrepancies/{discrepancy}/resolution-evidence` | `bank-reconciliation.discrepancies.resolution-evidence` | download resolution evidence |
| POST | `/bank-reconciliation/import` | `bank-reconciliation.import` | import a bank statement |
| POST | `/bank-reconciliation/reconcile` | `bank-reconciliation.reconcile` | confirm an incoming deposit↔contribution match |
| POST | `/bank-reconciliation/withdrawals` | `bank-reconciliation.withdrawals.store` | record/import a withdrawal |
| GET | `/bank-reconciliation/withdrawals/{withdrawal}` | `bank-reconciliation.withdrawals.show` | withdrawal details |
| POST | `/bank-reconciliation/withdrawals/{withdrawal}/matches` | `bank-reconciliation.withdrawals.matches.store` | select disbursements to match |
| POST | `/bank-reconciliation/withdrawals/{withdrawal}/reconcile` | `bank-reconciliation.withdrawals.reconcile` | finalize a balanced withdrawal match |
| GET | `/reports/reconciliation/csv` | `reports.reconciliation.csv` | plain reconciliation CSV export |
| GET | `/reports/reconciliation/pdf` | `reports.reconciliation.pdf` | plain reconciliation PDF export |
| GET | `/reports/reconciliation/annex-11` | `reports.reconciliation.annex11` | COA Annex 11 statement PDF export |

No delete route exists for reconciliation periods, discrepancies, or bank ledger entries — nothing in this module can be deleted through the UI.

## Database Design

All tables below are workspace-scoped (`Concerns\WorkspaceScoped`).

- **`bank_reconciliations`** (the reconciliation **period**) — `app/Models/BankReconciliation.php`
  - Key columns: `bank_account, period_start, period_end, opening_balance, book_opening_balance, bank_ending_balance, calculated_bank_cash_in/out, financial_ledger_cash_in/out, financial_ledger_ending_balance, accounting_adjustment, adjusted_bank_balance, adjusted_book_balance, reconciliation_difference, unresolved_discrepancy_amount, status, prepared_by, submitted_at, approved_by, approved_at, rejection_reason, correction_requested_by, correction_requested_at, correction_count, locked_by, locked_at, calculated_at, notes`
  - `status` values actually used by the code: `draft`, `ready_for_review`, `approved_locked`. A period is considered locked once `locked_at` is set (`isLocked()`), which happens only inside approval and is cleared only by reopening.
  - Relations: `discrepancies()` hasMany `ReconciliationDiscrepancy`; `preparer()` / `approver()` belongsTo `User`.
- **`reconciliation_discrepancies`** — `app/Models/ReconciliationDiscrepancy.php`
  - Key columns: `bank_reconciliation_id, reported_by, bank_ledger_entry_id, system_record_type, system_record_id (polymorphic → Contribution or CashDisbursement), type, custom_type, classification, amount, explanation, resolution_explanation, evidence_reference, evidence_path, resolution_evidence_path, resolution_status, admin_review_status, admin_reviewed_by, admin_reviewed_at, admin_review_note, adjustment_amount, carry_forward, resolved_by, resolved_at, cleared_bank_ledger_entry_id, cleared_at`
  - `type` enum: `unmatched_amount, bank_charge, interest, outstanding_check, deposit_in_transit, cash_not_deposited, recording_error, unidentified_transaction, other`
  - `classification` enum: `accounting_adjustment, timing_difference`
  - `resolution_status` enum: `unresolved, resolved, accounted`
  - `admin_review_status` values: `pending` (default), `accepted`, `correction_requested`
  - Carry-forward-eligible types: `outstanding_check, deposit_in_transit, cash_not_deposited`
- **`bank_ledger_entries`** — `app/Models/BankLedgerEntry.php`
  - Key columns: `bank_account, statement_id` (unique), `duplicate_fingerprint, description, reference_number, amount, transaction_date, transaction_type` (default `deposit`), `payment_method, status` (default `unmatched`), `matched_contribution_id` (unique), `matched_by, matched_at, reconciled_by, reconciled_at, discrepancy_amount, discrepancy_reason`
  - Relations: `matchedContribution()`, `withdrawalDisbursementMatches()` hasMany, `matchedDisbursements()` belongsToMany `CashDisbursement` (pivot below), `discrepancies()` hasMany `ReconciliationDiscrepancy`
- **`bank_withdrawal_disbursement_matches`** — pivot linking one withdrawal to one or more disbursements; a disbursement can only be matched to one withdrawal (unique on `cash_disbursement_id`).

## Data Flow

**Period lifecycle** (all transitions in `ReconciliationApprovalService`):

1. **Create (draft)** — `ReconciliationPeriodService::create()`. A new period's `opening_balance` must equal the prior locked period's `bank_ending_balance`; `book_opening_balance` carries forward from the prior period's `adjusted_book_balance` (falling back to `financial_ledger_ending_balance`, then `bank_ending_balance`).
2. **Incoming matching** — `LedgerMatchFinder` suggests candidate contributions (reference number, amount, payment method, and date-proximity scoring; suggestions only, never auto-applied). `ReconcileLedgerEntry::handle()` performs the actual match: requires an `unmatched` bank entry, a `verified`, non-voided, cash/electronic contribution with a matching payment method, an **exact** amount match, the same bank account, and a contribution date not later than the transaction date. On success the entry is marked `reconciled`.
3. **Outgoing matching** — `MatchWithdrawalDisbursements::handle()` matches one withdrawal to one or more approved, active, non-voided disbursements paid by bank transfer on or before the withdrawal date. The difference (`withdrawal amount − matched disbursements total`) must be exactly zero to finalize; a non-zero difference requires a `discrepancy_reason` and leaves the withdrawal `unreconciled`. Finalizing sets `status = reconciled`, `reconciled_by`, `reconciled_at`.
4. **Discrepancy reporting and review** (`ReconciliationDiscrepancyService`):
   - **Create** — Staff (or anyone with `create` on `BankLedgerEntry`) reports a discrepancy against an unmatched/unexplained item; blocked if the period is locked; duplicate unresolved reports against the same source are rejected.
   - **Update** — only while `resolution_status === unresolved` and the period is unlocked; editing resets `admin_review_status` back to `pending`.
   - **Review** — Admin-only: `accepted` or `correction_requested`. Accepting an `accounting_adjustment`-classification discrepancy auto-resolves it immediately; `timing_difference` discrepancies stay `unresolved` until they actually clear.
   - **Resolve** — Staff-only, requires `admin_review_status === accepted` and `resolution_status === unresolved`; records a resolution explanation/evidence and sets `resolution_status = resolved`.
   - Every create/update/review/resolve writes a `SecurityActivityEvent` audit row.
5. **Submit** — Staff, only the period's own preparer, only while `isDraft()`, and only if `validateForApproval(forSubmission: true)` passes → status becomes `ready_for_review`.
6. **Approve** — Admin, the period must be `ready_for_review`, and the approver **must not be the preparer** (maker-checker). If the strict `validateForApproval()` passes, status becomes `approved_locked` and the period is locked (`locked_by`/`locked_at` set).
7. **Reject** — Admin, not the preparer, period must be `ready_for_review` → returns to `draft` with `rejection_reason`, `correction_requested_by/at`, and an incremented `correction_count`.
8. **Reopen (unlock)** — Admin-only, only an approved/locked period → returns to `draft`, clearing `locked_by/locked_at/approved_by/approved_at` and recording the same correction fields as a reject. This is the **only** way to unlock a period — there is no separate lock/unlock toggle.
9. **Carry-forward** — on recalculation, `ReconciliationPeriodService::clearTimingItems()` looks for a newly-appeared unmatched bank entry matching a prior period's unresolved, carry-forward-eligible timing discrepancy (same type/amount/reference, within the period's date range) and auto-clears both the bank entry and the discrepancy.

### Discrepancy "blocks submission" vs. "blocks approval"

A discrepancy's `needsFurtherAction()` is `false` once it's `resolved`/`accounted`, or once it qualifies as a valid carried-forward timing item (classification `timing_difference`, an eligible type, a positive amount, evidence attached, `carry_forward = true`) — otherwise `true`.

- **`blocksSubmission()`** is the looser gate: if the item still `needsFurtherAction()`, it blocks submission **unless** Admin has already marked it `accepted` — so Staff can submit once Admin has acknowledged the explanation, even before it's technically resolved.
- **`blocksApproval()`** (checked via `needsFurtherAction()` directly during approval) is strict: Admin acceptance alone cannot clear the way for final approval — the item must actually reach `resolved`/`accounted`, or be a cleared carry-forward item.

`ReconciliationApprovalService::validateForApproval()` also requires a non-null `bank_ending_balance` and no blocking unmatched bank entry in the period's date range, in addition to the discrepancy checks above.

## Calculations

All computed in `ReconciliationPeriodService::recalculate()`:

```
bankIn / bankOut   = sum(bank_ledger_entries.amount) in the period, by transaction_type deposit / withdrawal
ledgerIn           = sum(contributions.amount): cash or electronic payment method, verified, not voided, in period
ledgerOut          = sum(cash_disbursement_payments.amount): bank_transfer or check, disbursement approved and not voided, in period
accountingAdjustment = sum(reconciliation_discrepancies.adjustment_amount) where classification = accounting_adjustment
                        and resolution_status in (resolved, accounted)
bookOpening        = period.book_opening_balance ?? period.opening_balance
adjustedBook (financial_ledger_ending_balance) = bookOpening + ledgerIn - ledgerOut + accountingAdjustment

// clearTimingItems() runs here — see Carry-forward above

timingAdjustment   = sum over unresolved timing-difference discrepancies (outstanding_check / deposit_in_transit / cash_not_deposited):
                     -amount for outstanding_check, +amount for the others
unresolved_discrepancy_amount = sum(amount) of unresolved discrepancies that are NOT eligible timing items
adjustedBank (adjusted_bank_balance) = bank_ending_balance + timingAdjustment   (null if bank_ending_balance is null)
reconciliation_difference = adjustedBank - adjustedBook   (null if adjustedBank is null)
```

The difference is **persisted exactly as computed — never clamped, zeroed, or hidden.** Approval is refused while `abs(reconciliation_difference) >= 0.005`; a real imbalance stays visible on the period record (and in the Annex 11 export) until it is genuinely resolved. `updateBalances()` and `recalculate()` both refuse to run once a period is locked.

Incoming matching uses the documented contribution `received_at` date and the bank statement `transaction_date`. It does not use the system encoding (`created_at`) or verification (`verified_at`) timestamps. Outgoing matching accepts bank-transfer and check payments, while retaining exact amount, payment-date-before-transaction-date, bank-account, and normalized check-reference safeguards.

## Permission Model

| Action | Who |
|---|---|
| View periods, ledger entries, evidence, withdrawal details | Admin, Staff |
| Prepare (create) a draft period | **Staff only** |
| Edit draft balances / attach an import | **Staff only**, and only the period's own preparer, only while `draft` |
| Submit for review | **Staff only**, only the preparer, only while `draft` |
| Approve / reject | **Admin only**, must not be the preparer, period must be `ready_for_review` |
| Reopen (unlock) an approved period | **Admin only** |
| Report a discrepancy, import a statement, record a withdrawal | Admin, Staff |
| Review (accept / request correction) a discrepancy | **Admin only**, period not yet approved |
| Resolve a discrepancy | **Staff only**, period not locked |
| View/respond to the Admin pending-discrepancy queue | **Admin only** |
| Match or finalize a withdrawal against disbursements | Admin, Staff (entry must be an unreconciled withdrawal) |
| Reconcile an incoming ledger entry against a contribution | Admin, Staff |
| Export reconciliation reports (CSV / PDF / Annex 11) | Admin always; Staff by default, narrowable per account via a `view_reports_reconciliation` permission |
| Delete a period, discrepancy, or ledger entry | **Nobody — no delete route exists** |

Every bank-reconciliation route additionally requires `auth`, a current password, the `admin`/`staff` role, and an active workspace (route-group middleware), with per-record workspace isolation enforced in the policies. **Summary:** Staff prepares, edits, and submits draft periods, imports statements, matches incoming/outgoing transactions, and resolves discrepancies once Admin has accepted them; Admin reviews/accepts-or-corrects discrepancy explanations, and is the only role that can approve (lock), reject, or reopen (unlock) a period — and can never approve or reject a period they themselves prepared.

## Audit Logging

Every state-changing action writes a `SecurityActivityEvent` row (actor, a JSON metadata blob, and a human-readable summary):

- `bank_reconciliation_submitted`, `bank_reconciliation_approved`, `bank_reconciliation_rejected`, `bank_reconciliation_reopened`
- `bank_reconciliation_discrepancy_created`, `_updated`, `_reviewed`, `_resolved`
- `bank_statement_imported`
- `bank_reconciliation_matched`
- `bank_reconciliation_withdrawal_matched`

## COA Annex 11 PDF Export

A COA/DBM-style "Bank Reconciliation Statement" (Annex 11) export is implemented and tested (`tests/Feature/Annex11ReportTest.php`).

- **Route**: `GET /reports/reconciliation/annex-11` → `ReportController::reconciliationAnnex11Pdf`, gated the same way as the other reconciliation reports (admin always allowed; staff allowed unless narrowed via the `view_reports_reconciliation` permission).
- **Trigger**: a "Download Annex 11 PDF" link on the period details page (`resources/views/bank-reconciliation/details.blade.php`), visible once a period is selected.
- **Builder**: `Annex11ReportBuilder::build($periodId)` groups unresolved/resolved discrepancies into the Annex 11 line categories — `outstanding_check` → "Check Issued not taken up … By the Bank" (negated), `deposit_in_transit`/`cash_not_deposited` → "Deposits not taken up … By the Bank", `bank_charge` → "Debit Memo", `interest` → "Credit Memo", and `unmatched_amount`/`recording_error`/`unidentified_transaction`/`other` → "Other Reconciling Items". Several Annex-11-prescribed rows (book-side check/deposit corrections, "overstated"/"understated" lines) are rendered as blank/untracked because the system has no data source for them — they are not invented.
- **Exporter**: `Annex11PdfExporter` renders via dompdf (`Barryvdh\DomPDF\Facade\Pdf`), A4 portrait.
- **Template** (`resources/views/reports/pdf/annex-11.blade.php`): a "BANK RECONCILIATION STATEMENT" form showing the period dates; a barangay/bank identification block (barangay name, tel. no., city/municipality, province, bank name, branch, account no. — sourced from `config('disbursements.barangay')` and `config('bank_reconciliation.bank_profiles')`, with any missing field shown as a red `[NOT CONFIGURED]` flag rather than left silently blank); a DRAFT watermark while the period isn't yet `approved_locked`; an unresolved-discrepancy warning note; the unadjusted and adjusted book/bank balance rows; the reconciling-item table above; and a single "Prepared by: … City/Municipal Accountant" signature line (no separate Admin/approver signature).
- The official Annex 11 certification remains the City/Municipal Accountant line. Treasurer and Punong Barangay labels belong to other operational documents or the separate plain reconciliation export and are not added to the Annex 11 template. Staff preparer and Admin reviewer identities remain available through the reconciliation period audit fields.
- A separate, simpler **non**-Annex-11 export also exists: `ReconciliationReportBuilder` + `resources/views/reports/pdf/reconciliation.blade.php` (landscape A4, lists raw ledger entries and outstanding discrepancies), served at `reports.reconciliation.pdf`, alongside a CSV export at `reports.reconciliation.csv`.

## UI Components

- Period details workspace (`bank-reconciliation/details.blade.php`) — balances, matching panels, discrepancy list, submit/approve/reject/reopen actions, Annex 11 download link
- Admin pending-discrepancy queue
- Ledger entry card / receipt card / match modal / status badge
- Audit banner

The UI follows the existing app dashboard style: white cards, slate borders, compact headings, and operational data density.

## Edge Cases

- Overlapping reconciliation periods are rejected.
- A locked (approved) period blocks further imports, matches, and balance/discrepancy edits.
- A preparer cannot submit, approve, or reject their own period's approval step (approver/rejector must differ from preparer).
- Duplicate bank statement IDs and duplicate transaction fingerprints are rejected on import.
- A discrepancy reported against a bank entry outside the active draft period's own date range is rejected (cross-period reports are blocked server-side).
- A ledger entry already reconciled, or a contribution already matched, cannot be matched again.
- A non-zero outgoing difference without an explanation cannot be finalized; a disbursement that is pending, rejected, voided, or already matched elsewhere is not eligible.
- Admin acceptance of a discrepancy unblocks *submission* but not necessarily *approval* — see the `blocksSubmission()`/`blocksApproval()` split above.

## Testing Strategy

- `tests/Feature/BankReconciliationTest.php` — incoming/outgoing matching, role restrictions, duplicate-ID rejection, audit logging
- `tests/Feature/ReconciliationPeriodTest.php` — period lifecycle, discrepancy workflow, carry-forward, calculations
- `tests/Feature/Annex11ReportTest.php` — Annex 11 export content and access control

## Files

- `app/Http/Controllers/BankReconciliationController.php`
- `app/Http/Controllers/ReportController.php`
- `app/Http/Requests/BankReconciliation/*`
- `app/Models/BankReconciliation.php`
- `app/Models/ReconciliationDiscrepancy.php`
- `app/Models/BankLedgerEntry.php`
- `app/Policies/BankReconciliationPolicy.php`
- `app/Policies/BankLedgerEntryPolicy.php`
- `app/Services/BankReconciliation/*`
- `app/Services/Reports/Annex11ReportBuilder.php`
- `app/Services/Reports/Annex11PdfExporter.php`
- `app/Services/Reports/ReconciliationReportBuilder.php`
- `config/bank_reconciliation.php`
- `resources/views/bank-reconciliation/details.blade.php`
- `resources/views/reports/pdf/annex-11.blade.php`
- `resources/views/reports/pdf/reconciliation.blade.php`
- `resources/views/components/bank-reconciliation/*`
