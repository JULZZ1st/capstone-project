# 4. Donation Portal

## Tumong

Ang Donations Portal nag-record sa cash ug in-kind donations, donor, received date, evidence, verification, ug donor history.

## Demo steps

1. Ablihi ang Donations Portal ug Add Donation.
2. Pili og donor o organization donor, dayon pili Cash Donation o In-Kind Goods.
3. Sa cash, ipakita ang amount, payment method, received date, ug notes.
4. Kung PHP 5,000 pataas, ipakita ang additional documents: Deed of Donation ug Certificate of Acceptance.
5. Sa in-kind, gamita ang Add Item para sa item name, category, quantity, unit, condition, ug estimated value.
6. I-open ang saved record ug ipakita ang verification/evidence controls.

## Current UI note

Sa current Donations Portal, search bar ug action buttons na lang ang visible sa filter bar. Wala na ang date inputs, All Types, ug All Statuses dropdowns.

## Database explanation

Ang `donors` mao ang donor profile. Ang `contributions` mao ang donation record. Ang `contribution_items` nag-store sa in-kind lines, ug ang evidence rows nag-link sa supporting files.

## Isulti sa panel

“Dili automatic verified ang donation tungod lang kay na-input. Ang received date, evidence, ug verification event separate ug traceable.”
