# 4. Donation Portal

## Purpose

**Donations Portal** records cash and in-kind donations, supporting documents, verification, and donor history. It gives the barangay one traceable source for what was received and when.

## Who Can Access It

Admin and Staff can view and prepare donations according to policy. Verification, voiding, deed/document requests, and certificate actions are policy-controlled; a Staff user should not assume that every button is available.

## Before the Demo

Prepare a donor, a cash donation with a real documented receipt date and payment method, and optionally an in-kind donation with item lines. Have evidence files only if you intend to demonstrate upload.

## Step-by-Step Live Demo

1. Choose **Donations Portal** and click the page’s **Add Donation**/create action.
2. Select or enter the donor, choose cash or in-kind type, enter amount/item details, payment method, and the documented **Received date**. Submit.
   For cash donations of PHP 5,000 or more, show the additional document section and the Certificate of Acceptance requirement. For organization donors, point out the **TIN Number** field.
3. Open the new row to show its detail page, status, evidence, donor, and audit information.
4. As the authorized reviewer, use the visible **Verify** action only after checking evidence. Expected result: status changes to verified and the audit trail records the actor/time.
5. If the donation is in-kind, open the item details and follow the inventory link after posting; do not claim stock exists until the inventory record is visible.
6. Demonstrate certificate/deed/document-request controls only when the record satisfies their prerequisites.

## What to Say to the Panel

“A donation is not treated as verified money merely because a user typed it. The documented receipt date and evidence stay with the contribution, and verification is a separate controlled event.”

## Important Rules and Validations

- Amount, type, donor, payment method, and received date are validated before saving.
- Voided contributions are excluded from operational totals.
- Bank matching uses `received_at`, not `created_at` or `verified_at`.
- Evidence/deed/certificate actions are permission- and status-dependent.

## Database / ERD Explanation

`donors` (`id`) is the person/organization record. `contributions` (`id`, `donor_id`, `type`, `amount`, `payment_method`, `received_at`, `status`, `verified_at`, `voided_at`) belongs to a donor. `contribution_items` (`id`, `contribution_id`, description, quantity/unit) stores in-kind lines. Evidence rows point back to the contribution and store the file metadata.

```mermaid
erDiagram
  DONORS ||--o{ CONTRIBUTIONS : makes
  CONTRIBUTIONS ||--o{ CONTRIBUTION_ITEMS : contains
  CONTRIBUTIONS ||--o{ CONTRIBUTION_EVIDENCE : supports
```

The donation row is the financial fact; evidence and item rows explain it. Verification changes status and audit fields rather than changing the original amount/date.

## Possible Panel Questions and Answers

**Q: Why store received date separately from created date?**  
**A:** The receipt happened on the documented date; encoding may happen later.

**Q: Can a voided donation fund a request?**  
**A:** No. Void filters are applied to operational totals and eligibility queries.

**Q: What proves verification?**  
**A:** The contribution status/verification fields plus the security activity event and attached evidence.

## Current System Note

The visible Donations Portal filter bar keeps search and page actions. Date range, donation type, and donation status dropdowns are no longer displayed.
