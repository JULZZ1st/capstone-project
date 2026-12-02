# 3. Dashboard

## Purpose

The Dashboard is the starting summary for daily operations: verified cash donations, pending verification, donors, in-kind batches, recent donations, Fund Requests, payments, and action items.

## Who Can Access It

Both roles can see the Dashboard when their policy grants donor visibility. The numbers are filtered by the current workspace and the user still cannot perform an action without the underlying policy.

## Before the Demo

Use a workspace containing at least one verified cash donation, one pending donation, one donor, one inventory item, and (if available) a request/payment. If the database is empty, show the empty-state cards instead of inventing totals.

## Step-by-Step Live Demo

1. After login, select **Dashboard**.
2. Point to the summary cards: **Total Cash Ledger**, **Actual Payments Released**, **Pending Cash Verification**, **In-Kind Batches**, and **Registered Donors**.
3. Show **Recent Donations**, **Recent Cash Awaiting Audit**, and the finance action items for unreconciled entries, withdrawals, and discrepancies.
4. Select a linked donation, inventory item, or request. The link opens the source record; return with the browser back button.
5. Compare Admin and Staff views. Expected result: the same workspace facts may be visible, but Admin-only actions remain protected on the destination page.

## What to Say to the Panel

“The Dashboard is a read-oriented operational summary. It does not invent a fund balance: verified receipts, commitments, and actual payments are shown as different facts.”

## Important Rules and Validations

- Verified cash excludes voided contributions.
- Actual disbursed totals come from payment rows for approved, non-voided requests.
- Pending cash is a count of pending contributions, not available money.
- Dashboard links lead to policy-protected source pages.

## Database / ERD Explanation

DashboardMetrics reads `contributions` (donor, type, amount, status, received date), `donors`, `inventory_items`, `cash_disbursements`, `cash_disbursement_payments`, and `bank_ledger_entries`. It also reads security events for activity displays. These are read aggregates; the Dashboard does not own a separate balance table.

```mermaid
erDiagram
  DONORS ||--o{ CONTRIBUTIONS : gives
  CASH_DISBURSEMENTS ||--o| CASH_DISBURSEMENT_PAYMENTS : paid_by
  INVENTORY_ITEMS }o--|| CONTRIBUTIONS : may_originate_from
```

A verified contribution contributes to the verified total; an approved request contributes to commitments; only its payment row contributes to actual disbursements.

## Possible Panel Questions and Answers

**Q: Why is there no Available Fund Balance card?**  
**A:** The implementation intentionally keeps verified receipts, approved commitments, and payments separate; a single balance would need additional accounting policy.

**Q: Are dashboard numbers live?**  
**A:** They are queried from current workspace records, with safe caching for selected summaries.

**Q: Can the Dashboard bypass approval?**  
**A:** No. It only links to policy-protected workflows.

## Current System Note

**Actual Payments Released** is calculated from `cash_disbursement_payments` linked to approved, non-voided requests. It is not the same as the total amount requested or approved.
