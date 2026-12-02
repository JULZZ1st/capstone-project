# 1. Authentication

## Tumong

Ang login mao ang unang security control. Dili maka-access ang user sa donations, requests, inventory, bank, ug reports kung wala pa siya ma-authenticate.

## Kinsa ang maka-access

Admin ug Staff ra ang roles. Pareho sila mo-login sa `/login`, pero lahi ang permissions ug makita nga actions.

## Demo steps

1. Ablihi ang `/login` ug ipakita ang Email, Password, ug Log in.
2. Mo-login isip Staff. Ipakita ang Dashboard ug Staff menus.
3. Mo-logout ug mo-login isip Admin. I-compare ang System Administration ug approval controls.
4. Ipasabot nga ang password change mahimong required sa account.
5. Ipakita nga ang Staff dili maka-access sa Admin-only action bisan pa i-type ang URL.

## Isulti sa panel

“Ang security dili kutob sa pagtago sa button. Ang controller, policy, ug middleware sa server mismo ang mo-block sa unauthorized request.”

## Database explanation

Ang `users` nag-store sa account, ang workspace nag-scope sa records, ug ang `security_activity_events` nag-record kinsa ang naghimo sa sensitive action, kanus-a, ug unsa nga subject ang naapektuhan.

## Possible question

**Ngano duha ra ka roles?** Admin ug Staff ra ang current system roles. Ang separation nagtabang sa maker-checker control: ang nag-andam sa record dili automatic mao ang mo-approve.
