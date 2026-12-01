# Authentication Module Design

## Purpose and Scope

This document describes the Authentication module **as actually implemented** in the current codebase — login, logout, session management, forced password changes, Staff account activation/deactivation, workspace authorization, security validation, and error handling. It replaces an earlier version of this file that was a pre-implementation design spec (it said so explicitly: "This specification does not implement application code... describes the design that should be approved before code generation begins"). That spec predates several real changes — public registration was ultimately never wired to a route, session storage ended up file-based rather than database-based, no forgot-password flow was built, and the whole system grew a workspace (multi-tenancy) layer the old spec never anticipated. Everything below is sourced from the current code.

**Role model today**: exactly two roles, `admin` and `staff`. This is the result of a completed migration history: the system originally had three roles (Administrator/Secretary/Treasurer); Secretary and Treasurer were consolidated into `staff`; a `super_admin` role and an `is_super_admin` user flag were briefly introduced and then fully reverted (all `super_admin` users converted back to `admin`, the role deleted, the column dropped); and a short-lived `staff_1`/`staff_2` sub-role split was added and then collapsed back into plain `staff`. The database holds only `admin` and `staff` today.

## FR-AUTH Requirements Traceability

The project's SRS defines seven authentication requirements, FR-AUTH-01 through FR-AUTH-07. No `.md` file in the repository states them — they exist only in plain-text backups of the SRS (`docs/backup/BDMS-SRS-v1.1.pre-appendix-c.20261112-0809.txt` and an identical `...pre-review-fix...` copy) and the `.docx` originals. They are reproduced verbatim here, each mapped to its current implementation status.

| ID | Requirement (verbatim from the SRS) | Status | Evidence |
|---|---|---|---|
| FR-AUTH-01 | The system shall authenticate users before granting access to protected staff and Admin modules. | ✅ Implemented | Every protected route sits behind the `auth` middleware plus the `role:admin,staff` group; unauthenticated requests redirect to `/login`. |
| FR-AUTH-02 | Admin shall create, edit, activate, deactivate, and assign Staff accounts without deleting existing user records. | 🟡 Partially Implemented | Create/edit/activate/deactivate all exist (`StaffAccountController`, `CreateStaffAccount`, `UpdateStaffAccount`, `ToggleStaffAccountStatus`). No account is ever deleted (no delete route exists). However, "assign" is limited: the Staff Account Management form hardcodes the role to `staff` — there is no way to reassign/promote an existing account's role through any UI. |
| FR-AUTH-03 | The system shall enforce Staff permissions for donor records, cash and in-kind contributions, inventory, Fund Requests, Bank Reconciliation, and authorized reports in both the UI and backend authorization checks. | ✅ Implemented | Confirmed via dedicated Policy classes per module (e.g. `CashDisbursementPolicy`, `BankReconciliationPolicy`, `ContributionPolicy`) that gate both the Blade `@can` checks and the underlying `Gate::authorize()`/FormRequest `authorize()` calls — see `docs/pages-documentation/fund-request-design.md` and `docs/pages-documentation/bank-reconciliation-design.md` for the per-module detail. |
| FR-AUTH-04 | The system shall reserve staff-account management and restricted approval or review decisions for Admin while Staff prepares and records operational and financial transactions. | ✅ Implemented | `/system-security*` routes require `role:admin`; approval/review actions across modules (Fund Request approval, Bank Reconciliation period approval/discrepancy review) are Admin-only, documented in their respective design docs. |
| FR-AUTH-05 | The system shall enforce workspace and role authorization on protected requests, not only by hiding navigation controls. | ✅ Implemented | `WorkspaceAuthorizer`, `RequireActiveWorkspace`, and `EnsureWorkspaceRouteModels` enforce this server-side on every request — confirmed independently of navigation, since e.g. the Workspace Management page has no sidebar link at all but is still properly role-gated at the route level. |
| FR-AUTH-06 | The system shall prevent a user from approving or verifying a transaction they created. | ✅ Implemented | The maker-checker pattern recurs across modules: a Fund Request approver/rejector cannot be its requester (`ApproveDisbursement`/`RejectDisbursement`); a Bank Reconciliation period approver/rejector cannot be its preparer (`ReconciliationApprovalService`). |
| FR-AUTH-07 | The system shall allow an authenticated user to log out and invalidate the active session. | ✅ Implemented | `AuthenticatedSessionController::destroy()` calls `Auth::guard('web')->logout()`, invalidates the session, and regenerates the CSRF token. |

## Architecture

- Controllers: `App\Http\Controllers\Auth\AuthenticatedSessionController` (login/logout), `App\Http\Controllers\Auth\ChangePasswordController` (forced/self-service password change), `App\Http\Controllers\StaffAccountController` (create/edit/activate/deactivate Staff accounts), `App\Http\Controllers\SystemSecurityController` (Staff Account Management page + audit trail), `App\Http\Controllers\WorkspaceManagementController` (create a new Workspace + its Admin).
- **Dead code, present but unreachable**: `App\Http\Controllers\Auth\RegisteredUserController` and `App\Http\Controllers\AuthController` exist with real logic (and `App\Http\Requests\Auth\RegisterRequest` has full validation rules), but no `/register` route exists anywhere in `routes/web.php`, and there is no `resources/views/auth/register.blade.php` view either — public self-registration cannot be reached through the application.
- Form Requests: `App\Http\Requests\Auth\LoginRequest`, `ChangePasswordRequest`; `App\Http\Requests\SystemSecurity\CreateStaffAccountRequest`, `UpdateStaffAccountRequest`, `DeactivateStaffAccountRequest`; `App\Http\Requests\Workspace\CreateWorkspaceRequest`.
- Services: `App\Services\SystemSecurity\{CreateStaffAccount,UpdateStaffAccount,DeactivateStaffAccount,ToggleStaffAccountStatus}`, `App\Services\Workspaces\CreateWorkspaceWithAdmin`.
- Workspace authorization: `App\Support\Workspaces\{WorkspaceContext,WorkspaceAuthorizer,WorkspaceValidationRules}`.
- Models: `App\Models\{User,Role,Workspace,WorkspaceMembership,SecurityPermission,SecurityActivityEvent}`.
- Views: `resources/views/auth/{login,change-password}.blade.php`, `resources/views/staff-account-management.blade.php` (the live Staff Account Management page), `resources/views/workspaces/index.blade.php`.
- **Dead/orphaned view**: `resources/views/system-security.blade.php` exists but is never rendered — `SystemSecurityController::index()` actually renders `staff-account-management`, not this view. If it were ever rendered, it would error: it references an undefined `$permissions` variable that `SystemSecurityDashboardQuery::get()` doesn't provide.

## Routes

| Method | URI | Route name | Middleware | Action |
|---|---|---|---|---|
| GET | `/login` | `login` | `guest` | Show the login form |
| POST | `/login` | `login.store` | `guest` | Authenticate |
| POST | `/logout` | `logout` | `auth` | Log out, invalidate session |
| GET | `/password/change` | `password.change` | `auth` | Show the (forced or voluntary) password-change form |
| POST | `/password/change` | `password.change.store` | `auth` | Save the new password |
| GET | `/system-security` | `system-security.index` | `auth, role:admin, workspace*` | Staff Account Management page |
| POST | `/system-security/users` | `system-security.users.store` | same, `role:admin` | Create a Staff account |
| PATCH | `/system-security/users/{user}` | `system-security.users.update` | same | Edit a Staff account |
| PATCH | `/system-security/users/{user}/status` | `system-security.users.toggle-status` | same | Activate/deactivate a Staff account (the button the live UI actually uses) |
| PATCH | `/system-security/users/{user}/deactivate` | `system-security.users.deactivate` | same | A separate deactivate-only endpoint — wired, but no button in the live UI points to it |
| GET | `/workspaces` | (Workspace Management index) | `auth, role:admin` | List/create Workspaces — no sidebar link; reachable only by typing the URL |
| POST | `/workspaces` | (store) | `auth, role:admin` | Create a new Workspace and its Admin account in one step |

`*workspace` here means the shared `workspace`/`workspace.required`/`workspace.models` middleware stack described below.

Not present: any `/register`, `/forgot-password`, or `/reset-password` route.

## Database Design

- **`users`**: `id, first_name, last_name, name, email` (unique), `email_verified_at` (column exists, never written to or checked — see Known Gaps), `password` (bcrypt via the `hashed` cast), `must_change_password` (boolean, default `false`), `status` (string, default `active`), `last_login_at`, `role_id` (FK → `roles.id`), `remember_token`, timestamps. Two columns that existed historically were later dropped: a legacy `role` string column, and `is_super_admin` (removed along with the `super_admin` role).
- **`roles`**: `id, name` (unique), `display_name`, `description`, timestamps. Two rows exist today: `admin`, `staff`.
- **`workspaces`**: `id, name, slug` (unique), `status`, timestamps.
- **`workspace_memberships`**: `id, workspace_id, user_id, role_id, status, created_by`, unique on `(workspace_id, user_id)` — this is how a user is linked to a workspace.
- **`security_permissions`** / **`security_permission_user`**: a granular permission system (11 keys, e.g. `submit_fund_requests`, `view_reports_reconciliation`) that can narrow what an individual Staff account can do beyond the base role. See Known Gaps — there's no UI to actually assign these.
- **`user_security_profiles`**: holds two-factor-enforcement flags for a half-built, currently-broken 2FA feature (see Known Gaps).
- **`sessions`**: exists and is schema-complete (`id, user_id, ip_address, user_agent, payload, last_activity`), but the project's `.env` sets `SESSION_DRIVER=file`, so sessions are actually stored as files under `storage/framework/sessions`, not in this table.
- **`password_reset_tokens`**: exists (part of Laravel's default scaffolding) but is never written to or read — there is no forgot-password flow built on it.

## Middleware Reference

| Alias | Class | What it actually does |
|---|---|---|
| *(none — applied globally to every `web` request)* | `EnsureAccountIsActive` | Compares the logged-in user's `status` to the configured active value on every request; if it no longer matches (the account was deactivated mid-session), force-logs-out, invalidates the session, and shows "This account has been deactivated." |
| `auth` | *(Laravel built-in)* | Requires an authenticated session; redirects to `login` otherwise. |
| `guest` | *(Laravel built-in)* | Requires the opposite — only unauthenticated visitors may reach the route (used on the login page itself). |
| `role` | `EnsureRole` | Takes one or more role names as parameters (e.g. `role:admin`); redirects to `login` if unauthenticated, or `abort(403, 'Access denied.')` if authenticated but the wrong role. |
| `password.change` | `EnsurePasswordChanged` | Redirects to `password.change` if the user's `must_change_password` flag is true. (The password-change routes themselves sit behind only `auth`, not this middleware, to avoid a redirect loop.) |
| `workspace` | `ResolveActiveWorkspace` | Resolves which workspace the current request operates in. Admin: auto-picks their latest active membership, or falls back to *any* active workspace system-wide if they have none — Admins are not truly workspace-isolated. Staff: validates the workspace stored in session against `WorkspaceAuthorizer::canAccess()`, 403ing if it's no longer valid, otherwise falling back to their latest active membership. |
| `workspace.required` | `RequireActiveWorkspace` | Aborts 403 if no workspace was resolved. |
| `workspace.models` | `EnsureWorkspaceRouteModels` | For every route-bound Eloquent model that carries a `workspace_id`, 404s if it doesn't match the active workspace. |

## Data Flow / Workflows

**Login**: user submits email + password (+ optional "remember me") → `LoginRequest::authenticate()` first checks a rate limit (5 attempts per `email|ip` combination; exceeding it throws a lockout error with a wait time) → `Auth::attempt()` → on success, the session is regenerated, `active_workspace_id` is cleared from session, `last_login_at` is stamped, an active workspace is auto-resolved, and the user is redirected to the dashboard (or wherever they originally tried to go). A second check after successful authentication compares the account's `status` to the configured active value; if it no longer matches, the user is logged back out immediately.

**Logout**: `Auth::guard('web')->logout()`, session invalidated, CSRF token regenerated, redirect to `login`.

**Forced password change**: triggered whenever `must_change_password` is `true` — set automatically whenever an Admin creates a new Staff account, or whenever a new Workspace (and its Admin) is created. The `password.change` middleware intercepts every request until the user submits a new password (current password, new password, confirmation); on success, `must_change_password` is cleared.

**Workspace resolution**: happens automatically on every request via the `workspace` middleware — there is no workspace-switcher UI. A user belonging to more than one workspace is always placed into their most recently created membership; there's no way to pick a different one through the interface.

**Staff account creation** (`/system-security`, Admin only): Admin fills in first/last name, email, and an initial password (role is fixed to `staff`) → the new account is created with `must_change_password = true` and `status = active`, and a `workspace_memberships` row links them to the Admin's *current* workspace only → a `staff_account_created` audit event is recorded.

**Account activation/deactivation**: an Admin toggles a Staff account's status from the Staff Account Management page. The live button calls the "toggle status" endpoint, which flips `status` between `active` and `deactivated` (and keeps the matching `workspace_memberships.status` in sync) and is fully reversible. A second, deactivate-only endpoint/service exists in the backend and is one-directional, but no button in the current UI calls it — it's effectively dead from a user's perspective. Either way, deactivating the **last remaining active Admin account** is blocked with a validation error. A target account must itself have the `staff` role — this mechanism cannot be used to deactivate another Admin.

**Creating a new Admin**: only possible indirectly, via Workspace Management (`/workspaces`, no sidebar link — direct URL only). Submitting that form creates a brand-new Workspace *and* a brand-new Admin account bound to it in one step; any existing Admin can do this.

## Permission Model

| Action | Who | Notes |
|---|---|---|
| Log in / log out | Anyone with valid credentials | — |
| Change your own password | Any authenticated user | — |
| View the Staff Account Management page | **Admin only** | Enforced at the route level (`role:admin`) |
| Create / edit a Staff account | **Admin only** | New accounts are always created as `staff` — there's no option to create another Admin here |
| Activate / deactivate a Staff account | **Admin only** | Target must already be `staff`; cannot be used on Admin accounts; cannot deactivate the last active Admin |
| Reassign an existing account's role (promote/demote) | **Nobody** | No UI path exists at all |
| Create a new Workspace + its Admin | **Admin only**, via `/workspaces` | No navigation entry point — direct URL only |
| Delete a user account | **Nobody** | No delete route exists for any user |

## Security Validation

- **CSRF**: standard Laravel protection, unmodified — every form includes `@csrf`.
- **Password hashing**: bcrypt via Laravel's `hashed` Eloquent cast (default framework configuration).
- **Password length rules**: a 12-character minimum applies on the change-password form, Staff-account-creation form, and new-Workspace-Admin form. The stricter rule (mixed case + numbers + symbols + "not a known compromised password") exists only in the dead `RegisterRequest` — it never actually runs, since the registration route doesn't exist.
- **Rate limiting**: only on login (5 attempts per email+IP, cache-based, not persisted to the database). Password change, Staff-account creation/editing, and Workspace creation have no rate limiting at all.
- **No custom security-header middleware** (no CSP, X-Frame-Options, etc.) — relies entirely on Laravel/browser defaults.

## Error Handling

- **Wrong password, unknown email, or a deactivated account at login time** all produce the exact same generic message: "The provided credentials are incorrect." This is deliberate — it avoids revealing whether an email exists or whether an account has been deactivated.
- **A session that gets deactivated while the user is still logged in** is the one place a distinct message does appear: "This account has been deactivated," shown the moment `EnsureAccountIsActive` catches the mismatch on the next request (or returned as a 401 JSON response for AJAX requests).
- **Wrong role for a route**: a plain `abort(403, 'Access denied.')`, rendered with Laravel's default error page — there is no custom 403 view in this project.
- **Expired session / CSRF mismatch (419)**: Laravel's framework default — no custom handling.
- **No persistent account lockout** beyond the login rate limiter — there's no "locked" status separate from "deactivated."

## UI Page Walkthrough

### Login (`/login`)
Fields: Email, Password, a "Remember me" checkbox. Shows a success banner after certain redirects (e.g. after logging out) and a generic error banner on failure. One button: **Sign In**.

### Change Password (`/password/change`)
Appears automatically (you're redirected here) whenever your account still has `must_change_password` set — typically right after an Admin creates your account, or after a new Workspace's Admin account is created. Fields: current/temporary password, new password, confirm new password. One button: **Save New Password** — on success you're sent to the dashboard and the forced flag is cleared.

### Staff Account Management (`/system-security`, Admin only)
- A search/filter bar (free-text search, role filter, status filter).
- **"Create Staff Account"** button — opens a dialog with First name, Last name, Email, a Role dropdown that only ever offers "Staff," and an initial password + confirmation.
- A table of every Admin and Staff account in the workspace, with a per-row **Actions** menu:
  - **View** — always available; opens a read-only summary (name, email, role, status, last login).
  - **Edit** and **Deactivate/Reactivate** — only appear on rows for **Staff** accounts. Every Admin row, including your own, never shows these actions here at all.
- A **Security Activity Trail** section below the table — a paginated, filterable log of account/security-related actions in the current workspace.

### Workspace Management (`/workspaces`, Admin only, no sidebar link)
A simple form to create a new Workspace together with its first Admin account (name/slug for the workspace; name/email/password for the new Admin). There's no navigation entry point to this page in the app — you have to know the URL.

## Known Gaps and Incomplete Functionality

These are confirmed by reading the code, not speculation:

1. **No forgot-password / email-based reset flow exists.** The `password_reset_tokens` table and Laravel's password-broker configuration are both present but completely unused — no routes, no controller, nothing sends a reset email.
2. **An Admin cannot reset an existing Staff member's password.** The Edit-Staff-account form has no password field at all. Combined with gap 1, if a Staff member forgets their password, there is currently no supported recovery path through the application.
3. **Email verification is not implemented.** The `User` model's `MustVerifyEmail` contract is explicitly commented out in the source; `email_verified_at` is never set or checked anywhere.
4. **Login, logout, and account-creation events are not written to the audit log.** The Security Activity Trail only records business/account-management actions (e.g. `staff_account_created`, `staff_account_deactivated`) — sign-in and sign-out are invisible to that log.
5. **Two-factor authentication is half-built and currently broken.** Database fields and a toggle service exist, but the only view that would render the feature references a variable that's never actually supplied — it would error if it were ever reached.
6. **There's no way to assign or revoke the granular `SecurityPermission` rows** that two policies elsewhere in the app already check (Fund Request creation eligibility, and which report tabs a Staff account can see) — they can currently only be set by seeding or direct database access.
7. **No role-reassignment/promotion path exists.** An account is `staff` or `admin` forever once created; the only way to get a new Admin is to create an entirely new Workspace.
8. **Public self-registration is unreachable but not fully removed.** The controller, form request, and validation logic for it still exist in the codebase; only the route and the view are missing.
9. **No workspace-switcher UI, and Admins are not truly workspace-isolated** — an Admin with no membership in any workspace still gets auto-scoped into the first active one found system-wide.
10. **A dedicated "deactivate" endpoint exists but is orphaned from the UI** — the live Staff Account Management page only ever calls the reversible "toggle status" action instead.

## Testing Strategy

- `tests/Feature/Auth/LoginTest.php`, `SeededAccountLoginTest.php`, `RegistrationTest.php`
- `tests/Feature/SystemSecurityAdministrationTest.php`, `SystemSecurityStaffAccountTest.php`
- `tests/Feature/WorkspaceAuthorizationQueryTest.php`, `WorkspaceLoginContextTest.php`

## Files

- `app/Http/Controllers/Auth/{AuthenticatedSessionController,ChangePasswordController}.php`
- `app/Http/Controllers/{StaffAccountController,SystemSecurityController,WorkspaceManagementController}.php`
- `app/Http/Requests/Auth/{LoginRequest,ChangePasswordRequest}.php`
- `app/Http/Requests/SystemSecurity/*`
- `app/Http/Middleware/{EnsureAccountIsActive,EnsureRole,EnsurePasswordChanged,ResolveActiveWorkspace,RequireActiveWorkspace,EnsureWorkspaceRouteModels}.php`
- `app/Services/SystemSecurity/*`
- `app/Services/Workspaces/CreateWorkspaceWithAdmin.php`
- `app/Support/Workspaces/{WorkspaceContext,WorkspaceAuthorizer}.php`
- `app/Models/{User,Role,Workspace,WorkspaceMembership,SecurityPermission,SecurityActivityEvent}.php`
- `config/{auth.php,auth_defaults.php,session.php,system_security.php}`
- `bootstrap/app.php`
- `routes/web.php`
- `resources/views/auth/{login,change-password}.blade.php`
- `resources/views/staff-account-management.blade.php`
- `resources/views/workspaces/index.blade.php`
