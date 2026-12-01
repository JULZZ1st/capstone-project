# Barangay Donation Management System
## Functional Requirements Specification

**Document Type:** Official Requirements Checklist & Defense Reference
**Status:** Living document. Update the *Current Status* column as features are built or revised.
**Last Reviewed Against Codebase:** 2026-11-17

---

### How to read this document

| Field | Meaning |
|---|---|
| **User Role** | Which side of the system owns the requirement: `Administrator` or `Staff` |
| **Priority** | `Critical` (system cannot ship without it), `High` (core to daily operations), `Medium` (valuable but not blocking) |
| **Current Status** | ✅ Implemented · 🟡 Partially Implemented · ⏳ Planned |
| **Related Module(s)** | The functional area(s)/codebase module(s) the requirement belongs to |
| **Notes** | Clarifications, scope caveats, or known limitations |

> **Role mapping note:** the current codebase implements two account roles, `admin` and `staff`, enforced via the `role:admin,staff` route middleware and model policies. **Administrator** corresponds to `admin`; **Staff** combines the former Secretary and Treasurer permissions. Update this note if role names change.

> **Status accuracy:** statuses below were assessed by reviewing the current `routes/web.php`, controllers, services, models, migrations, and views. Re-verify before the defense if the codebase has changed since the review date above.

---

## Administrator

### 1. System & Account Control

| Feature Name | Description | User Role | Priority | Current Status | Related Module(s) | Notes |
|---|---|---|---|---|---|---|
| Log In | Authenticate with email and password to access the system. | Administrator | Critical | ✅ Implemented | Authentication (`AuthenticatedSessionController`) | Shared login flow for all roles; redirects by role after success. |
| Log Out | Terminate the active session securely. | Administrator | Critical | ✅ Implemented | Authentication (`AuthenticatedSessionController`) | Single shared logout route (`POST /logout`) for all authenticated roles. |
| Manage Staff Accounts | Create, view, edit, and deactivate Staff accounts, and manage per-user security settings. | Administrator | High | ✅ Implemented | System Security (`SystemSecurityController`, `StaffAccountController`, `CreateStaffAccount`, `UpdateStaffAccount`, `ToggleStaffAccountStatus`) | Admin can create, view, edit, and activate/deactivate Staff accounts from the `/system-security` admin UI; the last remaining active Admin cannot be deactivated. Public self-registration (`/register`) is not wired to any route — it is not an active account-creation path. Role reassignment (promoting/demoting an account) and per-user security-permission assignment are not available through any UI; two-factor enforcement is present in the schema but the admin view for it is broken/unreachable. See `docs/pages-documentation/authentication-design.md` for the full detail. |
| Audit System Logs | View a searchable, filterable log of security-relevant actions across the system (logins, permission changes, etc.). | Administrator | High | ✅ Implemented | System Security (`SecurityActivityEvent`) | Includes action-type filter and free-text search, with actor/user attribution and IP address capture. |

### 2. Master Data & Cash Bookkeeping Management

| Feature Name | Description | User Role | Priority | Current Status | Related Module(s) | Notes |
|---|---|---|---|---|---|---|
| Manage Donor Records | Create, view, and update donor records (individuals/organizations) used across donations and reporting. | Administrator | Critical | ✅ Implemented | Donor Management (`DonorController`, `Donor`) | Full create/read/update flow with donor history and search. |
| Configure Item Categories | Define and maintain the list of in-kind item categories and units used in inventory intake. | Administrator | Medium | ✅ Implemented | Inventory Management (`InventoryCategoryController`, `InventoryUnitController`, `InventoryCategory`, `InventoryUnit`) | Categories/units are now database-backed (`inventory_categories`, `inventory_units`), seeded from the former static config list. Admins manage them via the "Manage Item Categories" screen (`/inventory/categories`); creation/editing/deletion is admin-only, with delete blocked while a category/unit is still referenced by an inventory item. |
| Approve Fund Disbursements | Review and approve outgoing cash disbursement requests before funds are released. | Administrator | High | ✅ Implemented | Cash Bookkeeping (`DisbursementController`, `CashDisbursement`, `GenerateDvNumber`, `DisbursementVoucher`) | Requests start as `pending`; before an Administrator can approve, Staff must have recorded a Barangay Treasurer certification, generated the Annex 12 Disbursement Voucher (DV) number, and uploaded the signed DV. The requester cannot approve their own request. Staff records the actual payment after approval (exact amount only — no partial payments). Approved, unpaid disbursements can be voided with a reason. See `docs/pages-documentation/fund-request-design.md` for the full workflow. |
| Reconcile Cash Ledger | Match incoming bank deposits to contributions and outgoing bank withdrawals to approved disbursements. | Administrator & Staff | Critical | ✅ Implemented | Bank Reconciliation (`BankReconciliationController`, `ReconciliationApprovalService`, `ReconciliationDiscrepancyService`, outgoing match/finalization routes) | Staff prepares reconciliation periods, imports statements, matches transactions, and submits for review; Administrator reviews discrepancies and approves, rejects, or reopens periods (maker-checker — a preparer cannot approve their own period). Includes incoming matching, outgoing multi-disbursement matching, discrepancy review/resolution, zero-difference finalization, read-only history/details, duplicate protections, and a COA Annex 11 statement PDF export. |
| Void Cash Transactions | Reverse or cancel an erroneously recorded cash transaction while preserving an audit trail. | Administrator | High | ✅ Implemented | Cash Bookkeeping (`DisbursementController`, void services) | Approved disbursements and eligible pending contributions can be voided with a required reason; original rows remain for auditability. |

### 3. Intelligence & Reporting

| Feature Name | Description | User Role | Priority | Current Status | Related Module(s) | Notes |
|---|---|---|---|---|---|---|
| Access Main Dashboard | View a summary dashboard of key donation, inventory, and cash metrics. | Administrator & Staff | High | ✅ Implemented | Dashboard (`DashboardController`) | Identical content for both roles, no role filtering. See `docs/pages-documentation/dashboard-design.md`. |
| Generate Financial Reports | Produce structured financial reports (currently: Financial Ledgers) filterable by year/month. | Administrator | Critical | ✅ Implemented | Report Generator (`ReportController`, `FinancialLedgerReportBuilder`) | Financial Ledgers report is live. Additional report types (e.g., inventory valuation, donor giving summaries) are not yet built. |
| Export PDF Files | Export any generated report as a downloadable PDF document. | Administrator | Medium | ✅ Implemented | Report Generator | `barryvdh/laravel-dompdf` is installed; all 7 report tabs export both PDF and CSV. See `docs/pages-documentation/report-generator-design.md`. |

---

## Staff

### 1. Session Management

| Feature Name | Description | User Role | Priority | Current Status | Related Module(s) | Notes |
|---|---|---|---|---|---|---|
| Log In | Authenticate with email and password to access the system. | Staff | Critical | ✅ Implemented | Authentication (`AuthenticatedSessionController`) | Same shared login flow as Administrator; access scope is enforced by role middleware/policies. |
| Log Out | Terminate the active session securely. | Staff | Critical | ✅ Implemented | Authentication (`AuthenticatedSessionController`) | Shared logout route. |

### 2. Operations & Cash Bookkeeping Entry

| Feature Name | Description | User Role | Priority | Current Status | Related Module(s) | Notes |
|---|---|---|---|---|---|---|
| Search Donor Database | Search existing donor records by name or other identifying details. | Staff | High | ✅ Implemented | Donor Management (`DonorController`) | Search bar component wired to donor index query. |
| View Donor Profiles | View a donor's full profile, including contribution history. | Staff | High | ✅ Implemented | Donor Management (`DonorController::show`) | Includes a donor history summary component. |
| Record Cash Receipts | Log an incoming cash donation against a donor, with verification workflow. | Staff | Critical | ✅ Implemented | Donation Portal (`DonationPortalController`, `Contribution`) | Staff records (`store`) and can edit their own pending records (`update`); verification/rejection/void are Admin-only with maker-checker enforced (recorder cannot review their own record). The legacy Role Workflows cash-entry form has been removed. See `docs/pages-documentation/donation-portal-design.md` for the full workflow and known gaps (e.g. rejection has no required reason field). |
| Record Cash Disbursements | Submit an outgoing cash disbursement request (e.g., aid payout, operational expense). | Staff | High | ✅ Implemented | Cash Bookkeeping (`DisbursementController`, `CashDisbursement`) | `/disbursements` records amount, purpose, recipient, requested date, and notes with `pending` status. Admin approval/rejection precedes outgoing bank reconciliation. |

### 3. Warehouse & Distribution Execution

| Feature Name | Description | User Role | Priority | Current Status | Related Module(s) | Notes |
|---|---|---|---|---|---|---|
| Process Stock-In | Record incoming in-kind donations into inventory. | Staff | Critical | ✅ Implemented | Inventory Management (`InventoryStockAdjustmentController`, `movement_types.stock_in`) | Implemented via the stock adjustment endpoint with `stock_in` movement type. |
| Process Stock-Out | Record outgoing inventory for distribution to beneficiaries. | Staff | Critical | ✅ Implemented | Inventory Management (`InventoryStockAdjustmentController`, `movement_types.stock_out`) | Implemented via the same stock adjustment endpoint with `stock_out` movement type and a `distribution` adjustment reason. |
| Monitor Live Stock | View real-time stock levels, low-stock/critical-stock alerts, and expiring-item warnings. | Staff | High | ✅ Implemented | Inventory Management (`InventoryAlertQuery`, stock status config) | Stock status thresholds (adequate/low/critical/out-of-stock/expired) are config-driven. |

### 4. Basic Reporting & Bookkeeping View

| Feature Name | Description | User Role | Priority | Current Status | Related Module(s) | Notes |
|---|---|---|---|---|---|---|
| View Cash Ledger Logs | View recorded cash transactions and financial ledger entries (read-only). | Staff | Medium | ✅ Implemented | Report Generator / Bank Reconciliation | Available through the Financial Ledgers report view and bank ledger entry listings. |
| View Inventory Logs | View the history of stock movements for an inventory item. | Staff | Medium | ✅ Implemented | Inventory Management (`InventoryStockMovement`) | Displayed on the inventory item detail page. |
| Download PDF Reports | Download any viewable report as a PDF file. | Staff | Medium | ✅ Implemented | Report Generator | Same PDF export capability listed under Administrator → Export PDF Files; available on every tab Staff can see. |

---

## Functional Requirement Summary Table

| # | Feature | Role | Priority | Status |
|---|---|---|---|---|
| A1 | Log In | Administrator | Critical | ✅ |
| A2 | Log Out | Administrator | Critical | ✅ |
| A3 | Manage Staff Accounts | Administrator | High | ✅ |
| A4 | Audit System Logs | Administrator | High | ✅ |
| A5 | Manage Donor Records | Administrator | Critical | ✅ |
| A6 | Configure Item Categories | Administrator | Medium | ✅ |
| A7 | Approve Fund Disbursements | Administrator | High | ✅ |
| A8 | Reconcile Cash Ledger | Administrator & Staff | Critical | ✅ |
| A9 | Void Cash Transactions | Administrator | High | ✅ |
| A10 | Access Main Dashboard | Administrator & Staff | High | ✅ |
| A11 | Generate Financial Reports | Administrator | Critical | ✅ |
| A12 | Export PDF Files | Administrator | Medium | ✅ |
| S1 | Log In | Staff | Critical | ✅ |
| S2 | Log Out | Staff | Critical | ✅ |
| S3 | Search Donor Database | Staff | High | ✅ |
| S4 | View Donor Profiles | Staff | High | ✅ |
| S5 | Record Cash Receipts | Staff | Critical | ✅ |
| S6 | Record Cash Disbursements | Staff | High | ✅ |
| S7 | Process Stock-In | Staff | Critical | ✅ |
| S8 | Process Stock-Out | Staff | Critical | ✅ |
| S9 | Monitor Live Stock | Staff | High | ✅ |
| S10 | View Cash Ledger Logs | Staff | Medium | ✅ |
| S11 | View Inventory Logs | Staff | Medium | ✅ |
| S12 | Download PDF Reports | Staff | Medium | ✅ |

**Totals:** 24 requirements — 24 ✅ Implemented, 0 🟡 Partially Implemented, 0 ⏳ Planned.

---

## Administrator Feature Matrix

| Module | Implemented | Partially Implemented | Planned |
|---|---|---|---|
| System & Account Control | Log In, Log Out, Audit System Logs | Manage Staff Accounts | — |
| Master Data & Cash Bookkeeping Management | Manage Donor Records, Reconcile Cash Ledger, Configure Item Categories, Approve Fund Disbursements, Void Cash Transactions | — | — |
| Intelligence & Reporting | Access Main Dashboard, Generate Financial Reports, Export PDF Files | — | — |

## Staff Feature Matrix

| Module | Implemented | Partially Implemented | Planned |
|---|---|---|---|
| Session Management | Log In, Log Out | — | — |
| Operations & Cash Bookkeeping Entry | Search Donor Database, View Donor Profiles, Record Cash Receipts, Record Cash Disbursements | — | — |
| Warehouse & Distribution Execution | Process Stock-In, Process Stock-Out, Monitor Live Stock | — | — |
| Basic Reporting & Bookkeeping View | View Cash Ledger Logs, View Inventory Logs, Download PDF Reports | — | — |

---

## Module Dependency Diagram

```mermaid
graph TD
    Auth[Authentication<br/>Log In / Log Out]
    Security[System Security & Audit Logs]
    Dashboard[Main Dashboard]
    Donor[Donor Management]
    Donation[Donation Portal<br/>Cash & In-Kind Receipts]
    Inventory[Inventory Management<br/>Stock-In / Stock-Out]
    BankRecon[Bank Reconciliation]
    Reports[Report Generator<br/>CSV / PDF Export]
    Disbursement[Fund Disbursement<br/>Request, Approve, Reject & Void]

    Auth --> Dashboard
    Auth --> Security
    Auth --> Donor
    Auth --> Donation
    Auth --> Inventory

    Donor --> Donation
    Donation --> BankRecon
    Donation --> Reports
    Inventory --> Reports
    BankRecon --> Reports

    Donation -.-> Disbursement
    Disbursement -.-> Reports

    Security -.-> Auth

```

---

## Recommended Implementation Order

1. **Foundation (done):** Authentication, role-based access, main dashboard.
2. **Core records (done):** Donor management, donation portal (cash & in-kind receipts with verification).
3. **Warehouse operations (done):** Inventory item management, stock-in/stock-out adjustments, live stock monitoring.
4. **Cash oversight (done):** Fund disbursement request/approval/void workflow, incoming and outgoing bank reconciliation, reconciliation history/details, Staff dashboard action items, and financial ledger reporting (CSV export).
5. **Administrative account control (done):** Admin-managed Staff account creation, editing, deactivation, workspace membership, and temporary-password changes. Admin creation is outside this workflow.
6. **Cash bookkeeping completeness (done):** Disbursement request, approval/rejection, void/reversal, outgoing bank matching, discrepancy handling, and final reconciliation are implemented (Julius).
7. **Reporting completeness:** PDF and CSV export are implemented for the supported report tabs, with Staff limited to authorized tabs.
8. **Master data configurability (done):** Admin UI for managing item categories/units instead of static config.

---

## Future Enhancements

- Admin-managed staff account lifecycle (create, edit, deactivate, role/permission assignment).
- Controlled correction/reversal process for already finalized reconciliations.
- Additional report types (e.g., donor giving summaries, inventory valuation, distribution impact reports).
- Actual two-factor authentication with an OTP challenge and recovery flow.
- Automatic, traceable transfer from in-kind donation items into inventory stock.
- Login/logout audit events.
- Notification system for low-stock alerts and pending approvals.

---

## Acceptance Criteria

**System & Account Control**
- Given valid credentials, a user can log in and is routed to the dashboard appropriate to their role.
- Given an active session, a user can log out and is immediately denied access to protected routes.
- Given an Administrator, they can view and manage Staff accounts within the active workspace, subject to role restrictions.
- Given a covered business or account-management action, an audit log entry is created with actor, action, and timestamp. Authentication events are outside the current audit coverage.

**Master Data & Cash Bookkeeping Management**
- Given a donor's details, an Administrator can create and later update the donor record.
- Given a bank statement entry, an Administrator can match it to a recorded contribution and mark it reconciled.
- Given a disbursement request, an Administrator can approve or reject it before it becomes eligible for outgoing reconciliation.
- Given an approved disbursement or eligible pending contribution, an Administrator can void it with a reason without deleting the underlying record.

**Intelligence & Reporting**
- Given a selected month/year, the system generates a Financial Ledgers report showing all matching transactions.
- Given a generated report, a user can export it as CSV.
- Given a generated report that the user is authorized to view, they can export/download it as PDF.

**Operations & Warehouse Execution**
- Given a donor search term, Staff can find matching donor records.
- Given a valid cash donation, Staff can record it and it appears pending verification.
- Given incoming in-kind goods, Staff can record inventory intake separately from the donation receipt. Logging an in-kind donation alone does not automatically increase stock.
- Given outgoing goods for distribution, Staff can record a stock-out movement that decreases item quantity and cannot exceed available stock.
- Given current stock levels, Staff can view items flagged as low, critical, out-of-stock, or expiring soon.

---

## Defense Checklist

- [ ] Confirm the *Current Status* column above still matches the deployed codebase (re-run through routes/controllers if time has passed since last review).
- [ ] Prepare a live demo path: Log in → Dashboard → Record a donation → Verify it → Stock-in/stock-out an item → Reconcile a ledger entry → Generate a Financial Ledgers report → Export CSV.
- [ ] Be ready to explain the two implementation roles (`admin`, `staff`) and how they map to the Administrator/Staff terminology used in this document.
- [ ] Be ready to explain the supported report tabs, role-based report visibility, and remaining test-coverage limitations.
- [ ] Be ready to explain the known gaps in Manage Staff Accounts: no role-reassignment UI, no per-user security-permission assignment UI, and the two-factor-enforcement admin view is broken (see `docs/pages-documentation/authentication-design.md`).
- [ ] Explain current limitations accurately: password login has no OTP challenge; in-kind donation recording and inventory intake are separate operations; login/logout are not included in audit events.
- [ ] Demonstrate implemented Staff account management and supported PDF exports rather than describing them as planned.
- [ ] Verify test coverage referenced in `tests/Feature/` (Bank Reconciliation, Donation Management, Inventory Management, Financial Ledger Report Builder, Report Generator, System Security Administration, Registration) passes before the defense.
- [ ] Have this document available as the panel's reference for scope. Do not claim features beyond what is marked ✅ Implemented.
