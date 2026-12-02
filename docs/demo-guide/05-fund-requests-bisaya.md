# 5. Fund Requests

## Tumong

Ang Fund Requests nagbulag sa request preparation, independent review, approval, ug actual payment.

## Demo steps

1. Staff mo-create og request nga adunay purpose, amount, recipient, ug supporting details.
2. I-generate ang DV, ipa-sign physically, ug i-upload ang signed DV.
3. Admin mo-review sa signed evidence.
4. Admin mo-approve o reject. Ang rejection kinahanglan adunay reason.
5. Human ma-approve, i-record ang actual payment, payment date, method, ug bank/check reference kung kinahanglan.

## Key explanation

Ang approved request commitment pa lang. Ang actual payment row mao ang proof nga na-release gyud ang cash ug mao ang mo-feed sa Dashboard ug Reports.

## Database explanation

Ang `cash_disbursements` mao ang request, `disbursement_vouchers` mao ang DV evidence, ug `cash_disbursement_payments` mao ang actual payment.

## Possible question

**Ngano dili maka-approve ang requester?** Maker-checker rule: lahi nga authorized Admin ang kinahanglan mo-review ug mo-approve.
