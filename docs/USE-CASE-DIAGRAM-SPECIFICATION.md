# Barangay Donation Management System (BDMS)
## UML Use Case Diagram Specification

**Purpose.** This specification defines five printable UML use case diagrams for the current Laravel implementation of the Barangay Donation Management System. The diagrams are intended for landscape short-bond paper (8.5 × 11 in), with one diagram per page. They describe user goals and verified system behavior; routes, policies, Form Requests, controllers, and documented workflows are the authority for permissions.

**As-of date:** 17 December 2026  
**Maximum diagrams/pages:** 5  
**Actors:** only the two runtime application roles, **Admin** and **Staff**. Secretary, Treasurer, Bookkeeper, Super Admin, Donor, Bank, and Barangay Resident are not application actors in the current system. Treasurer certification is a workflow field/action performed by Staff, not a separate login role.

## Modeling conventions and scope

- Each page has one system boundary and contains only the use cases needed for that page's workflow group.
- A solid association means that the actor can initiate or use the use case under the stated conditions.
- `<<include>>` is used only for a required sub-behavior that is part of the base use case. `<<extend>>` is used only for a conditional or optional behavior.
- Validation, workspace scoping, maker-checker enforcement, audit logging, period locks, and report-access checks are implementation safeguards. They are described in the tables and notes, but are not repeated as separate ovals on every diagram.
- “Admin” means the runtime `admin` role; “Staff” means the runtime `staff` role. Direct URL access is still rejected when the policy or route middleware rejects the actor.
- The existing user-facing labels **Bank Transactions**, **Cheque & PDC Tracker**, **Bank Statement Reconciliation**, **Cashbook**, **Fund Requests**, and **Report Generator** are retained where they make the defense diagram easier to follow.

## Page 1 — Authentication, User Management, and System Administration

### Diagram title

**BDMS — Authentication, User Management, and System Administration**

### System boundary

`BDMS Authentication and System Administration`

### Verified actors and associations

| Actor | Associations | Permission boundary |
|---|---|---|
| Admin | `Log In`, `Change Password`, `Log Out`, `View Dashboard`, `Manage Staff Accounts`, `View Security Activity Trail`, `Manage Annex 11 Settings`, `Manage Workspaces` | Admin can manage Staff accounts, security settings, audit activity, and workspaces. Staff-account creation always creates a Staff account; there is no role-reassignment UI. |
| Staff | `Log In`, `Change Password`, `Log Out`, `View Dashboard` | Staff has no System Administration or Workspace Management access. |

### Exact use case names and descriptions

| Use case | Brief description and source references |
|---|---|
| `Log In` | Authenticate an active Admin or Staff account with email/password, rate limiting, session regeneration, and active-workspace resolution. `routes/web.php`; `AuthenticatedSessionController`; `LoginRequest`; `authentication-design.md`. |
| `Change Password` | Change the authenticated user's password. It is mandatory before ordinary protected-module access when `must_change_password` is true, such as after Admin-created Staff accounts. Passwords use Laravel's hashed cast. `ChangePasswordController`; `EnsurePasswordChanged`; `authentication-design.md`. |
| `Log Out` | Invalidate the authenticated session and regenerate the CSRF token. `AuthenticatedSessionController::destroy`; `routes/web.php`. |
| `View Dashboard` | View the shared, read-only dashboard containing current database-backed cash, donor, in-kind, request, recent activity, and request summary widgets. Both roles see the same dashboard. `DashboardController`; `dashboard-design.md`. |
| `Manage Staff Accounts` | Admin searches/filters accounts, views account details, creates Staff accounts, edits Staff accounts, activates/deactivates Staff accounts, and can retrieve an available temporary password. No user deletion, role reassignment, or per-user permission-assignment workflow is exposed. `SystemSecurityController`; `StaffAccountController`; `authentication-design.md`; `rbac-and-roles.md`. |
| `View Security Activity Trail` | Admin views the workspace-scoped, filterable security activity trail with actor, action, timestamp, affected record, and recorded result/summary. `SystemSecurityController`; `SecurityActivityEvent`; `SystemSecurityIndexRequest`; `report-generator.md`. |
| `Manage Annex 11 Settings` | Admin updates the official telephone, bank branch, current account, and City/Municipal Accountant settings used by final Annex 11 exports. Changes are audited. `SystemSecurityController::updateAnnex11Settings`; `UpdateAnnex11SettingsRequest`; `bank-transactions.md`. |
| `Manage Workspaces` | Admin lists workspaces, creates a workspace with its first Admin account, and toggles workspace status. The route is Admin-only and has no sidebar entry. `WorkspaceManagementController`; `CreateWorkspaceWithAdmin`; `authentication-design.md`. |

### UML relationships

- `Change Password` `<<extend>>` `Log In` when the authenticated account has `must_change_password = true`; it is not a normal second login.
- The protected operations on Pages 2–5 implicitly include the implemented `auth`, `password.change`, `role`, active-account, active-workspace, and workspace-model authorization checks. They are intentionally documented as cross-cutting constraints rather than duplicated ovals.

### Layout guidance

Place Admin on the left and Staff on the right. Put the four shared session/dashboard use cases in the center/top row; place the four Admin-only management use cases in a lower Admin-oriented group. Keep the conditional `Change Password` extension below `Log In` so its dashed connector does not cross the Admin-only associations.

### PlantUML — Page 1

```plantuml
@startuml
title BDMS — Authentication, User Management, and System Administration
left to right direction
skinparam shadowing false
skinparam linetype ortho
skinparam backgroundColor white
skinparam defaultTextAlignment center
skinparam nodesep 18
skinparam ranksep 55
skinparam actorStyle awesome
skinparam usecase {
  BackgroundColor #E8F5E9
  BorderColor #2E7D32
  FontSize 12
}
skinparam usecase<<admin>> {
  BackgroundColor #FFF3E0
  BorderColor #B26A00
}
actor "Admin" as Admin
actor "Staff" as Staff

rectangle "BDMS Authentication and System Administration" {
  together {
    usecase "Log In" as P1_Login
    usecase "Change Password" as P1_Password
    usecase "Log Out" as P1_Logout
    usecase "View Dashboard" as P1_Dashboard
    usecase "Manage Staff Accounts" as P1_Staff <<admin>>
    usecase "View Security Activity Trail" as P1_Audit <<admin>>
    usecase "Manage Annex 11 Settings" as P1_Annex <<admin>>
    usecase "Manage Workspaces" as P1_Workspaces <<admin>>
  }
}

Admin -- P1_Login
Admin -- P1_Password
Admin -- P1_Logout
Admin -- P1_Dashboard
Admin -- P1_Staff
Admin -- P1_Audit
Admin -- P1_Annex
Admin -- P1_Workspaces
Staff -- P1_Login
Staff -- P1_Password
Staff -- P1_Logout
Staff -- P1_Dashboard

P1_Password .> P1_Login : <<extend>>\n[must_change_password]
@enduml
```

## Page 2 — Donor Management, Cash Donations, and In-Kind Donations

### Diagram title

**BDMS — Donor Management and Donation Portal**

### System boundary

`BDMS Donor Management and Donation Portal`

### Verified actors and associations

| Actor | Associations | Permission boundary |
|---|---|---|
| Admin | `View Donor Directory`, `View Donor Profile`, `View Donation Records`, `Verify Donation`, `Reject Cash Donation`, `Request Missing Donation Documents`, `Issue Donation Certificate`, `Void Pending Cash Donation` | Admin reviews donation records and performs restricted cash-donation decisions. Admin is blocked from verifying/rejecting a record they created. Current route policy also exposes in-kind verification, subject to the discrepancy noted below. |
| Staff | `View Donor Directory`, `View Donor Profile`, `Maintain Donor Profiles`, `View Donation Records`, `Record Cash Donation`, `Record In-Kind Donation`, `Update Own Pending Donation`, `Upload Deed of Donation` | Staff creates/maintains operational records. Donation edits are limited to the creator's editable, non-voided record; the deed upload route is Staff-only and creator-only. |

### Exact use case names and descriptions

| Use case | Brief description and source references |
|---|---|
| `View Donor Directory` | View/search the active-workspace donor list and donor-type filter. `DonorController::index`; `DonorPolicy`; `routes/web.php`. |
| `View Donor Profile` | View a registered donor's profile page. The anonymous placeholder is excluded from normal donor actions. `DonorController::show`; `DonorPolicy`; `resources/views/donors/show.blade.php`. |
| `Maintain Donor Profiles` | Staff creates, updates, and removes a donor profile. Removal deletes a donor only when there is no contribution history; otherwise the profile is deactivated to preserve history. Duplicate identity/contact warnings are supported. `DonorController`; `StoreDonorRequest`; `RemoveDonor`; `DonorPolicy`. |
| `View Donation Records` | Both roles list and view workspace-scoped cash and in-kind contributions, their statuses, details, and supporting files. `DonationPortalController::index/show`; `ContributionPolicy`. |
| `Record Cash Donation` | Staff records donor or Anonymous, positive amount, date, payment method, receipt/reference/check information, official receipt/evidence, and applicable deed/certificate documents. The system creates the contribution, generates the `DON-YYYYMMDD-ID` receipt reference, and starts cash records as Pending. `LogContribution`; `StoreContributionRequest`; `donation-portal-design.md`. |
| `Record In-Kind Donation` | Staff records one or more donated item lines with donor or Anonymous, category, item name, quantity, unit, condition, and optional classification/detail fields. The contribution starts as Received and remains unposted to inventory until verification. `LogContribution`; `StoreContributionRequest`; `InKindInventoryPostingTest`. |
| `Update Own Pending Donation` | Staff updates notes/status only for an editable, non-voided contribution they created; Staff cannot verify or reject it. `ContributionPolicy::update`; `UpdateContributionRequest`. |
| `Upload Deed of Donation` | Staff uploads a deed for the creator's own pending cash donation when required or when completing the document record. For an identified cash donation of at least ₱5,000, the form requires the deed or a recorded decline reason for Admin review; Anonymous giving does not require the deed. `UploadContributionDeedRequest`; `ContributionPolicy::uploadDeed`; `donation-portal-ui-guide.md`. |
| `Verify Donation` | Admin verifies an eligible pending cash contribution or eligible in-kind contribution and records verifier/time. Cash verification requires the applicable evidence and maker-checker separation. `DonationPortalController::verify`; `VerifyContributionRequest`; `ContributionPolicy::verify`. |
| `Reject Cash Donation` | Admin changes an eligible pending cash donation to Rejected through the update workflow; the reviewer cannot be the original recorder. A written rejection-reason field is not enforced by the current code; optional notes can be used. `DonationPortalController::update`; `ContributionPolicy::reject`; `donation-portal-design.md`. |
| `Request Missing Donation Documents` | Admin records a required reason requesting missing/corrected documents for a pending cash donation; the donation remains Pending. `DonationPortalController::requestDocuments`; `RequestContributionDocumentsRequest`. |
| `Issue Donation Certificate` | Admin uploads and marks a requested Certificate of Donation as issued. `DonationPortalController::issueCertificate`; `IssueCertificateRequest`; `ContributionPolicy::issueCertificate`. |
| `Void Pending Cash Donation` | Admin voids an eligible pending cash donation with a reason when it has no linked bank-ledger entry. The original record remains for auditability; in-kind voiding is not supported. `DisbursementController::voidContribution`; `VoidContribution`; `ContributionPolicy::void`. |
| `Post Verified In-Kind Donation to Inventory` | The verified in-kind path creates/reuses an inventory item and exactly one source stock-in movement per contribution item, recording before/after quantities and the donation reference. It is modeled as a required sub-behavior of in-kind verification because that is the Must Haves workflow and the current controller/service path. `PostContributionToInventory`; `in-kind-inventory-design.md`. |

### UML relationships

- `Post Verified In-Kind Donation to Inventory` is a conditional included behavior of `Verify Donation` only for an in-kind record. The diagram shows this as `Verify Donation` `<<include>>` `Post Verified In-Kind Donation to Inventory`; it does not imply that a cash donation posts to inventory.
- Donor selection, receipt-number generation, and evidence validation are required internal steps of the two recording use cases, but are intentionally not separate ovals so the printable page remains readable.

### Layout guidance

Put Admin on the left and Staff on the right. Place shared view use cases in a narrow central column. Place Staff recording/maintenance use cases on the lower-right and Admin review decisions on the lower-left. Keep document actions below the cash-donation cluster and the in-kind posting relationship at the bottom to avoid crossing the donor-directory lines.

### PlantUML — Page 2

```plantuml
@startuml
title BDMS — Donor Management and Donation Portal
left to right direction
skinparam shadowing false
skinparam linetype ortho
skinparam backgroundColor white
skinparam defaultTextAlignment center
skinparam nodesep 16
skinparam ranksep 52
skinparam actorStyle awesome
skinparam usecase {
  BackgroundColor #E8F5E9
  BorderColor #2E7D32
  FontSize 11
}
skinparam usecase<<admin>> {
  BackgroundColor #FFF3E0
  BorderColor #B26A00
}
skinparam usecase<<staff>> {
  BackgroundColor #E3F2FD
  BorderColor #1565C0
}
actor "Admin" as Admin
actor "Staff" as Staff

rectangle "BDMS Donor Management and Donation Portal" {
  together {
    usecase "View Donor Directory" as P2_Directory
    usecase "View Donor Profile" as P2_Profile
    usecase "View Donation Records" as P2_View
    usecase "Maintain Donor Profiles" as P2_Donor <<staff>>
    usecase "Record Cash Donation" as P2_Cash <<staff>>
    usecase "Record In-Kind Donation" as P2_Kind <<staff>>
    usecase "Update Own Pending Donation" as P2_Update <<staff>>
    usecase "Upload Deed of Donation" as P2_Deed <<staff>>
    usecase "Verify Donation" as P2_Verify <<admin>>
    usecase "Reject Cash Donation" as P2_Reject <<admin>>
    usecase "Request Missing Donation Documents" as P2_Docs <<admin>>
    usecase "Issue Donation Certificate" as P2_Cert <<admin>>
    usecase "Void Pending Cash Donation" as P2_Void <<admin>>
    usecase "Post Verified In-Kind Donation\nto Inventory" as P2_Post
  }
}

Admin -- P2_Directory
Admin -- P2_Profile
Admin -- P2_View
Admin -- P2_Verify
Admin -- P2_Reject
Admin -- P2_Docs
Admin -- P2_Cert
Admin -- P2_Void
Staff -- P2_Directory
Staff -- P2_Profile
Staff -- P2_View
Staff -- P2_Donor
Staff -- P2_Cash
Staff -- P2_Kind
Staff -- P2_Update
Staff -- P2_Deed

P2_Verify .> P2_Post : <<include>>\n[in-kind]
@enduml
```

## Page 3 — Inventory Management and Stock Movement Workflows

### Diagram title

**BDMS — Inventory Management and Stock Movements**

### System boundary

`BDMS Inventory Management`

### Verified actors and associations

| Actor | Associations | Permission boundary |
|---|---|---|
| Admin | `View Inventory Items and Stock Status`, `View Stock Movement History`, `View Categories, Subcategories, and Units`, `View Low-Stock Donor Recommendations` | Admin has read access to inventory and reference data. Current route/policy checks do not grant Admin inventory mutation or category/unit mutation. |
| Staff | All use cases on this page, except `View Low-Stock Donor Recommendations` is presented through an Admin-only view route; Staff can handle/dismiss an existing recommendation through the update route | Staff creates/updates inventory, records movements and returns, and manages categories, subcategories, and units under the current merged RBAC implementation. |

### Exact use case names and descriptions

| Use case | Brief description and source references |
|---|---|
| `View Inventory Items and Stock Status` | View/search/filter inventory by item, category, subcategory, status, and low/out-of-stock state; view current quantity, reserve threshold, SKU, classification, batch, expiry, and storage location. `InventoryController::index`; `InventoryItemPolicy`; `in-kind-inventory-design.md`. |
| `Create Inventory Item` | Staff creates an item with brand/item name, category/subcategory, unit/base-unit factor, description, initial quantity, reserve, value, expiry, batch, storage location, and returnability classification. SKU generation and any initial movement are handled by the service. `InventoryController::store`; `CreateInventoryItem`; `StoreInventoryItemRequest`. |
| `Update Inventory Item` | Staff updates an existing active inventory item using the current validation/classification rules. `InventoryController::update/edit`; `InventoryItemPolicy`. |
| `Record Stock-In` | Staff records a positive stock-in movement with a required reason and before/after balance. `InventoryStockAdjustmentController`; `AdjustInventoryStock`; `StoreStockAdjustmentRequest`. |
| `Record Stock-Out / Release Items` | Staff records one or more stock-out releases with reason, reference/remarks, and quantity. The service refuses a negative resulting balance. `InventoryStockOutController`; `StoreBulkStockOutRequest`; `AdjustInventoryStock`. |
| `Record Stock Adjustment` | Staff records a positive adjustment movement for physical count, correction, damaged/expired goods, or another configured reason. `InventoryStockAdjustmentController`; `AdjustInventoryStock`. |
| `Record Returnable Item Return` | Staff records a partial/full return against a stock-out movement, with return date, quantity, and optional reference. Outstanding quantity is preserved and stock is increased. `InventoryReturnController`; `InventoryMovementReturn`. |
| `View Stock Movement History` | Admin and Staff inspect stock-in, stock-out, adjustment, and return history with actor, reason, source, and quantity-before/after values. `InventoryController::show/movements`; `InventoryStockMovement`. |
| `Manage Categories, Subcategories, and Units` | Staff creates, edits, deactivates/reactivates, and deletes unreferenced reference data. Current controllers/policies and routes enforce Staff for mutations; referenced values cannot be destructively removed. `InventoryCategoryController`; `InventorySubcategoryController`; `InventoryUnitController`; current `routes/web.php`. |
| `View Low-Stock Donor Recommendations` | The current implementation exposes low-stock status/filtering and an Admin-only recommendation view, with Staff handling/dismissing an existing alert record through the update route. This does not create a general dashboard alert feed. `InventoryDonorRecommendationController`; `LowStockDonorRecommendationService`. |

### UML relationships

- No separate `<<include>>` oval is added for validation or audit persistence: these are cross-cutting implementation safeguards of every movement, not independent user goals. The returnable workflow's outstanding-quantity update is described in the use-case text and remains within `Record Returnable Item Return`.

### Layout guidance

Place Admin on the left, Staff on the right, and the shared read-only inventory/history use cases in the center. Place Staff mutation use cases in two horizontal groups: item/reference maintenance above and stock movements/returns below. Put the low-stock recommendation use case at the bottom-right with a note that the dashboard alert widget is not currently rendered.

### PlantUML — Page 3

```plantuml
@startuml
title BDMS — Inventory Management and Stock Movements
left to right direction
skinparam shadowing false
skinparam linetype ortho
skinparam backgroundColor white
skinparam defaultTextAlignment center
skinparam nodesep 16
skinparam ranksep 52
skinparam actorStyle awesome
skinparam usecase {
  BackgroundColor #E8F5E9
  BorderColor #2E7D32
  FontSize 11
}
skinparam usecase<<staff>> {
  BackgroundColor #E3F2FD
  BorderColor #1565C0
}
skinparam usecase<<admin>> {
  BackgroundColor #FFF3E0
  BorderColor #B26A00
}
actor "Admin" as Admin
actor "Staff" as Staff

rectangle "BDMS Inventory Management" {
  together {
    usecase "View Inventory Items\nand Stock Status" as P3_View
    usecase "View Stock Movement\nHistory" as P3_History
    usecase "View Categories,\nSubcategories, and Units" as P3_Refs
    usecase "Create Inventory Item" as P3_Create <<staff>>
    usecase "Update Inventory Item" as P3_Update <<staff>>
    usecase "Manage Categories,\nSubcategories, and Units" as P3_ManageRefs <<staff>>
    usecase "Record Stock-In" as P3_In <<staff>>
    usecase "Record Stock-Out /\nRelease Items" as P3_Out <<staff>>
    usecase "Record Stock Adjustment" as P3_Adjust <<staff>>
    usecase "Record Returnable\nItem Return" as P3_Return <<staff>>
    usecase "View Low-Stock Donor\nRecommendations" as P3_Low <<admin>>
  }
}

Admin -- P3_View
Admin -- P3_History
Admin -- P3_Refs
Admin -- P3_Low
Staff -- P3_View
Staff -- P3_History
Staff -- P3_Refs
Staff -- P3_Create
Staff -- P3_Update
Staff -- P3_ManageRefs
Staff -- P3_In
Staff -- P3_Out
Staff -- P3_Adjust
Staff -- P3_Return

@enduml
```

## Page 4 — Fund Requests, Cashbook, and Bank Transactions

### Diagram title

**BDMS — Fund Requests, Cashbook, and Bank Transactions**

### System boundary

`BDMS Fund Requests, Cashbook, and Bank Transactions`

### Verified actors and associations

| Actor | Associations | Permission boundary |
|---|---|---|
| Admin | `View Fund Requests`, `View/Download Annex 12 DV`, `Review Signed DV / Request Corrected Documents`, `Approve Fund Request`, `Reject Fund Request`, `Void Approved Unpaid Fund Request`, `View Cashbook`, `Verify / Return Cashbook`, `Export / Print Cashbook`, `View Bank Transactions`, `Record Direct Bank Withdrawal`, `Upload Supporting Bank Evidence` | Admin makes restricted Fund Request and Cashbook verification decisions. Admin does not record Fund Request payments or Cashbook bank deposits/adjustments. |
| Staff | `View Fund Requests`, `Create and Submit Fund Request`, `Generate Annex 12 DV`, `View/Download Annex 12 DV`, `Upload Signed Annex 12 DV`, `Record Actual Fund Payment`, `View Cashbook`, `Record Bank Deposit`, `Record Bank Adjustment`, `Submit Monthly Cashbook`, `Export / Print Cashbook`, `View Bank Transactions`, `Record Direct Bank Withdrawal`, `Upload Supporting Bank Evidence` | Staff prepares requests, generates/uploads the DV, records the actual full release, prepares Cashbook entries, and records operational bank activity. |

### Exact use case names and descriptions

| Use case | Brief description and source references |
|---|---|
| `View Fund Requests` | Admin and Staff list and inspect workspace-scoped Fund Requests and their request/approval/payment history. `DisbursementController`; `CashDisbursementPolicy`; `fund-request-design.md`. |
| `Create and Submit Fund Request` | Staff submits a positive, non-emergency or emergency-category operational/administrative request with payee, date, purpose, location, and supporting fields. New requests are Pending Approval and immutable after submission because the update policy is closed. `RequestDisbursement`; `StoreDisbursementRequest`; `CashDisbursementPolicy`. |
| `Generate Annex 12 DV` | The requesting Staff member generates the numbered Annex 12 Disbursement Voucher; the number is created once. `DisbursementController::voucher`; `GenerateDvNumber`; `CashDisbursementPolicy::generateVoucher`. |
| `View/Download Annex 12 DV` | The requester or Admin views/reprints an already generated voucher. `DisbursementController::voucher`; `CashDisbursementPolicy::viewVoucher`. |
| `Upload Signed Annex 12 DV` | The requesting Staff member uploads the signed voucher and records the physical Treasurer certification/attestation required before approval. `DisbursementController::uploadSignedVoucher`; `UploadSignedVoucherRequest`. |
| `Review Signed DV / Request Corrected Documents` | Admin reviews the signed-voucher evidence and may request corrected/missing documents before a decision. `DisbursementController::review/requestDocuments`; `CashDisbursementPolicy`. |
| `Approve Fund Request` | Admin approves a pending request only after the DV and acceptable signed evidence exist; the requester cannot approve their own request. Approval is a commitment, not a payment. `ApproveDisbursement`; `CashDisbursementPolicy::approve`. |
| `Reject Fund Request` | Admin rejects a pending request with a required reason; the requester cannot reject their own request. Rejection is terminal in the current workflow. `RejectDisbursement`; `RejectDisbursementRequest`. |
| `Record Actual Fund Payment` | Staff records one exact-amount actual release for an approved, unpaid request. The payment is separate from approval and is the authoritative disbursement deduction. `RecordDisbursementPayment`; `RecordDisbursementPaymentRequest`. |
| `Void Approved Unpaid Fund Request` | Admin voids an eligible approved, unpaid, unmatched request with a reason. The underlying row remains for auditability and is excluded from active totals. `VoidDisbursement`; `VoidDisbursementRequest`. |
| `View Cashbook` | View the selected month/year's Local Treasury and Cash in Bank balances, running ledger, certification state, and Annex 8-shaped activity derived from verified donations, actual payments, deposits, and adjustments. `CashbookController`; `CashbookService`; `cashbook.md`. |
| `Record Bank Deposit` | Staff records an internal Local Treasury-to-bank deposit with date, amount, reference/slip, source allocation, bank account, and required validated deposit slip. The service creates the Cashbook deposit and linked bank-ledger row atomically. `CashbookController`; `StoreCashbookBankDepositRequest`; `cashbook.md`. |
| `Record Bank Adjustment` | Staff records supported bank interest, service charge, or withholding-tax adjustments with date, reference, explanation, amount, and optional evidence. `CashbookController`; `StoreCashbookAdjustingEntryRequest`. |
| `Submit Monthly Cashbook` | Staff submits a completed month for Admin verification. Verified periods become locked; current/future periods cannot be submitted as completed. `CashbookController::submit`; `SubmitCashbookRequest`. |
| `Verify / Return Cashbook` | Admin verifies a submitted Cashbook period or returns it for correction. `CashbookController::verify/returnForCorrection`; `ReviewCashbookRequest`. |
| `Export / Print Cashbook` | Admin and Staff export/print the supported Annex 8 monthly Cashbook and daily/yearly summaries as allowed. Cash Advance and Petty Cash remain `N/A` because those workflows are outside scope. `CashbookController`; `cashbook.md`. |
| `View Bank Transactions` | Admin and Staff view the read-only Deposits, Withdrawals, and operational transaction pages with filtered totals, linked records, statuses, and pagination. `BankReconciliationController::depositsPage/withdrawalsPage/index`; `bank-transactions.md`. |
| `Record Direct Bank Withdrawal` | Admin or Staff records a manual outgoing bank transaction with date, amount, reference, purpose, and optional withdrawal evidence. Fund Request payment remains the authoritative release path when a withdrawal is linked to a request. `BankReconciliationController::storeWithdrawal`; `StoreBankWithdrawalRequest`; `BankLedgerEntryPolicy`. |
| `Upload Supporting Bank Evidence` | Upload and securely retrieve deposit slips, withdrawal slips/receipts, and related bank evidence on the authoritative Cashbook/withdrawal/source record. `CashbookController`; `BankReconciliationController`; `bank-transactions-requirements-audit.md`. |

### UML relationships

- `Approve Fund Request` `<<include>>` `Review Signed DV / Request Corrected Documents` as the approval gate. `Record Actual Fund Payment` is intentionally a separate use case because approval is not a release.
- `Record Bank Deposit` and `Record Direct Bank Withdrawal` `<<include>>` `Upload Supporting Bank Evidence` where the applicable evidence is required/accepted.
- `Verify / Return Cashbook` is a separate Admin decision on the submitted period; viewing the Cashbook is a common page capability, not a mandatory sub-use-case of submission.

### Layout guidance

Use three labeled visual clusters inside the boundary: Fund Requests on the left, Cashbook in the center, and Bank Transactions on the right. Put Admin above-left and Staff below-left or below-right, keeping the many shared read-only associations at the top. Place approval/review ovals above payment/release ovals to visually show that approval precedes actual disbursement.

### PlantUML — Page 4

```plantuml
@startuml
title BDMS — Fund Requests, Cashbook, and Bank Transactions
left to right direction
skinparam shadowing false
skinparam linetype ortho
skinparam backgroundColor white
skinparam defaultTextAlignment center
skinparam nodesep 14
skinparam ranksep 48
skinparam actorStyle awesome
skinparam usecase {
  BackgroundColor #E8F5E9
  BorderColor #2E7D32
  FontSize 10
}
skinparam usecase<<admin>> {
  BackgroundColor #FFF3E0
  BorderColor #B26A00
}
skinparam usecase<<staff>> {
  BackgroundColor #E3F2FD
  BorderColor #1565C0
}
actor "Admin" as Admin
actor "Staff" as Staff

rectangle "BDMS Fund Requests, Cashbook, and Bank Transactions" {
  together {
    usecase "View Fund Requests" as P4_ViewFR
    usecase "Create and Submit\nFund Request" as P4_CreateFR <<staff>>
    usecase "Generate Annex 12 DV" as P4_GenDV <<staff>>
    usecase "View/Download Annex 12 DV" as P4_ViewDV
    usecase "Upload Signed Annex 12 DV" as P4_SignedDV <<staff>>
    usecase "Review Signed DV /\nRequest Corrected Documents" as P4_ReviewDV <<admin>>
    usecase "Approve Fund Request" as P4_Approve <<admin>>
    usecase "Reject Fund Request" as P4_Reject <<admin>>
    usecase "Record Actual Fund Payment" as P4_Payment <<staff>>
    usecase "Void Approved Unpaid\nFund Request" as P4_Void <<admin>>
    usecase "View Cashbook" as P4_Cashbook
    usecase "Record Bank Deposit" as P4_Deposit <<staff>>
    usecase "Record Bank Adjustment" as P4_Adjust <<staff>>
    usecase "Submit Monthly Cashbook" as P4_SubmitCB <<staff>>
    usecase "Verify / Return Cashbook" as P4_VerifyCB <<admin>>
    usecase "Export / Print Cashbook" as P4_ExportCB
    usecase "View Bank Transactions" as P4_BankView
    usecase "Record Direct Bank Withdrawal" as P4_Withdrawal
    usecase "Upload Supporting Bank Evidence" as P4_Evidence
  }
}

Admin -- P4_ViewFR
Admin -- P4_ViewDV
Admin -- P4_ReviewDV
Admin -- P4_Approve
Admin -- P4_Reject
Admin -- P4_Void
Admin -- P4_Cashbook
Admin -- P4_VerifyCB
Admin -- P4_ExportCB
Admin -- P4_BankView
Admin -- P4_Withdrawal
Admin -- P4_Evidence
Staff -- P4_ViewFR
Staff -- P4_CreateFR
Staff -- P4_GenDV
Staff -- P4_ViewDV
Staff -- P4_SignedDV
Staff -- P4_Payment
Staff -- P4_Cashbook
Staff -- P4_Deposit
Staff -- P4_Adjust
Staff -- P4_SubmitCB
Staff -- P4_ExportCB
Staff -- P4_BankView
Staff -- P4_Withdrawal
Staff -- P4_Evidence

P4_Approve .> P4_ReviewDV : <<include>>
P4_Deposit .> P4_Evidence : <<include>>
P4_Withdrawal .> P4_Evidence : <<include>>
@enduml
```

## Page 5 — Bank Reconciliation, Cheque/PDC Tracking, and Reports

### Diagram title

**BDMS — Bank Reconciliation, Cheque/PDC Tracking, and Reports**

### System boundary

`BDMS Bank Reconciliation, Cheque/PDC Tracking, and Report Generator`

### Verified actors and associations

| Actor | Associations | Permission boundary |
|---|---|---|
| Admin | `View Bank Reconciliation`, `Upload / Import Bank Statement`, `Record Manual Statement Transaction`, `Match Incoming Deposit to Donation`, `Match Outgoing Withdrawal to Fund Request`, `Report / Update Reconciliation Discrepancy`, `Review Discrepancy`, `View Reconciliation History`, `Approve / Reject / Reopen Reconciliation Period`, `View Cheque & PDC Tracker`, `Update Cheque / PDC Status`, `Confirm Incoming Cheque Clearance`, `View Authorized Reports`, `Filter Reports`, `Export Report as PDF`, `Export Report as CSV` | Admin reviews discrepancies and approves/rejects/reopens periods. Admin cannot approve/reject a period prepared by the same person. Admin can access all report tabs. |
| Staff | `View Bank Reconciliation`, `Create / Update Reconciliation Period`, `Upload / Import Bank Statement`, `Record Manual Statement Transaction`, `Match Incoming Deposit to Donation`, `Match Outgoing Withdrawal to Fund Request`, `Report / Update Reconciliation Discrepancy`, `Resolve Accepted Discrepancy`, `Submit Reconciliation Period`, `View Reconciliation History`, `View Cheque & PDC Tracker`, `Update Cheque / PDC Status`, `Confirm Incoming Cheque Clearance`, `View Authorized Reports`, `Filter Reports`, `Export Report as PDF`, `Export Report as CSV` | Staff prepares/submits periods, resolves accepted discrepancies, matches transactions, and uses only the report tabs allowed by the current `ReportAccess` baseline/granular permissions. |

### Exact use case names and descriptions

| Use case | Brief description and source references |
|---|---|
| `View Bank Reconciliation` | View reconciliation periods, balances, matching boards, statement metadata, discrepancies, status, and locked history. Both roles may view workspace-scoped records. `BankReconciliationController`; `BankReconciliationPolicy`; `bank-reconciliation-design.md`. |
| `Create / Update Reconciliation Period` | Staff creates a draft period and, while it is draft and owned by the preparer, updates balances/statement information. Non-overlap and carry-forward rules apply. `ReconciliationPeriodService`; `CreateReconciliationPeriodRequest`; `UpdateReconciliationPeriodRequest`. |
| `Upload / Import Bank Statement` | Admin or Staff uploads/imports CSV/XLSX statement rows, or stores a scanned PDF for authorized preview/manual encoding. Duplicate and invalid uploads are rejected atomically; `.xls` is not supported. `ImportBankStatement`; `ImportBankStatementRequest`; `bank-transactions.md`. |
| `Record Manual Statement Transaction` | For a scanned statement, an authorized user manually records statement ID, date, type, description, reference, and amount; the row remains subject to normal matching/discrepancy controls. `BankReconciliationController::storeManualStatementTransaction`; `RecordManualBankStatementTransactionRequest`. |
| `Match Incoming Deposit to Donation` | Admin or Staff confirms an exact, eligible match between an incoming bank ledger deposit and a verified, non-voided contribution. Suggestions are not auto-confirmed. `LedgerMatchFinder`; `ReconcileLedgerEntry`; `BankLedgerEntryPolicy`. |
| `Match Outgoing Withdrawal to Fund Request` | Admin or Staff matches a withdrawal to one or more eligible approved Fund Request payments; the final total must balance exactly and a payment cannot be reused. `MatchWithdrawalDisbursements`; `BankReconciliationController`; `BankLedgerEntryPolicy`. |
| `Report / Update Reconciliation Discrepancy` | Admin or Staff reports and, while unlocked, updates a discrepancy with classification, explanation, reference, and evidence. The system distinguishes unmatched, duplicate, timing, and accounting issues without fabricating a correction. `ReconciliationDiscrepancyService`; `CreateReconciliationDiscrepancyRequest`. |
| `Review Discrepancy` | Admin accepts a discrepancy or requests correction, with an Admin review status and audit event. Admin review is distinct from Staff resolution. `ReviewReconciliationDiscrepancyRequest`; `BankReconciliationPolicy::reviewDiscrepancy`. |
| `Resolve Accepted Discrepancy` | Staff resolves an Admin-accepted discrepancy while the period is unlocked by recording explanation/evidence. `ResolveReconciliationDiscrepancyRequest`; `BankReconciliationPolicy::resolveDiscrepancy`. |
| `Submit Reconciliation Period` | Staff, as the period preparer, submits a draft after submission validation passes; the period becomes ready for review. `ReconciliationApprovalService::submit`; `BankReconciliationPolicy::submit`. |
| `Approve / Reject / Reopen Reconciliation Period` | Admin approves and locks, rejects back to draft with a reason, or reopens an approved/locked period through the audited correction path. Maker-checker prevents the preparer from deciding their own period. `ReconciliationApprovalService`; `BankReconciliationPolicy`. |
| `View Reconciliation History` | Both roles view completed matches, period-scoped audit events, import results, discrepancies, and locked/read-only history. `bank-transactions.md`; reconciliation history views. |
| `View Cheque & PDC Tracker` | Both roles view incoming donation cheques and outgoing Fund Request payment cheques/PDCs, instrument type, maturity date, direction, amount, linked record, operational status, filters, and details. There is no separate PDC table. `BankReconciliationController::chequesPage`; `bank-transactions.md`. |
| `Update Cheque / PDC Status` | Admin or Staff updates eligible non-final cheque/PDC records with status date, reference, explanation, optional evidence, period-lock checks, and an audit event. Supported statuses include Received, Deposited, Pending Clearance, Cleared, Bounced, Cancelled, and outgoing Issued where applicable. `UpdateChequeStatus`; `UpdateChequeStatusRequest`; `ChequeStatusTest`. |
| `Confirm Incoming Cheque Clearance` | A valid incoming cheque/PDC clearance creates or reuses exactly one reconciled bank-ledger entry and makes the cleared amount available through Cashbook calculations. It does not create a second donation or posting. `ClearIncomingCheque`; `bank-transactions.md`; `cashbook.md`. |
| `View Authorized Reports` | View the Report Generator's authorized report tabs: Financial Report (Admin), Financial Ledgers, Inventory, Audit Trail (Admin), Bank Reconciliation/Annex 11, In-Kind Audits, Philanthropy Roster/Donor Giving Summary, and operational Bank Transactions, Cheque/PDC, Fund Requests, and Donations reports. `ReportAccess`; `ReportController`; `report-generator-design.md`; `report-generator.md`. |
| `Filter Reports` | Apply supported daily/monthly/yearly or report-specific date, status, donor, item, category, instrument, direction, period, and search filters. `ReportIndexRequest`; `ReportController`; `report-generator.md`. |
| `Export Report as PDF` | Export authorized report data as PDF, including supported Financial, Inventory, Audit, Cashbook, Reconciliation/Annex 11, In-Kind, Philanthropy, Bank Transactions, Cheque/PDC, Fund Request, and Donation outputs. Final Annex 11 export remains subject to configured identity, Approved & Locked status, zero variance, and no blocking discrepancies. `routes/web.php`; `ReportController`; `Annex11ExportPolicy`. |
| `Export Report as CSV` | Export the same authorized filtered report families as CSV where the route exists. Export builders reuse authoritative database/service data and do not write records. `ReportController`; `ReportAccess`; `report-generator.md`. |

### UML relationships

- `Confirm Incoming Cheque Clearance` `<<include>>` `Update Cheque / PDC Status` for the clearance transition; its accounting effect is separately guarded by maturity, evidence, and period-lock rules.
- No `<<include>>` relation is drawn from period approval to discrepancy review or from report export to filtering: those are related guarded workflows, but neither is a mandatory sub-oval for every invocation.

### Layout guidance

Use three visual clusters: Reconciliation on the left, Cheque/PDC in the center, and Reports on the right. Place Staff below the boundary and Admin above it. Keep the report use cases together as a compact right-side group; use one `View Authorized Reports` oval rather than one oval for every report tab. Put `Approve / Reject / Reopen` above `Submit` and `Resolve` to show the maker-checker direction without crossing the bank-transaction associations.

### PlantUML — Page 5

```plantuml
@startuml
title BDMS — Bank Reconciliation, Cheque/PDC Tracking, and Reports
left to right direction
skinparam shadowing false
skinparam linetype ortho
skinparam backgroundColor white
skinparam defaultTextAlignment center
skinparam nodesep 13
skinparam ranksep 46
skinparam actorStyle awesome
skinparam usecase {
  BackgroundColor #E8F5E9
  BorderColor #2E7D32
  FontSize 10
}
skinparam usecase<<admin>> {
  BackgroundColor #FFF3E0
  BorderColor #B26A00
}
skinparam usecase<<staff>> {
  BackgroundColor #E3F2FD
  BorderColor #1565C0
}
actor "Admin" as Admin
actor "Staff" as Staff

rectangle "BDMS Bank Reconciliation, Cheque/PDC Tracking, and Report Generator" {
  together {
    usecase "View Bank Reconciliation" as P5_ViewRecon
    usecase "Create / Update\nReconciliation Period" as P5_Period <<staff>>
    usecase "Upload / Import\nBank Statement" as P5_Import
    usecase "Record Manual Statement\nTransaction" as P5_Manual
    usecase "Match Incoming Deposit\nto Donation" as P5_InMatch
    usecase "Match Outgoing Withdrawal\nto Fund Request" as P5_OutMatch
    usecase "Report / Update\nReconciliation Discrepancy" as P5_ReportDisc
    usecase "Review Discrepancy" as P5_ReviewDisc <<admin>>
    usecase "Resolve Accepted\nDiscrepancy" as P5_Resolve <<staff>>
    usecase "Submit Reconciliation\nPeriod" as P5_Submit <<staff>>
    usecase "Approve / Reject / Reopen\nReconciliation Period" as P5_Decide <<admin>>
    usecase "View Reconciliation\nHistory" as P5_History
    usecase "View Cheque & PDC\nTracker" as P5_Cheques
    usecase "Update Cheque / PDC\nStatus" as P5_ChequeStatus
    usecase "Confirm Incoming\nCheque Clearance" as P5_Clear
    usecase "View Authorized\nReports" as P5_Reports
    usecase "Filter Reports" as P5_Filter
    usecase "Export Report as PDF" as P5_PDF
    usecase "Export Report as CSV" as P5_CSV
  }
}

Admin -- P5_ViewRecon
Admin -- P5_Import
Admin -- P5_Manual
Admin -- P5_InMatch
Admin -- P5_OutMatch
Admin -- P5_ReportDisc
Admin -- P5_ReviewDisc
Admin -- P5_History
Admin -- P5_Decide
Admin -- P5_Cheques
Admin -- P5_ChequeStatus
Admin -- P5_Clear
Admin -- P5_Reports
Admin -- P5_Filter
Admin -- P5_PDF
Admin -- P5_CSV
Staff -- P5_ViewRecon
Staff -- P5_Period
Staff -- P5_Import
Staff -- P5_Manual
Staff -- P5_InMatch
Staff -- P5_OutMatch
Staff -- P5_ReportDisc
Staff -- P5_Resolve
Staff -- P5_Submit
Staff -- P5_History
Staff -- P5_Cheques
Staff -- P5_ChequeStatus
Staff -- P5_Clear
Staff -- P5_Reports
Staff -- P5_Filter
Staff -- P5_PDF
Staff -- P5_CSV

P5_Clear .> P5_ChequeStatus : <<include>>
@enduml
```

## Must Haves traceability matrix

The source PDF does not assign requirement IDs. The IDs below are local traceability labels in the order of the source's headings and bullets. A range means every bullet in that numbered range is covered by the listed use case(s).

| Source section / local IDs | Must Have coverage mapped to use cases | Status against current implementation |
|---|---|---|
| Dashboard `DASH-01`–`DASH-06` | `View Dashboard`; `View Inventory Items and Stock Status`; `View Fund Requests`; `View Bank Transactions` | **Partially implemented:** the rendered dashboard has cash, in-kind-batch, donor, recent-donation, recent-request, and activity data. The Must Haves' separate total fund-request, bank-transaction, low-stock-alert, and fully clickable-KPI presentation is not all rendered; inventory filters/recommendations exist separately. |
| Donation Portal `DON-01`–`DON-06` | `Record Cash Donation`; `Record In-Kind Donation`; `View Donor Directory`; `View Donor Profile`; `View Donation Records`; `Post Verified In-Kind Donation to Inventory` | Cash recording, anonymous giving, generated references, evidence, and derived Cashbook eligibility are implemented. In-kind deferred posting is implemented in the service/test path, but the Admin verification-to-posting route has the authorization mismatch identified below. |
| Donation Portal `DON-07`–`DON-09` | `Upload Deed of Donation`; `Record Cash Donation`; `Request Missing Donation Documents`; `Verify Donation` | Implemented with the ₱5,000 identified-donation rule and Anonymous exception. The code has no separate printable receipt PDF. |
| Fund Requests `FUND-01`–`FUND-04` | `Create and Submit Fund Request`; `Review Signed DV / Request Corrected Documents`; `Approve Fund Request`; `Reject Fund Request`; `Generate Annex 12 DV`; `Upload Signed Annex 12 DV` | Implemented. Admin approval requires generated DV and accepted signed-voucher evidence; rejection requires a reason. |
| Fund Requests `FUND-05`–`FUND-08` | `Record Actual Fund Payment`; `View Fund Requests`; `Approve Fund Request`; `Void Approved Unpaid Fund Request` | Implemented. Payment is separate from approval, exact-amount only, maker-checker protected, and duplicate payment is prevented. |
| Fund Requests `FUND-09`–`FUND-12` | `Create and Submit Fund Request`; `View Fund Requests`; `Record Actual Fund Payment`; `Match Outgoing Withdrawal to Fund Request` | Implemented for operational/administrative requests. Emergency category is stored and required at creation, but the live details page does not display it. |
| In-Kind Inventory `INV-01`–`INV-06` | `View Inventory Items and Stock Status`; `Create Inventory Item`; `Record Stock-In`; `Record Stock-Out / Release Items`; `Record Stock Adjustment`; `View Stock Movement History`; `Record Returnable Item Return` | **Mostly implemented:** inventory/status/movement/return workflows are present. Low/critical/out-of-stock status and filters exist, but a general user-facing low-stock alert feed is not rendered. |
| In-Kind Inventory `INV-07`–`INV-10` | `View Stock Movement History`; `Manage Categories, Subcategories, and Units`; `Create Inventory Item`; `Record Stock-Out / Release Items` | Implemented. Stock-out is a general movement, not a beneficiary/distribution-management module; SKU and classifications are generated/persisted. |
| In-Kind Inventory `INV-11`–`INV-15` | `Create Inventory Item`; `Record Stock-Out / Release Items`; `Record Returnable Item Return`; `Record Stock Adjustment` | Units and conversion/base-unit fields are supported. Returnable release/return tracking is implemented. |
| Bank Transactions `BANK-01`–`BANK-08` | `View Bank Transactions`; `Record Bank Deposit`; `Record Direct Bank Withdrawal`; `Upload Supporting Bank Evidence`; `Upload / Import Bank Statement`; `Record Manual Statement Transaction` | Implemented. Deposits use the Cashbook source workflow; withdrawals may be direct or linked to Fund Request payments. |
| Bank Transactions `BANK-09`–`BANK-12` | `Match Incoming Deposit to Donation`; `Match Outgoing Withdrawal to Fund Request`; `View Reconciliation History`; `View Bank Reconciliation` | Implemented with matched/unmatched/unreconciled/reconciled states, duplicate rejection, discrepancies, audit history, and separate received/released flows. |
| Bank Transactions `BANK-13`–`BANK-16` | `View Cheque & PDC Tracker`; `Update Cheque / PDC Status`; `Confirm Incoming Cheque Clearance`; `View Cashbook` | Implemented. Uncleared incoming cheques/PDCs are excluded from available cash; clearance creates/reuses exactly one linked bank-ledger/Cashbook source. No standalone PDC register exists. |
| Reports `REPORT-01`–`REPORT-06` | `View Authorized Reports`; `Filter Reports`; `Export Report as PDF`; `Export Report as CSV` | **Partially implemented against the wording:** supported report families and database-backed builders exist, but there is no standalone Distribution Report; stock-out/distribution information is covered by Inventory/In-Kind Audit outputs. |
| Reports `REPORT-07`–`REPORT-10` | `View Authorized Reports`; `Filter Reports`; `Export Report as PDF`; `Export Report as CSV` | Implemented with status-aware totals. Approved Fund Requests are not counted as released until payment; uncleared cheques remain reportable but not available cash. |
| Reports `REPORT-11`–`REPORT-13` | `Filter Reports`; `Export Report as PDF`; `Export Report as CSV`; `View Cheque & PDC Tracker`; `View Bank Transactions` | Implemented through status filters and separate operational report families for deposits, withdrawals, Cheque/PDC, Fund Requests, Donations, Cashbook, Reconciliation, Inventory, and audits. |
| System Administration `ADMIN-01`–`ADMIN-05` | `Manage Staff Accounts`; `View Security Activity Trail`; `Log In`; `Manage Annex 11 Settings`; cross-cutting protected-access checks | **Mostly implemented:** two-role RBAC, Admin-only system security, active-account/workspace checks, and business audit fields are present. Login/logout are not written to the business activity trail, and some user-level security controls have no UI. |
| System Administration `ADMIN-06`–`ADMIN-09` | `Manage Staff Accounts`; `Change Password`; `Log In` | Implemented for Admin-created Staff accounts: temporary password, forced first-login change, and hashed storage. There is no forgot-password flow. |
| System Administration `ADMIN-10`–`ADMIN-11` | `Verify Donation`; `Approve Fund Request`; `Verify / Return Cashbook`; `Approve / Reject / Reopen Reconciliation Period`; `Review Discrepancy` | Implemented with Admin review/approval screens and maker-checker restrictions. A user cannot approve/verify their own protected record where the applicable policy enforces that rule. |

## Verified discrepancies, partial coverage, and out-of-scope items

These points must be stated during the defense rather than hidden in the diagrams.

1. **Source filename:** `docs/BDMS-MUST HAVES.docx` is absent. The repository's `docs/BDMS-MUST HAVES.docx.pdf` was read and used as the Must Haves source. The PDF is a five-page export of the supplied checklist.
2. **Stale donor documentation:** `docs/donor-management-design.md` describes a superseded `Donation`/`donations` model and says the module is a design specification. Current code uses `Contribution`/`contributions`; current routes and `DonorPolicy` allow Staff to create/update/remove donors while Admin is read-only. This specification follows the current routes/policy.
3. **Stale inventory permission documentation:** older tables in `docs/pages-documentation/in-kind-inventory-design.md`, `docs/PROJECT_REQUIREMENTS.md`, and `docs/pages-documentation/staff-role.md` describe Admin-only category/unit administration or Admin inventory controls. The current `routes/web.php`, `Inventory*Policy` classes, and Form Requests enforce Staff for inventory/reference-data mutations and Admin/Staff for viewing. The merged clarification at the end of `in-kind-inventory-design.md` agrees with the code and is the interpretation used here.
4. **In-kind verification/posting mismatch:** the current `ContributionPolicy::verify` and `DonationPortalController::verify` expose Admin verification for in-kind donations and invoke `PostContributionToInventory`, but `PostContributionToInventory` authorizes its `postInventory` ability for Staff only. The service and tests support deferred posting after verification, but the full Admin route path is authorization-inconsistent. The Page 2 diagram shows the intended verified Must Have workflow and flags this implementation issue; it must not be presented as a fully successful browser workflow until corrected.
5. **Donation rejection reason:** Admin cash-donation rejection is implemented, but the current generic update path does not require a dedicated rejection-reason field. Optional notes can contain a reason. Fund Request rejection and reconciliation correction requests do require reasons.
6. **Low-stock alerts:** inventory status thresholds and low/out-of-stock filters exist, and a donor-recommendation view/service exists. The current dashboard documentation confirms that a low-stock alert widget is not rendered. Therefore “dashboard low-stock alerts” are partial, not a separate fully implemented dashboard use case.
7. **Distribution reporting:** the Must Haves wording asks for distribution reports, but there is no standalone Distribution Management or Distribution Report module/route. Stock-out movements are general inventory movements and are exposed through Inventory/In-Kind Audit reporting. No beneficiary actor or module is added.
8. **Cash Advance and Petty Cash:** the Cashbook preserves these Annex 8 columns as `N/A`; no corresponding workflows or data models exist in current scope.
9. **No standalone PDC register:** Cheque/PDC classification, maturity, status, evidence, reports, and clearance are stored on existing contribution/payment records. No separate PDC table or final-state correction UI exists.
10. **Other absent functionality:** public registration, forgot/reset password, email verification, live two-factor authentication, role reassignment, per-user permission assignment UI, hard deletion of users, donation printable-receipt PDF, in-kind void workflow, Fund Request post-submission editing, and automated notifications are not represented as use cases because they are not current supported workflows.

## Final verification checklist

- [x] The Must Haves PDF was read; every numbered section is mapped in the traceability matrix.
- [x] Actual runtime actors are limited to Admin and Staff, with current route/policy distinctions recorded.
- [x] Admin-only and Staff-only actions are separated in each diagram and in the association tables.
- [x] Include/extend relationships are limited to required sub-behaviors or conditional flows.
- [x] The five diagrams follow the requested page grouping and include independent PlantUML blocks.
- [x] Unsupported or partially implemented requirements are explicitly identified.
- [ ] Visual rendering is pending: no PlantUML executable or JAR was available in the repository/environment during verification. The blocks were checked for balanced `@startuml`/`@enduml` delimiters and consistent aliases, but a rendered-image inspection remains to be done before final PDF export.

## Source documents and implementation files used

### Primary requirements and page documentation

- `docs/BDMS-MUST HAVES.docx.pdf` — repository substitute for the missing DOCX; read as the Must Haves checklist.
- `docs/pages-documentation/authentication-design.md`
- `docs/pages-documentation/bank-reconciliation-design.md`
- `docs/pages-documentation/bank-transactions.md`
- `docs/pages-documentation/bank-transactions-requirements-audit.md`
- `docs/pages-documentation/cashbook.md`
- `docs/pages-documentation/dashboard-design.md`
- `docs/pages-documentation/donation-portal-design.md`
- `docs/pages-documentation/donation-portal-ui-guide.md`
- `docs/pages-documentation/fund-request-design.md`
- `docs/pages-documentation/fund-request-ui-guide.md`
- `docs/pages-documentation/in-kind-inventory-design.md`
- `docs/pages-documentation/rbac-and-roles.md`
- `docs/pages-documentation/report-generator.md`
- `docs/pages-documentation/report-generator-design.md`
- `docs/pages-documentation/seeder-accounts.md`
- `docs/pages-documentation/staff-role.md`

### Cross-check documentation and implementation evidence

- `routes/web.php` and `php artisan route:list --except-vendor`
- `CURRENT_WORKFLOWS.md`
- `docs/PROJECT_REQUIREMENTS.md` (used with its stale/contradictory items explicitly reconciled above)
- `docs/donor-management-design.md` (used only for discrepancy comparison because it documents a superseded model)
- Controllers: `Auth/AuthenticatedSessionController`, `Auth/ChangePasswordController`, `DashboardController`, `SystemSecurityController`, `StaffAccountController`, `WorkspaceManagementController`, `DonorController`, `DonationPortalController`, `InventoryController`, `InventoryStockAdjustmentController`, `InventoryStockOutController`, `InventoryReturnController`, `CashbookController`, `DisbursementController`, `BankReconciliationController`, and `ReportController`.
- Policies: `DonorPolicy`, `ContributionPolicy`, `InventoryItemPolicy`, `InventoryCategoryPolicy`, `InventoryUnitPolicy`, `CashDisbursementPolicy`, `BankLedgerEntryPolicy`, and `BankReconciliationPolicy`.
- Supporting services/Form Requests: donation logging and inventory posting/adjustment, Fund Request approval/payment/DV services, Cashbook services/requests, reconciliation services/requests, `ReportAccess`, and system-security services/requests.
- Verification tests consulted for current workflows: `tests/Feature/InKindInventoryPostingTest.php`, `tests/Feature/DonationsPortalTest.php`, `tests/Feature/InventoryManagementTest.php`, `tests/Feature/BankReconciliationTest.php`, `tests/Feature/CashbookAnnex8Test.php`, `tests/Feature/ChequeStatusTest.php`, `tests/Feature/ReportGeneratorTest.php`, `tests/Feature/StaffRoleTest.php`, and system-security tests.
