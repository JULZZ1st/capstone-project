# Fund Request Design

## Goal

Provide Staff and Admin with a controlled, auditable workflow for requesting, approving, and paying out cash disbursements from barangay funds — what the project's business documentation calls a **Fund Request**. The full lifecycle is: Staff creates a request → Staff generates the Annex 12 DV → Admin reviews and approves or rejects (maker-checker — the requester can never approve their own request) → Staff records the actual payment once approved. An approved, unpaid, unmatched request can be voided by Admin. The module also generates the government-prescribed **Annex 12 Disbursement Voucher** as a downloadable PDF.

## Terminology Map

The business/UI language and the code names differ; this table avoids confusion when cross-referencing the two.

| Business term | Code artifact |
|---|---|
| Fund Request | `App\Models\CashDisbursement` → `cash_disbursements` table |
| Fund Request controller | `App\Http\Controllers\DisbursementController` |
| Disbursement Voucher (DV) / Annex 12 form | `App\Models\DisbursementVoucher` → `disbursement_vouchers` table, rendered by `resources/views/disbursements/pdf/voucher.blade.php` |
| DV number counter | `App\Models\DvNumberSequence` → `dv_number_sequences` table, minted by `App\Services\Disbursements\GenerateDvNumber` |
| Actual Payment / Fund Release | `App\Models\CashDisbursementPayment` → `cash_disbursement_payments` table |
| Bank-withdrawal ↔ Fund Request link (Bank Reconciliation module) | `App\Models\BankWithdrawalDisbursementMatch` → `bank_withdrawal_disbursement_matches` table |

## Architecture

- Controller: `App\Http\Controllers\DisbursementController` — request CRUD, voucher generation, signed-voucher upload/preview, payment recording, approve/reject/void
- Policy: `App\Policies\CashDisbursementPolicy`
- Form Requests (`App\Http\Requests\Disbursements\*`): `StoreDisbursementRequest`, `UpdateDisbursementRequest`, `RejectDisbursementRequest`, `UploadSignedVoucherRequest`, `RecordDisbursementPaymentRequest`, `VoidDisbursementRequest`, `VoidContributionRequest`
- Services (`App\Services\Disbursements\*`): `RequestDisbursement`, `UpdateDisbursement`, `ApproveDisbursement`, `RejectDisbursement`, `VoidDisbursement`, `VoidContribution`, `RecordDisbursementPayment`, `GenerateDvNumber`
- Views: `resources/views/disbursements/{list,create,show}.blade.php`, `resources/views/disbursements/pdf/voucher.blade.php`, `resources/views/disbursements/partials/{fund-request-form-fields,fund-request-location-script}.blade.php`, `resources/views/components/disbursements/{table,table-row}.blade.php`
- Config: `config/disbursements.php` (barangay identity fields used on the DV, fund sources, DV number format)
- A full page-by-page walkthrough of the UI (every button, every visibility condition) lives in the companion doc: [`fund-request-ui-guide.md`](./fund-request-ui-guide.md).

## Routes

| Method | URI | Route name | Action |
|---|---|---|---|
| GET | `/disbursements` | `disbursements.index` | List Fund Requests |
| GET | `/disbursements/create` | `disbursements.create` | Create-request form |
| POST | `/disbursements` | `disbursements.store` | Submit a new request |
| GET | `/disbursements/{disbursement}` | `disbursements.show` | Request details page |
| PATCH | `/disbursements/{disbursement}` | `disbursements.update` | Edit a request — **policy-disabled, never reachable; see Known Gaps** |
| GET | `/disbursements/{disbursement}/voucher` | `disbursements.voucher` | Generate (first time) or re-download the Annex 12 DV PDF |
| POST | `/disbursements/{disbursement}/signed-voucher` | `disbursements.signed-voucher.upload` | Upload the scanned, signed DV |
| GET | `/disbursements/{disbursement}/signed-voucher/preview` | `disbursements.signed-voucher.preview` | Preview the uploaded file inline |
| POST | `/disbursements/{disbursement}/payment` | `disbursements.payment.store` | Record the actual payment |
| PATCH | `/disbursements/{disbursement}/approve` | `disbursements.approve` | Approve the request |
| PATCH | `/disbursements/{disbursement}/reject` | `disbursements.reject` | Reject the request |
| PATCH | `/disbursements/{disbursement}/void` | `disbursements.void` | Void (cancel) an approved request |
| PATCH | `/contributions/{contribution}/void` | `contributions.void` | Void a cash donation (separate donor-side workflow, same controller) |

No delete route exists — nothing in this module can be removed, only rejected or voided.

## Database Design

All tables are workspace-scoped.

- **`cash_disbursements`** — the Fund Request itself. Key columns: `amount, purpose, emergency_category, recipient, requested_date, notes, supporting_reference` (legacy, no longer shown in the UI), `payee_address, payee_tin, province, city_municipality, barangay, fund_source, obr_number, dv_number` (unique per workspace), `treasurer_certified_by/at/notes`, `requested_by, approved_by, status, approved_at, rejected_at, rejection_reason, signed_voucher_status, signed_voucher_request_reason, signed_voucher_requested_by/at, payment_status, disbursed_at, voided_at, voided_by, void_reason`.
  - `treasurer_signature_path/hash/confirmed_at` and `approver_signature_path/hash/confirmed_at` columns also exist on this table but are not used anywhere in the application — see Known Gaps.
  - **Three independent status fields track three independent things** — do not assume they move together:
    - `status`: `pending` (initial) → `approved` or `rejected`. There is **no `'voided'` value** — voiding is a separate flag (below), layered on top of `status = 'approved'`.
    - `signed_voucher_status`: `missing` (default) → `pending_review` (on upload) → `approved`/`rejected` (Admin decision on the file) → can be forced back to `missing` by an Admin requesting corrected documents.
    - `payment_status`: `not_disbursed` (default) → `disbursed` (once a payment is recorded).
  - Voiding is tracked by `voided_at`/`voided_by`/`void_reason`, not by a status value — `isVoided()` simply checks whether `voided_at` is set.
- **`disbursement_vouchers`** — one row per uploaded signed-document file. Columns: `cash_disbursement_id, document_type` (always `'signed_voucher'` in practice — the column supports other values but none is ever written), `review_status` (`pending_review` default → `approved`/`rejected`/`missing`), `disk, path, original_name, mime_type, size, uploaded_by, reviewed_by, reviewed_at, review_reason`. `CashDisbursement::latestVoucher()` returns the newest row; `vouchers()` returns the full upload history.
- **`cash_disbursement_payments`** — the actual payout record. **Unique on `cash_disbursement_id`** — at most one payment row per request, enforced at the database level. Columns: `bank_account, payment_date, amount, payment_method` (`cash`, `check`, or `bank_transfer`), `reference_number, released_by, released_at`.
- **`dv_number_sequences`** — a per-workspace, per-period counter used only to mint `cash_disbursements.dv_number`. Columns: `workspace_id, period` (string, e.g. `"2026-12"`), `last_number`; unique on `(workspace_id, period)`. Not linked to a disbursement by foreign key — it is purely a number-minting counter.

## Data Flow / Lifecycle

1. **Create** — Staff submits a request (`RequestDisbursement::handle()`). The barangay's `province`/`city_municipality`/`barangay` are always forced from `config('disbursements.barangay.*')` server-side, regardless of what the form displays; `fund_source` defaults from config if not supplied. `dv_number` is left `null` (it is not generated at creation) and `status` starts as `pending`.
2. **DV generation** — Staff (the original requester) generates the numbered Annex 12 DV. Staff then uploads the signed DV as supporting evidence; the upload is required before Admin approval but is not a separate progress step.
3. **Generate the Annex 12 DV** — Staff (the requester) generates and prints the Annex 12 PDF once a certification/voucher workflow is underway. The DV number is minted only the first time; re-visiting the same route afterward just re-downloads the existing PDF. See the dedicated Annex 12 section below.
4. **Admin review** — once the DV number exists and Staff uploads valid signed-DV evidence, Admin can review the request.
5. **Approve** — Admin approves (`ApproveDisbursement::handle()`). The request must still be `pending`, the approver must not be the original requester, and the DV number must exist. Approving sets `status = approved` and `approved_by/at`.
6. **Reject** — Admin rejects with a required reason (`RejectDisbursement::handle()`). Requires the request to be `pending`, the rejector to not be the requester (same maker-checker rule), and a generated DV. Rejection is **terminal** — there is no resubmission path (see Known Gaps).
7. **Record payment** — Staff records the actual payout (`RecordDisbursementPayment::handle()`) once the request is `approved`, not voided, and not already paid. The payment amount **must exactly equal** the approved request amount — partial payments are explicitly not supported. If the request is later meant to be matched against a bank withdrawal in the Bank Reconciliation module, the payment method must be `bank_transfer`. Recording a payment sets `payment_status = disbursed` and `disbursed_at`.
8. **Void (optional)** — Admin can void an approved request (`VoidDisbursement::handle()`) only if it has not yet been paid and not yet matched to a bank withdrawal, and only if the request's creation date doesn't fall inside an already-locked Bank Reconciliation period. Voiding sets `voided_at/by` and a required `void_reason`; it **does not** change `status` (it stays `approved`) and is **irreversible** — nothing ever clears `voided_at`.

## Permission Model

| Action | Who | Extra conditions |
|---|---|---|
| View the list / a request's details | Admin, Staff | same workspace |
| Create a Fund Request | Admin, Staff | — |
| Edit a Fund Request after submission | **Nobody** | policy unconditionally denies this; see Known Gaps |
| Generate / print the Annex 12 DV | Staff (generate) or Admin/requester (view/reprint) | generate: must be the requester, `pending`, not voided, no DV number yet; view: DV number must exist, not voided |
| Record the actual payment | **Staff only** | request must be `approved`, not voided, not already paid |
| Approve | **Admin only** | must not be the requester; `pending`; DV generated; valid signed-DV evidence uploaded |
| Reject | **Admin only** | must not be the requester; `pending`; DV generated |
| Void | **Admin only** | request must be cancellable: `approved`, not voided, not paid, not bank-matched |
| Delete | **Nobody** | no delete route exists |

Every route additionally sits behind the route-group middleware requiring authentication, a current password, the `admin`/`staff` role, and an active workspace.

## Financial Calculations

- **Report/dashboard totals exclude voided requests** — `FinancialLedgerReportBuilder` and `DashboardMetrics` both filter to `status === 'approved' && ! isVoided()` when summing `disbursement_total` and similar aggregates. A voided request still **appears** in the ledger listing (tagged with a `'Voided'` status label) — it's excluded from totals, not hidden from the record.
- **Payments must match exactly.** `RecordDisbursementPayment` enforces `abs(payment amount − approved amount) < 0.005` and explicitly rejects anything else with "Partial payments are not supported by the current workflow." `CashDisbursement::remainingBalance()` exists (`max(0, amount − paid amount)`) but given the exact-match rule it can only ever resolve to `0` (fully paid) or the full `amount` (unpaid) — never a true partial remainder.
- **Bank Reconciliation tie-in**: `CashDisbursement::scopeEligibleForWithdrawalMatching()` only offers approved, active, non-voided requests whose recorded payment used `payment_method = 'bank_transfer'` as candidates for matching against a bank withdrawal. `VoidDisbursement` and `RecordDisbursementPayment` both refuse to act once a request has been bank-matched.

## Audit Logging

Every lifecycle action writes a `SecurityActivityEvent` row (actor, JSON metadata, human-readable summary):

- `disbursement_requested`, `disbursement_updated`
- `disbursement_dv_generated`
- `disbursement_payment_recorded`
- `disbursement_approved`, `disbursement_rejected`, `disbursement_voided`
- `contribution_voided` (related donor-side void, same controller)

The Fund Request details page surfaces this history directly: `DisbursementController::attachAuditHistory()` queries `SecurityActivityEvent` rows whose metadata references the request's ID and displays them as an audit trail.

## Annex 12 Disbursement Voucher (DV) Generation

Implemented and wired end-to-end.

- **Route**: `GET /disbursements/{disbursement}/voucher` → `DisbursementController::voucher()`. Authorized as `generateVoucher` (no DV number yet) or `viewVoucher` (DV number already exists).
- **Numbering**: `GenerateDvNumber::handle()` locks the workspace and a `DvNumberSequence` row keyed by `(workspace_id, period)`, where `period` is the request's **`requested_date`** formatted `Y-m` (configurable via `config('disbursements.dv_number.period_format')`) — **not** the date the voucher is actually generated. The number is formatted `{period}-{zero-padded sequence}`, e.g. **`2026-12-0001`** (sequence width configurable, default 4 digits). Once set, `dv_number` is never regenerated — re-visiting the route just re-downloads the same PDF.
- **Rendering**: dompdf (`Barryvdh\DomPDF\Facade\Pdf`), A4 portrait, template `resources/views/disbursements/pdf/voucher.blade.php`, explicitly labeled "Annex 12" in the markup.
- **What the PDF contains**: DV number, barangay/city/province identity (from config, with the same fallback pattern as the Bank Reconciliation module's Annex 11 export), the DV preparation date (the earliest `disbursement_dv_generated` audit event, or the request's creation date as a fallback), Payee/Fund/Address/TIN/OBR fields, the Particulars and Amount, and three signature boxes:
  - **Box A — Chairman, Committee on Appropriation**: a blank signature line only; nothing in the system ever populates a name here.
  - **Box B — Barangay Treasurer**: printed name is the requester's name. The *real* certification (who certified, when, and any notes) is tracked separately on the request record, not inside the PDF itself.
  - **Box C — Punong Barangay / Approved for Payment**: printed name comes from the verified `disbursements.barangay.punong_barangay_name` configuration before approval; the physical signature line remains blank. Approval metadata is recorded separately after Admin approval.
  - The "D. Accounting Entries" and "E. Received Payment" sections of the form are always rendered as static, blank grids — they are not populated from `CashDisbursementPayment` data even when a payment already exists at the time of printing.

## Recently Resolved

**Signed-document approval gate.** A pending request must have a generated DV and an accepted upload record (`pending_review` or `approved`) before Admin approval is authorized. Rejection remains available to an eligible Admin with a generated DV and still requires a reason.

## Known Gaps and Incomplete Functionality

These are confirmed by reading the code, not speculation — each is a real gap worth being aware of before relying on the feature:

1. **Editing a Fund Request after submission does not work, even though it looks like it should.** The route (`disbursements.update`), the `UpdateDisbursementRequest`/`UpdateDisbursement` service, and the full Edit form/modal markup all still exist in the codebase and render conditionally — but `CashDisbursementPolicy::update()` unconditionally returns `false`. The Edit button is therefore never actually shown to anyone. Corrections currently have no supported path other than voiding and creating a new request.
2. **The progress tracker's "missing documents" outcome can never appear.** The controller computes a tracker `outcome` that can only ever be `'rejected'` or absent — a leftover check for a `'missing'` outcome (and the matching "Action required: submit the requested missing documents" message in the view) is unreachable dead code. The underlying `missing` state *is* tracked elsewhere, it just never surfaces on the tracker itself.
3. **A rejected request is a permanent dead end.** Every later action (generate DV, upload voucher, approve, reject, record payment) requires the request to still be `pending` (or `approved`, for payment). There is no clone/resubmit action anywhere — a rejected Fund Request cannot be revived; a new one must be created from scratch.
4. **Two signature-capture database columns remain unused.** `treasurer_signature_path/hash/confirmed_at` and `approver_signature_path/hash/confirmed_at` exist on `cash_disbursements` (most recently re-added by `database/migrations/2026_12_01_000001_add_treasurer_signature_to_cash_disbursements.php` and `2026_12_01_000002_add_punong_barangay_signature_to_cash_disbursements.php`) but are absent from the model's fillable fields and are not referenced anywhere in `app/`. The signature verification that's actually implemented is the physical-signature checkbox attestation captured during signed-voucher upload (see Data Flow step 2) — not digital signature capture.
5. **The payee location fields are not actually user-selectable, despite a cascading-dropdown script still being included on the page.** `province`/`city_municipality`/`barangay` are always overwritten server-side from configuration, regardless of form input; the live create form only shows these as read-only text. A leftover JavaScript file for a province→city→barangay cascading select is still loaded on the page, but it targets form elements that no longer exist, so it does nothing.
6. **Emergency Category is required at creation but never shown on the request details page.** It's a required field on the create/edit forms and is stored on every request, but the live details page's "Request Details" section never displays it.
7. **The Annex 12 PDF's accounting/payment sections never reflect real data**, even on a reprint after a payment has already been recorded — see the Annex 12 section above.
8. **No email or in-app notification is sent on any lifecycle event.** Approvals, rejections, missing-document requests, and payment recording all rely solely on the audit log and the user manually revisiting the page — nobody is notified automatically.
9. **Two legacy Fund Request pages exist on disk but are unreachable.** `resources/views/disbursements/index.blade.php` (an older modal-based list+detail page) and `resources/views/disbursements/show-modal.blade.php`, along with a richer `partials/details-modal.blade.php` (which is, notably, the *only* place Emergency Category and a proper audit-history timeline are actually rendered), are never invoked by any route — the live app only ever renders `list.blade.php`, `create.blade.php`, and `show.blade.php`.

## Testing Strategy

- `tests/Feature/DisbursementWorkflowTest.php` — request/pending state, maker-checker approval/rejection, voiding, audit events, treasurer certification, signed-voucher upload/review
- Relevant assertions inside `tests/Feature/BankReconciliationTest.php` — eligibility of approved, bank-transfer-paid, non-voided disbursements for withdrawal matching

## Files

- `app/Http/Controllers/DisbursementController.php`
- `app/Http/Requests/Disbursements/*`
- `app/Models/CashDisbursement.php`
- `app/Models/DisbursementVoucher.php`
- `app/Models/CashDisbursementPayment.php`
- `app/Models/DvNumberSequence.php`
- `app/Models/BankWithdrawalDisbursementMatch.php`
- `app/Policies/CashDisbursementPolicy.php`
- `app/Services/Disbursements/*`
- `config/disbursements.php`
- `resources/views/disbursements/{list,create,show}.blade.php`
- `resources/views/disbursements/pdf/voucher.blade.php`
- `resources/views/components/disbursements/{table,table-row}.blade.php`
### Cheque instrument classification (Task 1)

Released cheque payments persist Regular Cheque or Post-Dated Cheque (PDC) in `CashDisbursementPayment.instrument_type`. PDC requires `maturity_date` on or after the payment date. The existing release remains the single financial payment; this task does not add Cashbook posting logic.
