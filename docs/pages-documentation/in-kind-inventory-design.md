# In-Kind Inventory Design

## Goal

Let Admin and Staff track donated goods from receipt through stock movements — creating inventory items, recording stock-in/stock-out/adjustment movements with a full audit trail, and maintaining the category/subcategory/unit reference data those items use. In-kind donations post into this system automatically (see `docs/pages-documentation/donation-portal-design.md`).

## Terminology Map

| Business term | Code artifact |
|---|---|
| Inventory item | `App\Models\InventoryItem` → `inventory_items` |
| Stock movement (in/out/adjustment) | `App\Models\InventoryStockMovement` → `inventory_stock_movements` |
| Category / Subcategory / Unit | `App\Models\InventoryCategory`/`InventorySubcategory`/`InventoryUnit` |

## SRS Requirements Traceability

Verbatim from the SRS backups (`docs/backup/BDMS-SRS-v1.1.pre-*.txt`), each checked against current code:

| ID | Requirement | Status | Evidence |
|---|---|---|---|
| FR-INV-01 | Authorized users shall view inventory items, categories, units, current quantities, and active or inactive state. | ✅ | `InventoryController::index`, item/category/unit index pages |
| FR-INV-02 | Authorized users shall record valid stock-in, stock-out, and adjustment movements without allowing a negative resulting quantity. | ✅ | `AdjustInventoryStock::handle()` throws if `quantity_after < 0` |
| FR-INV-03 | In-kind contribution posting shall create exactly one source stock-in movement for each contribution item. | ✅ | `inventory_stock_movements.contribution_item_id` is a **unique** FK |
| FR-INV-04 | Each movement shall retain actor, reason, quantity, quantity before, quantity after, and relevant source information. | ✅ | all columns present and always written |
| FR-INV-05 | The one-source-stock-in guard shall prevent a second automatic stock-in; failed multi-record writes shall leave no partial records. | ✅ | unique FK + `DB::transaction` in `PostContributionToInventory` |
| FR-INV-06 | Authorized users shall search the inventory report by item name and category, filter by status, and inspect movement history for an item. | ✅ | Index filter bar (search/category/status); Show page's movement log |
| FR-INV-07 | The system shall preserve historical movements when an item or related source record is no longer active. | ✅ | movements are never deleted; `restrictOnDelete` on the item FK |
| FR-INV-08 | Inventory stock-out shall remain a general inventory movement, not beneficiary Distribution Management. | ✅ | `movement_type=stock_out` is a plain ledger entry; no distribution/beneficiary concept exists |

**Note**: `FR-IKD-07` ("the in-kind list shall use the date, donor, item, and category filters") and `FR-REP-06` both apply to the Donation Portal's and Report Generator's own filters, not a separate inventory list — already covered by the Index filter bar above.

## Architecture

- Controllers: `InventoryController` (items), `InventoryStockAdjustmentController`, `InventoryCategoryController`, `InventorySubcategoryController`, `InventoryUnitController`
- Services: `CreateInventoryItem`, `AdjustInventoryStock`, `ManageInventoryReferenceItem` (shared create/update/deactivate/reactivate/delete engine for categories/subcategories/units), `ResolveInventoryClassification` (resolves or inline-creates an "Other" category/subcategory, admin-only)
- `InventoryAlertQuery` also exists (low/critical/out-of-stock/expired/expiring-soon queries) but is **dead code** — see Known Limitations
- Policies: `InventoryItemPolicy`, `InventoryCategoryPolicy`, `InventoryUnitPolicy`
- Views: `resources/views/inventory/{index,create,show,categories}.blade.php`, `resources/views/components/inventory/*`

## Routes

| Method | URI | Name | Notes |
|---|---|---|---|
| GET | `/inventory` | `inventory.index` | list + filters |
| GET | `/inventory/create` | `inventory.create` | full page, not a modal |
| POST | `/inventory` | `inventory.store` | |
| GET | `/inventory/{item}` | `inventory.show` | detail + movement history |
| PATCH | `/inventory/{item}` | `inventory.update` | |
| POST | `/inventory/{item}/adjustments` | `inventory.adjustments.store` | stock-in/out/adjustment |
| GET | `/inventory/export/pdf` | `inventory.export.pdf` | |
| GET/POST/PATCH/DELETE | `/inventory/categories[...]` | `inventory.categories.*` | admin only |
| GET/POST/PATCH/DELETE | `/inventory/subcategories[...]` | `inventory.subcategories.*` | admin only |
| GET/POST/PATCH/DELETE | `/inventory/units[...]` | `inventory.units.*` | admin only |

No route exists for archiving or auditing an item (see Known Limitations) and no delete route exists for items themselves.

## Database Design

- **`inventory_items`**: `name, category, inventory_subcategory_id, unit, quantity` (legacy int), `current_quantity`, `minimum_reserve_quantity`, `estimated_unit_value`, `description`, `received_at`, `expires_at`, `batch_number`, `storage_location`, `notes`, `last_audited_at`, `last_movement_at`, `status` (`active`/`inactive`/`archived` — only `active` is ever actually set), `created_by`/`updated_by`.
- **`inventory_stock_movements`**: `inventory_item_id`, `contribution_item_id` (unique — the one-source-stock-in guard), `created_by`, `movement_type` (`stock_in`/`stock_out`/`adjustment`), `quantity`/`quantity_before`/`quantity_after`, `reason` (`new_donation`/`distribution`/`physical_count`/`damaged_goods`/`expired_goods`/`correction`/`other`), `reference_number`, `remarks`.
- **`inventory_categories`** / **`inventory_subcategories`** / **`inventory_units`**: `key` (unique), `label`, `is_active` — DB-backed reference data (not config-backed; `config('inventory.*')` arrays were only used once, to seed these tables).

## Stock Lifecycle

1. **Create an item** — Admin or Staff fills the form; an initial stock-in movement is written automatically if the starting quantity is above zero (reason always `new_donation`).
2. **Adjust stock** — any later stock-in/stock-out/adjustment requires a `reason` (always required, one of 7 fixed options) and a positive quantity. The service locks the row, computes the new balance, and **refuses to let it go negative** — there's no override. Only items with `status = active` can be adjusted (though in practice every item stays `active` forever — see below).
3. **Computed stock status** (not stored): `expired` → `out_of_stock` → `critical_stock` (≤25% of reserve) → `low_stock` (≤ reserve) → `adequate`, shown as a badge per item.
4. **In-kind donation posting** happens automatically and is documented in `docs/pages-documentation/donation-portal-design.md` — this doc only covers the inventory side of that link.

## Permission Model

| Action | Who |
|---|---|
| View items / item detail / movement history | Admin, Staff |
| Create / edit an item, adjust stock | Admin, Staff |
| Create a custom ("Other") category or subcategory inline on the item form | **Admin only** — the option is visible to Staff too, but always rejected server-side (see Known Limitations) |
| View/manage the Categories & Units page | **Admin only** — Staff get a 403 even loading the page |
| Archive or audit an item | **Nobody** — no route exists for either action |
| Delete an item | **Nobody** — no delete route exists |

## Page-by-Page

- **Index** (`/inventory`) — search + category + status filters (auto-submitting); "Manage Categories & Units" button (admin only); "Add New Inventory Item" button; a table with reserve-level progress bars and status badges; per-row "View" and "Adjust Stock" (opens a modal — the only modal in this module).
- **Create** (`/inventory/create`) — a full page (not a modal, despite other docs describing one): name, unit, category (with an "Other" option shown to every role), subcategory (JS-populated per category, also with "Other"), initial quantity, minimum reserve, estimated value, expiry, batch number, storage location, status, description, notes.
- **Show** (`/inventory/{item}`) — item summary, stock-status badge, and a paginated movement-history log (date, type, before/after quantities, reason, source — linking back to the originating donation when applicable, "Manual/imported" otherwise).
- **Categories & Units** (`/inventory/categories`, admin only) — three tabs (Categories/Subcategories/Units), each with Edit / Deactivate-or-Reactivate / Delete per row (delete only offered with zero dependent records; see `docs/category-management-admin-guide.md` for the exact rules, confirmed still accurate).

## Known Limitations

1. **The low-stock/expiring-soon alert feature doesn't actually exist as a user-facing feature**, despite being described as "done" elsewhere. `InventoryAlertQuery` computes all five alert groups correctly, but nothing in the app ever calls it — no route, controller, dashboard widget, or view references it. All a user gets today is the per-item status badge and reserve-level bar on the Index/Show pages.
2. **`archive` and `audit` are dead policy abilities.** Both are defined on `InventoryItemPolicy` but have no route, controller action, or button anywhere. Consequently `inactive`/`archived` are unreachable in practice — every item stays `active` forever — and `last_audited_at` is display-only (shown as "Not audited yet" for virtually every item, since nothing ever sets it after the initial backfill).
3. **The "Other" category/subcategory option is a dead end for Staff.** The create-item form shows it to every role, but only an Admin can actually submit a custom category/subcategory — a Staff user who picks it gets rejected only after filling in the rest of the form and submitting.
4. **The create flow is a full page, not a modal** — several other docs (and `TEAM_TASK_ASSIGNMENT.md`) describe a "create modal"; that was never built this way. Only stock adjustment uses a modal.

## Testing

- `tests/Feature/InventoryManagementTest.php`, `InventoryCategoryManagementTest.php`, `InKindInventoryPostingTest.php`

## Files

`app/Http/Controllers/Inventory{,Category,Subcategory,Unit,StockAdjustment}Controller.php`, `app/Services/Inventory/{CreateInventoryItem,AdjustInventoryStock,ManageInventoryReferenceItem,ResolveInventoryClassification}.php`, `app/Models/Inventory{Item,StockMovement,Category,Subcategory,Unit}.php`, `app/Policies/Inventory{Item,Category,Unit}Policy.php`, `resources/views/inventory/*`

## Current merged-branch RBAC clarification

This clarification supersedes the older role rows and limitations above, which describe the pre-merge authorization model.

The merged implementation is Staff-managed for operational inventory and reference-data mutations. Admin can view Inventory and Categories & Units pages but is read-only there. Staff can create and update inventory items, adjust stock, and manage categories, subcategories, and units; mutation routes and policies enforce the Staff role. Inventory archiving is not available and its policy ability is denied until a reviewed archive workflow exists.
