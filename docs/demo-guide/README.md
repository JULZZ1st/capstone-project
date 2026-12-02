# Barangay Donation Management System: Defense Demo Guide

Use this order so the panel sees the complete control story:

1. [Authentication](01-authentication.md) and [Bisaya version](01-authentication-bisaya.md)
2. [System Administration](02-system-administration.md) and [Bisaya version](02-system-administration-bisaya.md)
3. [Dashboard](03-dashboard.md) and [Bisaya version](03-dashboard-bisaya.md)
4. [Donation Portal](04-donation-portal.md) and [Bisaya version](04-donation-portal-bisaya.md)
5. [Fund Requests](05-fund-requests.md) and [Bisaya version](05-fund-requests-bisaya.md)
6. [In-Kind Inventory](06-in-kind-inventory.md) and [Bisaya version](06-in-kind-inventory-bisaya.md)
7. [Bank Reconciliation](07-bank-reconciliation.md) and [Bisaya version](07-bank-reconciliation-bisaya.md)
8. [Report Generator](08-report-generator.md) and [Bisaya version](08-report-generator-bisaya.md)

For the actual defense sequence, use the [English and Bisaya delivery guide](DEFENSE-DELIVERY.md).

The current application has two roles only: **Admin** and **Staff**. Secretary and Treasurer are not separate roles. Staff prepares operational records; Admin handles protected review and approval actions.

The seeded local QA accounts are used only for testing. Do not read passwords from this guide during the defense; use credentials supplied separately by the project team.

## Presentation reminders

- An approved Fund Request is a commitment; the amount becomes an actual outgoing only after a payment record is posted.
- Incoming matching uses the documented donation date (`received_at`), while bank statements use `transaction_date`.
- Annex 11 keeps the official City/Municipal Accountant certification format. Internal Staff/Admin names remain in the audit trail unless the official form says otherwise.
- The application does not expose one centralized Available Fund Balance field. Explain verified receipts, approved unpaid commitments, and actual payments separately.
- The Donations Portal visibly keeps search and action buttons. Date range, type, and status controls are not displayed in the current filter bar.
- A cash donation of PHP 5,000 or more uses the additional cash-document workflow.

Each module guide contains prerequisites, a presenter script, rules, database relationships, and panel questions. Actions that change data are presenter-only actions and should use prepared demo records.
