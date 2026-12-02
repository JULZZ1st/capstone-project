# 2. System Administration

## Purpose

System Administration controls who may use the system, which workspace they belong to, and the security activity log. It keeps access aligned with barangay duties.

## Who Can Access It

Only Admin can open **System Administration** (`/system-security`) and workspace management (`/workspaces`). Staff has no user-management or security-settings controls.

## Before the Demo

Use the Admin account and at least one non-admin Staff account. Prepare a harmless new Staff display name if you want to demonstrate an edit, but do not deactivate or change production data during the defense.

## Step-by-Step Live Demo

1. From the Admin sidebar choose **System Administration**.
2. Show the users table and the available create/edit/status controls. Explain that the page is policy-gated.
3. Open **Workspaces** (Admin-only), point out the workspace list and enable/disable control.
4. Open the security activity area or a record detail that displays audit history. Point out actor, event, timestamp, and metadata.
5. Log in as Staff and repeat step 1. Expected result: the menu is absent or the route is denied.

## What to Say to the Panel

“Administration changes access, not financial history. Every sensitive action is tied to an authenticated user and workspace so an auditor can ask who did what and when.”

## Important Rules and Validations

- Admin-only route middleware protects workspace management.
- User status/deactivation is controlled by server-side policy and cannot be bypassed by hiding controls.
- Workspace context scopes records and queries.
- Audit events are retained for security and workflow actions.

## Database / ERD Explanation

`users` stores the account (`id`, name, email, status and workspace reference). `workspaces` stores the tenant/barangay boundary (`id`, name, active state). Workspace membership records connect users to workspaces. Authorization tables (`roles` and their user/pivot records) provide role membership. `security_activity_events` stores `user_id`, workspace, event name, subject type/id, and JSON metadata.

```mermaid
erDiagram
  WORKSPACES ||--o{ USERS : contains
  USERS }o--o{ ROLES : assigned
  USERS ||--o{ SECURITY_ACTIVITY_EVENTS : creates
  WORKSPACES ||--o{ SECURITY_ACTIVITY_EVENTS : scopes
```

For example, an Admin approval creates an event linked to the Admin and the Fund Request subject; it does not rewrite the requester’s identity.

## Possible Panel Questions and Answers

**Q: Why separate Staff and Admin instead of one account type?**  
**A:** Separation supports maker-checker control: the person preparing a record is not automatically the person approving it.

**Q: What happens when a user is deactivated?**  
**A:** Authentication/status checks prevent new access while existing financial rows remain historically intact.

**Q: What is the workspace for?**  
**A:** It prevents one barangay’s records from being mixed with another workspace’s records.
