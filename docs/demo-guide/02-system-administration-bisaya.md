# 2. System Administration

## Tumong

Ang System Administration nagdumala sa accounts, workspace access, roles, ug security activity.

## Demo steps

1. Gamit ang Admin account, ablihi ang System Administration.
2. Ipakita ang users table ug account status controls.
3. Ipakita ang workspace boundary ug security activity.
4. Mo-login isip Staff ug ipakita nga Admin-only ang access.

## Isulti sa panel

“Ang administration nag-control sa access, dili nag-usab sa financial history. Ang sensitive actions adunay actor, workspace, ug timestamp.”

## Database explanation

Ang `users`, `workspaces`, role records, memberships, ug `security_activity_events` nagtrabaho together aron ma-trace ang access ug actions.

## Possible questions

- **Unsa mahitabo kung i-deactivate ang user?** Dili na siya maka-login, pero ang daang records nagpabilin.
- **Ngano naay workspace?** Aron dili masagol ang records sa lain-laing barangay.
