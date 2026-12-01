# Barangay Donation Management System — Defense Demo Guide

Use this order so the panel sees the complete control story:

1. [Authentication](01-authentication.md) — sign in and role boundaries.
2. [System Administration](02-system-administration.md) — users, workspaces, and audit controls.
3. [Dashboard](03-dashboard.md) — operational summary.
4. [Donation Portal](04-donation-portal.md) — record, verify, and document donations.
5. [Fund Requests](05-fund-requests.md) — request, review, approve, and pay.
6. [In-Kind Inventory](06-in-kind-inventory.md) — track non-cash goods and movements.
7. [Bank Reconciliation](07-bank-reconciliation.md) — compare bank activity with verified books.
8. [Report Generator](08-report-generator.md) — produce the evidence for review.

The seeded local QA accounts are used only for testing. Do not read passwords from this guide during the defense; use the credentials supplied separately by the project team.

## Presentation reminders

- Staff can prepare records and see trackers, but cannot perform Admin approvals.
- An approved Fund Request is a commitment; the amount becomes an actual outgoing only after a payment record is posted.
- Incoming matching uses the documented donation date (`received_at`), while bank statements use `transaction_date`; encoding and verification timestamps are not substitutes.
- Annex 11 keeps the official City/Municipal Accountant certification format. Staff/Admin names remain in the internal audit trail unless the official form says otherwise.
- The application does not expose a single centralized “Available Fund Balance” field. Explain verified receipts, approved unpaid commitments, and actual payments separately.

Each module guide contains prerequisites, a presenter script, rules, actual tables/relationships, and panel questions. Browser verification was read-only; steps that require creating, approving, rejecting, uploading, importing, or locking data are marked as presenter-only actions.
