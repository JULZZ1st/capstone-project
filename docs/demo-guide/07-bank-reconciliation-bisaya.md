# 7. Bank Reconciliation

## Tumong

Ang Bank Reconciliation nag-compare sa bank statement ug documented book records sulod sa defined period ug bank account.

## Demo steps

1. Himo og reconciliation period nga adunay opening ug ending balance.
2. I-upload ang bank CSV/XLSX ug ipakita ang validation/import result.
3. I-review ang suggested incoming matches gamit ang received date ug amount safeguards.
4. I-review ang outgoing bank transfers ug checks. I-check ang amount, bank account, payment date, ug reference.
5. Mag-record og discrepancy nga naay reason ug evidence.
6. Staff mo-submit for review; Admin mo-approve ug mo-lock sa period.

## Isulti sa panel

“Dili manghula ang reconciliation. Gamit niini ang documented dates ug controlled identifiers. Ang cleared checks apil sa outgoing bank activity.”

## Database explanation

Ang `bank_reconciliations` mao ang period, `bank_ledger_entries` mao ang imported rows, ug ang match/discrepancy tables nag-link sa incoming ug outgoing records.
