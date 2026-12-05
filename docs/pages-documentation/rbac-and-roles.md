# Roles, RBAC, and Workspace Access

## Scope and evidence

This document describes the authorization implementation currently in the codebase. It is based on the authentication defaults, `User` and `Role` models, route middleware, policies, workspace authorization services, controllers, Blade views, and report access classes. The application has two runtime roles only: `admin` and `staff`.

The application uses both role checks and named security permissions. A role is not inferred from a display label: users are related to `roles` through `users.role_id`, and workspace memberships also retain a role reference.

## Roles

| Role | Responsibilities implemented in code |
|---|---|
| **Admin** (`admin`) | Administers the system, Staff accounts, active workspaces, restricted approvals/reviews, security settings, and administrative reports. Admin can access any active workspace. |
| **Staff** (`staff`) | Performs donor, donation, inventory, operational cash, Fund Request preparation, and bank-reconciliation preparation work in an authorized active workspace. Staff cannot manage accounts or perform restricted approvals. |

There is no third application role. The Treasurer behavior used by the Fund Request workflow is implemented under `staff`; it is not a separate role.

## Authentication and common route protection

Protected application routes are grouped behind `auth`, `password.change`, `role:admin,staff`, `workspace`, `workspace.required`, and workspace-model checks. This covers the dashboard, donors, donations, inventory, Cashbook, bank reconciliation, Fund Requests, reports, and system security pages. Workspace management is separately restricted to authenticated Admin users. Logout is authenticated-only.

The relevant safeguards are:

- `EnsureRole` returns HTTP 403 when the authenticated user has no allowed role.
- `EnsureAccountIsActive` logs out deactivated accounts and invalidates the session.
- `EnsurePasswordChanged` redirects accounts with `must_change_password = true` to the password-change page.
- Login regenerates the session, clears stale workspace context, records `last_login_at`, and resolves a permitted workspace.
- Logout invalidates the session and regenerates the CSRF token.

Email verification is not enforced, and there is no live registration route. The registration request/controller code is therefore not an account-provisioning path.

## Workspace isolation

`ResolveActiveWorkspace` chooses an active membership for Admin, while Staff uses the active session workspace only when the user is an authorized member. `RequireActiveWorkspace` rejects requests without an active workspace. `EnsureWorkspaceRouteModels` prevents route-bound records from another workspace from being used.

`WorkspaceAuthorizer` permits Admin access to any active workspace and limits Staff to active memberships. Business models using the `WorkspaceScoped` trait receive an active-workspace global scope and require workspace context when creating records. Policies additionally compare a record's `workspace_id` with the active context.

The principal relationships are:

```text
users.role_id                         -> roles.id
workspace_memberships.user_id         -> users.id
workspace_memberships.workspace_id    -> workspaces.id
workspace_memberships.role_id         -> roles.id
security_permission_user.user_id      -> users.id
security_permission_user.permission_id -> security_permissions.id
```

Most operational records carry `workspace_id`. Audit events retain the actor/user reference and event metadata.

## Module, page, button, and protected-action matrix

The sidebar follows the operational workflow groups Overview, Daily Operations, Accounting & Audit, Reporting, and (Admin only) Administration. The Administration group is omitted entirely for Staff. UI visibility is supplemented by policy/controller checks; direct requests are not authorized solely by hidden navigation.

| Module or action | Admin | Staff |
|---|---|---|
| Dashboard | View | View |
| Donors: list, view, create, update, deactivate/removal workflow | Active workspace | Active workspace |
| Donations: list, create, view, update | Yes, subject to contribution state and creator rules | Yes, subject to contribution state and creator rules |
| Cash contribution verification | Yes; pending records only and not the creator | No |
| Request contribution documents | Yes | No |
| Issue donation certificate | Yes | No |
| Void pending cash contribution | Yes, when no ledger entry exists | No |
| Inventory: view, create, update, stock adjustment, audit/history | Yes | Yes |
| Inventory categories, units, subcategories: create/update/delete/reactivate | Yes | No |
| Inventory archive | Yes | No |
| Fund Requests: view/create | Yes | Yes; creation may be governed by `submit_fund_requests` when permissions are assigned |
| Fund Request edit after submission | No; policy currently denies update | No |
| Generate a Fund Request DV | Requesting Staff only; Admin cannot generate it | Staff requester only |
| View/reprint a generated DV | Admin and the requesting Staff member | Only the requesting Staff member |
| Signed-DV upload | No | Requesting Staff, pending and DV-generated eligibility |
| Fund Request approve/reject | Yes only; maker-checker applies | No |
| Fund Request payment recording | No | Staff, for approved unpaid requests |
| Fund Request void | Yes, for cancellable requests | No |
| Bank Reconciliation: view/import/create/match/reconcile | Yes | Yes |
| Reconciliation preparation, update, submit | No; Admin does not prepare periods | Staff, subject to preparer/draft rules |
| Reconciliation approve/reject/reopen and discrepancy review | Yes; preparer cannot approve | No |
| Reconciliation discrepancy resolution | No | Staff, while the period is unlocked |
| Cashbook: view, print/export, add bank adjustment | Yes | Staff; original donations and disbursements remain read-only |
| Reports | All Admin report tabs | Restricted report set and assigned report permissions |
| Staff account management | Yes | No |
| Workspace management | Yes | No |
| Security audit log | Active workspace | Active workspace |
| Security settings/permission administration | Yes | No |

The donor policy has a `delete` authorization path for both roles, but the user-facing removal workflow is deactivation and the service preserves contribution history. This policy/UI distinction is a known maintenance limitation and should not be interpreted as permission to hard-delete historical donor data.

## Report-specific RBAC

Report tabs are filtered in the Report Generator and checked again by `ReportController`/`ReportIndexRequest`, including direct URLs and export requests. Unauthorized report requests return HTTP 403.

Admin tabs are `financial`, `inventory`, `audit`, `reconciliation`, `financial-ledgers`, `in-kind-audits`, and `philanthropy-roster`. Admin receives these tabs regardless of granular report-permission rows.

Staff's baseline tabs are `financial-ledgers`, `inventory`, `reconciliation`, `in-kind-audits`, and `philanthropy-roster`. When Staff report permission rows exist, the allowed set is narrowed to the assigned domains:

| Report domain | Required permission |
|---|---|
| `financial`, `financial-ledgers` | `view_reports_donations` and/or `view_reports_disbursements` as mapped by `ReportAccess` |
| `inventory`, `in-kind-audits` | `view_reports_inventory` |
| `philanthropy-roster` | `view_reports_donations` |
| `reconciliation` | `view_reports_reconciliation` |
| `audit` | `view_reports_audit` |

The Report Generator has CSV and PDF routes for the supported tabs. See [report-generator-design.md](report-generator-design.md) for the tab/export route inventory.

## Maker-checker restrictions

Restricted decisions are separated from preparation:

- A user cannot approve their own Fund Request or reconciliation period.
- Only Admin can approve or reject Fund Requests and reconciliation periods.
- Staff prepares Fund Requests and reconciliation periods and records operational transactions.
- Cash contribution verification is blocked when the Admin is the contribution creator.
- Staff payment recording is separate from Admin approval.
- Policy checks include role, active workspace, record state, and actor identity; buttons are not the security boundary.

## Security permissions and limitations

`SystemSecuritySeeder` upserts the configured permission catalog and syncs configured role permissions without detaching existing user permissions. The configured catalog includes account management, audit access, in-kind registration, stock adjustment, cash credits, report domains, and Fund Request submission. Default role mappings give Admin account/audit permissions and Staff operational, audit, cash-credit, and Fund Request-submission permissions.

Current limitations found in code:

- Admin can access any active workspace; Staff requires an active membership.
- Email verification is not required by middleware.
- There is no live registration route.
- Granular per-user permission assignment UI is limited; role and policy checks remain the primary boundary.
- Some legacy/dead views and registration code exist beside the active route set.
- The donor delete policy is broader than the deactivation-oriented UI/service behavior.

## SRS traceability

The implementation supports the authentication requirements as follows:

| Requirement | Implementation evidence |
|---|---|
| FR-AUTH-01 | Auth, password-change, role, active-account, and active-workspace middleware protect Staff/Admin modules. |
| FR-AUTH-02 | Admin-only Staff account service creates/updates/deactivates/reactivates records and creates memberships; it does not delete existing users. |
| FR-AUTH-03 | Policies, `ReportAccess`, controller checks, and workspace scoping enforce Staff operational permissions in UI and backend. |
| FR-AUTH-04 | Admin-only account management and restricted approvals; Staff handles preparation/operational recording. |
| FR-AUTH-05 | Workspace authorizer, model scopes, route-model checks, policies, and controller checks protect direct requests. |
| FR-AUTH-06 | Approval/verification policies reject self-created transactions. |
| FR-AUTH-07 | Logout invalidates the session and regenerates CSRF state; protected routes require a new authenticated session. |

These are code-level mappings, not a claim that every path has complete automated or live-browser coverage. Deployment verification should run the focused authorization tests and direct-request checks.
