# 1. Authentication

## Purpose

Authentication proves who is using the system before any donation, request, inventory, bank, or report page opens. This protects barangay records and lets the system apply the correct role.

## Who Can Access It

Both **Admin** and **Staff** sign in at `/login`. After login, the sidebar is filtered by policy. Admin has security and approval powers; Staff prepares operational records.

## Before the Demo

Have the seeded Admin and Staff accounts ready, and start the Laravel app at `http://127.0.0.1:8000`. Use one browser context per role so the panel can see the different menus. Never display the passwords in slides or screenshots.

## Step-by-Step Live Demo

1. Open `/login`. Point out the **Email** and **Password** fields and **Log in** button.
2. Sign in as Staff. Expected result: the Dashboard opens and the sidebar shows the modules allowed by Staff policies.
3. Sign out from the user menu, sign in as Admin, and compare the sidebar. Expected result: **System Administration** and Admin-only review/approval controls are available.
4. Visit `/password/change` when the account requires a password change. Complete the form and submit; the application returns to the authenticated area.
5. Try opening an Admin-only URL in a Staff context. Expected result: authorization middleware/policy denies the action; no financial mutation occurs.

## What to Say to the Panel

“Login is the first control. The same pages use policy checks after authentication, so hiding a button is only the user experience; the server still blocks an unauthorized request.”

## Important Rules and Validations

- Unauthenticated users are redirected to login.
- Password changes are enforced by the `password.change` middleware when required.
- Roles are `admin` and `staff`; permissions are checked by policies and route middleware.
- Logout invalidates the authenticated session.

## Database / ERD Explanation

The core records are `users` (primary key `id`, role/workspace and identity fields), `roles` (primary key `id`, unique role name), and the role/user pivot used by the authorization package. `security_activity_events` (primary key `id`) records security-sensitive actions and points to the acting `user_id` and workspace. A user can create many events; each event belongs to one user.

```mermaid
erDiagram
  USERS ||--o{ SECURITY_ACTIVITY_EVENTS : performs
  ROLES }o--o{ USERS : grants
  WORKSPACES ||--o{ USERS : scopes
```

The exact event payload is stored as structured data, so login, review, approval, payment, and reconciliation actions can be audited without changing the business record.

## Possible Panel Questions and Answers

**Q: Is a role name in the browser enough for security?**  
**A:** No. Controllers and policies authorize the request on the server.

**Q: Why keep security events separately?**  
**A:** They provide an immutable-style audit trail without mixing audit text into donation or payment rows.

**Q: Can Staff approve a request by typing a URL?**  
**A:** No. The route is protected by authentication, role/policy checks, and the workflow service.

## Current System Note

The application uses only two roles: Admin and Staff. Secretary and Treasurer are not separate account roles.
