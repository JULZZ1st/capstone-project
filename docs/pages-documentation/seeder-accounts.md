# Seeder Accounts and Safe Database Seeding

## Scope

This page documents the seeders currently present in the repository. It intentionally omits literal passwords, email secrets, and other credentials. Exact demo credentials should be obtained only from secured test/deployment configuration or the source under controlled access.

## Default seeder chain

`DatabaseSeeder` runs these seeders, in order:

1. `PSGCSeeder`
2. `RoleSeeder`
3. `DemoAccountSeeder`
4. `SystemSecuritySeeder`

The order establishes reference geography, roles, the demo workspace/accounts, and the permission catalog/mappings.

## Roles and account relationships

`RoleSeeder` uses `updateOrCreate()` for the two roles defined in `config/auth_defaults.php`: `admin` and `staff`. Staff combines the operational Treasurer and Bookkeeper responsibilities.

Users reference a role through `users.role_id`. Workspace access is a separate many-to-many relationship through `workspace_memberships`, which references the user, workspace, and membership role. User-level security permissions are held through `security_permission_user` and reference `security_permissions`.

## Default demo accounts

`DemoAccountSeeder` runs inside a database transaction. It finds the first active workspace or creates the demo workspace (`Barangay Workspace`, slug `barangay`, active). It then `updateOrCreate()`s one Admin demo account and one Staff demo account, and creates or updates their active workspace memberships.

The exact account identifiers and initial password literals are deliberately not repeated here. The seeded demo accounts explicitly set `must_change_password = false`; they are therefore ready for controlled demo/test use and do not force a first-login password change.

The default demo setup has no Secretary or Treasurer account labels. Operational responsibilities are handled by the single application `staff` role; Treasurer certification remains a workflow action, not a separate role.

`UserSeeder` is separate and is not called by the default `DatabaseSeeder` chain. It creates/updates a personal Admin account from values in source when explicitly invoked. Treat it as a controlled development/test seeder and do not run it against production without reviewing its source and configuration.

## Permission seeding

`SystemSecuritySeeder`:

- Upserts the permission catalog from `config/system_security.php`.
- Syncs configured role permissions to users without detaching existing permissions.
- Adds `admin_authenticated` audit events for Admin users through `firstOrCreate()`.

Configured permission keys include account-management and audit access, operational in-kind/stock/cash permissions, report domains, and `submit_fund_requests`. Default mappings give Admin account/audit permissions and Staff operational, audit, cash-credit, and Fund Request-submission permissions.

Because permission synchronization does not detach existing permissions, rerunning the seeder does not remove a permission that was previously assigned manually. Review the resulting permission rows when changing security configuration.

## Other fixture seeders

The following are not part of the default `DatabaseSeeder` chain:

- `E2eUserSeeder`
- `E2eWorkspaceSeeder`
- `E2eReconciliationFixtureSeeder`
- `BankReconciliationIncomingFixtureSeeder`
- `BankReconciliationOutgoingFixtureSeeder`
- `November2026BankReconciliationDemoSeeder`
- `PaidFundRequestReconciliationDemoSeeder`
- `SampleBarangayDataSeeder`

They create or update test/demo users, workspaces, donations, inventory, disbursements, or reconciliation fixtures. Use them only in an isolated test/demo database after reviewing the specific source; they are not production-safe data initialization.

## Safe execution

For a disposable or backed-up environment, the normal chain is:

```bash
php artisan db:seed
```

Individual seeders can be run deliberately when their prerequisites are already present:

```bash
php artisan db:seed --class=RoleSeeder
php artisan db:seed --class=DemoAccountSeeder
php artisan db:seed --class=SystemSecuritySeeder
```

Before running a seeder:

1. Confirm the application is pointed at the intended database and workspace.
2. Back up any non-disposable database.
3. Read the seeder source, especially any fixture seeder that writes financial or inventory records.
4. Prefer the default chain in a fresh test database; use individual seeders only when the dependency order is understood.
5. Verify roles, users, memberships, permissions, and active-workspace behavior afterward.

Do not run `migrate:fresh --seed` against real or shared data. It drops and recreates the schema. Do not use fixture seeders in production.

## Idempotence and records affected

The main seeders are designed for repeatable setup, but repeatable does not mean side-effect free:

| Seeder | Creates or updates |
|---|---|
| `PSGCSeeder` | Geographic/reference records used by the application. |
| `RoleSeeder` | The configured Admin and Staff role rows. |
| `DemoAccountSeeder` | The demo workspace when absent, two demo users, and their active memberships. Existing matching rows are updated through `updateOrCreate()`. |
| `SystemSecuritySeeder` | Security permission catalog, user-permission links, and Admin authentication audit events. |
| E2E/demo fixture seeders | Named test users/workspaces and operational or financial fixture records; inspect each before use. |

`firstOrCreate()`/`updateOrCreate()` reduce duplicate setup rows, while fixture data can still change existing matching records. Financial, inventory, and reconciliation seeders must therefore be treated as data-writing operations.

## Password and first-login behavior

Passwords are stored through the application’s normal hashing path; no password is documented here. Seeded demo accounts explicitly have `must_change_password = false`.

Admin-created Staff accounts are created active with `must_change_password = true`, so the new user is redirected to the password-change flow before ordinary protected-module use. Newly created workspace Admin accounts follow the corresponding first-login policy in the account-management implementation. A successful password change clears the flag.

Do not copy passwords from source files into tickets, screenshots, logs, or this documentation. Rotate any shared demo credential if it has been exposed.

## Related security behavior

Seeded roles do not bypass runtime authorization. Requests still pass authentication, active-account, password-change, role, workspace, model-scope, and policy checks. Deactivated accounts are logged out by middleware, and Staff cannot use a membership from another workspace.

The seeders do not implement email verification, registration, or a third application role. Those are not part of the current default account setup.
