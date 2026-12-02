# 5. Fund Requests

## Purpose

**Fund Requests** controls a request from preparation through independent review, approval/rejection, and actual payment. It separates a commitment from cash that really left the barangay account.

## Who Can Access It

Staff can create and track requests and record an approved payment when permitted. Authorized Admin can review, approve, or reject. The requester cannot review or approve their own request, including an Admin-created historical request.

## Before the Demo

Use a Staff account to prepare a request with purpose, category, amount, payee, and supporting documents. Generate the DV, print/sign it physically, and have a scanned signed DV ready. Use a different Admin account for review. Do not perform these state changes during read-only QA.

## Step-by-Step Live Demo

1. Staff opens **Fund Requests** → **Create Fund Request**, fills the required fields, and submits. Expected tracker state: **For Admin Review** once the request reaches review readiness.
2. Open the request and click **Generate DV** (Annex 12 voucher). Download/print it, obtain the required physical signatures, then use Staff’s **Upload Signed DV** control. If no signed file is present, the page explains why Admin actions are unavailable.
3. Sign in as an authorized Admin and reopen the request. With a valid signed DV, Admin sees **Preview Signed DV** and **Mark as Reviewed**. Preview the file, check amount, payee, signatures, and attachments, then click **Mark as Reviewed**. The tracker turns **For Admin Review** green and records reviewer and timestamp.
4. After review, Admin sees **Approve** and **Reject**. Click **Approve** only when signed-DV and maker-checker rules pass. For rejection, enter a reason and submit; the request displays a red **Rejected** status.
5. After approval, Staff opens the request and records the actual payment with payment date, method, amount, and (for bank transfer/check) bank account/reference. Expected result: the payment row appears; dashboard/reports treat it as actual disbursement.

## What to Say to the Panel

“The DV is generated first, signed physically, and uploaded. Admin then reviews the signed evidence independently. Approval is not payment: only the later payment record represents cash released.”

## Important Rules and Validations

- Admin review requires an available signed DV; unavailable actions show an explanation.
- Admin cannot review, approve, or reject the same request they created.
- Approval checks required signed-DV evidence and workflow status.
- Rejection requires a reason and is shown in red.
- Staff’s tracker is read-only for status history; statuses come from database events.
- Payment amount/method/date and bank/check fields are validated; check number, bank account, amount, and date safeguards are retained for reconciliation.

## Database / ERD Explanation

`cash_disbursements` (`id`, `requested_by`, amount, purpose, status, review/approval/rejection fields, `voided_at`) is the request. `disbursement_vouchers` (`id`, `cash_disbursement_id`, generated/signed file metadata and timestamps) stores the DV. `cash_disbursement_payments` (`id`, `cash_disbursement_id`, amount, payment method, payment date, bank account/reference) stores actual payment. Users and security events identify actors.

```mermaid
erDiagram
  USERS ||--o{ CASH_DISBURSEMENTS : requests
  CASH_DISBURSEMENTS ||--o| DISBURSEMENT_VOUCHERS : has
  CASH_DISBURSEMENTS ||--o| CASH_DISBURSEMENT_PAYMENTS : paid_by
  USERS ||--o{ SECURITY_ACTIVITY_EVENTS : audits
```

The request may be approved with no payment yet. A payment row is created only after approval and is what feeds outgoing ledgers and reports.

## Possible Panel Questions and Answers

**Q: Why can’t the requester approve?**  
**A:** Maker-checker requires an independent Admin decision.

**Q: Why require a signed DV upload if the PDF was generated?**  
**A:** Generation proves the system produced the form; the upload proves the required physical signatures were obtained.

**Q: What is the difference between approved and paid?**  
**A:** Approved is an authorized commitment; paid is an actual disbursement transaction.

## Current System Note

Only Admin and Staff are used in the current workflow. Payment date, method, amount, and bank/check references are captured in the payment record after approval.
