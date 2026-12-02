# 3. Dashboard

## Tumong

Ang Dashboard mao ang operational summary sa current workspace.

## Demo steps

1. Ipakita ang Total Cash Ledger, Actual Payments Released, Pending Cash Verification, In-Kind Batches, ug Registered Donors.
2. I-open ang Recent Donations ug Recent Requests.
3. I-click ang KPI card ug ipakita ang source page.
4. Ipasabot nga ang card numbers gikan sa current database records.

## Importanteng explanation

Ang Total Cash Ledger kay verified, non-voided cash donations. Ang Actual Payments Released kay gikan sa actual payment rows sa approved, non-voided requests. Dili ni pareho sa amount nga gi-request o gi-approve pa lang.

## Database explanation

Ang Dashboard nagbasa sa `contributions`, `donors`, `inventory_items`, `cash_disbursements`, `cash_disbursement_payments`, ug bank records. Dili siya adunay separate nga balance table.

## Possible question

**Ngano walay Available Fund Balance card?** Gibulag sa system ang verified receipts, commitments, ug actual payments aron dili makahimo og misleading nga balance.
