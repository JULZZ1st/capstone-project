# 6. In-Kind Inventory

## Purpose

**In-Kind Inventory** tracks donated goods, quantities, units, categories, stock movements, and alerts. It helps the barangay know what is physically available and what moved out.

## Who Can Access It

Both roles may view inventory according to policy. Staff normally prepares items and stock adjustments; Admin-only controls (where shown) protect reference data and sensitive actions.

## Before the Demo

Have an in-kind contribution or a sample item, an active category/subcategory/unit, and a safe adjustment example. Use read-only existing data for QA.

## Step-by-Step Live Demo

1. Choose **In-Kind Inventory** and review filters, stock status, and alert panel.
2. Click **Add New Inventory Item**; enter name, category, unit, quantity, received date, and source details, then save in the presenter environment.
3. Open the item. Show current quantity, status, movement history, donor recommendation, and **Record Stock Adjustment** where policy allows.
4. Open **Categories** to show category/subcategory/unit reference controls. Explain that deactivation prevents new use without deleting history.
5. Click **Export PDF** or use Report Generator for an inventory report.

## What to Say to the Panel

“Inventory is quantity-based. Each adjustment is a movement with an actor and reason, so the current stock can be explained instead of overwritten.”

## Important Rules and Validations

- Required item/category/unit/quantity fields are validated.
- Stock cannot silently become negative; adjustment rules and status checks apply.
- Historical movements are retained; deactivation is safer than deleting a reference value.
- Donor recommendations are advisory and do not replace contribution evidence.

## Database / ERD Explanation

`inventory_items` (`id`, name, category/subcategory/unit references, quantity, status, received date) is the current stock item. Reference tables `inventory_categories`, `inventory_subcategories`, and `inventory_units` define valid labels. `inventory_stock_movements` records additions, releases, adjustments, quantity, reason, actor, and item foreign key. In-kind contribution lines can link the item to the source contribution.

```mermaid
erDiagram
  INVENTORY_CATEGORIES ||--o{ INVENTORY_SUBCATEGORIES : groups
  INVENTORY_CATEGORIES ||--o{ INVENTORY_ITEMS : classifies
  INVENTORY_ITEMS ||--o{ INVENTORY_STOCK_MOVEMENTS : moves
  CONTRIBUTIONS ||--o{ CONTRIBUTION_ITEMS : donates
  INVENTORY_ITEMS ||--o{ CONTRIBUTION_ITEMS : receives
```

The item’s displayed quantity is supported by movement history; the contribution explains where donated goods came from.

## Possible Panel Questions and Answers

**Q: Why not edit quantity directly?**  
**A:** A movement records the reason and actor, preserving an audit trail.

**Q: Can an inactive category erase old records?**  
**A:** No. It stops new use while historical rows remain.

**Q: Is inventory money?**  
**A:** No. It is a physical-goods control and is reported separately from cash.

## Current System Note

The Add Item modal records item name, category, quantity, unit, condition, estimated value, and conditional equipment or expiration fields.
