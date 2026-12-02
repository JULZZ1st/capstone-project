# 7. Bank Reconciliation

## Purpose

**Bank Reconciliation** compares the bank statement with documented receipts and actual payments for a defined period and account. It highlights unmatched transactions and discrepancies before a period is locked.

## Who Can Access It

Staff prepares/imports statements, matches transactions, and reports discrepancies. Admin reviews discrepancies and approves/locks periods when policy allows. The server checks these abilities even if a button is not shown.

## Before the Demo

Have a draft reconciliation period, bank account, opening/ending balances, and an original LANDBANK CSV/XLSX. Use safe sample rows: a contribution with its real `received_at`, and a bank withdrawal with `transaction_date`. Do not import or reconcile during read-only QA.

## Step-by-Step Live Demo

1. Open **Bank Reconciliation** and click **New Reconciliation**. Select month/year, bank account, opening balance, and (before submission) ending balance; click **Create Period**.
2. Choose **Upload bank statement**, select the draft period/account, attach CSV/XLSX, and click **Validate and import**. The UI rejects unsupported formats and shows validation errors.
3. In incoming transactions, inspect suggested matches. Confirm only when amount, account, method, and documented-date safeguards pass. The donation date is `received_at`; the bank date is `transaction_date`.
4. In withdrawals, inspect eligible payments. Both `bank_transfer` and `check` payments are eligible. Matching still requires exact amount, bank account, payment date not after withdrawal date, and normalized check reference when applicable.
5. Record discrepancies with evidence and a reason. Staff submits the period with **Submit for Review**; Admin reviews and uses **Approve & Lock** only when complete. Locked periods cannot be casually edited.
6. Use the details/history panels to show matched records, unresolved differences, and audit events.

## What to Say to the Panel

“Reconciliation does not guess. It matches documented dates and controlled identifiers. Checks are outgoing bank activity too, and a period is locked only after review.”

## Important Rules and Validations

- Incoming matching uses contribution `received_at`, never encoding (`created_at`) or verification (`verified_at`).
- Outgoing ledger calculations include approved, active payments whose method is bank transfer or check.
- Withdrawal matching preserves amount, bank account, payment date, and check-number/reference safeguards.
- Period status moves through draft/submitted/approved and supports controlled rejection/reopen paths.
- Discrepancies require review/resolution evidence according to policy.

## Database / ERD Explanation

`bank_reconciliations` stores period dates, account, balances, status, and approval fields. `bank_ledger_entries` stores imported bank rows (`transaction_date`, type, amount, reference, account, status). `contributions` are incoming book records; `cash_disbursement_payments` are outgoing book records. `bank_withdrawal_disbursement_matches` is the many-to-many pivot between a bank withdrawal and approved payments. `reconciliation_discrepancies` belongs to a period/entry and stores reason, decision, and evidence.

```mermaid
erDiagram
  BANK_RECONCILIATIONS ||--o{ BANK_LEDGER_ENTRIES : contains
  CONTRIBUTIONS ||--o{ BANK_LEDGER_ENTRIES : matched_to
  BANK_LEDGER_ENTRIES }o--o{ CASH_DISBURSEMENT_PAYMENTS : matches
  BANK_RECONCILIATIONS ||--o{ RECONCILIATION_DISCREPANCIES : records
```

The period service calculates bank in/out from ledger entries and book in/out from verified contributions and approved payments; it does not rewrite historical transactions.

## Possible Panel Questions and Answers

**Q: Why include checks in outgoing matching?**  
**A:** A cleared check is an outgoing bank transaction, so excluding it would make the ledger incomplete.

**Q: Why not use verification time?**  
**A:** Verification can happen later; reconciliation must compare the real documented receipt date.

**Q: What does locking do?**  
**A:** It freezes an approved period for controlled reporting and prevents casual edits.

## Current System Note

Bank reconciliation treats bank transfer and check payments as outgoing candidates. The contribution date remains `received_at`; the bank statement date remains `transaction_date`.
