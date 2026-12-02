# 8. Report Generator

## Purpose

**Report Generator** turns the operational records into CSV/PDF evidence for management, auditors, and the defense panel.

## Who Can Access It

Admin and Staff see only report tabs allowed by `ReportAccess`. Download buttons are read-only exports, but the source records remain policy-protected.

## Before the Demo

Use a workspace with at least one donation, inventory item, request/payment, or reconciliation period. If a report has no rows, show its empty state and explain the prerequisite.

## Step-by-Step Live Demo

1. Open **Report Generator** (`/reports`).
2. Show the financial summary labels: **Verified Funds Recorded**, **Approved Unpaid Commitments**, **Actual Payments Released**, **Reconciled Incoming Funds**, **Pending Reconciliation**, and **Net After Actual Payments**.
3. Choose a report tab and click its CSV or PDF action: Financial, Inventory, Audit, Financial Ledgers, Reconciliation, In-Kind Audits, or Philanthropy Roster (labels may be limited by role).
4. For Bank Reconciliation, demonstrate the regular reconciliation PDF and the **Annex 11** export. Explain that Annex 11 preserves the official certification format and does not automatically add Treasurer or Punong Barangay signature lines.
5. Open the downloaded file and point out dates, totals, source references, and report-generation time. Do not edit the exported file as if it were a source record.

## What to Say to the Panel

“Reports are views of controlled source tables. The financial report separates verified receipts, approved unpaid commitments, and actual payments, so the panel can trace every number.”

## Important Rules and Validations

- Report tabs are permission-filtered.
- Reports do not approve, verify, reconcile, or alter records.
- Annex 11 follows the official template’s City/Municipal Accountant certification format; internal Staff preparer/Admin reviewer data stays in the audit trail unless the official form requires it.
- Empty or incomplete source data produces an incomplete/empty report; the presenter must state the prerequisite.

## Database / ERD Explanation

The report controller/builders read source tables rather than storing a duplicate report ledger: `contributions` and `donors` for receipts, `cash_disbursements` and `cash_disbursement_payments` for requests/payments, `inventory_items` and `inventory_stock_movements` for goods, `bank_reconciliations`, `bank_ledger_entries`, and match/discrepancy tables for bank reports, plus `security_activity_events` for audit exports.

```mermaid
erDiagram
  DONORS ||--o{ CONTRIBUTIONS : source
  CASH_DISBURSEMENTS ||--o| CASH_DISBURSEMENT_PAYMENTS : source
  BANK_RECONCILIATIONS ||--o{ BANK_LEDGER_ENTRIES : source
  INVENTORY_ITEMS ||--o{ INVENTORY_STOCK_MOVEMENTS : source
  SECURITY_ACTIVITY_EVENTS }o--|| USERS : actor
```

Because exports query the source rows at request time, correcting a current record affects future reports while historical financial rows are not silently overwritten.

## Possible Panel Questions and Answers

**Q: Why offer both CSV and PDF?**  
**A:** CSV supports analysis; PDF preserves a printable presentation format.

**Q: Is Annex 11 a new database table?**  
**A:** No. It is a generated official-format view of reconciliation data.

**Q: Can a report prove approval?**  
**A:** It can display approval fields and audit evidence, but the approval policy is enforced by the workflow service, not by downloading a report.

## Current System Note

The Financial Ledger report includes a period label and separates verified funds, approved unpaid commitments, actual payments, reconciliation totals, and net after actual payments.
