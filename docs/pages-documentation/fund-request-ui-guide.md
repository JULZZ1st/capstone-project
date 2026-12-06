# Fund Request - Page-by-Page UI Guide

This guide describes the current Admin and Staff Fund Request workflow.

## Fund Request List - `/disbursements`

The list shows requests in the active workspace with their date, payee, purpose, amount, status, and available actions. Users can open request details. New requests are created through **Create Fund Request** when permitted.

## Create Fund Request - `/disbursements/create`

The form validates the positive amount, request date, recipient, payee address, emergency category, and purpose. Optional fields include Payee TIN, OBR number, and notes. Barangay, city, and province are read-only values from system configuration.

Successful submission creates a request with **Pending Approval** status and no DV number.

## Fund Request Details - `/disbursements/{id}`

The details page shows request data, current status, Annex 12 DV controls, approval/rejection controls when eligible, and actual payment information.

### Request progress

The system-tracked progress tracker contains only these five steps:

1. **Request Submitted**
2. **DV Generated**
3. **For Admin Review**
4. **Admin Approved or Rejected**
5. **Payment Recorded**

Steps are driven by stored request, DV, decision, and payment records. Completed steps show a checkmark; the current step is marked as requiring action. Physical signing, digital signing, and signed-DV upload are not progress steps.

### Annex 12 DV

Staff generates and prints the Annex 12 DV. The DV number is generated only once; later access reprints the same voucher. Admin can review the request after a DV number exists.

Staff can upload the signed Annex 12 DV as supporting evidence after the DV is generated. The existing upload validation and permission rules apply; the confirmation records the physical certification included in the upload. The upload is required before Admin approval, but it is not represented as a separate progress step.

### Approval and rejection

Only an eligible Admin who is not the requester can approve or reject. A generated DV is required before either decision, and a valid signed-DV upload is required before approval. Rejection requires a written reason. Approval and rejection remain protected by backend authorization and maker-checker rules.

### Actual payment

After approval, Staff can record the actual full payment when permitted. The payment section shows release details and preserves the existing accounting and reconciliation behavior.

## Historical documents

Signed documents and their secure backend routes are retained for legal and audit reference. The Staff upload form is active after DV generation and before Admin approval; it is supporting evidence, not a separate progress step.
### Cheque and PDC fields

When recording a cheque payment, the form displays Instrument Type. Selecting PDC reveals a required Maturity Date and the server rejects an invalid or premature date. Tracker, Cheque Details, Report Generator, PDF, and CSV use the persisted values.
