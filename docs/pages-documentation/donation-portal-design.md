# Donation Portal Design

## Goal

Let Staff and Admin record, verify, and track both cash and in-kind donations to the barangay, with donor selection (including Anonymous giving), supporting-document capture, receipt numbering, and — for in-kind items — automatic inventory stock-in. Cash donations go through a pending → verified/rejected review step; in-kind donations are considered received immediately and feed straight into inventory.

## Terminology Map

| Business term | Code artifact |
|---|---|
| Donation | `App\Models\Contribution` → `contributions` table |
| Donation controller | `App\Http\Controllers\DonationPortalController` |
| In-kind line item | `App\Models\ContributionItem` → `contribution_items` table |
| Supporting document / evidence file | `App\Models\ContributionEvidence` → `contribution_evidence` table |
| Donor | `App\Models\Donor` → `donors` table (separate module, see Scope note below) |

**Do not confuse with dead code**: `App\Models\Donation` (table `donations`) and `App\Models\CashTransaction` are leftover model files from an earlier design. Their backing tables were physically dropped on 2026-11-10 (`database/migrations/2026_11_10_000001_remove_empty_legacy_donation_tables.php`). Nothing in the application references these classes any more — the real donation record is `Contribution`.

**Scope note**: this document covers the Donation Portal itself — recording a donation, donor *selection* on the donation form, and Anonymous giving. Full Donor Management (donor profile CRUD, `DonorController`, `donors/*` pages) is a separate, independently owned module and isn't rewritten here.

## SRS Requirements Traceability

The SRS's donation-related functional requirements live under three prefixes — **FR-DNR** (Donor Management), **FR-IKD** (In-Kind Contributions and Inventory Posting), and **FR-CSH** (Cash Contributions). They exist only in plain-text SRS backups (`docs/backup/BDMS-SRS-v1.1.pre-*.txt`) — no `.md` file states them. The ones relevant to donor selection, in-kind, and cash are reproduced here verbatim, each checked directly against the current code (not assumed from the SRS's own commentary — see the note below the table).

| ID | Requirement (verbatim) | Status | Evidence |
|---|---|---|---|
| FR-DNR-02 | The donation entry interface shall allow a newly created donor to be selected in the same donation modal without a page reload. | ❌ Not implemented as specified | The donor picker is a pre-loaded `<select>` of existing donors; adding a new donor navigates away to the separate Donors module (`donor-select.blade.php`'s "Add donor" link) rather than inline creation. |
| FR-IKD-01 | Staff shall record an in-kind contribution with the donor, receipt date, category, unit, item name, and positive quantity required by the form. | ✅ Implemented | `StoreContributionRequest` requires `items.*.name/category/quantity/unit` when `donation_type=in_kind`. |
| FR-IKD-02 | Save Contribution shall save a valid in-kind receipt and post its item quantities to inventory in one database transaction. No separate receipt action is required. | ✅ Implemented | `LogContribution::handle()` creates the contribution, its items, and calls `PostContributionToInventory` inside one `DB::transaction`. |
| FR-IKD-03 | The system shall reuse an active inventory item when item name, category, and unit match; otherwise it shall create an inventory item linked to a valid inventory category and unit. | ✅ Implemented | `PostContributionToInventory::findMatchingInventoryItem()` / `createInventoryItem()`. |
| FR-IKD-04 | The system shall link each contribution item to the resulting inventory item and link the stock-in movement to its originating contribution item. | ✅ Implemented | `contribution_items.inventory_item_id`; `InventoryStockMovement` keyed by `contribution_item_id`. |
| FR-IKD-05 | The system shall reject zero or negative quantities, allow no more than one source stock-in movement for each contribution item, and roll back all related changes if posting fails. | ✅ Implemented | `quantity` validated `min:0.01`; posting is idempotent (checks for an existing movement before writing one) inside a transaction. |
| FR-IKD-06 | The system shall retain the donor, receipt number when stored, source contribution item, movement reason, quantity before, and quantity after for each in-kind posting. | ✅ Implemented | `InventoryStockMovement` records `movement_type: stock_in, reason: new_donation` with before/after quantities. |
| FR-CSH-01 | Staff shall record a cash donation with an active donor, amount greater than zero, received date, payment method, official receipt number, official receipt document, and any payment-method-specific reference or bank/check detail required by the form. | ✅ Implemented | `StoreContributionRequest` rules match exactly. |
| FR-CSH-02 | After saving, the cash donation shall appear in the Cash Donations table with Pending status. | ✅ Implemented | `config('donations.default_status.cash') === 'pending'`. |
| FR-CSH-03 | Admin shall review each pending cash contribution and may verify it or reject it with a written reason. The system shall preserve the resulting status, reason, reviewer, and review time. | 🟡 Partially implemented | Verify/reject both work and are logged, but there is **no dedicated, required rejection-reason field** — rejecting is just setting `status = rejected` through the generic update form, where only an optional `notes` field exists (`UpdateContributionRequest::rules()`). A reason can be typed into notes, but nothing requires it. |
| FR-CSH-04 | Only Admin may verify or reject a cash contribution. Staff may record and view cash contributions but may not verify or reject any cash contribution, including one recorded by another Staff user. | ✅ Implemented | `ContributionPolicy::verify()` requires `hasRole('admin')` **and** `created_by !== $user->id` (maker-checker); `UpdateContributionRequest::authorize()` applies the same two conditions before allowing a `status` of `verified`/`rejected`. *(Note: the SRS backup text's own "Known Limitations" commentary claims Staff can still verify — that is no longer true; this was independently confirmed against the current policy code by three separate checks. Don't trust that commentary without re-verifying, since it predates a fix.)* |
| FR-CSH-06 | The system shall prevent duplicate payment references for the same payment method within a workspace. | ✅ Implemented | `reference_number` validated unique per `(payment_method, reference_number)` within the workspace. |
| FR-CSH-09 | Cash review and decision actions shall be recorded in the system activity history. | ✅ Implemented | `cash_donation_verified`/`cash_donation_admin_decision` audit events — see Audit Logging below. |
| FR-CSH-10 | Staff shall record cash contributions. Admin alone shall review, verify, reject, or void eligible cash contributions. A user shall not review or verify a transaction they created. | ✅ Implemented | Same evidence as FR-CSH-04; void is also Admin-only (see Permission Model), though void itself has no maker-checker — see Known Gaps. |

## Architecture

- Controller: `App\Http\Controllers\DonationPortalController` — list/create/store/show/photo/download-evidence/update/verify/upload-deed/request-documents/issue-certificate
- Services (`App\Services\Contributions\*`): `LogContribution` (creation), `UploadContributionDeed`
- Service (`App\Services\Inventory\PostContributionToInventory`) — in-kind stock posting
- Service (`App\Services\Disbursements\VoidContribution`) — shared with the Fund Request module; this is also what voids a cash donation
- Policy: `App\Policies\ContributionPolicy`
- Form Requests (`App\Http\Requests\Donations\*`): `StoreContributionRequest`, `UpdateContributionRequest`, `VerifyContributionRequest`, `UploadContributionDeedRequest`, `RequestContributionDocumentsRequest`, `IssueCertificateRequest`, `DonationPortalIndexRequest`; void uses `App\Http\Requests\Disbursements\VoidContributionRequest`
- Views: `resources/views/donations/{index,create,show}.blade.php`, `resources/views/components/donations/*`
- Config: `config/donations.php` (types, statuses, default status per type, payment methods, item categories/units/conditions, pagination)
- A full page-by-page walkthrough lives in the companion doc: [`donation-portal-ui-guide.md`](./donation-portal-ui-guide.md).

## Routes

| Method | URI | Route name | Action |
|---|---|---|---|
| GET | `/donations` | `donations.index` | List donations |
| GET | `/donations/create` | `donations.create` | Create-donation form |
| POST | `/donations` | `donations.store` | Submit a new donation |
| GET | `/donations/{contribution}` | `donations.show` | Donation details page |
| GET | `/donations/{contribution}/photo` | `donations.photo` | Serve the donation's photo |
| GET | `/donations/{contribution}/evidence/{evidence}` | `donations.evidence` | Download a supporting document |
| PATCH | `/donations/{contribution}` | `donations.update` | Edit notes, or change status (this is also how a cash donation gets rejected) |
| PATCH | `/donations/{contribution}/verify` | `donations.verify` | Verify a pending cash donation |
| PATCH | `/donations/{contribution}/deed` | `donations.deed.upload` | Upload a deed of donation after the fact |
| PATCH | `/donations/{contribution}/request-documents` | `donations.request-documents` | Admin asks for missing/corrected documents |
| PATCH | `/donations/{contribution}/certificate` | `donations.certificate.issue` | Issue a certificate of donation |
| PATCH | `/contributions/{contribution}/void` | `contributions.void` | Void a cash donation (handled by `DisbursementController::voidContribution`) |

There is no dedicated "reject" route and no delete route — rejection goes through `donations.update`, and nothing in this module can be deleted.

## Database Design

All tables are workspace-scoped.

- **`contributions`** — the donation record. Key columns: `receipt_number` (unique), `donor_id`, `created_by`, `verified_by`, `type` (`cash`/`in_kind`), `status`, `amount`, `payment_method`, `payment_method_name`, `reference_number`, `check_number`, `bank_name`, `official_receipt_number`, `registered_bank_account`, `reconciliation_bank_account`, `donor_tin`, `notes`, `photo_path`, `received_at`, `verified_at`, `voided_at`/`voided_by`/`void_reason`, plus the certificate/document workflow fields: `certificate_requested`, `certificate_status` (default `not_requested`), `certificate_issued_by/at`, `deed_declined`, `deed_decline_reason`, `document_review_status` (default `not_required`), `document_request_reason`, `documents_requested_by/at`. A `campaign_id` column and `Campaign` model also exist but are not used anywhere in the donation flow — retained as an explicit no-op by `database/migrations/2026_10_28_000001_remove_campaigns_and_supporting_references.php`.
- **`contribution_items`** — in-kind line items, one or more per donation. Columns: `contribution_id`, `inventory_item_id` (nullable, filled in once posted to inventory), `name`, `category`, `category_description`, `subcategory` (column exists but is always written as `null`), `quantity`, `unit`, `condition`, plus optional `expiration_date`, `brand`, `model`, `serial_number`, `estimated_value`, `notes`.
- **`contribution_evidence`** — one row per uploaded supporting file. Columns: `contribution_id`, `document_type` (e.g. `supporting_evidence`, `bank_transfer_proof`, `official_receipt`, `deed_of_donation`, `certificate_of_acceptance`, `donation_item_list`, `deed_of_donation_acceptance`, `par_ics_acknowledgement`), `disk`, `path`, `original_name`, `mime_type`, `size`, `uploaded_by`.

**Status values actually used** (6 defined in `config/donations.php`): `pending`, `verified`, `received`, `distributed`, `cancelled`, `rejected`. Default on creation: cash → `pending`, in-kind → `received`. See Known Gaps for which of these are dead stubs.

## Data Flow / Lifecycle

**Cash donation**:
1. Staff or Admin fills the Cash form — donor (or Anonymous), amount, received date, payment method, official receipt number + document, and any payment-method-specific reference/bank/check detail. `LogContribution::handle()` saves it with `status = pending` and mints the receipt number.
2. Admin reviews it. **Verify** (`ContributionPolicy::verify()`): must be `pending`, not voided, same workspace, caller must have the `admin` role, and caller must **not** be the original recorder (maker-checker). Sets `status = verified`, `verified_by`, `verified_at`.
3. **Reject**: done through the same generic `donations.update` route by setting `status = rejected` — gated by the same Admin + not-self rule inside `UpdateContributionRequest::authorize()`. No dedicated reason field is required (see SRS traceability above).
4. **Void**: Admin-only, cash-only, requires `status = pending`, not already voided, and no linked bank-reconciliation entry. Sets `voided_at`/`voided_by`/`void_reason` and forces `status = cancelled`. Irreversible. Unlike verify, void has **no maker-checker** — an Admin can void a record they recorded themselves.
5. Along the way, Admin can also request missing/corrected documents, or issue a certificate of donation, each with its own policy gate (see Permission Model).

**In-kind donation**:
1. Staff or Admin fills the In-Kind form — donor (or Anonymous) plus one or more items (name, category, quantity, unit, condition, and optional details). `LogContribution::handle()` saves the contribution with `status = received` and `amount = null`, creates the item rows, then — in the same database transaction — calls `PostContributionToInventory`, which matches or creates an `InventoryItem` per line and records a stock-in movement.
2. There is **no verification step for in-kind donations** — `verify()` only applies to cash. There is also **no void mechanism for in-kind donations at all** — see Known Gaps.

**Anonymous giving**: there is no boolean "anonymous" flag. The donor picker's blank option is literally labeled "Anonymous donation"; if no donor is chosen, `LogContribution` resolves the donation to a shared, system-created placeholder `Donor` row (`Donor::SYSTEM_PLACEHOLDER_NAME = 'Anonymous'`, created once via `firstOrCreate`). That placeholder is excluded from the normal donor picker and from the Donors module's view/edit/delete actions, so it can't accidentally be treated as a real donor profile.

## Permission Model

| Action | Who | Extra conditions |
|---|---|---|
| View the list / a donation's details | Admin, Staff | same workspace |
| Create a donation (cash or in-kind) | Admin, Staff | — |
| Edit notes / change status (not to verified/rejected) | Admin, or Staff if the record `isEditable()` (`pending`/`received`) and they created it | not voided |
| Verify a cash donation | **Admin only** | not the original recorder, `pending`, not voided |
| Reject a cash donation (via update) | **Admin only** | not the original recorder, `pending` |
| Upload a deed of donation | Admin, or Staff if it's their own record | cash, `pending`, not voided |
| Request missing/corrected documents | **Admin only** | cash, `pending`, not voided — no self-exclusion check |
| Issue a certificate of donation | **Admin only** | not voided, `certificate_requested` true, `certificate_status === pending` |
| Void a cash donation | **Admin only** | `pending`, not voided, not bank-matched — no self-exclusion check |
| Void an in-kind donation | **Nobody** | no void path exists for in-kind at all |
| Delete a donation | **Nobody** | no delete route exists |

Only `verify` enforces maker-checker (recorder ≠ reviewer); `void`, `requestDocuments`, and `issueCertificate` are Admin-gated but do not check who created the record.

## Inventory Integration

`PostContributionToInventory::handle()` only runs for in-kind donations with `status === 'received'`. For each `ContributionItem` it: skips if a stock movement already exists for that item (idempotent); finds a matching active `InventoryItem` by name+category+unit, or creates one; writes an `InventoryStockMovement` (`movement_type: stock_in`, `reason: new_donation`) recording quantity before/after; and increases the inventory item's current quantity. **Nothing ever reverses this** — there is no stock-out path tied to a donation being cancelled, because in-kind donations can't be voided through the real mechanism in the first place (see Known Gaps).

## Audit Logging

Logging is inconsistent by donation type — cash actions are logged, in-kind creation is not:

| Action | Event string |
|---|---|
| Cash donation recorded | `cash_donation_recorded` (or `cash_donation_deed_exception_recorded` when the ≥₱5,000 deed requirement was declined with a reason) |
| Deed uploaded after the fact | `cash_donation_deed_uploaded` |
| Admin changes a cash donation's status | `cash_donation_admin_decision` |
| Cash donation verified | `cash_donation_verified` |
| Documents requested | `cash_donation_documents_requested` |
| Certificate issued | `cash_donation_certificate_issued` |
| Cash donation voided | `contribution_voided` |

**In-kind donation creation writes no audit event at all**, and the automatic inventory stock-in posting (`PostContributionToInventory`) never logs anything either — unlike the Inventory module's own manual stock adjustments, which do.

## Receipts and Supporting Documents

- **Receipt number**: generated automatically on save, format `DON-{received_at:Ymd}-{id:%06d}` (e.g. `DON-20261201-000042`) — note it's keyed off the donation's *received date*, not the date it was recorded. **There is no system-generated PDF or printable receipt** — the receipt is purely this reference number, displayed on the donation's details page, plus whatever official-receipt file Staff uploads as evidence.
- **Supporting document types** (`contribution_evidence.document_type`): `official_receipt` and `certificate_of_acceptance` (required for every cash donation), `deed_of_donation` (required only when the cash amount is ≥ ₱5,000 — unless explicitly declined with a required reason), `bank_transfer_proof`/`supporting_evidence` (required before a bank-transfer-method donation can be verified), plus optional `donation_item_list`, `deed_of_donation_acceptance`, `par_ics_acknowledgement`. A single top-level photo (`contributions.photo_path`) is separate from the evidence table.

## Known Gaps and Incomplete Functionality

Confirmed by reading the code and tests, not speculation:

1. **No dedicated, required rejection-reason field.** Rejecting a cash donation is just setting `status = rejected` via the generic update form, which only has an optional `notes` field — nothing forces a reason to be recorded. (This is the one part of the SRS's own "Known Limitations" note that's still accurate — see FR-CSH-03 above.)
2. **`distributed` is a dead stub status.** It's defined in `config/donations.php` and selectable from the status dropdown, but no controller or service ever sets it automatically, and there's no distribution workflow behind it — picking it is just a label change.
3. **`cancelled` is reachable outside the real void flow, silently.** The same status dropdown lets anyone with update access set `status = cancelled` directly (for either cash or in-kind, as long as it's not bank-matched) without going through `VoidContribution` — which means no inventory reversal, no audit log entry (the admin-decision audit only fires for cash), and none of `voided_at`/`voided_by`/`void_reason` get populated, even though the record is functionally void.
4. **In-kind donations have no void mechanism at all.** `ContributionPolicy::void()` and `VoidContribution` both hard-require `isCash()`. The only way to "cancel" an in-kind donation is the quiet, unaudited status-dropdown path above.
5. **Void has no maker-checker**, unlike verify — an Admin can record a cash donation and later void it themselves.
6. **The Void control is effectively hard to find.** It only exists on the full `donations/show` page — but nothing inside the Donations Portal's own list links there; the list's "View" button opens a modal instead, and that modal has no Void button. `donations/show` is only reached via the dashboard's recent-donations widget, an inventory stock-movement's contribution reference, or a validation-failure redirect.
7. **Donor giving metrics are computed but never displayed.** The donor list/detail queries compute per-donor cash/in-kind totals and contribution counts, but no live view renders them — the Blade components that would have shown this (a donor "card" and a "history summary") exist on disk but are never included anywhere.
8. **A few Blade/JS files are confirmed dead weight**: a duplicate "log a donation" modal, a donor-directory modal with roughly 90 lines of matching JavaScript bound to a DOM element that's never rendered, and the donor card/history-summary components from the previous point.
9. **`campaigns` schema is retained but unused** — explicitly a documented no-op, not a bug, but worth knowing the table/model exist without being part of the live workflow.
10. **Dead legacy model files remain on disk** — `App\Models\Donation` and `App\Models\CashTransaction` still exist even though their tables were dropped; don't cite them as live code.

## Testing Strategy

- `tests/Feature/DonationsPortalTest.php` — core cash/in-kind creation, validation, verification, receipt numbering
- `tests/Feature/CashDonationDocumentValidationTest.php` — supporting-document requirements (official receipt, deed of donation, certificate)
- `tests/Feature/DonationManagementTest.php` — donation list/update/status workflows

## Files

- `app/Http/Controllers/DonationPortalController.php`
- `app/Http/Requests/Donations/*`
- `app/Models/Contribution.php`
- `app/Models/ContributionItem.php`
- `app/Models/ContributionEvidence.php`
- `app/Models/Donor.php`
- `app/Policies/ContributionPolicy.php`
- `app/Services/Contributions/{LogContribution,UploadContributionDeed}.php`
- `app/Services/Inventory/PostContributionToInventory.php`
- `app/Services/Disbursements/VoidContribution.php`
- `config/donations.php`
- `resources/views/donations/{index,create,show}.blade.php`
- `resources/views/components/donations/*`
### Cheque instrument classification (Task 1)

Cash donation cheque entry persists `instrument_type` as Regular Cheque or Post-Dated Cheque (PDC). Selecting PDC reveals the required `maturity_date`; server validation requires it to be on or after `check_date`. Existing nullable source fields preserve historical records without inferred classifications or dates. This workflow records source metadata only and does not add Cashbook posting logic.
